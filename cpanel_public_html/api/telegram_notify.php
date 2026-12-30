<?php
/**
 * /api/telegram_notify.php
 * - GET  : Pratinjau rekap harian + MTD NoticeTelesalesBOT (tanpa mengirim pesan live)
 * - POST : Kirim pesan on-demand ke grup Telegram menggunakan token & chat_id dari secrets.php
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/telegram_service.php';

$u = require_api_auth(['admin']);
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$periodMonth = preg_match('/^\d{4}-\d{2}$/', (string)($_REQUEST['period_month'] ?? '')) ? (string)$_REQUEST['period_month'] : current_month_wib();
$workDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_REQUEST['date'] ?? '')) ? (string)$_REQUEST['date'] : today_wib();

if ($method === 'GET') {
    $recap = build_alfa_wolf_telegram_recap($pdo, $periodMonth, $workDate);
    $tok = (string)app_cfg('TELEGRAM_BOT_TOKEN', '');
    $cid = (string)app_cfg('TELEGRAM_CHAT_ID', '');
    json_response(true, [
        'preview_html' => $recap['html'],
        'metrics'      => $recap['metrics'],
        'configured'   => ($tok !== '' && $cid !== '' && !str_starts_with($tok, 'ISI_')),
        'chat_id_hint' => $cid !== '' && !str_starts_with($cid, 'ISI_') ? ('***' . substr($cid, -4)) : 'Belum disetel',
    ]);
}

if ($method === 'POST') {
    $body = read_json_input();
    require_csrf_api($body);
    $pm = preg_match('/^\d{4}-\d{2}$/', (string)($body['period_month'] ?? '')) ? (string)$body['period_month'] : $periodMonth;
    $wd = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($body['date'] ?? '')) ? (string)$body['date'] : $workDate;

    $recap = build_alfa_wolf_telegram_recap($pdo, $pm, $wd);
    $botToken = (string)app_cfg('TELEGRAM_BOT_TOKEN', '');
    $chatId = trim((string)($body['chat_id_override'] ?? app_cfg('TELEGRAM_CHAT_ID', '')));
    if (str_starts_with($botToken, 'ISI_') || $botToken === '') {
        json_response(false, null, 'TELEGRAM_BOT_TOKEN belum dikonfigurasi di /home/<USER_CPANEL>/alfa_wolf_private/config/secrets.php.', ['telegram' => 'missing_token'], 422);
    }
    if (str_starts_with($chatId, 'ISI_') || $chatId === '') {
        json_response(false, null, 'TELEGRAM_CHAT_ID belum dikonfigurasi di secrets.php atau form override.', ['telegram' => 'missing_chat_id'], 422);
    }

    $sendRes = send_telegram_html_message($botToken, $chatId, $recap['html']);
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'TELEGRAM_SEND_RECAP', 'telegram', $chatId, [
        'ok' => $sendRes['ok'],
        'http_code' => $sendRes['http_code'],
        'desc' => $sendRes['description'],
    ]);

    if (!$sendRes['ok']) {
        json_response(false, $sendRes, 'Gagal mengirim ke Telegram: ' . $sendRes['description'], ['telegram' => $sendRes['description']], 502);
    }
    json_response(true, $sendRes, 'Rekap harian berhasil dikirim ke NoticeTelesalesBOT!');
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
