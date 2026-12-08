<?php
/**
 * Pipeline konten otomatis: ambil RSS -> parafrase dengan AI -> simpan sebagai draft.
 * Sekaligus berisi fungsi CRUD artikel yang dipakai index.php dan admin.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/rss.php';
require_once __DIR__ . '/ai.php';

/**
 * Masukkan sumber dari config ke tabel "sources" bila belum ada.
 */
function ensure_sources_seeded(PDO $pdo, array $config): void
{
    $sources = $config['sources'] ?? [];

    if (!$sources) {
        return;
    }

    $check = $pdo->prepare('SELECT COUNT(*) FROM sources WHERE feed_url = ?');
    $insert = $pdo->prepare('INSERT INTO sources (name, feed_url, active) VALUES (?, ?, 1)');

    foreach ($sources as $source) {
        $feedUrl = (string) ($source['feed_url'] ?? '');

        if ($feedUrl === '') {
            continue;
        }

        $check->execute([$feedUrl]);

        if ((int) $check->fetchColumn() === 0) {
            $insert->execute([(string) ($source['name'] ?? $feedUrl), $feedUrl]);
        }
    }
}

/**
 * Ambil semua sumber aktif.
 */
function active_sources(PDO $pdo): array
{
    return $pdo->query('SELECT id, name, feed_url FROM sources WHERE active = 1 ORDER BY id')->fetchAll();
}

/**
 * Ambil semua sumber (aktif maupun tidak) untuk dikelola di admin.
 */
function all_sources(PDO $pdo): array
{
    return $pdo->query('SELECT id, name, feed_url, active FROM sources ORDER BY active DESC, name')->fetchAll();
}

/**
 * Nyalakan atau matikan sebuah sumber crawl.
 */
function set_source_active(PDO $pdo, int $id, bool $active): void
{
    $stmt = $pdo->prepare('UPDATE sources SET active = ? WHERE id = ?');
    $stmt->execute([$active ? 1 : 0, $id]);
}

/**
 * Buat tabel settings bila belum ada (menyimpan preferensi admin).
 */
