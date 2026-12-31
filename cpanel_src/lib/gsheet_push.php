<?php
/**
 * Outbound Sync Helper (System -> Google Sheet) via Google Apps Script Web App
 * Rahasia disimpan di /home/laporant/alfa_wolf_private/config/secrets.php:
 *   GSHEET_WEBHOOK_URL    => 'https://script.google.com/macros/s/.../exec'
 *   GSHEET_WEBHOOK_SECRET => '<random minimal 24 karakter>'
 * Non-blocking timeout pendek agar simpan/edit lead di dashboard tidak pernah terhambat.
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/lead_sync_helpers.php';

function gsheet_webhook_config(): array
{
    $url = trim((string)app_cfg('GSHEET_WEBHOOK_URL', ''));
    $secret = trim((string)app_cfg('GSHEET_WEBHOOK_SECRET', ''));
    $validUrl = ($url !== '' && preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]+/exec$#', $url));
    $validSecret = ($secret !== '' && strlen($secret) >= 16 && !str_starts_with($secret, 'GANTI_') && !str_starts_with($secret, 'ISI_'));
    return [
        'configured' => ($validUrl && $validSecret),
        'url'        => $url,
        'secret'     => $secret,
    ];
}

function gsheet_push_configured(): bool
{
    $cfg = gsheet_webhook_config();
    return !empty($cfg['configured']);
}

function gsheet_send_payload(array $payload, int $timeoutSec = 6): array
{
    $cfg = gsheet_webhook_config();
    if (!$cfg['configured']) {
        return ['sent' => false, 'reason' => 'not_configured'];
    }
    if (!function_exists('curl_init')) {
        return ['sent' => false, 'reason' => 'curl_missing'];
    }
    $payload['secret'] = $cfg['secret'];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return ['sent' => false, 'reason' => 'json_encode_failed'];
    }

    $ch = curl_init($cfg['url']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $json,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => $timeoutSec,
        CURLOPT_USERAGENT      => 'AlfaWolfSquad-TwoWaySync/1.0',
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $curlErr !== '') {
        return ['sent' => false, 'reason' => 'network', 'error' => $curlErr];
    }
    $dec = json_decode((string)$raw, true);
    if ($httpCode >= 200 && $httpCode < 300 && is_array($dec) && !empty($dec['ok'])) {
        return ['sent' => true, 'data' => $dec['data'] ?? null, 'message' => (string)($dec['message'] ?? 'OK')];
    }
    return [
        'sent'   => false,
        'reason' => 'remote_error',
        'status' => $httpCode,
        'error'  => is_array($dec) ? (string)($dec['message'] ?? 'Unknown') : substr((string)$raw, 0, 200),
    ];
}

function gsheet_row_payload_from_lead(array $lead): array
{
    return [
        'lead_date'        => (string)($lead['lead_date'] ?? ''),
        'customer_name'    => (string)($lead['customer_name'] ?? ''),
        'phone_normalized' => (string)($lead['phone_normalized'] ?? ''),
        'alamat_lengkap'   => (string)($lead['alamat_lengkap'] ?? ''),
        'coords'           => (string)($lead['coords'] ?? ''),
        'remarks'          => (string)($lead['remarks'] ?? ''),
        'notes'            => (string)($lead['notes'] ?? ''),
        'tms_status'       => strtoupper((string)($lead['tms_status'] ?? 'Belum Input')) === 'SUDAH INPUT' ? 'SUDAH INPUT' : '',
    ];
}

function gsheet_push_lead_event(PDO $pdo, string $op, array $leadRow, ?array $prevKey = null): array
{
    if (!gsheet_push_configured()) {
        return ['sent' => false, 'reason' => 'not_configured'];
    }
    $agentId = (int)($leadRow['agent_id'] ?? 0);
    if ($agentId <= 0) {
        return ['sent' => false, 'reason' => 'invalid_agent'];
    }
    try {
        $st = $pdo->prepare('SELECT username, full_name, gsheet_url FROM users WHERE id = :id LIMIT 1');
        $st->execute([':id' => $agentId]);
        $ag = $st->fetch();
        if (!$ag) {
            return ['sent' => false, 'reason' => 'agent_not_found'];
        }
        $gid = extract_gsheet_gid((string)($ag['gsheet_url'] ?? ''));
        if ($gid === null) {
            return ['sent' => false, 'reason' => 'no_agent_gsheet'];
        }
        $payload = [
            'action'         => $op === 'delete' ? 'delete' : 'upsert',
            'gid'            => $gid,
            'agent_username' => (string)$ag['username'],
            'row'            => gsheet_row_payload_from_lead($leadRow),
        ];
        if (is_array($prevKey)) {
            $payload['prev_lead_date'] = (string)($prevKey['lead_date'] ?? '');
            $payload['prev_phone'] = (string)($prevKey['phone_normalized'] ?? '');
        }
        return gsheet_send_payload($payload, 6);
    } catch (Throwable $e) {
        return ['sent' => false, 'reason' => 'exception', 'error' => $e->getMessage()];
    }
}

function gsheet_push_bulk_agent(PDO $pdo, int $agentId, string $filterMonth = '', bool $hasTms = true): array
{
    if (!gsheet_push_configured()) {
        return ['sent' => false, 'reason' => 'not_configured', 'message' => 'GSHEET_WEBHOOK_URL / GSHEET_WEBHOOK_SECRET belum dikonfigurasi di secrets.php.'];
    }
    $stA = $pdo->prepare('SELECT id, username, full_name, gsheet_url FROM users WHERE id = :id LIMIT 1');
    $stA->execute([':id' => $agentId]);
    $ag = $stA->fetch();
    if (!$ag) {
        return ['sent' => false, 'reason' => 'agent_not_found', 'message' => 'Staff tidak ditemukan.'];
    }
    $gid = extract_gsheet_gid((string)($ag['gsheet_url'] ?? ''));
    if ($gid === null) {
        return ['sent' => false, 'reason' => 'no_agent_gsheet', 'message' => 'Link Google Sheet staff belum memiliki gid=.'];
    }

    $tmsCol = $hasTms ? 'tms_status' : "'Belum Input' AS tms_status";
    if (preg_match('/^\d{4}-\d{2}$/', $filterMonth)) {
        $st = $pdo->prepare("SELECT lead_date, customer_name, phone_normalized, alamat_lengkap, coords, remarks, notes, {$tmsCol} FROM qiscus_leads WHERE agent_id = :aid AND lead_date LIKE :dp ORDER BY lead_date ASC, id ASC");
        $st->execute([':aid' => $agentId, ':dp' => $filterMonth . '-%']);
    } else {
        $st = $pdo->prepare("SELECT lead_date, customer_name, phone_normalized, alamat_lengkap, coords, remarks, notes, {$tmsCol} FROM qiscus_leads WHERE agent_id = :aid ORDER BY lead_date ASC, id ASC");
        $st->execute([':aid' => $agentId]);
    }
    $allRows = $st->fetchAll();
    if (empty($allRows)) {
        return ['sent' => true, 'data' => ['inserted' => 0, 'updated' => 0, 'unchanged' => 0], 'message' => 'Tidak ada baris di sistem untuk dikirim.'];
    }

    $chunks = array_chunk($allRows, 200);
    $totIns = 0; $totUpd = 0; $totUnch = 0;
    foreach ($chunks as $chunk) {
        $mapped = array_map('gsheet_row_payload_from_lead', $chunk);
        $res = gsheet_send_payload([
            'action'         => 'upsert_bulk',
            'gid'            => $gid,
            'agent_username' => (string)$ag['username'],
            'rows'           => $mapped,
        ], 30);
        if (empty($res['sent'])) {
            return [
                'sent'    => false,
                'reason'  => $res['reason'] ?? 'remote_error',
                'message' => 'Gagal push ke Google Sheet: ' . ($res['error'] ?? $res['reason'] ?? 'unknown'),
            ];
        }
        $d = is_array($res['data'] ?? null) ? $res['data'] : [];
        $totIns += (int)($d['inserted'] ?? 0);
        $totUpd += (int)($d['updated'] ?? 0);
        $totUnch += (int)($d['unchanged'] ?? 0);
    }

    return [
        'sent'    => true,
        'data'    => ['inserted' => $totIns, 'updated' => $totUpd, 'unchanged' => $totUnch, 'total_sent' => count($allRows)],
        'message' => "Push ke GSheet {$ag['full_name']} selesai: +{$totIns} baru, {$totUpd} update, {$totUnch} tetap.",
    ];
}
