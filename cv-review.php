<?php
/**
 * Endpoint AI untuk halaman CV Reviewer.
 *
 * Menerima teks CV via POST (JSON: {"text":"..."}) lalu meminta Gemini menilai CV
 * tersebut pada 6 dimensi. API key tetap di server dan tidak pernah dikirim ke browser.
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/ai.php';

header('Content-Type: application/json; charset=utf-8');

// ── Batas & pengaman ──
const CVR_MIN_CHARS     = 200;    // teks di bawah ini dianggap bukan CV
const CVR_MAX_CHARS     = 15000;  // potong agar prompt tidak membengkak
const CVR_MAX_PER_HOUR  = 5;      // batas review per IP per jam

// Urutan, label, dan bobot harus sama dengan DIMENSIONS di cv-reviewer.js.
const CVR_DIMENSIONS = [
    'contact'    => ['label' => 'Contact Info',        'weight' => 15],
    'summary'    => ['label' => 'Summary / Objective', 'weight' => 15],
    'experience' => ['label' => 'Work Experience',     'weight' => 30],
    'skills'     => ['label' => 'Skills',              'weight' => 20],
    'education'  => ['label' => 'Education',           'weight' => 10],
    'format'     => ['label' => 'Formatting & Length', 'weight' => 10],
];

// Bahasa hasil review yang didukung. Kode harus sama dengan opsi di cv-reviewer.html.
const CVR_LANGUAGES = [
    'en' => 'English',
    'id' => 'Bahasa Indonesia',
    'es' => 'Español',
    'zh' => 'Bahasa Mandarin Sederhana (中文)',
];

/**
 * Kirim respons JSON lalu hentikan skrip.
 */
function cvr_respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    cvr_respond(['error' => 'Gunakan method POST.'], 405);
}

// ── Baca & validasi input ──
$raw  = (string) file_get_contents('php://input');
$body = json_decode($raw, true);
$text = is_array($body) ? trim((string) ($body['text'] ?? '')) : '';

// Bahasa hasil review; jatuh ke Inggris bila kode tidak dikenal.
$lang = is_array($body) ? strtolower(trim((string) ($body['lang'] ?? 'en'))) : 'en';

if (!isset(CVR_LANGUAGES[$lang])) {
    $lang = 'en';
}

if (mb_strlen($text) < CVR_MIN_CHARS) {
    cvr_respond(['error' => 'Teks CV terlalu pendek. Minimal ' . CVR_MIN_CHARS . ' karakter.'], 422);
}

if (mb_strlen($text) > CVR_MAX_CHARS) {
    $text = mb_substr($text, 0, CVR_MAX_CHARS);
}

// ── Pastikan layanan AI siap sebelum menghitung kuota pemakaian ──
try {
    $config = app_config();
} catch (Throwable $e) {
    cvr_respond(['error' => 'Konfigurasi server belum siap.'], 500);
}

$keys = gemini_api_keys($config);

if (!$keys) {
    cvr_respond(['error' => 'Layanan AI belum dikonfigurasi oleh pemilik situs.'], 503);
}

// ── Throttle per IP ──
if (!cvr_throttle_allow((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), time())) {
    cvr_respond(['error' => 'Batas ' . CVR_MAX_PER_HOUR . ' review per jam tercapai. Coba lagi nanti.'], 429);
}

// ── Panggil Gemini: coba key utama dulu, lalu key cadangan bila kuota habis ──
$model  = (string) ($config['gemini']['model'] ?? 'gemini-3.5-flash-lite');
$prompt = cvr_build_prompt($text, $lang);
$parsed = null;
$error  = null;

foreach ($keys as $keyIndex => $key) {
    $isLastKey = $keyIndex === count($keys) - 1;

    $responses = http_post_json_multi(['cv' => [
        'url'     => gemini_url($model, $key),
        'payload' => gemini_payload($prompt, ['temperature' => 0.4]),
    ]], 60, 1);

    $result = $responses['cv'];

    if ($result['data'] !== null) {
        $parsed = cvr_parse_response($result['data']);

        if ($parsed !== null) {
            break;
        }

        $error = 'Respons AI tidak dapat dibaca. Silakan coba lagi.';

        if ($isLastKey) {
            break;
        }

        continue;
    }

    $error = 'Gagal menghubungi layanan AI: ' . ($result['error'] ?? 'tidak diketahui');

    // Ganti key hanya bila masalahnya soal kuota/key, bukan gangguan jaringan biasa.
    if ($isLastKey || !gemini_is_key_error((string) ($result['error'] ?? ''))) {
        break;
    }
}

if ($parsed === null) {
    cvr_respond(['error' => $error ?? 'Layanan AI sedang tidak tersedia.'], 502);
}

cvr_respond($parsed);

/**
 * Susun prompt penilaian CV untuk Gemini.
 */
