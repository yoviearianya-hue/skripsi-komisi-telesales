<?php
/**
 * Cron Job Opsional cPanel: Rekap Harian Telegram NoticeTelesalesBOT
 * Jadwal cPanel yang disarankan: 30 17 * * *
 * Perintah: /usr/local/bin/php /home/laporant/alfa_wolf_private/cron/daily_telegram_recap.php >/dev/null 2>&1
 * (CloudLinux alternatif bila perlu: /opt/alt/php82/usr/bin/php ...)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

define('APP_BOOT', true);

// Cari direktori public_html dari lokasi cron (/home/laporant/alfa_wolf_private/cron/)
$publicCandidates = [
    dirname(__DIR__, 2) . '/public_html',
    dirname(__DIR__) . '/cpanel_public_html',
    dirname(__DIR__) . '/cpanel_src',
];
$webRoot = null;
foreach ($publicCandidates as $cand) {
    if (is_file($cand . '/config/bootstrap.php')) {
        $webRoot = $cand;
        break;
    }
}
if ($webRoot === null) {
    fwrite(STDERR, "Gagal menemukan bootstrap.php di public_html.\n");
    exit(1);
}

require_once $webRoot . '/config/bootstrap.php';
require_once $webRoot . '/lib/db.php';
require_once $webRoot . '/lib/telegram_service.php';

$pdo = db_conn($err);
if (!$pdo) {
    fwrite(STDERR, "DB belum siap: " . ($err ?? 'unknown') . "\n");
    exit(1);
}

$periodMonth = current_month_wib();
$workDate = today_wib();
$recap = build_alfa_wolf_telegram_recap($pdo, $periodMonth, $workDate);

$botToken = (string)app_cfg('TELEGRAM_BOT_TOKEN', '');
$chatId = (string)app_cfg('TELEGRAM_CHAT_ID', '');
if ($botToken === '' || $chatId === '' || str_starts_with($botToken, 'ISI_') || str_starts_with($chatId, 'ISI_')) {
    fwrite(STDERR, "TELEGRAM_BOT_TOKEN / TELEGRAM_CHAT_ID belum disetel di secrets.php.\n");
    exit(1);
}

$res = send_telegram_html_message($botToken, $chatId, $recap['html']);
write_audit_log($pdo, null, 'CRON_TELEGRAM_RECAP', 'telegram', $chatId, $res);

if (!$res['ok']) {
    fwrite(STDERR, "Gagal kirim Telegram: " . $res['description'] . "\n");
    exit(1);
}
echo "OK: " . $res['description'] . "\n";
