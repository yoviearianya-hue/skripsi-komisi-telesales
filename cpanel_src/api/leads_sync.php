<?php
/**
 * /api/leads_sync.php
 * Integrasi Sinkronisasi 2-Arah Google Sheet <-> System & Import Batch Excel/CSV per Staff (Menu 3: Input Lead Data)
 * Format kolom sheet: NO | TANGGAL | NAMA | NO HP | ALAMAT | TIKOR | REMARKS | NOTES | INPUT TMS
 * - GET                     : Ambil daftar staff & gsheet_url tersimpan (+ link default & status 2-arah)
 * - POST action=save_url    : Simpan link Google Sheet per masing-masing staff
 * - POST action=sync_url    : Tarik CSV dari Google Sheet -> MySQL (batch multi-row INSERT, skip unchanged)
 * - POST action=push_url    : Push data MySQL -> Google Sheet via Apps Script Web App (jika webhook aktif)
 * - POST action=import_chunk: Terima JSON chunk (rekomendasi 200 baris hasil parse SheetJS di browser)
 * - POST action=fix_typo_dates: Rapikan typo tahun historis di DB (Admin only, mis. 0206/1026/2027-07-27 -> 2026)
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/lead_sync_helpers.php';
require_once __DIR__ . '/../lib/gsheet_push.php';

$u = require_api_auth();
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$actorId = !empty($u['user_id']) ? (int)$u['user_id'] : null;

const DEFAULT_GSHEET_REF = 'https://docs.google.com/spreadsheets/d/1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM/edit?gid=1865401427#gid=1865401427';

$caps = sync_ensure_columns($pdo);

if ($method === 'GET') {
    $gsCol = $caps['has_gsheet'] ? 'gsheet_url' : 'NULL AS gsheet_url';
    if ($u['role'] === 'admin') {
        $staff = $pdo->query("SELECT id, username, full_name, initials, {$gsCol} FROM users WHERE role = 'staff' AND is_active = 1 ORDER BY full_name ASC")->fetchAll();
    } else {
        $st = $pdo->prepare("SELECT id, username, full_name, initials, {$gsCol} FROM users WHERE id = :id LIMIT 1");
        $st->execute([':id' => (int)$u['user_id']]);
        $staff = $st->fetchAll();
    }
    json_response(true, [
        'default_gsheet_ref' => DEFAULT_GSHEET_REF,
        'two_way_enabled'    => gsheet_push_configured(),
        'staff'              => $staff,
    ]);
}

if ($method !== 'POST') {
    json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
}

$body = read_json_input();
require_csrf_api($body);
$action = strtolower(trim((string)($body['action'] ?? 'import_chunk')));

if ($action === 'fix_typo_dates') {
    if ($u['role'] !== 'admin') {
        json_response(false, null, 'Hanya Admin yang dapat merapikan typo tanggal.', ['auth' => 'forbidden'], 403);
    }
    $replacements = [
        '0206-07-28' => '2026-07-28',
        '1026-10-28' => '2026-10-28',
        '2027-07-27' => '2026-07-27',
    ];
    $fixed = 0;
    $details = [];
    $pdo->beginTransaction();
    try {
        // 1. Peta typo eksplisit hasil audit 11 tab aktif
        foreach ($replacements as $badDate => $goodDate) {
            $stSel = $pdo->prepare('SELECT id, agent_id, phone_normalized, created_at_wib FROM qiscus_leads WHERE lead_date = :bd');
            $stSel->execute([':bd' => $badDate]);
            $rowsBad = $stSel->fetchAll();
            foreach ($rowsBad as $rb) {
                $timePart = strlen((string)$rb['created_at_wib']) >= 19 ? substr((string)$rb['created_at_wib'], 11, 8) : '09:00:00';
                $newCreated = $goodDate . ' ' . $timePart;
                $pdo->prepare('UPDATE qiscus_leads SET lead_date = :gd, created_at_wib = :cw, updated_at = :uat WHERE id = :id')
                    ->execute([':gd' => $goodDate, ':cw' => $newCreated, ':uat' => now_wib(), ':id' => (int)$rb['id']]);
                $fixed++;
            }
            if (!empty($rowsBad)) {
                $details[] = "{$badDate} -> {$goodDate} (" . count($rowsBad) . " baris)";
            }
        }
        // 2. Catch-all tahun typo '0202-MM-DD' jika ada di DB
        $st0202 = $pdo->query("SELECT id, lead_date, created_at_wib FROM qiscus_leads WHERE lead_date LIKE '0202-%'");
        $rows0202 = $st0202->fetchAll();
        foreach ($rows0202 as $r2) {
            $gd = '2026-' . substr((string)$r2['lead_date'], 5);
            if (preg_match('/^2026-(\d{2})-(\d{2})$/', $gd, $m) && checkdate((int)$m[1], (int)$m[2], 2026)) {
                $timePart = strlen((string)$r2['created_at_wib']) >= 19 ? substr((string)$r2['created_at_wib'], 11, 8) : '09:00:00';
                $pdo->prepare('UPDATE qiscus_leads SET lead_date = :gd, created_at_wib = :cw, updated_at = :uat WHERE id = :id')
                    ->execute([':gd' => $gd, ':cw' => $gd . ' ' . $timePart, ':uat' => now_wib(), ':id' => (int)$r2['id']]);
                $fixed++;
            }
        }
        if (!empty($rows0202)) {
            $details[] = '0202-* -> 2026-* (' . count($rows0202) . ' baris)';
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(false, null, 'Gagal merapikan typo tanggal: ' . $e->getMessage(), ['db' => 'error'], 500);
    }
    write_audit_log($pdo, $actorId, 'LEAD_FIX_TYPO_DATES', 'qiscus_leads', 'bulk', ['fixed' => $fixed, 'details' => $details]);
    $msg = $fixed > 0
        ? "Berhasil merapikan {$fixed} baris typo tanggal: " . implode(', ', $details)
        : 'Tidak ada baris typo tanggal yang perlu diperbaiki di database.';
    json_response(true, ['fixed' => $fixed, 'details' => $details], $msg);
}

$targetAgentId = (int)($body['agent_id'] ?? $u['user_id'] ?? 0);
if ($u['role'] !== 'admin') {
    $targetAgentId = (int)($u['user_id'] ?? 0);
}
if ($targetAgentId <= 0) {
    json_response(false, null, 'Staff / Agent tujuan wajib dipilih.', ['agent_id' => 'required'], 422);
}

$stAg = $pdo->prepare('SELECT id, username, full_name FROM users WHERE id = :id LIMIT 1');
$stAg->execute([':id' => $targetAgentId]);
$agRow = $stAg->fetch();
if (!$agRow) {
    json_response(false, null, 'Staff / Agent tidak ditemukan.', ['agent_id' => 'not_found'], 404);
}

if ($action === 'save_url') {
    if ($u['role'] !== 'admin' && $targetAgentId !== (int)($u['user_id'] ?? 0)) {
        json_response(false, null, 'Akses ditolak.', ['auth' => 'forbidden'], 403);
    }
    $rawUrl = trim((string)($body['gsheet_url'] ?? ''));
    if ($rawUrl !== '' && parse_gsheet_export_url($rawUrl) === null) {
        json_response(false, null, 'Format link Google Sheet tidak valid. Contoh: https://docs.google.com/spreadsheets/d/.../edit?gid=...', ['gsheet_url' => 'invalid'], 422);
    }
    if ($caps['has_gsheet']) {
        $pdo->prepare('UPDATE users SET gsheet_url = :gs WHERE id = :id')
            ->execute([':gs' => $rawUrl !== '' ? substr($rawUrl, 0, 500) : null, ':id' => $targetAgentId]);
    }
    write_audit_log($pdo, $actorId, 'LEAD_GSHEET_SAVE_URL', 'users', (string)$targetAgentId, ['username' => $agRow['username']]);
    json_response(true, ['agent_id' => $targetAgentId, 'gsheet_url' => $rawUrl], "Link Google Sheet untuk {$agRow['full_name']} disimpan.");
}

if ($action === 'push_url') {
    $filterMonth = trim((string)($body['filter_month'] ?? ''));
    if ($filterMonth !== '' && !preg_match('/^\d{4}-\d{2}$/', $filterMonth)) {
        $filterMonth = '';
    }
    $res = gsheet_push_bulk_agent($pdo, $targetAgentId, $filterMonth, $caps['has_tms']);
    if (empty($res['sent'])) {
        $code = ($res['reason'] ?? '') === 'not_configured' ? 503 : 502;
        json_response(false, null, (string)($res['message'] ?? 'Push ke GSheet gagal.'), ['gsheet_push' => $res['reason'] ?? 'failed'], $code);
    }
    write_audit_log($pdo, $actorId, 'LEAD_GSHEET_PUSH', 'users', (string)$targetAgentId, [
        'username' => $agRow['username'],
        'filter_month' => $filterMonth !== '' ? $filterMonth : 'ALL',
        'result' => $res['data'] ?? [],
    ]);
    json_response(true, $res['data'] ?? [], (string)($res['message'] ?? 'Push ke GSheet selesai.'));
}

if ($action === 'sync_url') {
    $rawUrl = trim((string)($body['gsheet_url'] ?? ''));
    $filterMonth = trim((string)($body['filter_month'] ?? ''));
    if ($filterMonth !== '' && !preg_match('/^\d{4}-\d{2}$/', $filterMonth)) {
        $filterMonth = '';
    }
    if ($rawUrl === '' && $caps['has_gsheet']) {
        $stU = $pdo->prepare('SELECT gsheet_url FROM users WHERE id = :id LIMIT 1');
        $stU->execute([':id' => $targetAgentId]);
        $rawUrl = trim((string)($stU->fetchColumn() ?: ''));
    }
    $exportUrl = parse_gsheet_export_url($rawUrl);
    if ($exportUrl === null) {
        json_response(false, null, 'Link Google Sheet belum valid atau belum diisi.', ['gsheet_url' => 'invalid'], 422);
    }
    if (!function_exists('curl_init')) {
        json_response(false, null, 'Ekstensi PHP cURL tidak aktif di server.', ['curl' => 'missing'], 500);
    }

    $ch = curl_init($exportUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_USERAGENT      => 'AlfaWolfSquad-GSheetSync/1.0',
    ]);
    $csvBody = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($csvBody === false || $curlErr !== '') {
        json_response(false, null, "Gagal menghubungi Google Sheets: {$curlErr}", ['gsheet' => 'network'], 502);
    }
    if ($httpCode === 401 || $httpCode === 403 || str_contains($contentType, 'text/html') || str_contains(substr((string)$csvBody, 0, 400), 'ServiceLogin')) {
        json_response(
            false,
            null,
            'Google Sheet masih Private (HTTP ' . $httpCode . '). Ubah pengaturan Bagikan -> Akses Umum -> "Siapa saja yang memiliki link: Pelihat", ATAU download sebagai .xlsx/.csv lalu gunakan Import File di bawah.',
            ['gsheet' => 'private'],
            422
        );
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        json_response(false, null, "Google Sheet mengembalikan HTTP {$httpCode}. Pastikan URL & gid tab benar.", ['gsheet' => 'http_' . $httpCode], 502);
    }

    $parsedRows = parse_csv_to_assoc((string)$csvBody);
    unset($csvBody);
    if (empty($parsedRows)) {
        json_response(false, null, 'Tidak ada baris data terbaca dari tab Google Sheet tersebut.', ['gsheet' => 'empty'], 422);
    }

    if ($caps['has_gsheet']) {
        $pdo->prepare('UPDATE users SET gsheet_url = :gs WHERE id = :id')
            ->execute([':gs' => substr($rawUrl, 0, 500), ':id' => $targetAgentId]);
    }

    $pdo->beginTransaction();
    try {
        $res = sync_upsert_lead_rows($pdo, $parsedRows, $targetAgentId, $actorId, $caps['has_tms'], $filterMonth);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(false, null, 'Gagal menyimpan data sync: ' . $e->getMessage(), ['db' => 'error'], 500);
    }

    write_audit_log($pdo, $actorId, 'LEAD_GSHEET_SYNC', 'users', (string)$targetAgentId, [
        'username' => $agRow['username'],
        'filter_month' => $filterMonth !== '' ? $filterMonth : 'ALL',
        'added' => $res['added'], 'updated' => $res['updated'], 'unchanged' => $res['unchanged'], 'skipped' => $res['skipped'],
    ]);
    json_response(true, $res, "Sync GSheet {$agRow['full_name']} selesai: +{$res['added']} baru, {$res['updated']} update, {$res['unchanged']} tetap, {$res['skipped']} dilewati.");
}

if ($action === 'import_chunk') {
    $rows = $body['rows'] ?? null;
    $filterMonth = trim((string)($body['filter_month'] ?? ''));
    if ($filterMonth !== '' && !preg_match('/^\d{4}-\d{2}$/', $filterMonth)) {
        $filterMonth = '';
    }
    if (!is_array($rows) || empty($rows)) {
        json_response(false, null, 'Payload rows kosong.', ['rows' => 'empty'], 422);
    }
    if (count($rows) > 500) {
        json_response(false, null, 'Maksimal 500 baris per chunk (rekomendasi 200 baris untuk paket Student).', ['rows' => 'too_large'], 422);
    }
    $pdo->beginTransaction();
    try {
        $res = sync_upsert_lead_rows($pdo, $rows, $targetAgentId, $actorId, $caps['has_tms'], $filterMonth);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(false, null, 'Gagal memproses import lead: ' . $e->getMessage(), ['db' => 'error'], 500);
    }
    write_audit_log($pdo, $actorId, 'LEAD_IMPORT_CHUNK', 'users', (string)$targetAgentId, [
        'username' => $agRow['username'],
        'added' => $res['added'], 'updated' => $res['updated'], 'unchanged' => $res['unchanged'], 'skipped' => $res['skipped'],
    ]);
    json_response(true, $res, "Import {$agRow['full_name']}: +{$res['added']} baru, {$res['updated']} update, {$res['unchanged']} tetap, {$res['skipped']} dilewati.");
}

json_response(false, null, 'Action tidak dikenali.', [], 422);