function cvr_build_prompt(string $cv, string $lang = 'en'): string
{
    $ids      = implode(', ', array_keys(CVR_DIMENSIONS));
    $today    = date('Y-m-d');
    $language = CVR_LANGUAGES[$lang] ?? CVR_LANGUAGES['en'];

    return implode("\n", [
        'Kamu adalah perekrut senior dan spesialis review CV untuk sistem ATS.',
        'Nilai CV berikut secara kritis pada 6 dimensi dengan id: ' . $ids . '.',
        'Aturan:',
        '1. Setiap "score" adalah integer 0-100. Bersikap realistis, jangan asal memberi nilai tinggi.',
        '2. Isi 2-4 "strengths" dan 2-5 "feedback" (saran perbaikan konkret) per dimensi.',
        '3. "overall" 0-100 = penilaian keseluruhan; "summary" = 2-3 kalimat kesan umum.',
        '4. Tulis SEMUA teks (strengths, feedback, summary) dalam bahasa ' . $language . '.',
        '   Kunci JSON dan nilai "score" tetap dalam bahasa Inggris/angka seperti format di bawah.',
        '5. Balas HANYA JSON valid, tanpa markdown atau teks tambahan di luar JSON.',
        '6. Hari ini adalah ' . $today . '. Anggap ini tanggal terkini.',
        '   Jangan menandai tanggal yang lebih awal atau sama dengan hari ini sebagai',
        '   "future date", kesalahan, atau data palsu. Hanya soroti tanggal yang benar-benar',
        '   melebihi hari ini.',
        '',
        'Format JSON:',
        '{"overall":0,"summary":"...","dimensions":{"contact":{"score":0,"strengths":["..."],"feedback":["..."]},"summary":{"score":0,"strengths":[],"feedback":[]},"experience":{"score":0,"strengths":[],"feedback":[]},"skills":{"score":0,"strengths":[],"feedback":[]},"education":{"score":0,"strengths":[],"feedback":[]},"format":{"score":0,"strengths":[],"feedback":[]}}}',
        '',
        'CV:',
        $cv,
    ]);
}

/**
 * Ubah respons mentah Gemini menjadi struktur yang dipakai frontend.
 */
function cvr_parse_response(array $response): ?array
{
    $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? '';

    if (!is_string($text) || trim($text) === '') {
        return null;
    }

    $data = decode_json_loose($text);

    if ($data === null || !isset($data['dimensions']) || !is_array($data['dimensions'])) {
        return null;
    }

    $scorers      = [];
    $allStrengths = [];
    $allIssues    = [];

    foreach (CVR_DIMENSIONS as $id => $meta) {
        $dim       = is_array($data['dimensions'][$id] ?? null) ? $data['dimensions'][$id] : [];
        $strengths = cvr_string_list($dim['strengths'] ?? []);
        $feedback  = cvr_string_list($dim['feedback'] ?? []);

        $scorers[$id] = [
            'score'     => cvr_clamp((int) ($dim['score'] ?? 0)),
            'strengths' => $strengths,
            'feedback'  => $feedback,
        ];

        foreach ($strengths as $s) {
            $allStrengths[] = ['label' => $meta['label'], 'text' => $s];
        }

        foreach ($feedback as $f) {
            $allIssues[] = ['label' => $meta['label'], 'text' => $f];
        }
    }

    // Pakai nilai "overall" dari AI bila wajar; kalau tidak, hitung dari bobot dimensi.
    $overall = cvr_clamp((int) ($data['overall'] ?? 0));

    if ($overall <= 0) {
        $weighted = 0.0;

        foreach (CVR_DIMENSIONS as $id => $meta) {
            $weighted += $scorers[$id]['score'] * ($meta['weight'] / 100);
        }

        $overall = (int) round($weighted);
    }

    return [
        'overall'      => $overall,
        'summary'      => trim((string) ($data['summary'] ?? '')),
        'scorers'      => $scorers,
        'allStrengths' => $allStrengths,
        'allIssues'    => $allIssues,
    ];
}

/**
 * Batasi skor ke rentang 0-100.
 */
function cvr_clamp(int $score): int
{
    return max(0, min(100, $score));
}

/**
 * Ambil daftar teks bersih dari nilai apa pun (maks 8 item).
 *
 * @return array<int, string>
 */
function cvr_string_list($value): array
{
    if (!is_array($value)) {
        return [];
    }

    $out = [];

    foreach ($value as $item) {
        if (is_string($item) && trim($item) !== '') {
            $out[] = trim($item);
        }
    }

    return array_slice($out, 0, 8);
}

/**
 * Catat pemakaian per IP dan tolak bila sudah melewati batas per jam.
 * Data disimpan di direktori sementara sistem, bukan di webroot.
 */
function cvr_throttle_allow(string $ip, int $now): bool
{
    $file = rtrim(sys_get_temp_dir(), '/\\') . '/cv-review-' . substr(sha1(__DIR__), 0, 12) . '.json';
    $data = [];

    if (is_file($file)) {
        $tmp = json_decode((string) file_get_contents($file), true);

        if (is_array($tmp)) {
            $data = $tmp;
        }
    }

    // Buang catatan yang sudah lebih dari 1 jam agar file tidak membengkak.
    foreach ($data as $k => $hits) {
        $data[$k] = array_values(array_filter(
            (array) $hits,
            static function ($t) use ($now): bool {
                return is_int($t) && $t > $now - 3600;
            }
        ));

        if ($data[$k] === []) {
            unset($data[$k]);
        }
    }

    $key = sha1($ip);

    if (count($data[$key] ?? []) >= CVR_MAX_PER_HOUR) {
        return false;
    }

    $data[$key][] = $now;

    file_put_contents($file, json_encode($data), LOCK_EX);

    return true;
}
