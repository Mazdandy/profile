<?php
/**
 * Halaman publik Blog: daftar artikel terbit + halaman detail.
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/pipeline.php';
require_once __DIR__ . '/lib/seo.php';

$setupError = null;
$config     = [];
$slug       = isset($_GET['slug']) ? trim((string) $_GET['slug']) : '';
$article    = null;
$articles   = [];
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perPage    = 9;
$total      = 0;
$categories = [];
$category   = '';

try {
    $config     = app_config();
    $pdo        = db();
    $categories = post_categories();

    // Filter kategori hanya diterima bila memang ada di daftar config.
    $requested = strtolower(trim((string) ($_GET['category'] ?? '')));
    $category  = isset($categories[$requested]) ? $requested : '';
    $filter    = $category !== '' ? $category : null;

    if ($slug !== '') {
        $article = article_by_slug($pdo, $slug);
    } else {
        $total    = published_count($pdo, $filter);
        $articles = published_articles($pdo, $perPage, ($page - 1) * $perPage, $filter);
    }
} catch (Throwable $e) {
    $setupError = $e->getMessage();
}

$totalPages  = $total > 0 ? (int) ceil($total / $perPage) : 1;
$categoryUrl = $category !== '' ? '&category=' . urlencode($category) : '';

// Tandai halaman/artikel yang memang tidak ada agar balasannya berstatus 404
// sungguhan. Tanpa ini Google mencatatnya sebagai "Soft 404" (status 200 tapi
// isinya kosong), yang dilaporkan sebagai masalah di Search Console.
$notFound = $setupError === null && (
    ($slug !== '' && $article === null)
    || ($slug === '' && $total > 0 && $page > $totalPages)
);

if ($notFound) {
    http_response_code(404);
}

// ── SEO: judul, deskripsi, URL kanonik, dan structured data sesuai halaman ──
$seoBase  = seo_base_url($config);
$seoImage = (string) ($config['seo']['default_image'] ?? '');

$seo = [
    'title'       => seo_site_name($config),
    'description' => 'Kumpulan artikel seputar quality assurance, testing, dan teknologi.',
    'canonical'   => $seoBase . '/index.php',
    'type'        => 'website',
    'schema'      => seo_blog_schema($config, $seoBase . '/index.php'),
];

if ($setupError !== null) {
    // Halaman yang belum siap jangan sampai ikut terindeks.
    $seo['robots'] = 'noindex, nofollow';
} elseif ($slug !== '') {
    $seo['canonical'] = $seoBase . '/index.php?slug=' . urlencode($slug);
    $seo['schema']    = null;

    if ($article === null) {
        $seo['title']       = 'Artikel tidak ditemukan | ' . seo_site_name($config);
        $seo['description'] = 'Artikel yang Anda cari tidak ditemukan atau belum dipublikasikan.';
        $seo['robots']      = 'noindex, follow';
    } else {
        $seo['title']       = (string) $article['title'] . ' | ' . seo_site_name($config);
        $seo['description'] = (string) (!empty($article['summary']) ? $article['summary'] : $article['content']);
        $seo['type']        = 'article';
        $seo['schema']      = seo_article_schema($config, $article, $seo['canonical'], $seoBase);
        $seoImage           = (string) ($article['image_url'] ?? '');
    }
} else {
    $params = [];

    if ($category !== '') {
        $params['category'] = $category;
        $seo['title']       = 'Artikel ' . category_label($category) . ' | ' . seo_site_name($config);
        $seo['description'] = 'Daftar artikel kategori ' . category_label($category)
            . ' seputar quality assurance, testing, dan teknologi.';
    }

    if ($page > 1) {
        $params['page'] = (string) $page;
        $seo['title']  .= ' — Halaman ' . $page;
    }

    if ($params) {
        $seo['canonical'] .= '?' . http_build_query($params);
    }
}

// Halaman tidak ditemukan tetap dirender (ada pesan + tautan balik) tapi
// jangan sampai ikut terindeks.
if ($notFound) {
    $seo['robots'] = 'noindex, follow';
}

$seo['image'] = seo_absolute($seoImage, $seoBase);

/**
 * Thumbnail bergaya untuk artikel yang tidak menyertakan gambar dari feed RSS.
 * Dibuat dari judul + kategori memakai SVG inline, sehingga otomatis ikut
 * memakai font dan palet warna tema halaman ini.
 *
 * Seluruh teks di dalamnya sudah di-escape lewat h(), jadi hasilnya aman dicetak mentah.
 */
