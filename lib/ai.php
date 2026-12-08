<?php
/**
 * Wrapper Google Gemini untuk memparafrase artikel sumber menjadi artikel orisinal berbahasa Indonesia.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Daftar API key Gemini yang tersedia: key utama dulu, lalu key cadangan.
 *
 * @return array<int, string>
 */
function gemini_api_keys(array $config): array
{
    $keys = [(string) ($config['gemini']['api_key'] ?? '')];

    foreach ((array) ($config['gemini']['fallback_api_keys'] ?? []) as $key) {
        $keys[] = (string) $key;
    }

    $keys = array_filter(
        array_map('trim', $keys),
        static function (string $key): bool {
            return $key !== '' && strpos($key, 'GEMINI') !== 0;
        }
    );

    return array_values(array_unique($keys));
}

/**
 * Apakah pesan error menandakan API key bermasalah (kuota habis / tidak sah),
 * sehingga layak dicoba lagi memakai key cadangan?
 */
function gemini_is_key_error(string $error): bool
{
    return preg_match('/HTTP (400|401|403|429)\b/', $error) === 1
        || stripos($error, 'RESOURCE_EXHAUSTED') !== false
        || stripos($error, 'quota') !== false
        || stripos($error, 'API key') !== false;
}

/**
 * Baris aturan, struktur, dan format JSON yang dipakai bersama oleh prompt
 * parafrase satu sumber maupun prompt gabungan beberapa sumber.
 *
 * @return array<int, string>
 */
function ai_prompt_common_lines(array $config): array
{
    $language = (string) ($config['pipeline']['language'] ?? 'id');

    $categories  = post_categories();
    $categoryKey = implode(' | ', array_keys($categories));

    // Target panjang artikel hasil. Karena tulisannya diminta lebih panjang,
    // batas teks sumber ikut dinaikkan supaya bahan yang dibaca mencukupi.
    $wordTarget = max(200, (int) ($config['pipeline']['article_words'] ?? 900));

    return [
        "Bahasa artikel: " . ($language === 'id' ? 'Indonesia' : $language) . ".",
        "Aturan:",
        "1. JANGAN menyalin kalimat asli. Tulis ulang total dengan gaya sendiri.",
        "2. Pertahankan fakta penting, jangan menambah klaim yang tidak ada di sumber.",
        "3. Bahasa Indonesia yang jelas, profesional, dan mudah dipahami.",
        "4. Balas HANYA dalam format JSON valid tanpa penjelasan tambahan.",
        "5. Nilai \"category\" wajib dipilih PERSIS salah satu dari: " . $categoryKey,
        "6. Panjang \"content\" sekitar " . $wordTarget . " kata. Genapi sampai mendekati angka itu,",
        "   jangan berhenti hanya setelah beberapa paragraf.",
        "",
        "Struktur \"content\" (HTML):",
        "- 2-3 paragraf pembuka: konteks topik dan alasan topik ini penting.",
        "- 3-5 subjudul <h2>, setiap subjudul diikuti 2-4 paragraf penjelasan.",
        "- Uraikan lebih dalam detail teknis, contoh, atau data yang ada pada sumber.",
        "- Tutup dengan 1-2 paragraf kesimpulan.",
        "- Jangan mengisi dengan kalimat basa-basi atau mengulang gagasan yang sama.",
        "",
        "Format JSON:",
        '{"title":"judul menarik maksimal 70 karakter","category":"' . array_key_first($categories) . '","summary":"ringkasan 2-3 kalimat","content":"isi artikel lengkap dalam HTML memakai <p> dan <h2>, sekitar ' . $wordTarget . ' kata","tags":["tag1","tag2"]}',
    ];
}

/**
 * Susun prompt parafrase untuk satu artikel.
 */
function ai_build_prompt(array $config, string $sourceName, string $title, string $content): string
{
    $language = (string) ($config['pipeline']['language'] ?? 'id');

    $sourceText = plain_text($content);
    $sourceText = mb_substr($sourceText, 0, 12000);

    return implode("\n", array_merge(
        [
            "Kamu adalah editor konten berbahasa " . ($language === 'id' ? 'Indonesia' : $language) . ".",
            "Tulis ulang artikel berikut menjadi artikel BARU yang orisinal (bukan terjemahan kata per kata).",
        ],
        ai_prompt_common_lines($config),
        [
            "",
            "Sumber: " . $sourceName,
            "Judul asli: " . $title,
            "Isi asli:",
            $sourceText,
        ]
    ));
}

