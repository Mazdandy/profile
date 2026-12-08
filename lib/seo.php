<?php
/**
 * Helper SEO: URL kanonik, meta tag sosial, dan structured data (JSON-LD).
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/pipeline.php';

/**
 * URL dasar situs tanpa garis miring di akhir.
 *
 * Diambil dari config 'seo.site_url'; bila kosong, dideteksi dari request
 * sehingga tetap benar walau dipasang di subfolder maupun di domain berbeda.
 */
function seo_base_url(array $config): string
{
    $configured = trim((string) ($config['seo']['site_url'] ?? ''));

    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    // Hosting sering menaruh SSL di proxy, jadi header ini perlu dihormati.
    $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
    $https     = $forwarded !== ''
        ? $forwarded === 'https'
        : (($_SERVER['HTTPS'] ?? 'off') !== 'off');

    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');

    // Folder tempat skrip berada, agar benar bila situs dipasang di subfolder.
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');

    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

/**
 * Ubah URL relatif menjadi absolut. URL yang sudah absolut dibiarkan apa adanya.
 */
function seo_absolute(string $url, string $base): string
{
    $url = trim($url);

    if ($url === '' || preg_match('#^https?://#i', $url)) {
        return $url;
    }

    return $base . '/' . ltrim($url, '/');
}

/**
 * Nama situs dari config.
 */
function seo_site_name(array $config): string
{
    return (string) ($config['seo']['site_name'] ?? 'Blog');
}

/**
 * Nama penulis dari config.
 */
function seo_author(array $config): string
{
    return (string) ($config['seo']['author'] ?? seo_site_name($config));
}

/**
 * Rapikan teks menjadi satu baris dan potong agar tidak terpotong di hasil pencarian.
 */
function seo_trim(string $text, int $limit = 158): string
{
    $text = trim((string) preg_replace('/\s+/', ' ', plain_text($text)));

    if (mb_strlen($text) <= $limit) {
        return $text;
    }

    return rtrim(mb_substr($text, 0, $limit - 1)) . '…';
}

/**
 * Structured data BlogPosting untuk halaman detail artikel.
 *
 * @param array<string, mixed> $article
 * @return array<string, mixed>
 */
function seo_article_schema(array $config, array $article, string $canonical, string $base): array
{
    $published = (string) ($article['published_at'] ?? $article['created_at'] ?? '');
    $image     = seo_absolute((string) ($article['image_url'] ?? ''), $base);

    $schema = [
        '@context'         => 'https://schema.org',
        '@type'            => 'BlogPosting',
        'headline'         => mb_substr((string) $article['title'], 0, 110),
        'description'      => seo_trim((string) ($article['summary'] ?? '')),
        'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
        'url'              => $canonical,
        'inLanguage'       => 'id',
        'author'           => ['@type' => 'Person', 'name' => seo_author($config)],
        'publisher'        => ['@type' => 'Organization', 'name' => seo_site_name($config)],
    ];

    if ($published !== '') {
        $schema['datePublished'] = date('c', strtotime($published));
        $schema['dateModified']  = date('c', strtotime($published));
    }

    if ($image !== '') {
        $schema['image'] = $image;
    }

    if (!empty($article['category'])) {
        $schema['articleSection'] = category_label((string) $article['category']);
    }

    return $schema;
}

/**
 * Structured data Blog untuk halaman daftar artikel.
 *
 * @return array<string, mixed>
 */
function seo_blog_schema(array $config, string $url): array
{
    return [
        '@context'    => 'https://schema.org',
        '@type'       => 'Blog',
        'name'        => seo_site_name($config),
        'description' => 'Kumpulan artikel seputar quality assurance, testing, dan teknologi.',
        'url'         => $url,
        'inLanguage'  => 'id',
        'author'      => ['@type' => 'Person', 'name' => seo_author($config)],
    ];
}

/**
 * Render tag SEO untuk bagian <head>.
 *
 * @param array{title:string, description:string, canonical?:string, image?:string,
 *              type?:string, robots?:string, schema?:array<string,mixed>} $meta
 */
function seo_render(array $config, array $meta): string
{
    $title = (string) $meta['title'];
    $desc  = seo_trim((string) $meta['description']);
    $image = trim((string) ($meta['image'] ?? ''));
    $url   = trim((string) ($meta['canonical'] ?? ''));

    $tags = [
        '<title>' . h($title) . '</title>',
        '<meta name="description" content="' . h($desc) . '">',
    ];

    if (!empty($meta['robots'])) {
        $tags[] = '<meta name="robots" content="' . h((string) $meta['robots']) . '">';
    }

    // Verifikasi Google Search Console (metode tag HTML), bila diisi di config.
    $verification = trim((string) ($config['seo']['google_site_verification'] ?? ''));

    if ($verification !== '') {
        $tags[] = '<meta name="google-site-verification" content="' . h($verification) . '">';
    }

    if ($url !== '') {
        $tags[] = '<link rel="canonical" href="' . h($url) . '">';
    }

    $tags[] = '<meta property="og:site_name" content="' . h(seo_site_name($config)) . '">';
    $tags[] = '<meta property="og:type" content="' . h((string) ($meta['type'] ?? 'website')) . '">';
    $tags[] = '<meta property="og:title" content="' . h($title) . '">';
    $tags[] = '<meta property="og:description" content="' . h($desc) . '">';

    if ($url !== '') {
        $tags[] = '<meta property="og:url" content="' . h($url) . '">';
    }

    if ($image !== '') {
        $tags[] = '<meta property="og:image" content="' . h($image) . '">';
    }

    $tags[] = '<meta name="twitter:card" content="' . ($image !== '' ? 'summary_large_image' : 'summary') . '">';
    $tags[] = '<meta name="twitter:title" content="' . h($title) . '">';
    $tags[] = '<meta name="twitter:description" content="' . h($desc) . '">';

    if ($image !== '') {
        $tags[] = '<meta name="twitter:image" content="' . h($image) . '">';
    }

    if (!empty($meta['schema'])) {
        // JSON_HEX_* mencegah teks judul yang memuat </script> keluar dari blok ini.
        $tags[] = '<script type="application/ld+json">'
            . json_encode(
                $meta['schema'],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            )
            . '</script>';
    }

    return implode("\n    ", $tags);
}