function article_thumbnail(string $title, string $category, string $key): string
{
    // Palet dipilih dari kategori, supaya artikel sekategori tampil seragam.
    $palettes = [
        ['#ff6b6b', '#d64545'],
        ['#4ecdc4', '#2f9e96'],
        ['#292f36', '#ff6b6b'],
        ['#2f9e96', '#292f36'],
    ];
    $palette = $palettes[abs(crc32($category)) % count($palettes)];

    $gradientId = 'thumb-grad-' . preg_replace('/[^a-zA-Z0-9-]+/', '-', $key);

    // Pecah judul jadi maksimal 3 baris (judul dari AI dibatasi ~70 karakter).
    $lines   = [];
    $current = '';
    $maxChar = 24;

    foreach ((array) preg_split('/\s+/', trim($title)) as $word) {
        if (mb_strlen($word) > $maxChar) {
            $word = mb_substr($word, 0, $maxChar - 1) . '…';
        }

        $candidate = $current === '' ? $word : $current . ' ' . $word;

        if (mb_strlen($candidate) <= $maxChar) {
            $current = $candidate;
            continue;
        }

        $lines[] = $current;
        $current = $word;

        if (count($lines) === 3) {
            break;
        }
    }

    if ($current !== '' && count($lines) < 3) {
        $lines[] = $current;
    }

    // Beri elipsis bila judul belum seluruhnya tertampung.
    if ($lines && implode(' ', $lines) !== trim($title)) {
        $last         = count($lines) - 1;
        $lines[$last] = rtrim($lines[$last], '…') . '…';
    }

    $svg = '<svg class="blog-thumb-svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . h($title) . '">';

    $svg .= '<defs><linearGradient id="' . h($gradientId) . '" x1="0" y1="0" x2="1" y2="1">'
          . '<stop offset="0" style="stop-color:' . $palette[0] . '"/>'
          . '<stop offset="1" style="stop-color:' . $palette[1] . '"/>'
          . '</linearGradient></defs>';

    $svg .= '<rect width="100%" height="100%" fill="url(#' . h($gradientId) . ')"/>';
    $svg .= '<circle cx="88%" cy="16%" r="56" fill="#ffffff" opacity="0.10"/>';
    $svg .= '<circle cx="6%" cy="92%" r="40" fill="#ffffff" opacity="0.08"/>';

    if ($category !== '') {
        $svg .= '<text class="blog-thumb-label" x="24" y="40">'
              . h(mb_strtoupper(category_label($category))) . '</text>';
    }

    $y = 114 - (count($lines) - 1) * 13;

    foreach ($lines as $line) {
        $svg .= '<text class="blog-thumb-title" x="24" y="' . $y . '">' . h($line) . '</text>';
        $y += 27;
    }

    return $svg . '</svg>';
}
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
                <li><a href="index.php" class="nav-active">Blog</a></li>
                <li><a href="lab/index.php">Lab</a></li>
                <li><a href="portfolio.html#contact" class="btn btn-primary">Contact</a></li>
            </ul>
        </div>
    </nav>

    <main class="container blog-wrap">
        <?php if ($setupError !== null): ?>
            <div class="blog-notice">
                <strong>Blog belum siap.</strong><br>
                <?= h($setupError) ?><br><br>
                Langkah: salin <code>lib/config.example.php</code> → <code>lib/config.php</code>, isi kredensial, lalu import <code>schema.sql</code> ke database.
            </div>
        <?php elseif ($slug !== ''): ?>
            <?php if ($article === null): ?>
                <div class="blog-empty">
                    <h2>Artikel tidak ditemukan</h2>
                    <p>Tautan mungkin salah atau artikel belum dipublikasikan.</p>
                    <p style="margin-top:16px"><a class="blog-read" href="index.php">← Kembali ke daftar artikel</a></p>
                </div>
            <?php else: ?>
                <article class="blog-article">
                    <div class="blog-meta" style="margin-bottom:14px">
                        <?php if (!empty($article['category'])): ?>
                            <span class="blog-category"><?= h(category_label((string) $article['category'])) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($article['source_name'])): ?>
                            <span>Sumber: <?= h($article['source_name']) ?></span>
                        <?php endif; ?>
                        <span><?= h(date('d M Y', strtotime((string) ($article['published_at'] ?? $article['created_at'])))) ?></span>
                    </div>
                    <h1><?= h($article['title']) ?></h1>
                    <div class="blog-article-content"><?= $article['content'] ?></div>
                    <?php $tags = array_filter(array_map('trim', explode(',', (string) ($article['tags'] ?? '')))); ?>
                    <?php if ($tags): ?>
                        <div class="blog-article-tags">
                            <span class="blog-article-tags-label">Tag:</span>
                            <?php foreach ($tags as $tag): ?>
                                <span class="blog-tag"><?= h($tag) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="blog-article-source">
                        Artikel ini merupakan tulisan ulang (parafrase) dari:
                        <a href="<?= h($article['source_url']) ?>" target="_blank" rel="noopener nofollow">
                            <?= h($article['source_name'] ?: $article['source_url']) ?>
                        </a>
                        <br><a class="blog-read" href="index.php">← Kembali ke daftar artikel</a>
                    </div>
                </article>
            <?php endif; ?>
        <?php else: ?>
            <header class="blog-hero">
                <h1>Blog <span>QA &amp; Tech</span></h1>
                <p>Kumpulan artikel seputar quality assurance, testing, dan teknologi.</p>
            </header>

            <?php if ($categories): ?>
                <nav class="blog-filters">
                    <a href="index.php" class="<?= $category === '' ? 'is-active' : '' ?>">Semua</a>
                    <?php foreach ($categories as $key => $label): ?>
                        <a href="index.php?category=<?= urlencode((string) $key) ?>"
                           class="<?= $category === $key ? 'is-active' : '' ?>"><?= h($label) ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <?php if (!$articles): ?>
                <div class="blog-empty">
                    <h2><?= $category !== '' ? 'Belum ada artikel di kategori ini' : 'Belum ada artikel' ?></h2>
                    <p>Jalankan cron / tombol "Tarik Konten" di <a class="blog-read" href="admin.php">halaman admin</a> untuk mengisi blog.</p>
                </div>
            <?php else: ?>
                <div class="blog-grid">
                    <?php foreach ($articles as $item): ?>
                        <article class="blog-card">
                            <?php if (!empty($item['image_url'])): ?>
                                <img src="<?= h($item['image_url']) ?>" alt="<?= h($item['title']) ?>" loading="lazy">
                            <?php else: ?>
                                <?php /* teks di dalam SVG sudah di-escape oleh article_thumbnail() */ ?>
                                <div class="blog-thumb"><?= article_thumbnail((string) $item['title'], (string) ($item['category'] ?? ''), (string) $item['slug']) ?></div>
                            <?php endif; ?>
                            <div class="blog-card-body">
                                <div class="blog-meta">
                                    <?php if (!empty($item['category'])): ?>
                                        <span class="blog-category"><?= h(category_label((string) $item['category'])) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($item['source_name'])): ?>
                                        <span>Sumber: <?= h($item['source_name']) ?></span>
                                    <?php endif; ?>
                                    <span><?= h(date('d M Y', strtotime((string) ($item['published_at'] ?? 'now')))) ?></span>
                                </div>
                                <h3><?= h($item['title']) ?></h3>
                                <p><?= h(mb_strimwidth((string) $item['summary'], 0, 140, '…')) ?></p>
                                <a class="blog-read" href="index.php?slug=<?= urlencode((string) $item['slug']) ?>">Baca selengkapnya →</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav class="blog-pagination">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="is-active"><?= $i ?></span>
                            <?php else: ?>
                                <a href="index.php?page=<?= $i ?><?= $categoryUrl ?>"><?= $i ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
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
