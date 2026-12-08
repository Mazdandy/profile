-- Skema database untuk fitur Blog / Konten Otomatis.
-- Import lewat cPanel > phpMyAdmin > tab "Import", atau menu "MySQL Databases".

SET NAMES utf8mb4;

-- ── Artikel hasil parafrase AI ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS articles (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    slug         VARCHAR(120)  NOT NULL UNIQUE,
    title        VARCHAR(255)  NOT NULL,
    summary      TEXT          NULL,
    content      MEDIUMTEXT    NOT NULL,
    tags         VARCHAR(255)  NULL,
    category     VARCHAR(50)   NOT NULL DEFAULT 'tech',
    source_name  VARCHAR(120)  NULL,
    source_url   VARCHAR(500)  NOT NULL,
    image_url    VARCHAR(500)  NULL,
    status       ENUM('draft','published') NOT NULL DEFAULT 'draft',
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    published_at DATETIME      NULL,
    UNIQUE KEY uniq_source_url (source_url(255)),
    KEY idx_status (status, published_at),
    KEY idx_category (category, status, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Migrasi ──────────────────────────────────────────────────────────────────
-- Hanya perlu dijalankan SEKALI, bila tabel "articles" Anda sudah dibuat
-- sebelum fitur kategori ada. Jalankan lewat phpMyAdmin > tab "SQL":
--
--   ALTER TABLE articles ADD COLUMN category VARCHAR(50) NOT NULL DEFAULT 'tech' AFTER tags;
--   ALTER TABLE articles ADD KEY idx_category (category, status, published_at);

-- ── Daftar sumber RSS/Atom ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS sources (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    name     VARCHAR(120) NOT NULL,
    feed_url VARCHAR(500) NOT NULL,
    active   TINYINT(1)   NOT NULL DEFAULT 1,
    UNIQUE KEY uniq_feed_url (feed_url(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Catatan setiap kali cron berjalan ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS fetch_log (
    id      INT AUTO_INCREMENT PRIMARY KEY,
    ran_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    inserted INT NOT NULL DEFAULT 0,
    skipped  INT NOT NULL DEFAULT 0,
    message  TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Link sumber tambahan untuk artikel gabungan ──────────────────────────────
-- Dipakai bila beberapa sumber dengan topik sama digabung menjadi satu artikel.
-- Link utama tetap disimpan di articles.source_url; sisanya dicatat di sini
-- supaya tidak ikut diproses ulang pada cron berikutnya.
-- Tabel ini juga dibuat otomatis oleh cron bila belum ada.
CREATE TABLE IF NOT EXISTS article_sources (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    article_id  INT NOT NULL,
    source_name VARCHAR(120) NULL,
    source_url  VARCHAR(500) NOT NULL,
    UNIQUE KEY uniq_article_source_url (source_url(255)),
    KEY idx_article (article_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Preferensi admin (key-value) ─────────────────────────────────────────────
-- Contoh: auto_crawl = '1' (crawl otomatis aktif) atau '0' (dimatikan).
-- Tabel ini juga dibuat otomatis oleh admin.php / cron bila belum ada.
CREATE TABLE IF NOT EXISTS settings (
    name  VARCHAR(60) NOT NULL PRIMARY KEY,
    value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
