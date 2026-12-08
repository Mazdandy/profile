<?php
/**
 * Template konfigurasi.
 *
 * Cara pakai:
 *   1. Salin file ini menjadi "lib/config.php" (tanpa "example").
 *   2. Isi kredensial database cPanel, API key Gemini, dan akun admin.
 *   3. File lib/config.php sudah masuk .gitignore, jadi aman tidak ter-commit.
 */

return [
    // ── Database MySQL dari cPanel (biasanya dibuat via menu "MySQL Databases") ──
    'db' => [
        'host'    => 'localhost',
        'name'    => 'cpaneluser_blog',
        'user'    => 'cpaneluser_blog',
        'pass'    => 'GANTI_PASSWORD_DB',
        'charset' => 'utf8mb4',
    ],

    // ── Google Gemini (gratis di Google AI Studio: https://aistudio.google.com/apikey) ──
    'gemini' => [
        'api_key' => 'GEMINI_API_KEY_ANDA',
        // Key cadangan dipakai otomatis bila key utama kehabisan kuota atau ditolak.
        // Urutannya bebas; tambah lebih dari satu bila perlu.
        'fallback_api_keys' => [
            // 'AQ.Ab8...',
        ],
        'model'   => 'gemini-3.5-flash-lite',
    ],

    // ── Akun untuk membuka admin.php (HTTP Basic Auth) ──
    'admin' => [
        'user' => 'admin',
        'pass' => 'GANTI_PASSWORD_ADMIN',
    ],

    // ── Kategori postingan. AI memilih salah satu dari daftar ini. ──
    //    Kunci = nilai yang disimpan di database, nilai = label yang tampil di blog.
    //    Tambah/ubah kategori cukup di sini, tidak perlu ubah kode.
    'categories' => [
        'tech'    => 'Tech',
        'politik' => 'Politik',
        'finance' => 'Finance',
    ],

    // ── Pengaturan pipeline konten otomatis ──
    'pipeline' => [
        'items_per_source' => 3,     // jumlah artikel diambil per sumber tiap kali jalan
        'language'         => 'id',  // bahasa hasil parafrase
        'min_words'        => 80,    // lewati artikel sumber yang terlalu pendek
        'article_words'    => 900,   // target panjang artikel hasil parafrase (jumlah kata)

        // Kategori yang LANGSUNG terbit otomatis saat cron jalan (tanpa review di admin).
        // Isi dengan kunci kategori dari daftar "categories" di atas. Kosongkan ([])
        // agar semua hasil tetap masuk sebagai draft. Contoh: ['tech', 'finance']
        'auto_publish_categories' => [],

        // Gabungkan artikel dari beberapa sumber yang judulnya bertopik sama
        // menjadi SATU post. Nilai = ambang kemiripan judul (0-1): makin kecil
        // makin longgar/agresif menggabung. Set 0 untuk mematikan fitur ini.
        'merge_similarity'  => 0.25,
        // Minimal jumlah sumber berbeda dalam satu artikel gabungan.
        'merge_min_sources' => 2,
    ],

    // ── SEO ──
    //    'site_url' dibiarkan kosong = domain dideteksi otomatis dari request.
    //    Isi manual (mis. https://namadomain.com) untuk mengunci satu domain saja,
    //    supaya URL kanonik tidak terpecah antara versi http/https atau www.
    'seo' => [
        'site_url'      => '',
        'site_name'     => 'Dwi Fajar Dandy Saputra',
        'author'        => 'Dwi Fajar Dandy Saputra',
        'default_image' => '',   // gambar cadangan untuk og:image (opsional)

        // Tempel hanya NILAI content dari tag verifikasi Google Search Console,
        // contoh GSC memberi: <meta name="google-site-verification" content="ABC123">
        // maka isi di sini cukup "ABC123". Biarkan kosong bila tidak dipakai.
        'google_site_verification' => '',
    ],

    // ── Sumber RSS/Atom. Pakai feed resmi/publik agar aman & tidak melanggar ToS. ──
    //    Daftar ini otomatis dimasukkan ke tabel "sources" saat pertama kali dijalankan.
    //    Bila feed hanya memuat cuplikan pendek (umum pada media berita), pipeline
    //    otomatis mengambil isi penuh dari halaman artikelnya.
    'sources' => [
        // ── Internasional (isi lengkap sudah ada di feed) ──
        ['name' => 'Google Testing Blog', 'feed_url' => 'https://testing.googleblog.com/feeds/posts/default'],
        ['name' => 'Martin Fowler',       'feed_url' => 'https://martinfowler.com/feed.atom'],
        ['name' => 'DEV - Testing',       'feed_url' => 'https://dev.to/feed/tag/testing'],
        ['name' => 'Smashing Magazine',   'feed_url' => 'https://www.smashingmagazine.com/feed/'],

        // ── Tech & AI (sebagian feed hanya memuat cuplikan; isi penuh diambil dari artikel) ──
        ['name' => 'TechCrunch',          'feed_url' => 'https://techcrunch.com/feed/'],
        ['name' => 'Ars Technica',        'feed_url' => 'https://feeds.arstechnica.com/arstechnica/index'],
        ['name' => 'The Verge',           'feed_url' => 'https://www.theverge.com/rss/index.xml'],
        ['name' => 'Google AI Blog',      'feed_url' => 'https://blog.google/technology/ai/rss/'],
        ['name' => 'Hugging Face Blog',   'feed_url' => 'https://huggingface.co/blog/feed.xml'],
        ['name' => 'MIT Tech Review AI',  'feed_url' => 'https://www.technologyreview.com/topic/artificial-intelligence/feed'],
        ['name' => 'MarkTechPost',        'feed_url' => 'https://www.marktechpost.com/feed/'],

        // ── Tech & AI (China) ──
        ['name' => 'Solidot 奇客',        'feed_url' => 'https://www.solidot.org/index.rss'],
        ['name' => 'IT之家',              'feed_url' => 'https://www.ithome.com/rss/'],
        ['name' => 'cnBeta',              'feed_url' => 'https://www.cnbeta.com.tw/backend.php'],
        ['name' => '爱范儿 ifanr',        'feed_url' => 'https://www.ifanr.com/feed'],
        ['name' => '雷锋网 Leiphone',     'feed_url' => 'https://www.leiphone.com/feed'],
        ['name' => '量子位 QbitAI',       'feed_url' => 'https://www.qbitai.com/feed'],
        ['name' => '少数派 sspai',        'feed_url' => 'https://sspai.com/feed'],

        // ── Media Indonesia (feed berisi cuplikan; isi penuh diambil dari artikel) ──
        ['name' => 'Antara - Politik',    'feed_url' => 'https://www.antaranews.com/rss/politik'],
        ['name' => 'Antara - Ekonomi',    'feed_url' => 'https://www.antaranews.com/rss/ekonomi'],
        ['name' => 'Republika',           'feed_url' => 'https://www.republika.co.id/rss'],
        ['name' => 'Sindonews',           'feed_url' => 'https://www.sindonews.com/rss'],
        ['name' => 'Detik News',          'feed_url' => 'https://news.detik.com/rss'],
        ['name' => 'CNBC Indonesia',      'feed_url' => 'https://www.cnbcindonesia.com/rss'],
        ['name' => 'Katadata',            'feed_url' => 'https://katadata.co.id/rss'],
    ],
];
