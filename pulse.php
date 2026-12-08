<?php
/**
 * Pulse — papan denyut konten otomatis.
 *
 * Halaman admin (dilindungi autentikasi Basic, kredensial sama dengan admin.php)
 * yang meringkas "kesehatan" editorial blog langsung dari data yang sudah
 * dikumpulkan pipeline:
 *   - topik yang sedang naik / surut (bandingkan minggu ini vs minggu lalu),
 *   - sumber paling produktif,
 *   - distribusi kategori,
 *   - ritme publikasi per jam (heatmap jam × hari),
 *   - tren jumlah artikel 30 hari terakhir.
 *
 * Tidak ada input pengguna yang diproses; seluruh angka dihitung ulang tiap
 * halaman dibuka sehingga selalu sinkron dengan isi blog — tanpa layanan analitik
 * pihak ketiga.
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/pipeline.php';
require_once __DIR__ . '/lib/seo.php';

// ── Autentikasi Basic (halaman ini hanya untuk admin) ────────────────────────
try {
    $adminUser = (string) (app_config()['admin']['user'] ?? '');
    $adminPass = (string) (app_config()['admin']['pass'] ?? '');
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Konfigurasi belum siap: ' . h($e->getMessage());
    exit;
}

$givenUser = $_SERVER['PHP_AUTH_USER'] ?? '';
$givenPass = $_SERVER['PHP_AUTH_PW'] ?? '';

if ($givenUser !== $adminUser || !hash_equals($adminPass, $givenPass)) {
    header('WWW-Authenticate: Basic realm="Blog Admin"');
    header('HTTP/1.0 401 Unauthorized');
    echo 'Autentikasi diperlukan.';
    exit;
}

/**
 * Ubah sebuah nilai menjadi persentase lebar batang (0–100).
 */
function pulse_pct(int $value, int $max): float
{
    return $max > 0 ? round($value / $max * 100, 1) : 0.0;
}

/**
 * Perkirakan waktu baca dari jumlah karakter (≈6 karakter/kata, 200 kata/menit).
 */
function pulse_reading_time(int $chars): string
{
    $minutes = max(1, (int) round($chars / 6 / 200));

    return $minutes . ' mnt';
}

/**
 * SVG sparkline sederhana dari deret angka harian.
 *
 * @param array<int, int> $series
 */
function pulse_sparkline(array $series, int $width = 320, int $height = 64): string
{
    $series = array_values(array_map('intval', $series));
    $count  = count($series);

    if ($count < 2) {
        return '';
    }

    $max    = max(1, max($series));
    $step   = $width / ($count - 1);
    $points = [];

    foreach ($series as $i => $value) {
        $x        = round($i * $step, 2);
        $y        = round($height - ($value / $max) * ($height - 10) - 5, 2);
        $points[] = $x . ',' . $y;
    }

    $line = implode(' ', $points);
    $area = '0,' . $height . ' ' . $line . ' ' . $width . ',' . $height;

    return '<svg class="pulse-spark" viewBox="0 0 ' . $width . ' ' . $height . '" preserveAspectRatio="none" role="img" aria-label="Tren artikel 30 hari terakhir">'
         . '<defs><linearGradient id="pulse-area" x1="0" y1="0" x2="0" y2="1">'
         . '<stop offset="0" stop-color="#ff6b6b" stop-opacity="0.35"/>'
         . '<stop offset="1" stop-color="#ff6b6b" stop-opacity="0"/>'
         . '</linearGradient></defs>'
         . '<polygon points="' . $area . '" fill="url(#pulse-area)"/>'
         . '<polyline points="' . $line . '" fill="none" stroke="#ff6b6b" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>'
         . '</svg>';
}

$setupError = null;
$config     = [];

$publishedTotal = 0;
$draftTotal     = 0;
$weekCount      = 0;
$prevWeekCount  = 0;
$todayCount     = 0;
$avgReading     = '—';
$catCounts      = [];
$srcCounts      = [];
$rising         = [];
$fading         = [];
$heat           = [];
$heatMax        = 0;
$series         = [];
$lastCrawl      = null;