/**
 * Susun prompt untuk menggabungkan beberapa sumber bertopik sama menjadi satu artikel.
 *
 * @param array<int, array{source_name:string, title:string, content:string}> $members
 */
function ai_build_merge_prompt(array $config, array $members): string
{
    $language = (string) ($config['pipeline']['language'] ?? 'id');

    // Bagi jatah teks sumber secara merata agar prompt tidak membengkak.
    $perMember = max(3000, intdiv(14000, max(1, count($members))));

    $lines = [
        "Kamu adalah editor konten berbahasa " . ($language === 'id' ? 'Indonesia' : $language) . ".",
        "Beberapa sumber di bawah meliput topik yang SAMA. Gabungkan menjadi SATU artikel BARU",
        "yang orisinal dan utuh — bukan terjemahan kata per kata, dan bukan tempelan per sumber.",
        "Satukan informasi yang saling melengkapi; bila ada data yang berbeda antar sumber,",
        "sebutkan yang paling banyak didukung sumber. Jangan mengulang fakta yang sama.",
    ];

    $lines   = array_merge($lines, ai_prompt_common_lines($config));
    $lines[] = "";
    $lines[] = "Daftar sumber (" . count($members) . "):";

    foreach ($members as $i => $member) {
        $text = plain_text((string) $member['content']);
        $lines[] = "";
        $lines[] = "Sumber " . ($i + 1) . ": " . (string) $member['source_name'];
        $lines[] = "Judul: " . (string) $member['title'];
        $lines[] = "Isi: " . mb_substr($text, 0, $perMember);
    }

    return implode("\n", $lines);
}

/**
 * Pilih prompt yang tepat untuk sebuah job: gabungan beberapa sumber atau satu sumber.
 */
function ai_build_job_prompt(array $config, array $job): string
{
    $members = $job['members'] ?? null;

    if (is_array($members) && count($members) >= 2) {
        return ai_build_merge_prompt($config, $members);
    }

    return ai_build_prompt($config, (string) $job['source_name'], (string) $job['title'], (string) $job['content']);
}

/**
 * Ambil artikel dari respons mentah Gemini.
 *
 * @param  array<string, mixed>|null $response
 * @return array{title:string, summary:string, content:string, tags:array<int,string>}|null
 */
function ai_parse_article(?array $response): ?array
{
    $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? '';

    if (!is_string($text) || trim($text) === '') {
        return null;
    }

    $data = decode_json_loose($text);

    if (!is_array($data) || empty($data['title']) || empty($data['content'])) {
        return null;
    }

    return [
        'title'    => trim((string) $data['title']),
        'category' => normalize_category((string) ($data['category'] ?? '')),
        'summary'  => trim((string) ($data['summary'] ?? '')),
        'content'  => (string) $data['content'],
        'tags'     => array_values(array_filter(array_map('strval', (array) ($data['tags'] ?? [])))),
    ];
}

/**
 * Endpoint generateContent Gemini untuk sebuah model dan API key.
 */
function gemini_url(string $model, string $key): string
{
    return sprintf(
        'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
        rawurlencode($model),
        rawurlencode($key)
    );
}

/**
 * Payload request generateContent: satu prompt teks, dengan generationConfig
 * default yang bisa ditimpa per pemakaian (mis. temperature untuk CV Reviewer).
 *
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function gemini_payload(string $prompt, array $overrides = []): array
{
    return [
        'contents'         => [
            ['parts' => [['text' => $prompt]]],
        ],
        'generationConfig' => array_merge([
            'temperature'      => 0.8,
            'responseMimeType' => 'application/json',
            // Dipatok eksplisit: artikel panjang butuh ruang output lebih besar,
            // jangan sampai terpotong diam-diam di tengah JSON.
            'maxOutputTokens'  => 8192,
            // Level reasoning Gemini: minimal/low/medium/high. "minimal" = paling cepat
            // dan paling hemat token, sekaligus default dari gemini-3.5-flash-lite.
            // Catatan: gemini-3.8-flash tidak mendukung "minimal" (pakai low/medium/high).
            'thinkingConfig'   => ['thinkingLevel' => 'minimal'],
        ], $overrides),
    ];
}

/**
 * Apakah error bersifat sementara (server sibuk atau koneksi), sehingga layak dicoba ulang?
 *
 * Contoh: HTTP 503 "This model is currently experiencing high demand".
 */
