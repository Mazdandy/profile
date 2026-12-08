<?php
/**
 * Panel admin sederhana (dilindungi HTTP Basic Auth):
 * - Menjalankan pipeline "Tarik Konten" secara manual.
 * - Meninjau draft, mempublikasikan, atau menghapus artikel.
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/pipeline.php';

// ── Autentikasi Basic ────────────────────────────────────────────────────────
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

session_start();

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$flash = '';

/**
 * Ambang skor QC agar sebuah draft boleh terbit otomatis.
 */
$qcThreshold = 70;

/**
 * Skor Kontrol Kualitas (QC) sederhana untuk sebuah artikel.
 *
 * Menilai kelengkapan yang membuat artikel layak tayang di mata pembaca maupun
 * mesin pencari — panjang isi, gambar, ringkasan, struktur paragraf, tag,
 * tautan sumber, dan panjang judul. Total 100 poin. Dipakai untuk menandai
 * artikel yang perlu ditinjau dan menyaring draft sebelum publikasi massal.
 *
 * @param  array<string, mixed> $article
 * @return array{score:int, label:string, level:string, issues:array<int, string>}
 */
function article_qc(array $article): array
{
    $score  = 0;
    $issues = [];
    $html   = (string) ($article['content'] ?? '');

    // 1) Panjang isi — 30 poin
    $words = count_words($html);

    if ($words >= 400) {
        $score += 30;
    } elseif ($words >= 250) {
        $score += 22;
    } elseif ($words >= 150) {
        $score += 14;
    } else {
        $score += 5;
        $issues[] = 'Isi terlalu pendek (< 150 kata)';
    }

    // 2) Gambar utama — 15 poin
    if (trim((string) ($article['image_url'] ?? '')) !== '') {
        $score += 15;
    } else {
        $issues[] = 'Belum ada gambar utama';
    }

    // 3) Panjang ringkasan — 12 poin
    $summaryLen = mb_strlen(trim((string) ($article['summary'] ?? '')));

    if ($summaryLen >= 80) {
        $score += 12;
    } elseif ($summaryLen >= 40) {
        $score += 7;
    } else {
        $issues[] = 'Ringkasan kosong atau terlalu pendek';
    }

    // 4) Struktur paragraf — 13 poin
    $pTags      = (int) preg_match_all('/<p[\s>]/i', $html);
    $blocks     = count(array_filter(array_map('trim', preg_split('/\n{2,}/', plain_text($html)) ?: [])));
    $paragraphs = max($pTags, $blocks);

    if ($paragraphs >= 4) {
        $score += 13;
    } elseif ($paragraphs === 3) {
        $score += 8;
    } elseif ($paragraphs === 2) {
        $score += 4;
    } else {
        $issues[] = 'Struktur paragraf terlalu minim';
    }

    // 5) Tag — 10 poin
    $tags = array_filter(array_map('trim', explode(',', (string) ($article['tags'] ?? ''))));

    if (count($tags) >= 2) {
        $score += 10;
    } elseif (count($tags) === 1) {
        $score += 5;
    } else {
        $issues[] = 'Tag belum diisi';
    }

    // 6) Tautan sumber — 8 poin
    if (trim((string) ($article['source_url'] ?? '')) !== '') {
        $score += 8;
    } else {
        $issues[] = 'Tanpa tautan sumber';
    }

    // 7) Panjang judul — 12 poin
    $titleLen = mb_strlen(trim((string) ($article['title'] ?? '')));

    if ($titleLen >= 20 && $titleLen <= 90) {
        $score += 12;
    } else {
        $score += $titleLen >= 10 && $titleLen <= 120 ? 6 : 0;
        $issues[] = 'Panjang judul kurang ideal';
    }

    if ($score >= 80) {
        $level = 'good';
        $label = 'Baik';
    } elseif ($score >= 60) {
        $level = 'warn';
        $label = 'Cukup';
    } else {
        $level = 'bad';
        $label = 'Perlu ditinjau';
    }

    return ['score' => $score, 'label' => $label, 'level' => $level, 'issues' => $issues];
}

/**
 * Render skor QC sebagai lencana berwarna. Rincian kendala muncul saat di-hover.
 * Seluruh teks sudah di-escape, jadi hasilnya aman dicetak mentah.
 *
 * @param array{score:int, label:string, level:string, issues:array<int, string>} $qc
 */
