<?php
/**
 * Helper umum: konfigurasi, koneksi database, util HTTP, dan util teks.
 */

declare(strict_types=1);

/**
 * Memuat konfigurasi dari lib/config.php (di-cache per request).
 */
function app_config(): array
{
    static $config = null;

    if ($config === null) {
        $path = __DIR__ . '/config.php';

        if (!file_exists($path)) {
            throw new RuntimeException(
                'File lib/config.php belum ada. Salin lib/config.example.php menjadi lib/config.php lalu isi kredensialnya.'
            );
        }

        $config = require $path;
    }

    return $config;
}

/**
 * Koneksi PDO ke MySQL (di-cache per request).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $cfg = app_config()['db'];
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $cfg['host'], $cfg['name'], $cfg['charset']);

        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    return $pdo;
}

/**
 * Escape output HTML.
 */
function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Ubah judul menjadi slug URL yang aman.
 */
function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    $text = trim($text, '-');

    return $text !== '' ? substr($text, 0, 80) : 'artikel';
}

/**
 * Daftar kategori postingan (kunci => label), bersumber dari lib/config.php.
 */
function post_categories(): array
{
    $categories = app_config()['categories'] ?? [];

    return $categories ?: ['tech' => 'Tech'];
}

/**
 * Pastikan kategori termasuk daftar yang dikenal; jika tidak, pakai kategori pertama.
 */
function normalize_category(string $category): string
{
    $categories = post_categories();
    $category   = strtolower(trim($category));

    return isset($categories[$category]) ? $category : (string) array_key_first($categories);
}

/**
 * Label tampilan sebuah kategori.
 */
function category_label(string $category): string
{
    return post_categories()[$category] ?? ucfirst($category);
}

/**
 * Simpan/ambil pesan kegagalan HTTP terakhir, agar pesan error bisa ditelusuri.
 * Panggil tanpa argumen untuk membaca, panggil dengan argumen untuk menulis.
 */
function http_last_error(?string $message = null): ?string
{
    static $last = null;

    if (func_num_args() > 0) {
        $last = $message;
    }

    return $last;
}

/**
 * Ambil isi URL via cURL. Mengembalikan null bila gagal.
 */
function http_get(string $url, int $timeout = 20): ?string
{
    if (!function_exists('curl_init')) {
        http_last_error('ekstensi cURL tidak aktif di server');
        return null;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'Mazdandy-Bot/1.0',
        CURLOPT_HTTPHEADER     => [
            'Accept: application/rss+xml, application/atom+xml, application/xml, text/xml, text/html',
            'Accept-Language: en,id',
        ],
    ]);

    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($body === false) {
        http_last_error('koneksi gagal: ' . curl_error($ch));
        return null;
    }

    if ($code >= 400) {
        http_last_error('HTTP ' . $code);
        return null;
    }

    return $body;
}

/**
 * Kirim beberapa request JSON via POST secara paralel memakai curl_multi.
 *
 * Request dijalankan per kelompok sebanyak $concurrency agar tetap aman
 * terhadap batas request-per-menit (RPM) penyedia API.
 *
 * @param  array<int|string, array{url:string, payload:array}> $requests
 * @return array<int|string, array{data:array|null, error:string|null}>
 */
function http_post_json_multi(array $requests, int $timeout = 60, int $concurrency = 4): array
{
    $results = [];

    foreach (array_keys($requests) as $key) {
        $results[$key] = ['data' => null, 'error' => null];
    }

    if (!$requests) {
        return $results;
    }

    if (!function_exists('curl_init')) {
        foreach (array_keys($results) as $key) {
            $results[$key]['error'] = 'ekstensi cURL tidak aktif di server';
        }

        return $results;
    }

    foreach (array_chunk($requests, max(1, $concurrency), true) as $chunk) {
        $mh      = curl_multi_init();
        $handles = [];

        foreach ($chunk as $key => $request) {
            $ch = curl_init($request['url']);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($request['payload'], JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT      => 'Mazdandy-Bot/1.0',
            ]);

            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }

        do {
            $status = curl_multi_exec($mh, $running);

            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        foreach ($handles as $key => $ch) {
            $body = curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($code >= 200 && $code < 300 && is_string($body)) {
                $decoded = json_decode($body, true);
                $results[$key]['data'] = is_array($decoded) ? $decoded : null;

                if ($results[$key]['data'] === null) {
                    $results[$key]['error'] = 'respons bukan JSON yang valid';
                }
            } elseif ($code >= 400) {
                $snippet = preg_replace('/\s+/', ' ', (string) $body) ?? '';
                $results[$key]['error'] = 'HTTP ' . $code . ' - ' . mb_substr(trim($snippet), 0, 300);
            } else {
                $results[$key]['error'] = 'koneksi gagal: ' . curl_error($ch);
            }

            curl_multi_remove_handle($mh, $ch);
        }

        curl_multi_close($mh);
    }

    return $results;
}

/**
 * Bersihkan teks dari tag HTML dan rapikan spasi.
 */
function plain_text(string $html): string
{
    $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/<(script|style)[^>]*>.*?<\/\1>/is', ' ', $text) ?? '';
    $text = strip_tags($text);
    $text = preg_replace('/\s+/', ' ', $text) ?? '';

    return trim($text);
}

/**
 * Decode JSON dari model bahasa yang kadang tidak rapi: dibungkus pagar markdown,
 * atau kurung kurawal penutupnya kurang (sering terjadi saat output panjang).
 *
 * Dipakai bersama oleh pipeline artikel (lib/ai.php) dan CV Reviewer (cv-review.php).
 *
 * @return array<string, mixed>|null
 */
function decode_json_loose(string $text): ?array
{
    $text = trim($text);

    if (strpos($text, '```') === 0) {
        $text = trim((string) preg_replace('/^```[a-zA-Z]*\s*|\s*```$/', '', $text));
    }

    $candidates = [$text];

    // Ambil bagian dari '{' pertama sampai '}' terakhir.
    $start = strpos($text, '{');
    $end   = strrpos($text, '}');

    if ($start !== false && $end !== false && $end > $start) {
        $candidates[] = substr($text, $start, $end - $start + 1);
    }

    // Lengkapi kurung kurawal yang kurang.
    $missing = substr_count($text, '{') - substr_count($text, '}');

    if ($missing > 0) {
        $candidates[] = $text . str_repeat('}', $missing);
        $candidates[] = rtrim($text, ',') . str_repeat('}', $missing);
    }

    foreach ($candidates as $candidate) {
        $decoded = json_decode($candidate, true);

        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return null;
}

/**
 * Hitung jumlah kata secara sadar-Unicode.
 *
 * str_word_count() bergantung pada locale dan mengembalikan 0 untuk aksara
 * non-Latin (mis. Mandarin) ketika locale server "C" — padahal itu default
 * cron cPanel. Akibatnya artikel CJK keliru dianggap terlalu pendek lalu
 * dilewati. Fungsi ini menghitung kata Latin seperti biasa lewat
 * str_word_count(), lalu menambahkan tiap karakter CJK sebagai satu kata
 * (perkiraan yang wajar untuk bahasa tanpa pemisah spasi).
 */
function count_words(string $text): int
{
    $text = plain_text($text);

    if ($text === '') {
        return 0;
    }

    $cjk = preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text);

    return str_word_count($text) + (is_int($cjk) ? $cjk : 0);
}