function gemini_is_transient(string $error): bool
{
    if (preg_match('/HTTP (408|500|502|503|504)\b/', $error) === 1) {
        return true;
    }

    return stripos($error, 'koneksi gagal') !== false;
}

/**
 * Kirim sekelompok job ke satu endpoint Gemini, lalu perbarui $pending/$results.
 *
 * Job yang errornya masih layak dicoba (key bermasalah atau error sementara)
 * dibiarkan tetap ada di $pending untuk dicoba lagi di key/pass berikutnya.
 *
 * @param array<int, array<string, mixed>>                   $pending   (diubah langsung)
 * @param array<int, string>                                 $lastError (diubah langsung)
 * @param array<int, array{article:array|null,error:string|null}> $results (diubah langsung)
 */
function ai_send_batch(array $config, string $url, int $concurrency, array &$pending, array &$lastError, array &$results, bool $canTryNextKey): void
{
    if ($pending === []) {
        return;
    }

    $requests = [];

    foreach ($pending as $index => $job) {
        $requests[$index] = [
            'url'     => $url,
            'payload' => gemini_payload(ai_build_job_prompt($config, $job)),
        ];
    }

    foreach (http_post_json_multi($requests, 60, $concurrency) as $index => $result) {
        if ($result['data'] !== null) {
            $article = ai_parse_article($result['data']);

            $results[$index] = $article === null
                ? ['article' => null, 'error' => 'respons Gemini tidak sesuai format JSON yang diminta']
                : ['article' => $article, 'error' => null];

            unset($pending[$index]);
            continue;
        }

        $error = $result['error'] ?? 'tidak ada respons dari Gemini';
        $lastError[$index] = $error;

        // Error kuota/key: tetap pending bila masih ada key cadangan.
        // Error sementara (5xx): selalu tetap pending, ditangani pass retry di bawah.
        if (gemini_is_transient($error) || ($canTryNextKey && gemini_is_key_error($error))) {
            continue;
        }

        $results[$index] = ['article' => null, 'error' => $error];
        unset($pending[$index]);
    }
}

/**
 * Parafrase beberapa artikel sekaligus secara paralel memakai curl_multi.
 *
 * @param  array<int, array{source_name:string, title:string, content:string}> $jobs
 * @return array<int, array{article:array<string,mixed>|null, error:string|null}>
 */
function ai_paraphrase_batch(array $config, array $jobs, int $concurrency = 4, int $maxRetries = 2, int $retryDelay = 3): array
{
    $results = [];

    if (!$jobs) {
        return $results;
    }

    $keys = gemini_api_keys($config);

    if (!$keys) {
        foreach (array_keys($jobs) as $index) {
            $results[$index] = ['article' => null, 'error' => 'API key Gemini belum diisi di lib/config.php'];
        }

        return $results;
    }

    $model = (string) ($config['gemini']['model'] ?? 'gemini-3.5-flash-lite');

    // Job yang belum berhasil. Kalau di akhir proses masih ada sisa, berarti semua key gagal.
    $pending   = $jobs;
    $lastError = [];

    foreach ($keys as $keyIndex => $key) {
        if ($pending === []) {
            break;
        }

        $isLastKey = $keyIndex === count($keys) - 1;

        ai_send_batch($config, gemini_url($model, $key), $concurrency, $pending, $lastError, $results, !$isLastKey);
    }

    // Gemini kadang membalas 5xx saat sedang sibuk. Coba lagi beberapa kali dengan
    // jeda singkat memakai key utama, alih-alih membuang artikelnya di run ini.
    for ($attempt = 1; $attempt <= $maxRetries && $pending !== []; $attempt++) {
        $retry = [];

        foreach (array_keys($pending) as $index) {
            if (gemini_is_transient($lastError[$index] ?? '')) {
                $retry[$index] = $pending[$index];
            }
        }

        if ($retry === []) {
            break;
        }

        sleep($retryDelay);
        $pending = $retry;

        ai_send_batch($config, gemini_url($model, $keys[0]), $concurrency, $pending, $lastError, $results, false);
    }

    // Job yang sudah dicoba dengan semua key dan pass retry tapi tetap gagal.
    foreach (array_keys($pending) as $index) {
        $results[$index] = [
            'article' => null,
            'error'   => $lastError[$index] ?? 'semua API key Gemini gagal atau kuotanya habis',
        ];
    }

    ksort($results);

    return $results;
}