function ensure_settings_table(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS settings (
            name  VARCHAR(60) NOT NULL PRIMARY KEY,
            value TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $done = true;
}

/**
 * Ambil nilai sebuah setelan; kembalikan $default bila belum pernah disimpan.
 */
function setting_get(PDO $pdo, string $key, ?string $default = null): ?string
{
    ensure_settings_table($pdo);

    $stmt = $pdo->prepare('SELECT value FROM settings WHERE name = ? LIMIT 1');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();

    return $value === false ? $default : (string) $value;
}

/**
 * Simpan (atau timpa) sebuah setelan.
 */
function setting_set(PDO $pdo, string $key, string $value): void
{
    ensure_settings_table($pdo);

    $stmt = $pdo->prepare(
        'INSERT INTO settings (name, value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value)'
    );
    $stmt->execute([$key, $value]);
}

/**
 * Apakah crawl otomatis (via cron) aktif? Default: aktif.
 */
function auto_crawl_enabled(PDO $pdo): bool
{
    return setting_get($pdo, 'auto_crawl', '1') === '1';
}

/**
 * Nyalakan atau matikan crawl otomatis.
 */
function set_auto_crawl(PDO $pdo, bool $enabled): void
{
    setting_set($pdo, 'auto_crawl', $enabled ? '1' : '0');
}

/**
 * Buat tabel article_sources bila belum ada (dipakai artikel gabungan).
 */
function ensure_article_sources_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS article_sources (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            article_id  INT NOT NULL,
            source_name VARCHAR(120) NULL,
            source_url  VARCHAR(500) NOT NULL,
            UNIQUE KEY uniq_article_source_url (source_url(255)),
            KEY idx_article (article_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

/**
 * Kata kunci sebuah judul: huruf kecil, tanpa tanda baca, tanpa kata umum.
 *
 * @return array<int, string>
 */
function title_tokens(string $title): array
{
    static $stopwords = null;

    if ($stopwords === null) {
        $stopwords = array_flip([
            // Indonesia
            'yang', 'dan', 'atau', 'di', 'ke', 'dari', 'ini', 'itu', 'dengan', 'untuk', 'pada',
            'adalah', 'akan', 'tidak', 'juga', 'kata', 'bisa', 'agar', 'dalam', 'oleh', 'sebagai',
            'lebih', 'telah', 'ada', 'para', 'kini', 'usai', 'soal', 'baru', 'jadi', 'saat',
            // Inggris
            'the', 'a', 'an', 'of', 'to', 'in', 'on', 'for', 'and', 'or', 'is', 'are', 'was',
            'were', 'be', 'by', 'with', 'at', 'as', 'that', 'this', 'from', 'it', 'its', 'will',
            'has', 'have', 'had', 'not', 'but', 'his', 'her', 'their', 'after', 'over', 'about',
        ]);
    }

    $text  = mb_strtolower($title);
    $text  = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';
    $words = preg_split('/\s+/', trim($text)) ?: [];

    $tokens = [];

    foreach ($words as $word) {
        if (mb_strlen($word) < 3 || isset($stopwords[$word]) || ctype_digit($word)) {
            continue;
        }

        $tokens[$word] = true;
    }

    return array_keys($tokens);
}

/**
 * Apakah dua judul cukup mirip untuk dianggap bertopik sama?
 */
function title_similar(array $a, array $b, float $threshold): bool
{
    if (count($a) < 2 || count($b) < 2) {
        return false;
    }

    $shared = array_intersect($a, $b);

    // Minimal 2 kata kunci sama, supaya judul pendek tidak asal tergabung.
    if (count($shared) < 2) {
        return false;
    }

    $union = array_unique(array_merge($a, $b));

    return $union !== [] && (count($shared) / count($union)) >= $threshold;
}

/**
 * Kelompokkan indeks job yang judulnya bertopik sama.
 *
 * Setiap judul dibandingkan dengan judul pertama (seed) tiap kelompok, bukan
 * dengan semua anggotanya, agar penggabungan tidak merembet (transitif) liar.
 *
 * @param  array<int, array{source_name:string, title:string}> $jobs
 * @return array<int, array<int, int>> daftar kelompok berisi indeks job
 */
function group_jobs_by_topic(array $jobs, float $threshold, int $minSources): array
{
    $tokens = [];

    foreach ($jobs as $index => $job) {
        $tokens[$index] = title_tokens((string) $job['title']);
    }

    $clusters = [];

    foreach ($jobs as $index => $job) {
        $placed = false;

        foreach ($clusters as $key => $cluster) {
            if (title_similar($tokens[$index], $tokens[$cluster['seed']], $threshold)) {
                $clusters[$key]['indexes'][] = $index;
                $placed = true;
                break;
            }
        }

        if (!$placed) {
            $clusters[] = ['seed' => $index, 'indexes' => [$index]];
        }
    }

    $groups = [];

    foreach ($clusters as $cluster) {
        if (count($cluster['indexes']) < 2) {
            continue;
        }

        // Wajib melibatkan beberapa sumber berbeda supaya benar-benar "dari beberapa situs".
        $sources = [];

        foreach ($cluster['indexes'] as $index) {
            $sources[(string) $jobs[$index]['source_name']] = true;
        }

        if (count($sources) < $minSources) {
            continue;
        }

        $groups[] = $cluster['indexes'];
    }

    return $groups;
}

/**
 * Gabungkan job dari kelompok yang sama menjadi satu job; sisanya dibiarkan apa adanya.
 *
 * @param  array<int, array<string, mixed>> $jobs
 * @param  array<int, array<int, int>>       $groups
 * @return array<int, array<string, mixed>>
 */
function merge_jobs_by_topics(array $jobs, array $groups): array
{
    $groupOf = [];

    foreach ($groups as $groupKey => $indexes) {
        foreach ($indexes as $index) {
            $groupOf[$index] = $groupKey;
        }
    }

    $merged   = [];
    $built    = [];

    foreach ($jobs as $index => $job) {
        if (!isset($groupOf[$index])) {
            $merged[] = $job;
            continue;
        }

        $groupKey = $groupOf[$index];

        if (isset($built[$groupKey])) {
            continue;
        }

        $built[$groupKey] = true;
        $members          = [];

        foreach ($groups[$groupKey] as $memberIndex) {
            $members[] = $jobs[$memberIndex];
        }

        $names = array_values(array_unique(array_map(
            static function (array $member): string {
                return (string) $member['source_name'];
            },
            $members
        )));

        $image = '';

        foreach ($members as $member) {
            if ($image === '' && !empty($member['image'])) {
                $image = (string) $member['image'];
            }
        }

        $merged[] = [
            'source_name' => mb_substr(implode(' + ', $names), 0, 120),
            'title'       => (string) $members[0]['title'],
            'content'     => '',
            'link'        => (string) $members[0]['link'],
            'image'       => $image,
            'members'     => array_map(
                static function (array $member): array {
                    return [
                        'source_name' => (string) $member['source_name'],
                        'title'       => (string) $member['title'],
                        'content'     => (string) $member['content'],
                        'link'        => (string) $member['link'],
                    ];
                },
                $members
            ),
        ];
    }

    return $merged;
}

/**
 * Tahap 1: kumpulkan artikel baru yang perlu diparafrase dari semua sumber aktif.
 * Artikel yang sudah pernah diproses atau terlalu pendek dihitung sebagai "skipped".
 *
 * @param  array{skipped:int, errors:array<int,string>} $result diubah langsung
 * @return array<int, array<string, mixed>>
 */
function pipeline_collect_jobs(PDO $pdo, int $limit, int $minWords, array &$result): array
{
    // Link dianggap sudah pernah diproses bila ada di artikel utama atau di sumber tambahan.
    $exists = $pdo->prepare(
        'SELECT (SELECT COUNT(*) FROM articles WHERE source_url = ?)
              + (SELECT COUNT(*) FROM article_sources WHERE source_url = ?)'
    );

    $jobs = [];

    foreach (active_sources($pdo) as $source) {
        http_last_error('');
        $items = rss_fetch_items($source['feed_url'], $limit);

        if (!$items) {
            $reason = http_last_error();
            $result['errors'][] = 'Gagal membaca feed: ' . $source['name'] . ($reason ? " ({$reason})" : '');
            continue;
        }

        foreach ($items as $item) {
            $exists->execute([$item['link'], $item['link']]);

            if ((int) $exists->fetchColumn() > 0) {
                $result['skipped']++;
                continue;
            }

            $shortOnWords = count_words($item['content']) < $minWords;

            if ($shortOnWords || $item['image'] === '') {
                // Feed media berita umumnya hanya memuat cuplikan pendek dan
                // sering tanpa gambar, jadi halaman artikel diunduh sekali untuk
                // melengkapi isi sekaligus gambar utamanya (og:image).
                $page = rss_fetch_article($item['link']);

                if ($shortOnWords && $page['text'] !== '') {
                    $item['content'] = $page['text'];
                }

                if ($item['image'] === '' && $page['image'] !== '') {
                    $item['image'] = $page['image'];
                }
            }

            if (count_words($item['content']) < $minWords) {
                $result['skipped']++;
                continue;
            }

            $jobs[] = [
                'source_name' => $source['name'],
                'title'       => $item['title'],
                'content'     => $item['content'],
                'link'        => $item['link'],
                'image'       => $item['image'],
            ];
        }
    }

    return $jobs;
}

/**
 * Tahap 3: simpan tiap hasil parafrase sebagai draft, atau langsung terbitkan
 * bila kategorinya termasuk daftar auto-publish.
 *
 * @param array<int, array<string, mixed>>                                       $jobs
 * @param array<int, array{article:array<string,mixed>|null, error:string|null}> $articles
 * @param array<int, string>                                                     $autoPublish
 * @param array{inserted:int, published:int, merged:int, errors:array<int,string>} $result diubah langsung
 */
function pipeline_save_articles(PDO $pdo, array $jobs, array $articles, array $autoPublish, array &$result): void
{
    $insert = $pdo->prepare(
        "INSERT INTO articles (slug, title, summary, content, tags, category, source_name, source_url, image_url, status, published_at)
         VALUES (:slug, :title, :summary, :content, :tags, :category, :source_name, :source_url, :image_url, :status, :published_at)"
    );
    $recordSource = $pdo->prepare(
        'INSERT IGNORE INTO article_sources (article_id, source_name, source_url) VALUES (?, ?, ?)'
    );

    foreach ($jobs as $index => $job) {
        $aiResult = $articles[$index] ?? ['article' => null, 'error' => 'tidak ada respons dari Gemini'];

        if ($aiResult['article'] === null) {
            $reason = $aiResult['error'];
            $result['errors'][] = 'AI gagal memproses: ' . $job['title'] . ($reason ? " ({$reason})" : '');
            continue;
        }

        $article = $aiResult['article'];

        $autoPublished = in_array(mb_strtolower((string) $article['category']), $autoPublish, true);
        $status        = $autoPublished ? 'published' : 'draft';

        try {
            $insert->execute([
                ':slug'         => unique_slug($pdo, $article['title']),
                ':title'        => mb_substr($article['title'], 0, 250),
                ':summary'      => $article['summary'],
                ':content'      => $article['content'],
                ':tags'         => implode(',', $article['tags']),
                ':category'     => $article['category'],
                ':source_name'  => $job['source_name'],
                ':source_url'   => $job['link'],
                ':image_url'    => $job['image'],
                ':status'       => $status,
                ':published_at' => $autoPublished ? date('Y-m-d H:i:s') : null,
            ]);
            $result['inserted']++;

            if ($autoPublished) {
                $result['published']++;
            }

            // Artikel gabungan: catat semua link anggotanya agar tidak diproses ulang.
            if (!empty($job['members'])) {
                $articleId = (int) $pdo->lastInsertId();

                foreach ($job['members'] as $member) {
                    $recordSource->execute([
                        $articleId,
                        mb_substr((string) $member['source_name'], 0, 120),
                        (string) $member['link'],
                    ]);
                }

                $result['merged']++;
            }
        } catch (Throwable $e) {
            $result['errors'][] = 'Gagal menyimpan: ' . $job['title'];
        }
    }
}

/**
 * Jalankan pipeline: tarik artikel baru, parafrase, simpan sebagai draft
 * (atau langsung terbitkan untuk kategori di "auto_publish_categories").
 * Artikel dari beberapa sumber yang judulnya bertopik sama digabung jadi satu post.
 *
 * @return array{inserted:int, published:int, merged:int, skipped:int, errors:array<int,string>}
 */
function pipeline_run(): array
{
    $config   = app_config();
    $pdo      = db();
    $limit    = (int) ($config['pipeline']['items_per_source'] ?? 3);
    $minWords = (int) ($config['pipeline']['min_words'] ?? 120);

    // Kemiripan judul minimal agar dua artikel dianggap bertopik sama.
    // Set 0 untuk mematikan penggabungan.
    $similarity = (float) ($config['pipeline']['merge_similarity'] ?? 0.25);
    $minSources = max(2, (int) ($config['pipeline']['merge_min_sources'] ?? 2));

    // Kategori yang langsung diterbitkan tanpa perlu disetujui di admin.
    $autoPublish = array_map(
        'strtolower',
        array_map('strval', (array) ($config['pipeline']['auto_publish_categories'] ?? []))
    );

    ensure_sources_seeded($pdo, $config);
    ensure_article_sources_table($pdo);

    $result = ['inserted' => 0, 'published' => 0, 'merged' => 0, 'skipped' => 0, 'errors' => []];

    // ── Tahap 1: kumpulkan artikel baru yang perlu diparafrase ──
    $jobs = pipeline_collect_jobs($pdo, $limit, $minWords, $result);

    // ── Tahap 1b: gabungkan job bertopik sama menjadi satu post ──
    if ($similarity > 0 && count($jobs) > 1) {
        $groups = group_jobs_by_topic($jobs, $similarity, $minSources);

        if ($groups) {
            $jobs = merge_jobs_by_topics($jobs, $groups);
        }
    }

    // ── Tahap 2: parafrase semua artikel sekaligus (paralel) ──
    $articles = ai_paraphrase_batch($config, $jobs);

    // ── Tahap 3: simpan hasilnya sebagai draft (atau langsung terbit) ──
    pipeline_save_articles($pdo, $jobs, $articles, $autoPublish, $result);

    $log = $pdo->prepare('INSERT INTO fetch_log (inserted, skipped, message) VALUES (?, ?, ?)');
    $log->execute([
        $result['inserted'],
        $result['skipped'],
        $result['errors'] ? implode(' | ', $result['errors']) : 'OK',
    ]);

    return $result;
}

/**
 * Buat slug unik (tambahkan -2, -3, dst bila sudah dipakai).
 */
function unique_slug(PDO $pdo, string $title): string
{
    $base = slugify($title);
    $slug = $base;
    $i    = 2;

    $check = $pdo->prepare('SELECT COUNT(*) FROM articles WHERE slug = ?');

    while (true) {
        $check->execute([$slug]);

        if ((int) $check->fetchColumn() === 0) {
            return $slug;
        }

        $slug = $base . '-' . $i;
        $i++;
    }
}

/**
 * Daftar artikel terbit (untuk halaman publik), opsional difilter per kategori.
 */
function published_articles(PDO $pdo, int $limit = 12, int $offset = 0, ?string $category = null): array
{
    $sql = "SELECT id, slug, title, summary, image_url, source_name, tags, category, published_at
            FROM articles WHERE status = 'published'";

    if ($category !== null) {
        $sql .= ' AND category = :category';
    }

    $sql .= ' ORDER BY published_at DESC, id DESC LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);

    if ($category !== null) {
        $stmt->bindValue(':category', $category);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Hitung jumlah artikel terbit, opsional per kategori.
 */
function published_count(PDO $pdo, ?string $category = null): int
{
    if ($category !== null) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM articles WHERE status = 'published' AND category = ?");
        $stmt->execute([$category]);

        return (int) $stmt->fetchColumn();
    }

    return (int) $pdo->query("SELECT COUNT(*) FROM articles WHERE status = 'published'")->fetchColumn();
}

/**
 * Ambil satu artikel terbit berdasarkan slug.
 */
function article_by_slug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM articles WHERE slug = ? AND status = 'published' LIMIT 1");
    $stmt->execute([$slug]);

    return $stmt->fetch() ?: null;
}

/**
 * Daftar semua artikel (untuk admin).
 */
function all_articles(PDO $pdo, ?string $status = null): array
{
    if ($status !== null) {
        $stmt = $pdo->prepare('SELECT * FROM articles WHERE status = ? ORDER BY id DESC');
        $stmt->execute([$status]);

        return $stmt->fetchAll();
    }

    return $pdo->query('SELECT * FROM articles ORDER BY id DESC')->fetchAll();
}

/**
 * Ubah status artikel (draft/published).
 */
function set_article_status(PDO $pdo, int $id, string $status): void
{
    if (!in_array($status, ['draft', 'published'], true)) {
        return;
    }

    if ($status === 'published') {
        $stmt = $pdo->prepare('UPDATE articles SET status = ?, published_at = COALESCE(published_at, NOW()) WHERE id = ?');
    } else {
        $stmt = $pdo->prepare('UPDATE articles SET status = ? WHERE id = ?');
    }

    $stmt->execute([$status, $id]);
}

/**
 * Hapus artikel.
 */
function delete_article(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare('DELETE FROM articles WHERE id = ?');
    $stmt->execute([$id]);
}