try {
    $config = app_config();
    $pdo    = db();

    $statusCounts   = $pdo->query("SELECT status, COUNT(*) c FROM articles GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
    $publishedTotal = (int) ($statusCounts['published'] ?? 0);
    $draftTotal     = (int) ($statusCounts['draft'] ?? 0);

    $rows = $pdo->query(
        "SELECT category, source_name, tags, published_at, CHAR_LENGTH(content) AS clen
         FROM articles WHERE status = 'published'"
    )->fetchAll();

    $now         = time();
    $weekAgo     = $now - 7 * 86400;
    $twoWeeksAgo = $now - 14 * 86400;
    $todayStr    = date('Y-m-d');
    $sumChars    = 0;

    $recentTags = [];
    $prevTags   = [];
    $dayCounts  = [];

    foreach ($rows as $row) {
        $ts    = (int) (strtotime((string) ($row['published_at'] ?? '')) ?: 0);
        $chars = (int) ($row['clen'] ?? 0);
        $sumChars += $chars;

        if ($ts > 0) {
            if ($ts >= $weekAgo) {
                $weekCount++;
            } elseif ($ts >= $twoWeeksAgo) {
                $prevWeekCount++;
            }

            if (date('Y-m-d', $ts) === $todayStr) {
                $todayCount++;
            }

            $weekday = (int) date('w', $ts); // 0 = Minggu
            $hour    = (int) date('G', $ts);
            $heat[$weekday][$hour] = ($heat[$weekday][$hour] ?? 0) + 1;

            $day = date('Y-m-d', $ts);
            $dayCounts[$day] = ($dayCounts[$day] ?? 0) + 1;
        }

        $cat = trim((string) ($row['category'] ?? ''));
        $cat = $cat !== '' ? $cat : 'lainnya';
        $catCounts[$cat] = ($catCounts[$cat] ?? 0) + 1;

        $src = trim((string) ($row['source_name'] ?? ''));

        if ($src !== '') {
            $srcCounts[$src] = ($srcCounts[$src] ?? 0) + 1;
        }

        // Tag dipakai sebagai penanda topik: hitung per jendela waktu.
        $tags = array_filter(array_map('trim', explode(',', mb_strtolower((string) ($row['tags'] ?? '')))));

        foreach ($tags as $tag) {
            if ($tag === '') {
                continue;
            }

            if ($ts >= $weekAgo) {
                $recentTags[$tag] = ($recentTags[$tag] ?? 0) + 1;
            } elseif ($ts >= $twoWeeksAgo) {
                $prevTags[$tag] = ($prevTags[$tag] ?? 0) + 1;
            }
        }
    }

    $avgReading = $rows ? pulse_reading_time((int) ($sumChars / count($rows))) : '—';

    // Topik naik: selisih kemunculan minggu ini vs minggu lalu.
    foreach ($recentTags as $tag => $count) {
        if ($count < 2) {
            continue;
        }

        $prev     = $prevTags[$tag] ?? 0;
        $rising[] = ['tag' => $tag, 'count' => $count, 'prev' => $prev, 'delta' => $count - $prev];
    }

    usort($rising, static function (array $a, array $b): int {
        return ($b['delta'] <=> $a['delta']) ?: ($b['count'] <=> $a['count']);
    });
    $rising = array_slice($rising, 0, 8);

    // Topik surut: banyak minggu lalu, mereda minggu ini.
    foreach ($prevTags as $tag => $count) {
        $recent = $recentTags[$tag] ?? 0;

        if ($count - $recent >= 2) {
            $fading[] = ['tag' => $tag, 'count' => $recent, 'prev' => $count, 'delta' => $count - $recent];
        }
    }

    usort($fading, static function (array $a, array $b): int {
        return $b['delta'] <=> $a['delta'];
    });
    $fading = array_slice($fading, 0, 6);

    // Deret 30 hari terakhir untuk sparkline.
    for ($i = 29; $i >= 0; $i--) {
        $series[] = $dayCounts[date('Y-m-d', $now - $i * 86400)] ?? 0;
    }

    arsort($catCounts);
    arsort($srcCounts);
    $srcCounts = array_slice($srcCounts, 0, 8, true);

    foreach ($heat as $hours) {
        foreach ($hours as $value) {
            if ($value > $heatMax) {
                $heatMax = $value;
            }
        }
    }

    // Status crawl terakhir (tabel opsional, jangan sampai menjatuhkan halaman).
    try {
        $lastCrawl = $pdo->query('SELECT ran_at, inserted, skipped, message FROM fetch_log ORDER BY id DESC LIMIT 1')->fetch() ?: null;
    } catch (Throwable $e) {
        $lastCrawl = null;
    }
} catch (Throwable $e) {
    $setupError = $e->getMessage();
}

$catMax    = $catCounts ? max($catCounts) : 1;
$srcMax    = $srcCounts ? max($srcCounts) : 1;
$tagMax    = $rising   ? max(array_column($rising, 'count')) : 1;
$fadeMax   = $fading   ? max(array_column($fading, 'prev')) : 1;
$weekDelta = $weekCount - $prevWeekCount;

$weekDeltaText = $weekDelta > 0
    ? '▲ +' . number_format($weekDelta, 0, ',', '.')
    : ($weekDelta < 0 ? '▼ ' . number_format($weekDelta, 0, ',', '.') : '± 0');

$weekdayLabels = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

// ── SEO ──────────────────────────────────────────────────────────────────────
$seoBase = seo_base_url($config);

$seo = [
    'title'       => 'Pulse Konten | ' . seo_site_name($config),
    'description' => 'Denyut blog secara otomatis: topik yang sedang naik, sumber paling aktif, '
        . 'distribusi kategori, dan ritme publikasi artikel.',
    'canonical'   => $seoBase . '/pulse.php',
    'type'        => 'website',
    'image'       => seo_absolute((string) ($config['seo']['default_image'] ?? ''), $seoBase),
    // Halaman admin: jangan pernah ditampilkan di hasil pencarian.
    'robots'      => 'noindex, nofollow',
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_render($config, $seo) ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="styles.css">
</head>

<body>
    <div class="floating-shapes" aria-hidden="true">
        <div class="shape shape-1"></div>
        <div class="shape shape-2"></div>
        <div class="shape shape-3"></div>
        <div class="shape shape-4"></div>
    </div>

    <nav class="navbar">
        <div class="container">
            <a href="portfolio.html" class="logo">✨ Mazdandy</a>
            <ul class="nav-links">
                <li><a href="portfolio.html#about">About</a></li>
                <li><a href="cv-reviewer.html">CV Reviewer</a></li>
                <li><a href="tiktok-downloader.html">TikTok Downloader</a></li>
                <li><a href="index.php">Blog</a></li>
                <li><a href="lab/index.php">Lab</a></li>
                <li><a href="portfolio.html#contact" class="btn btn-primary">Contact</a></li>
            </ul>
        </div>
    </nav>

    <main class="container blog-wrap pulse-wrap">
        <?php if ($setupError !== null): ?>
            <div class="blog-notice">
                <strong>Pulse belum bisa dihitung.</strong><br>
                <?= h($setupError) ?>
            </div>
        <?php else: ?>
            <header class="blog-hero pulse-hero">
                <h1>Pulse <span>Konten</span></h1>
                <p>Denyut editorial blog, dihitung ulang otomatis setiap halaman ini dibuka.</p>
                <span class="pulse-live"><i></i>live</span>
            </header>

            <?php if ($publishedTotal === 0): ?>
                <div class="blog-empty">
                    <h2>Belum ada artikel terbit</h2>
                    <p>Pulse akan terisi begitu artikel pertama dipublikasikan.</p>
                </div>
            <?php else: ?>

                <div class="pulse-kpis">
                    <div class="pulse-kpi">
                        <span class="pulse-kpi-value"><?= number_format($publishedTotal, 0, ',', '.') ?></span>
                        <span class="pulse-kpi-label">Artikel terbit</span>
                        <span class="pulse-kpi-sub"><?= $draftTotal > 0 ? number_format($draftTotal, 0, ',', '.') . ' draft menunggu' : 'tidak ada draft' ?></span>
                    </div>
                    <div class="pulse-kpi">
                        <span class="pulse-kpi-value"><?= number_format($weekCount, 0, ',', '.') ?></span>
                        <span class="pulse-kpi-label">7 hari terakhir</span>
                        <span class="pulse-kpi-sub <?= $weekDelta > 0 ? 'is-up' : ($weekDelta < 0 ? 'is-down' : '') ?>">
                            <?= h($weekDeltaText) ?> vs minggu lalu
                        </span>
                    </div>
                    <div class="pulse-kpi">
                        <span class="pulse-kpi-value"><?= number_format($todayCount, 0, ',', '.') ?></span>
                        <span class="pulse-kpi-label">Terbit hari ini</span>
                        <span class="pulse-kpi-sub">waktu server</span>
                    </div>
                    <div class="pulse-kpi">
                        <span class="pulse-kpi-value"><?= h($avgReading) ?></span>
                        <span class="pulse-kpi-label">Rata-rata waktu baca</span>
                        <span class="pulse-kpi-sub"><?= count($catCounts) ?> kategori aktif</span>
                    </div>
                </div>

                <section class="pulse-card">
                    <div class="pulse-card-head">
                        <h2>Topik sedang naik</h2>
                        <span class="pulse-hint">tag paling banyak muncul 7 hari terakhir</span>
                    </div>

                    <?php if (!$rising): ?>
                        <p class="pulse-empty">Belum ada cukup data untuk mendeteksi tren. Terbitkan lebih banyak artikel.</p>
                    <?php else: ?>
                        <ul class="pulse-tags">
                            <?php foreach ($rising as $row): ?>
                                <li class="pulse-tag-row">
                                    <span class="pulse-tag-name">#<?= h($row['tag']) ?></span>
                                    <span class="pulse-tag-bar">
                                        <span style="width:<?= pulse_pct($row['count'], $tagMax) ?>%"></span>
                                    </span>
                                    <span class="pulse-tag-score">
                                        <?php if ($row['prev'] === 0): ?>
                                            <em class="pulse-badge">baru</em>
                                        <?php else: ?>
                                            <?= $row['delta'] > 0 ? '+' . $row['delta'] : '±0' ?>
                                        <?php endif; ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <?php if ($fading): ?>
                    <section class="pulse-card">
                        <div class="pulse-card-head">
                            <h2>Topik mulai surut</h2>
                            <span class="pulse-hint">ramai minggu lalu, mereda sekarang</span>
                        </div>
                        <ul class="pulse-tags is-fading">
                            <?php foreach ($fading as $row): ?>
                                <li class="pulse-tag-row">
                                    <span class="pulse-tag-name">#<?= h($row['tag']) ?></span>
                                    <span class="pulse-tag-bar">
                                        <span style="width:<?= pulse_pct((int) $row['prev'], (int) $fadeMax) ?>%"></span>
                                    </span>
                                    <span class="pulse-tag-score">−<?= $row['delta'] ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>

                <div class="pulse-cols">
                    <section class="pulse-card">
                        <div class="pulse-card-head">
                            <h2>Distribusi kategori</h2>
                        </div>
                        <ul class="pulse-bars">
                            <?php foreach ($catCounts as $cat => $count): ?>
                                <li class="pulse-bar-row">
                                    <span class="pulse-bar-label"><?= h(category_label((string) $cat)) ?></span>
                                    <span class="pulse-bar-track"><span style="width:<?= pulse_pct((int) $count, (int) $catMax) ?>%"></span></span>
                                    <span class="pulse-bar-value"><?= number_format((int) $count, 0, ',', '.') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>

                    <section class="pulse-card">
                        <div class="pulse-card-head">
                            <h2>Sumber paling aktif</h2>
                        </div>
                        <ul class="pulse-bars is-teal">
                            <?php foreach ($srcCounts as $src => $count): ?>
                                <li class="pulse-bar-row">
                                    <span class="pulse-bar-label" title="<?= h($src) ?>"><?= h($src) ?></span>
                                    <span class="pulse-bar-track"><span style="width:<?= pulse_pct((int) $count, (int) $srcMax) ?>%"></span></span>
                                    <span class="pulse-bar-value"><?= number_format((int) $count, 0, ',', '.') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                </div>

                <section class="pulse-card">
                    <div class="pulse-card-head">
                        <h2>Ritme publikasi</h2>
                        <span class="pulse-hint">jam × hari, makin gelap makin ramai</span>
                    </div>
                    <div class="pulse-heat" role="img" aria-label="Heatmap ritme publikasi per jam dan hari">
                        <div class="pulse-heat-corner"></div>
                        <?php for ($h = 0; $h < 24; $h++): ?>
                            <div class="pulse-heat-hour"><?= $h % 3 === 0 ? str_pad((string) $h, 2, '0', STR_PAD_LEFT) : '' ?></div>
                        <?php endfor; ?>

                        <?php for ($wd = 0; $wd < 7; $wd++): ?>
                            <div class="pulse-heat-day"><?= h($weekdayLabels[$wd]) ?></div>
                            <?php for ($h = 0; $h < 24; $h++): ?>
                                <?php
                                $value = $heat[$wd][$h] ?? 0;
                                $level = $value === 0 ? 0 : (int) ceil($value / max(1, $heatMax) * 4);
                                ?>
                                <div class="pulse-heat-cell lvl-<?= $level ?>"
                                     title="<?= h($weekdayLabels[$wd]) ?> <?= str_pad((string) $h, 2, '0', STR_PAD_LEFT) ?>:00 — <?= (int) $value ?> artikel"></div>
                            <?php endfor; ?>
                        <?php endfor; ?>
                    </div>
                </section>

                <section class="pulse-card">
                    <div class="pulse-card-head">
                        <h2>Tren 30 hari</h2>
                        <span class="pulse-hint">jumlah artikel terbit per hari</span>
                    </div>
                    <?= pulse_sparkline($series) ?>
                    <div class="pulse-spark-axis">
                        <span>30 hari lalu</span>
                        <span>hari ini</span>
                    </div>
                </section>

                <p class="pulse-footnote">
                    <?php if ($lastCrawl): ?>
                        Crawl terakhir <?= h(date('d M Y H:i', strtotime((string) $lastCrawl['ran_at']))) ?> —
                        <?= (int) $lastCrawl['inserted'] ?> artikel baru, <?= (int) $lastCrawl['skipped'] ?> dilewati.
                    <?php else: ?>
                        Belum ada riwayat crawl.
                    <?php endif; ?>
                    Seluruh angka dihitung langsung dari database, tanpa layanan analitik pihak ketiga.
                </p>

            <?php endif; ?>
        <?php endif; ?>
    </main>

    <footer class="footer">
        <div class="container">
            <p>© <?= date('Y') ?> Dwi Fajar Dandy Saputra. Made with 💖</p>
        </div>
    </footer>
</body>

</html>
