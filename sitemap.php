<?php
/**
 * Sitemap XML dinamis: beranda, halaman kategori, dan seluruh artikel terbit.
 *
 * Daftarkan URL ini di Google Search Console: https://domain-anda/sitemap.php
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/pipeline.php';
require_once __DIR__ . '/lib/seo.php';

header('Content-Type: application/xml; charset=utf-8');

$urls = [];

try {
    $config = app_config();
    $pdo    = db();
    $base   = seo_base_url($config);

    $urls[] = [
        'loc'        => $base . '/index.php',
        'changefreq' => 'daily',
        'priority'   => '1.0',
        'lastmod'    => date('Y-m-d'),
    ];

    // Halaman statis: masing-masing sudah punya tag canonical HTTPS di file-nya,
    // didaftarkan di sini agar Google menemukan versi HTTPS tanpa melewati redirect.
    foreach (['portfolio.html', 'cv-reviewer.html', 'tiktok-downloader.html'] as $staticPage) {
        $urls[] = [
            'loc'        => $base . '/' . $staticPage,
            'changefreq' => 'monthly',
            'priority'   => '0.6',
        ];
    }

    // Eksperimen lepas di folder lab/.
    foreach (['', 'life.html', 'regex.html', 'fakedata.html', 'diff.html', 'color.html', 'bpm.html', 'unit.html', 'pomodoro.html', 'password.html', 'codec.html', 'json.html', 'markdown.html', 'wordcount.html', 'textcase.html', 'hash.html', 'timestamp.html', 'nosleep.html', 'typing.html', 'random.html', 'gradient.html', 'datecalc.html', 'loan.html', 'bmi.html', 'pixel.html', 'morse.html', 'lorem.html', 'image.html', 'crypto.html', 'jwt.html', 'calc.html', 'percentage.html', 'base.html', 'roman.html', 'csvjson.html', 'urlparse.html', 'cron.html', 'netmask.html', 'boxshadow.html', 'borderradius.html', 'bezier.html', 'tone.html', 'tts.html', 'emoji.html', 'notes.html', 'todo.html', 'uuid.html', 'aspect.html', 'gpa.html', 'favicon.html', 'reaction.html'] as $labPage) {
        $urls[] = [
            'loc'        => $base . '/lab/' . $labPage,
            'changefreq' => 'monthly',
            'priority'   => '0.4',
        ];
    }

    // Kategori hanya dimasukkan bila memang punya artikel terbit,
    // supaya sitemap tidak memuat halaman kosong.
    foreach (array_keys(post_categories()) as $category) {
        $category = (string) $category;

        if (published_count($pdo, $category) > 0) {
            $urls[] = [
                'loc'        => $base . '/index.php?category=' . urlencode($category),
                'changefreq' => 'daily',
                'priority'   => '0.7',
            ];
        }
    }

    foreach (published_articles($pdo, 1000, 0) as $article) {
        $urls[] = [
            'loc'        => $base . '/index.php?slug=' . urlencode((string) $article['slug']),
            'changefreq' => 'weekly',
            'priority'   => '0.8',
            'lastmod'    => date('Y-m-d', strtotime((string) ($article['published_at'] ?? 'now'))),
        ];
    }
} catch (Throwable $e) {
    // Database bermasalah bukan alasan mengirim XML rusak ke crawler.
    $urls = [];
}

echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";

foreach ($urls as $url) {
    echo "  <url>\n";
    echo '    <loc>', h($url['loc']), "</loc>\n";

    if (!empty($url['lastmod'])) {
        echo '    <lastmod>', h($url['lastmod']), "</lastmod>\n";
    }

    echo '    <changefreq>', h($url['changefreq']), "</changefreq>\n";
    echo '    <priority>', h($url['priority']), "</priority>\n";
    echo "  </url>\n";
}

echo "</urlset>\n";
