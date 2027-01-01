<?php
/**
 * /api/gsheet_webhook.php
 * Endpoint Inbound Sinkronisasi 2-Arah (Google Sheet -> System MySQL)
 * Dipanggil oleh Google Apps Script (onEditHandler / menu ALFA WOLF SYNC).
 * Autentikasi: field JSON `secret` dicocokkan timing-safe (`hash_equals`) dengan
 * `GSHEET_WEBHOOK_SECRET` di /home/laporant/alfa_wolf_private/config/secrets.php.
 * (Catatan: Google Apps Script tidak meneruskan custom HTTP header ke doPost/UrlFetch.)
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/lead_sync_helpers.php';
require_once __DIR__ . '/../lib/gsheet_push.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method !== 'POST') {
    json_response(false, null, 'Hanya metode POST yang didukung.', [], 405);
}

$cfg = gsheet_webhook_config();
$secretExpected = trim((string)app_cfg('GSHEET_WEBHOOK_SECRET', ''));
if ($secretExpected === '' || strlen($secretExpected) < 16 || str_starts_with($secretExpected, 'GANTI_') || str_starts_with($secretExpected, 'ISI_')) {
    json_response(false, null, 'GSHEET_WEBHOOK_SECRET belum dikonfigurasi di secrets.php.', ['webhook' => 'not_configured'], 503);
}

$body = read_json_input();
$secretGiven = (string)($body['secret'] ?? '');
if ($secretGiven === '' || !hash_equals($secretExpected, $secretGiven)) {
    json_response(false, null, 'Secret webhook tidak valid.', ['auth' => 'invalid_secret'], 401);
}

$action = strtolower(trim((string)($body['action'] ?? 'upsert_rows')));
if ($action === 'ping') {
    json_response(true, ['server_time_wib' => now_wib(), 'two_way_configured' => !empty($cfg['configured'])], 'Koneksi webhook ALPHA WOLF SQUAD aktif.');
}

$pdo = db_require();
$caps = sync_ensure_columns($pdo);

// Cari agent berdasarkan gid atau username
$gid = preg_replace('/\D+/', '', (string)($body['gid'] ?? '')) ?: '';
$username = strtolower(trim((string)($body['agent_username'] ?? '')));
$agent = null;

if ($gid !== '' && $caps['has_gsheet']) {
    $st = $pdo->prepare("SELECT id, username, full_name, is_active FROM users WHERE role = 'staff' AND gsheet_url LIKE :pat LIMIT 1");
    $st->execute([':pat' => '%gid=' . $gid . '%']);
    $agent = $st->fetch() ?: null;
}
if (!$agent && $username !== '') {
    $st = $pdo->prepare("SELECT id, username, full_name, is_active FROM users WHERE LOWER(username) = :u LIMIT 1");
    $st->execute([':u' => $username]);
    $agent = $st->fetch() ?: null;
}
if (!$agent) {
    json_response(false, null, "Agent untuk gid='{$gid}' / username='{$username}' tidak ditemukan.", ['agent' => 'not_found'], 404);
}
$agentId = (int)$agent['id'];

if ($action === 'upsert_rows') {
    $rows = $body['rows'] ?? null;
    if (!is_array($rows) || empty($rows)) {
        json_response(false, null, 'Payload rows kosong.', ['rows' => 'empty'], 422);
    }
    if (count($rows) > 500) {
        json_response(false, null, 'Maksimal 500 baris per request webhook.', ['rows' => 'too_large'], 422);
    }
    $pdo->beginTransaction();
    try {
        $res = sync_upsert_lead_rows($pdo, $rows, $agentId, null, $caps['has_tms'], '');
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(false, null, 'Gagal menyimpan data webhook: ' . $e->getMessage(), ['db' => 'error'], 500);
    }
    write_audit_log($pdo, null, 'GSHEET_WEBHOOK_UPSERT', 'users', (string)$agentId, [
        'username' => $agent['username'],
        'gid' => $gid,
        'added' => $res['added'],
        'updated' => $res['updated'],
        'unchanged' => $res['unchanged'],
        'skipped' => $res['skipped'],
    ]);
    json_response(true, $res, "Webhook {$agent['full_name']}: +{$res['added']} baru, {$res['updated']} update, {$res['unchanged']} tetap.");
}

if ($action === 'delete_row') {
    $leadDate = sync_norm_date($body['lead_date'] ?? '');
    $phoneNorm = normalize_phone_id((string)($body['phone_normalized'] ?? $body['no_hp'] ?? ''));
    if ($phoneNorm === '') {
        json_response(false, null, 'No. HP tidak valid.', ['phone' => 'invalid'], 422);
    }
    $st = $pdo->prepare('DELETE FROM qiscus_leads WHERE agent_id = :aid AND lead_date = :ld AND phone_normalized = :ph');
    $st->execute([':aid' => $agentId, ':ld' => $leadDate, ':ph' => $phoneNorm]);
    $deleted = $st->rowCount();
    write_audit_log($pdo, null, 'GSHEET_WEBHOOK_DELETE', 'users', (string)$agentId, [
        'username' => $agent['username'],
        'lead_date' => $leadDate,
        'phone_normalized' => $phoneNorm,
        'deleted' => $deleted,
    ]);
    json_response(true, ['deleted' => $deleted], "Hapus {$deleted} baris untuk {$agent['full_name']}.");
}

json_response(false, null, 'Action webhook tidak dikenali.', [], 422);