function qc_badge(array $qc): string
{
    $title = $qc['issues'] ? implode(' • ', $qc['issues']) : 'Semua pemeriksaan lolos';

    return '<span class="qc qc-' . h($qc['level']) . '" title="' . h($title) . '">'
        . (int) $qc['score'] . '<small>/100</small></span>';
}

// ── Aksi POST ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf'] ?? '');

    if (!hash_equals($_SESSION['csrf'], $token)) {
        $flash = 'Token keamanan tidak valid. Silakan coba lagi.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $id     = (int) ($_POST['id'] ?? 0);

        try {
            $pdo = db();

            if ($action === 'run') {
                $result = pipeline_run();
                $flash  = sprintf(
                    'Selesai. Artikel baru: %d (langsung terbit: %d), dilewati: %d, error: %d.',
                    $result['inserted'],
                    $result['published'],
                    $result['skipped'],
                    count($result['errors'])
                );

                if ($result['errors']) {
                    $flash .= ' Rincian: ' . implode(' | ', array_slice($result['errors'], 0, 5));
                }
            } elseif ($action === 'publish') {
                set_article_status($pdo, $id, 'published');
                $flash = 'Artikel dipublikasikan.';
            } elseif ($action === 'unpublish') {
                set_article_status($pdo, $id, 'draft');
                $flash = 'Artikel dikembalikan ke draft.';
            } elseif ($action === 'delete') {
                delete_article($pdo, $id);
                $flash = 'Artikel dihapus.';
            } elseif ($action === 'toggle_source') {
                $makeActive = (int) ($_POST['active'] ?? 0) === 1;
                set_source_active($pdo, $id, $makeActive);
                $flash = $makeActive ? 'Sumber diaktifkan.' : 'Sumber dimatikan.';
            } elseif ($action === 'set_auto_crawl') {
                $enabled = (int) ($_POST['enabled'] ?? 0) === 1;
                set_auto_crawl($pdo, $enabled);
                $flash = $enabled ? 'Crawl otomatis diaktifkan.' : 'Crawl otomatis dimatikan.';
            } elseif ($action === 'publish_quality') {
                // Terbitkan hanya draft yang skor QC-nya memenuhi ambang; sisanya
                // dibiarkan sebagai draft agar ditinjau manual.
                $publishedCount = 0;

                foreach (all_articles($pdo, 'draft') as $item) {
                    if (article_qc($item)['score'] >= $qcThreshold) {
                        set_article_status($pdo, (int) $item['id'], 'published');
                        $publishedCount++;
                    }
                }

                $flash = $publishedCount > 0
                    ? $publishedCount . ' draft lolos QC dipublikasikan. Sisanya menunggu tinjauan manual.'
                    : 'Tidak ada draft yang memenuhi ambang QC (≥ ' . $qcThreshold . ').';
            }
        } catch (Throwable $e) {
            $flash = 'Error: ' . $e->getMessage();
        }
    }
}

// ── Ambil data ───────────────────────────────────────────────────────────────
$drafts     = [];
$published  = [];
$sources    = [];
$autoCrawl  = true;
$setupError = null;
$previewId  = (int) ($_GET['preview'] ?? 0);
$preview    = null;

try {
    $pdo       = db();
    $drafts    = all_articles($pdo, 'draft');
    $published = all_articles($pdo, 'published');
    $sources   = all_sources($pdo);
    $autoCrawl = auto_crawl_enabled($pdo);

    // Pratinjau: tampilkan isi artikel (draft atau terbit) sebelum diputuskan.
    if ($previewId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM articles WHERE id = ? LIMIT 1');
        $stmt->execute([$previewId]);
        $preview = $stmt->fetch() ?: null;
    }
} catch (Throwable $e) {
    $setupError = $e->getMessage();
}

$csrf = $_SESSION['csrf'];

$activeSourceCount = count(array_filter($sources, static function (array $source): bool {
    return (int) $source['active'] === 1;
}));

// ── Skor QC tiap artikel + ringkasannya ──────────────────────────────────────
$qcAll        = [];
$qcPass       = 0;
$qcScoreSum   = 0;
$qcIssueTally = [];

