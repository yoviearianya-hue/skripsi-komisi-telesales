<?php
/**
 * /api/rekap_remarks.php
 * Laporan Resmi Bulanan: REKAP REMARKS 1 BULAN (Sumber Google Sheet gid=972519136)
 * - GET              : Admin melihat SEMUA staff + TOTAL tim; Staff HANYA melihat baris namanya sendiri!
 * - POST action=sync : Admin menarik & upsert data terbaru langsung dari tab gid=972519136
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/lead_sync_helpers.php';

$u = require_api_auth();
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

const REKAP_REMARKS_GID = '972519136';
const REKAP_REMARKS_SHEET_ID = '1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM';
const REKAP_REMARKS_URL = 'https://docs.google.com/spreadsheets/d/1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM/edit?gid=972519136#gid=972519136';

function ensure_rekap_remarks_table(PDO $pdo): void
{
    if (db_driver() === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS rekap_remarks_monthly (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                period_month TEXT NOT NULL,
                month_label TEXT NOT NULL,
                agent_name_raw TEXT NOT NULL,
                agent_key_norm TEXT NOT NULL,
                user_id INTEGER NULL,
                nbp INTEGER NOT NULL DEFAULT 0,
                cover INTEGER NOT NULL DEFAULT 0,
                uncoverage INTEGER NOT NULL DEFAULT 0,
                active INTEGER NOT NULL DEFAULT 0,
                thinking INTEGER NOT NULL DEFAULT 0,
                paid INTEGER NOT NULL DEFAULT 0,
                not_interest INTEGER NOT NULL DEFAULT 0,
                already_active INTEGER NOT NULL DEFAULT 0,
                complaint INTEGER NOT NULL DEFAULT 0,
                refund INTEGER NOT NULL DEFAULT 0,
                cancel_cnt INTEGER NOT NULL DEFAULT 0,
                kosong INTEGER NOT NULL DEFAULT 0,
                total INTEGER NOT NULL DEFAULT 0,
                pct_remarks TEXT NOT NULL DEFAULT '0,0%',
                synced_at TEXT NOT NULL,
                UNIQUE(period_month, agent_key_norm)
            )
        ");
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `rekap_remarks_monthly` (
          `id` INT(11) NOT NULL AUTO_INCREMENT,
          `period_month` VARCHAR(7) NOT NULL,
          `month_label` VARCHAR(40) NOT NULL,
          `agent_name_raw` VARCHAR(120) NOT NULL,
          `agent_key_norm` VARCHAR(120) NOT NULL,
          `user_id` INT(11) NULL,
          `nbp` INT(11) NOT NULL DEFAULT 0,
          `cover` INT(11) NOT NULL DEFAULT 0,
          `uncoverage` INT(11) NOT NULL DEFAULT 0,
          `active` INT(11) NOT NULL DEFAULT 0,
          `thinking` INT(11) NOT NULL DEFAULT 0,
          `paid` INT(11) NOT NULL DEFAULT 0,
          `not_interest` INT(11) NOT NULL DEFAULT 0,
          `already_active` INT(11) NOT NULL DEFAULT 0,
          `complaint` INT(11) NOT NULL DEFAULT 0,
          `refund` INT(11) NOT NULL DEFAULT 0,
          `cancel_cnt` INT(11) NOT NULL DEFAULT 0,
          `kosong` INT(11) NOT NULL DEFAULT 0,
          `total` INT(11) NOT NULL DEFAULT 0,
          `pct_remarks` VARCHAR(20) NOT NULL DEFAULT '0,0%',
          `synced_at` DATETIME NOT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uk_rekap_month_agent` (`period_month`, `agent_key_norm`),
          KEY `idx_rekap_user_month` (`user_id`, `period_month`),
          KEY `idx_rekap_month` (`period_month`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function rekap_norm_name(string $s): string
{
    $up = strtoupper(trim(preg_replace('/\s+/', ' ', $s) ?: ''));
    $up = str_replace('NAFFA', 'NAFA', $up);
    return $up;
}

function rekap_parse_int($val): int
{
    $digits = preg_replace('/[^0-9\-]/', '', trim((string)($val ?? ''))) ?? '';
    return ($digits !== '' && is_numeric($digits)) ? (int)$digits : 0;
}

function rekap_match_user_id(string $agentNameRaw, array $userLookup): ?int
{
    $norm = rekap_norm_name($agentNameRaw);
    if (isset($userLookup['exact'][$norm])) {
        return $userLookup['exact'][$norm];
    }
    // Cocokkan awalan nama (mis. "YAYANG ARDI" -> "YAYANG ARDI PURNAMA")
    foreach ($userLookup['list'] as $uItem) {
        if ($norm !== '' && (str_starts_with($uItem['norm_name'], $norm . ' ') || str_starts_with($norm, $uItem['norm_name'] . ' '))) {
            return $uItem['id'];
        }
    }
    return null;
}

function rekap_parse_sheet_csv(string $csvBody, array $userLookup): array
{
    $monthMap = [
        'JANUARI' => '01', 'JANUARY' => '01',
        'FEBRUARI' => '02', 'FEBRUARY' => '02',
        'MARET' => '03', 'MARCH' => '03',
        'APRIL' => '04',
        'MEI' => '05', 'MAY' => '05',
        'JUNI' => '06', 'JUNE' => '06',
        'JULI' => '07', 'JULY' => '07',
        'AGUSTUS' => '08', 'AUGUST' => '08',
        'SEPTEMBER' => '09',
        'OKTOBER' => '10', 'OCTOBER' => '10',
        'NOVEMBER' => '11',
        'DESEMBER' => '12', 'DECEMBER' => '12',
    ];

    $csvBody = preg_replace('/^\xEF\xBB\xBF/', '', $csvBody) ?: $csvBody;
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, $csvBody);
    rewind($fp);

    $curMonth = '';
    $curLabel = '';
    $inTable = false;
    $colIdx = [];
    $parsed = [];

    while (($row = fgetcsv($fp)) !== false) {
        $first = trim((string)($row[0] ?? ''));
        $firstUp = strtoupper(preg_replace('/\s+/', ' ', $first) ?: '');

        // Deteksi header bulan: "BULAN JANUARI 2026"
        if (preg_match('/^BULAN\s+([A-Z]+)\s+(\d{4})$/', $firstUp, $m) && isset($monthMap[$m[1]])) {
            $curMonth = $m[2] . '-' . $monthMap[$m[1]];
            $curLabel = $firstUp;
            $inTable = false;
            $colIdx = [];
            continue;
        }
        // Deteksi baris header kolom tabel
        if ($curMonth !== '' && $firstUp === 'AGENT') {
            $colIdx = [];
            foreach ($row as $idx => $h) {
                $hk = strtoupper(trim(preg_replace('/\s+/', ' ', (string)$h) ?: ''));
                if ($hk !== '') $colIdx[$hk] = $idx;
            }
            $inTable = true;
            continue;
        }
        if (!$inTable || $curMonth === '') {
            continue;
        }
        if ($first === '' || $firstUp === 'TOTAL') {
            if ($firstUp === 'TOTAL') {
                $inTable = false;
            }
            continue;
        }

        $g = static fn(string $col) => isset($colIdx[$col], $row[$colIdx[$col]]) ? $row[$colIdx[$col]] : 0;
        $agentKeyNorm = rekap_norm_name($first);
        $parsed[] = [
            'period_month'   => $curMonth,
            'month_label'    => $curLabel,
            'agent_name_raw' => $first,
            'agent_key_norm' => $agentKeyNorm,
            'user_id'        => rekap_match_user_id($first, $userLookup),
            'nbp'            => rekap_parse_int($g('NBP')),
            'cover'          => rekap_parse_int($g('COVER')),
            'uncoverage'     => rekap_parse_int($g('UNCOVERAGE')),
            'active'         => rekap_parse_int($g('ACTIVE')),
            'thinking'       => rekap_parse_int($g('THINKING')),
            'paid'           => rekap_parse_int($g('PAID')),
            'not_interest'   => rekap_parse_int($g('NOT INTEREST')),
            'already_active' => rekap_parse_int($g('ALREADY ACTIVE')),
            'complaint'      => rekap_parse_int($g('COMPLAINT')),
            'refund'         => rekap_parse_int($g('REFUND')),
            'cancel_cnt'     => rekap_parse_int($g('CANCEL')),
            'kosong'         => rekap_parse_int($g('(KOSONG)')),
            'total'          => rekap_parse_int($g('TOTAL')),
            'pct_remarks'    => trim((string)($g('% REMARKS') ?: '0,0%')),
        ];
    }
    fclose($fp);
    return $parsed;
}

function rekap_upsert_rows(PDO $pdo, array $rows): int
{
    $now = now_wib();
    if (db_driver() === 'sqlite') {
        $sql = 'INSERT INTO rekap_remarks_monthly
                    (period_month, month_label, agent_name_raw, agent_key_norm, user_id, nbp, cover, uncoverage,
                     active, thinking, paid, not_interest, already_active, complaint, refund, cancel_cnt, kosong, total, pct_remarks, synced_at)
                VALUES
                    (:pm, :ml, :anr, :akn, :uid, :nbp, :cov, :unc, :act, :thk, :paid, :ni, :aa, :cmp, :ref, :can, :kos, :tot, :pct, :sat)
                ON CONFLICT(period_month, agent_key_norm) DO UPDATE SET
                    month_label = excluded.month_label, agent_name_raw = excluded.agent_name_raw, user_id = excluded.user_id,
                    nbp = excluded.nbp, cover = excluded.cover, uncoverage = excluded.uncoverage, active = excluded.active,
                    thinking = excluded.thinking, paid = excluded.paid, not_interest = excluded.not_interest,
                    already_active = excluded.already_active, complaint = excluded.complaint, refund = excluded.refund,
                    cancel_cnt = excluded.cancel_cnt, kosong = excluded.kosong, total = excluded.total,
                    pct_remarks = excluded.pct_remarks, synced_at = excluded.synced_at';
    } else {
        $sql = 'INSERT INTO rekap_remarks_monthly
                    (period_month, month_label, agent_name_raw, agent_key_norm, user_id, nbp, cover, uncoverage,
                     active, thinking, paid, not_interest, already_active, complaint, refund, cancel_cnt, kosong, total, pct_remarks, synced_at)
                VALUES
                    (:pm, :ml, :anr, :akn, :uid, :nbp, :cov, :unc, :act, :thk, :paid, :ni, :aa, :cmp, :ref, :can, :kos, :tot, :pct, :sat)
                ON DUPLICATE KEY UPDATE
                    month_label = VALUES(month_label), agent_name_raw = VALUES(agent_name_raw), user_id = VALUES(user_id),
                    nbp = VALUES(nbp), cover = VALUES(cover), uncoverage = VALUES(uncoverage), active = VALUES(active),
                    thinking = VALUES(thinking), paid = VALUES(paid), not_interest = VALUES(not_interest),
                    already_active = VALUES(already_active), complaint = VALUES(complaint), refund = VALUES(refund),
                    cancel_cnt = VALUES(cancel_cnt), kosong = VALUES(kosong), total = VALUES(total),
                    pct_remarks = VALUES(pct_remarks), synced_at = VALUES(synced_at)';
    }
    $st = $pdo->prepare($sql);
    foreach ($rows as $r) {
        $st->execute([
            ':pm' => $r['period_month'], ':ml' => $r['month_label'], ':anr' => $r['agent_name_raw'],
            ':akn' => $r['agent_key_norm'], ':uid' => $r['user_id'], ':nbp' => $r['nbp'],
            ':cov' => $r['cover'], ':unc' => $r['uncoverage'], ':act' => $r['active'],
            ':thk' => $r['thinking'], ':paid' => $r['paid'], ':ni' => $r['not_interest'],
            ':aa' => $r['already_active'], ':cmp' => $r['complaint'], ':ref' => $r['refund'],
            ':can' => $r['cancel_cnt'], ':kos' => $r['kosong'], ':tot' => $r['total'],
            ':pct' => $r['pct_remarks'], ':sat' => $now,
        ]);
    }
    return count($rows);
}

ensure_rekap_remarks_table($pdo);

if ($method === 'POST') {
    if ($u['role'] !== 'admin') {
        json_response(false, null, 'Hanya Admin yang dapat melakukan sinkronisasi Rekap Remarks Bulanan.', ['auth' => 'forbidden'], 403);
    }
    $body = read_json_input();
    require_csrf_api($body);
    $action = strtolower(trim((string)($body['action'] ?? 'sync')));
    if ($action !== 'sync' && $action !== 'import_csv') {
        json_response(false, null, 'Action tidak dikenali.', [], 422);
    }

    $csvBody = '';
    if ($action === 'import_csv') {
        $csvBody = (string)($body['csv_text'] ?? '');
        if (trim($csvBody) === '') {
            json_response(false, null, 'Konten CSV kosong.', [], 422);
        }
    } else {
        if (!function_exists('curl_init')) {
            json_response(false, null, 'Ekstensi PHP cURL tidak aktif di server.', [], 500);
        }
        $exportUrl = 'https://docs.google.com/spreadsheets/d/' . REKAP_REMARKS_SHEET_ID . '/export?format=csv&gid=' . REKAP_REMARKS_GID;
        $ch = curl_init($exportUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_USERAGENT      => 'AlfaWolfSquad-RekapRemarks/1.0',
        ]);
        $rawResp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        $curlErr = curl_error($ch);
        curl_close($ch);
        if ($rawResp === false || $curlErr !== '') {
            json_response(false, null, "Gagal menghubungi Google Sheets: {$curlErr}", [], 502);
        }
        if ($httpCode === 401 || $httpCode === 403 || str_contains($ctype, 'text/html')) {
            json_response(false, null, "Google Sheet Rekap Remarks tidak dapat diakses publik (HTTP {$httpCode}). Pastikan izin Viewer aktif.", [], 422);
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            json_response(false, null, "Google Sheet mengembalikan HTTP {$httpCode}.", [], 502);
        }
        $csvBody = (string)$rawResp;
    }

    // Bangun lookup users (mencakup semua staff aktif maupun arsip seperti naffa agar histori tetap tertaut)
    $allUsers = $pdo->query("SELECT id, username, full_name, agent_key FROM users WHERE role = 'staff'")->fetchAll();
    $userLookup = ['exact' => [], 'list' => []];
    foreach ($allUsers as $ur) {
        $uid = (int)$ur['id'];
        $nFull = rekap_norm_name((string)$ur['full_name']);
        $nKey = rekap_norm_name((string)($ur['agent_key'] ?? ''));
        if ($nFull !== '') {
            $userLookup['exact'][$nFull] = $uid;
            $userLookup['list'][] = ['id' => $uid, 'norm_name' => $nFull];
        }
        if ($nKey !== '') {
            $userLookup['exact'][$nKey] = $uid;
        }
    }

    $parsed = rekap_parse_sheet_csv($csvBody, $userLookup);
    if (empty($parsed)) {
        json_response(false, null, 'Tidak ada blok BULAN ... 2026 yang terbaca dari tab Rekap Remarks.', [], 422);
    }

    $pdo->beginTransaction();
    try {
        $savedCount = rekap_upsert_rows($pdo, $parsed);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(false, null, 'Gagal menyimpan Rekap Remarks: ' . $e->getMessage(), [], 500);
    }

    $months = array_values(array_unique(array_column($parsed, 'period_month')));
    sort($months);
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'REKAP_REMARKS_SYNC', 'rekap_remarks_monthly', REKAP_REMARKS_GID, [
        'rows_saved' => $savedCount,
        'months'     => $months,
    ]);
    json_response(true, ['rows_saved' => $savedCount, 'months' => $months], "Rekap Remarks 1 Bulan berhasil disinkronkan ({$savedCount} baris, " . count($months) . ' bulan).');
}

if ($method !== 'GET') {
    json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
}

$periodMonth = trim((string)($_GET['period_month'] ?? 'all'));
if ($periodMonth !== 'all' && !preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
    $periodMonth = 'all';
}

$monthsRows = $pdo->query('SELECT DISTINCT period_month FROM rekap_remarks_monthly ORDER BY period_month DESC')->fetchAll();
$availableMonths = array_column($monthsRows, 'period_month');
$lastSync = $pdo->query('SELECT MAX(synced_at) FROM rekap_remarks_monthly')->fetchColumn() ?: null;

$where = [];
$bind = [];
if ($periodMonth !== 'all') {
    $where[] = 'r.period_month = :pm';
    $bind[':pm'] = $periodMonth;
}

// RBAC KETAT: Staff HANYA boleh melihat data dirinya sendiri!
if ($u['role'] !== 'admin') {
    $selfUid = (int)($u['user_id'] ?? 0);
    $selfNorm = rekap_norm_name((string)($u['full_name'] ?? ''));
    $selfKey = rekap_norm_name((string)($u['agent_key'] ?? ''));
    $where[] = '(r.user_id = :self_uid OR r.agent_key_norm = :self_norm OR (:self_key <> \'\' AND r.agent_key_norm = :self_key2))';
    $bind[':self_uid'] = $selfUid;
    $bind[':self_norm'] = $selfNorm;
    $bind[':self_key'] = $selfKey;
    $bind[':self_key2'] = $selfKey;
}

$sql = 'SELECT r.*, u.username AS linked_username, u.full_name AS linked_full_name
        FROM rekap_remarks_monthly r
        LEFT JOIN users u ON u.id = r.user_id'
    . (!empty($where) ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY r.period_month DESC, r.agent_name_raw ASC';
$st = $pdo->prepare($sql);
$st->execute($bind);
$rows = $st->fetchAll();

// Hitung totals (hanya untuk cakupan baris yang diizinkan — bagi Staff hanya total miliknya sendiri!)
$cols = ['nbp', 'cover', 'uncoverage', 'active', 'thinking', 'paid', 'not_interest', 'already_active', 'complaint', 'refund', 'cancel_cnt', 'kosong', 'total'];
$totals = array_fill_keys($cols, 0);
foreach ($rows as $row) {
    foreach ($cols as $c) {
        $totals[$c] += (int)($row[$c] ?? 0);
    }
}

json_response(true, [
    'source_url'       => REKAP_REMARKS_URL,
    'gid'              => REKAP_REMARKS_GID,
    'scope'            => $u['role'] === 'admin' ? 'all_staff' : 'self_only',
    'period_month'     => $periodMonth,
    'available_months' => $availableMonths,
    'last_synced_wib'  => $lastSync,
    'rows'             => $rows,
    'totals'           => $totals,
]);
