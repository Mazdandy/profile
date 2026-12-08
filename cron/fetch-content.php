<?php
/**
 * Script utama yang dijalankan Cron Job cPanel setiap hari.
 *
 * Contoh perintah cron (atur di cPanel > Cron Jobs, sekali sehari jam 03:00):
 *   /usr/local/bin/php /home/USER/public_html/cron/fetch-content.php >> /home/USER/fetch.log 2>&1
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'Script ini hanya boleh dijalankan lewat Cron Job / terminal (CLI).';
    exit;
}

require_once __DIR__ . '/../lib/pipeline.php';

$startedAt = date('Y-m-d H:i:s');
echo "[{$startedAt}] Mulai menarik konten...\n";

// Lewati bila crawl otomatis sedang dimatikan dari panel admin.
try {
    if (!auto_crawl_enabled(db())) {
        echo '[' . date('Y-m-d H:i:s') . "] Crawl otomatis sedang NONAKTIF (diatur dari admin). Dilewati.\n";
        exit(0);
    }
} catch (Throwable $e) {
    echo '[ERROR] ' . $e->getMessage() . "\n";
    exit(1);
}

try {
    $result = pipeline_run();

    echo sprintf(
        "[%s] Selesai. Artikel baru: %d (langsung terbit: %d, gabungan: %d), dilewati: %d.\n",
        date('Y-m-d H:i:s'),
        $result['inserted'],
        $result['published'],
        $result['merged'],
        $result['skipped']
    );

    foreach ($result['errors'] as $error) {
        echo "  - ERROR: {$error}\n";
    }

    exit(0);
} catch (Throwable $e) {
    echo '[ERROR] ' . $e->getMessage() . "\n";
    exit(1);
}