foreach (array_merge($drafts, $published) as $article) {
    $info = article_qc($article);
    $qcAll[(int) $article['id']] = $info;

    if ($info['score'] >= $qcThreshold) {
        $qcPass++;
    }

    $qcScoreSum += $info['score'];

    foreach ($info['issues'] as $issue) {
        $qcIssueTally[$issue] = ($qcIssueTally[$issue] ?? 0) + 1;
    }
}

$qcTotal    = count($qcAll);
$qcAvg      = $qcTotal > 0 ? (int) round($qcScoreSum / $qcTotal) : 0;
$qcDraftsOk = count(array_filter($drafts, static function (array $item) use ($qcAll, $qcThreshold): bool {
    return ($qcAll[(int) $item['id']]['score'] ?? 0) >= $qcThreshold;
}));

arsort($qcIssueTally);

// Perintah cron yang disarankan (dibuat dari path nyata di server ini).
$cronCommand = '/usr/local/bin/php ' . __DIR__ . '/cron/fetch-content.php >> ' . dirname(__DIR__) . '/fetch.log 2>&1';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Blog</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --coral:#FF6B6B; --teal:#4ECDC4; --cream:#F7FFF7; --dark:#292F36; --gray:#64748b; }
        * { margin:0; padding:0; box-sizing:border-box; }
        body { font-family:'Inter',sans-serif; background:var(--cream); color:var(--dark); padding:32px 20px; }
        .wrap { max-width:1000px; margin:0 auto; }
        h1 { font-family:'Poppins',sans-serif; font-size:1.8rem; margin-bottom:6px; }
        .sub { color:var(--gray); margin-bottom:24px; font-size:.95rem; }
        .card { background:#fff; border-radius:16px; padding:24px; margin-bottom:24px; box-shadow:0 12px 30px rgba(41,47,54,.08); border:2px solid rgba(78,205,196,.2); }
        .card h2 { font-family:'Poppins',sans-serif; font-size:1.2rem; margin-bottom:16px; }
        .btn { display:inline-block; padding:10px 18px; border-radius:10px; border:none; cursor:pointer; font-family:'Poppins',sans-serif; font-weight:600; font-size:.9rem; text-decoration:none; }
        .btn-primary { background:var(--coral); color:#fff; }
        .btn-teal { background:var(--teal); color:var(--dark); }
        .btn-ghost { background:#eef1f4; color:var(--dark); }
        .btn-danger { background:#ffe9e9; color:#b23; }
        table { width:100%; border-collapse:collapse; }
        th, td { text-align:left; padding:12px 10px; border-bottom:1px solid #eef1f4; font-size:.9rem; vertical-align:top; }
        th { color:var(--gray); font-weight:600; font-size:.8rem; text-transform:uppercase; letter-spacing:.03em; }
        .tag { display:inline-block; background:rgba(78,205,196,.15); color:#2f9e96; padding:2px 10px; border-radius:20px; font-size:.75rem; font-weight:600; }
        .tag-draft { background:#fff3e0; color:#b26a00; }
        .tag-cat { background:rgba(255,107,107,.12); color:#d64545; }
        .qc { display:inline-block; min-width:52px; text-align:center; padding:3px 10px; border-radius:20px; font-size:.75rem; font-weight:700; cursor:help; }
        .qc small { font-weight:600; opacity:.7; font-size:.85em; }
        .qc-good { background:#eafff4; color:#0a7a4a; }
        .qc-warn { background:#fff3e0; color:#b26a00; }
        .qc-bad { background:#ffe9e9; color:#b23; }
        .qc-issues { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; }
        .qc-issue { background:#eef1f4; color:var(--dark); padding:3px 10px; border-radius:20px; font-size:.78rem; }
        .flash { background:#eafff4; border:1px solid #b6f0d3; color:#0a7a4a; padding:14px 18px; border-radius:12px; margin-bottom:20px; }
        .error { background:#fff4f4; border:1px solid #ffd2d2; color:#b23; padding:16px; border-radius:12px; margin-bottom:20px; }
        .error code { background:#ffe9e9; padding:2px 6px; border-radius:4px; }
        .row-actions { display:flex; gap:8px; flex-wrap:wrap; }
        .empty { color:var(--gray); font-size:.9rem; padding:10px 0; }
        .toolbar { display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap; }
        .preview-meta { display:flex; gap:12px; flex-wrap:wrap; align-items:center; font-size:.85rem; color:var(--gray); margin-bottom:12px; }
        .preview-title { font-family:'Poppins',sans-serif; font-size:1.5rem; margin-bottom:10px; line-height:1.35; }
        .preview-summary { color:var(--gray); font-size:.95rem; margin-bottom:16px; }
        .preview-content { line-height:1.8; color:#3f4854; border-top:1px solid #eef1f4; padding-top:18px; }
        .preview-content h2 { font-family:'Poppins',sans-serif; font-size:1.25rem; color:var(--dark); margin:22px 0 10px; }
        .preview-content p { margin-bottom:14px; }
        .preview-source { margin-top:20px; font-size:.85rem; color:var(--gray); }
        code { background:#eef1f4; padding:1px 6px; border-radius:4px; font-size:.85em; }
        .code-block { background:#0f172a; color:#e2e8f0; padding:14px 16px; border-radius:12px; font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; font-size:.82rem; line-height:1.5; overflow-x:auto; white-space:pre-wrap; word-break:break-all; }
    </style>
</head>

<body>
    <div class="wrap">
        <h1>Admin Blog</h1>
        <p class="sub">Kelola konten otomatis: tarik dari RSS, parafrase via AI, lalu review sebelum publish.</p>

        <?php if ($flash !== ''): ?>
            <div class="flash"><?= h($flash) ?></div>
        <?php endif; ?>

        <?php if ($setupError !== null): ?>
            <div class="error">
                <strong>Database belum siap.</strong><br>
                <?= h($setupError) ?><br><br>
                Pastikan <code>lib/config.php</code> sudah diisi dan <code>schema.sql</code> sudah diimport.
            </div>
        <?php else: ?>
            <div class="card">
                <div class="toolbar">
                    <h2 style="margin:0">Aksi</h2>
                    <div class="row-actions">
                        <a class="btn btn-ghost" href="pulse.php" target="_blank" rel="noopener">📊 Pulse Konten</a>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="run">
                            <button class="btn btn-primary" type="submit">⟳ Tarik Konten Sekarang</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="toolbar" style="align-items:flex-start">
                    <div>
                        <h2 style="margin-bottom:6px">Kontrol Kualitas (QC)</h2>
                        <p class="empty" style="padding:0">
                            <strong><?= $qcPass ?></strong> dari <?= $qcTotal ?> artikel lolos ambang
                            <code>≥ <?= $qcThreshold ?></code> · rata-rata skor <strong><?= $qcAvg ?></strong>/100.
                        </p>
                    </div>
                    <form method="post" onsubmit="return confirm('Publikasikan <?= $qcDraftsOk ?> draft yang lolos QC?');">
                        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="publish_quality">
                        <button class="btn <?= $qcDraftsOk > 0 ? 'btn-teal' : 'btn-ghost' ?>" type="submit" <?= $qcDraftsOk > 0 ? '' : 'disabled' ?>>
                            ✔ Publikasikan <?= $qcDraftsOk ?> draft lolos QC
                        </button>
                    </form>
                </div>

                <?php if ($qcIssueTally): ?>
                    <p class="empty" style="padding:14px 0 4px"><strong>Kendala tersering:</strong></p>
                    <div class="qc-issues">
                        <?php foreach (array_slice($qcIssueTally, 0, 8, true) as $issue => $n): ?>
                            <span class="qc-issue"><?= h((string) $issue) ?> · <?= (int) $n ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="empty" style="padding:14px 0 0">Semua artikel lolos seluruh pemeriksaan. 👏</p>
                <?php endif; ?>

                <p class="empty" style="padding:12px 0 0;font-size:.82rem">
                    QC menilai: panjang isi, gambar utama, ringkasan, struktur paragraf, tag, tautan sumber, dan panjang judul.
                </p>
            </div>

            <div class="card">
                <h2>Sumber Crawl (<?= $activeSourceCount ?>/<?= count($sources) ?> aktif)</h2>
                <?php if (!$sources): ?>
                    <p class="empty">
                        Belum ada sumber. Klik <strong>Tarik Konten Sekarang</strong> sekali agar daftar
                        sumber dari <code>config.php</code> dimuat ke database.
                    </p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>Nama</th><th>Feed</th><th>Status</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sources as $source): ?>
                                <?php $isActive = (int) $source['active'] === 1; ?>
                                <tr>
                                    <td><strong><?= h($source['name']) ?></strong></td>
                                    <td>
                                        <a href="<?= h($source['feed_url']) ?>" target="_blank" rel="noopener nofollow"
                                            style="color:var(--gray);word-break:break-all;font-size:.82rem">
                                            <?= h($source['feed_url']) ?>
                                        </a>
                                    </td>
                                    <td><span class="tag <?= $isActive ? '' : 'tag-draft' ?>"><?= $isActive ? 'aktif' : 'nonaktif' ?></span></td>
                                    <td>
                                        <form method="post">
                                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="toggle_source">
                                            <input type="hidden" name="id" value="<?= (int) $source['id'] ?>">
                                            <input type="hidden" name="active" value="<?= $isActive ? 0 : 1 ?>">
                                            <button class="btn <?= $isActive ? 'btn-danger' : 'btn-teal' ?>" type="submit">
                                                <?= $isActive ? 'Matikan' : 'Nyalakan' ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="card">
                <h2>Setting</h2>

                <div class="toolbar" style="align-items:flex-start;margin-bottom:6px">
                    <div>
                        <strong>Crawl otomatis (cron)</strong>
                        <p class="empty" style="padding:4px 0 0">
                            Status:
                            <span class="tag <?= $autoCrawl ? '' : 'tag-draft' ?>"><?= $autoCrawl ? 'aktif' : 'nonaktif' ?></span>
                            <br>
                            <span style="font-size:.85rem">
                                Bila <strong>nonaktif</strong>, cron yang berjalan akan dilewati.
                                Tombol "Tarik Konten Sekarang" tetap bisa dipakai manual.
                            </span>
                        </p>
                    </div>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="set_auto_crawl">
                        <input type="hidden" name="enabled" value="<?= $autoCrawl ? 0 : 1 ?>">
                        <button class="btn <?= $autoCrawl ? 'btn-danger' : 'btn-teal' ?>" type="submit">
                            <?= $autoCrawl ? 'Matikan Crawl Otomatis' : 'Nyalakan Crawl Otomatis' ?>
                        </button>
                    </form>
                </div>

                <h3 style="font-family:'Poppins',sans-serif;font-size:1rem;margin:18px 0 8px">Cron Job (cPanel)</h3>
                <p class="empty" style="padding:0 0 10px">
                    Buka <strong>cPanel &gt; Cron Jobs</strong>, pilih jadwal (mis. sekali sehari), lalu tempel
                    perintah berikut. Ganti path PHP (<code>/usr/local/bin/php</code>) bila hostingmu memakai
                    versi PHP yang berbeda.
                </p>
                <pre class="code-block"><?= h($cronCommand) ?></pre>
                <p class="empty" style="padding:10px 0 0">
                    Contoh jadwal harian jam 03:00: <code>0 3 * * *</code>
                </p>
            </div>

            <?php if ($preview !== null): ?>
                <div class="card" id="preview">
                    <div class="toolbar" style="margin-bottom:14px">
                        <h2 style="margin:0">Pratinjau <?= $preview['status'] === 'draft' ? 'Draft' : 'Artikel' ?></h2>
                        <a class="btn btn-ghost" href="admin.php">Tutup</a>
                    </div>
                    <div class="preview-meta">
                        <span class="tag <?= $preview['status'] === 'draft' ? 'tag-draft' : '' ?>"><?= h($preview['status']) ?></span>
                        <?php if (!empty($preview['category'])): ?>
                            <span class="tag tag-cat"><?= h(category_label((string) $preview['category'])) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($preview['source_name'])): ?>
                            <span>Sumber: <?= h($preview['source_name']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($qcAll[(int) $preview['id']])): ?>
                            <?php $previewQc = $qcAll[(int) $preview['id']]; ?>
                            <?= qc_badge($previewQc) ?>
                            <span>QC: <?= h($previewQc['label']) ?></span>
                        <?php endif; ?>
                    </div>
                    <h3 class="preview-title"><?= h($preview['title']) ?></h3>
                    <?php if (!empty($preview['summary'])): ?>
                        <p class="preview-summary"><?= h($preview['summary']) ?></p>
                    <?php endif; ?>
                    <?php /* Isi artikel adalah HTML dari AI; ditampilkan mentah seperti di index.php. */ ?>
                    <div class="preview-content"><?= $preview['content'] ?></div>
                    <?php if (!empty($preview['source_url'])): ?>
                        <p class="preview-source">
                            Artikel sumber:
                            <a href="<?= h($preview['source_url']) ?>" target="_blank" rel="noopener nofollow">
                                <?= h($preview['source_name'] ?: $preview['source_url']) ?>
                            </a>
                        </p>
                    <?php endif; ?>
                    <div class="row-actions" style="margin-top:18px">
                        <?php if ($preview['status'] === 'draft'): ?>
                            <form method="post" action="admin.php">
                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="publish">
                                <input type="hidden" name="id" value="<?= (int) $preview['id'] ?>">
                                <button class="btn btn-teal" type="submit">Publish</button>
                            </form>
                        <?php else: ?>
                            <form method="post" action="admin.php">
                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="unpublish">
                                <input type="hidden" name="id" value="<?= (int) $preview['id'] ?>">
                                <button class="btn btn-ghost" type="submit">Jadikan Draft</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="admin.php" onsubmit="return confirm('Hapus artikel ini?');">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $preview['id'] ?>">
                            <button class="btn btn-danger" type="submit">Hapus</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card">
                <h2>Draft (<?= count($drafts) ?>)</h2>
                <?php if (!$drafts): ?>
                    <p class="empty">Belum ada draft. Klik "Tarik Konten Sekarang".</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>Judul</th><th>Kategori</th><th>Sumber</th><th>QC</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($drafts as $item): ?>
                                <tr>
                                    <td><a href="admin.php?preview=<?= (int) $item['id'] ?>#preview"><strong><?= h($item['title']) ?></strong></a><br><span class="tag tag-draft">draft</span></td>
                                    <td><span class="tag tag-cat"><?= h(category_label((string) ($item['category'] ?? ''))) ?></span></td>
                                    <td><?= h($item['source_name']) ?></td>
                                    <td><?php if (!empty($qcAll[(int) $item['id']])) { echo qc_badge($qcAll[(int) $item['id']]); } ?></td>
                                    <td>
                                        <div class="row-actions">
                                            <a class="btn btn-ghost" href="admin.php?preview=<?= (int) $item['id'] ?>#preview">Lihat</a>
                                            <form method="post">
                                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="publish">
                                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                                <button class="btn btn-teal" type="submit">Publish</button>
                                            </form>
                                            <form method="post" onsubmit="return confirm('Hapus artikel ini?');">
                                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                                <button class="btn btn-danger" type="submit">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="card">
                <h2>Terbit (<?= count($published) ?>)</h2>
                <?php if (!$published): ?>
                    <p class="empty">Belum ada artikel terbit.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>Judul</th><th>Kategori</th><th>Terbit</th><th>QC</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($published as $item): ?>
                                <tr>
                                    <td>
                                        <a href="index.php?slug=<?= urlencode((string) $item['slug']) ?>" target="_blank">
                                            <strong><?= h($item['title']) ?></strong>
                                        </a><br><span class="tag">published</span>
                                    </td>
                                    <td><span class="tag tag-cat"><?= h(category_label((string) ($item['category'] ?? ''))) ?></span></td>
                                    <td><?= h(date('d M Y H:i', strtotime((string) $item['published_at']))) ?></td>
                                    <td><?php if (!empty($qcAll[(int) $item['id']])) { echo qc_badge($qcAll[(int) $item['id']]); } ?></td>
                                    <td>
                                        <div class="row-actions">
                                            <a class="btn btn-ghost" href="admin.php?preview=<?= (int) $item['id'] ?>#preview">Lihat</a>
                                            <form method="post">
                                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="unpublish">
                                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                                <button class="btn btn-ghost" type="submit">Jadikan Draft</button>
                                            </form>
                                            <form method="post" onsubmit="return confirm('Hapus artikel ini?');">
                                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                                <button class="btn btn-danger" type="submit">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>

</html>
