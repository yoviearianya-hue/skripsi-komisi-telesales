<?php
/**
 * /api/progres.php
 * Menu 4: Matriks 12 Staff x 11 Remarks, 3 Highlight Bottleneck, & Auto-Match PAID/ACTIVE vs sales_active
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/remarks.php';

$u = require_api_auth();
$pdo = db_require();

$filterMode = (($_GET['filter_mode'] ?? 'month') === 'range') ? 'range' : 'month';
$month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : current_month_wib();
$dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date_from'] ?? '')) ? (string)$_GET['date_from'] : ($month . '-01');
$dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date_to'] ?? '')) ? (string)$_GET['date_to'] : today_wib();

$where = [];
$bind = [];
if ($filterMode === 'range') {
    $where[] = 'q.lead_date BETWEEN :df AND :dt';
    $bind[':df'] = $dateFrom;
    $bind[':dt'] = $dateTo;
} else {
    $where[] = db_month_expr('q.lead_date') . ' = :pm';
    $bind[':pm'] = $month;
}
if ($u['role'] !== 'admin' && !empty($u['user_id'])) {
    $where[] = 'q.agent_id = :self_aid';
    $bind[':self_aid'] = (int)$u['user_id'];
}

$st = $pdo->prepare('SELECT q.*, u.full_name AS agent_name FROM qiscus_leads q JOIN users u ON u.id = q.agent_id WHERE ' . implode(' AND ', $where) . ' ORDER BY q.created_at_wib DESC');
$st->execute($bind);
$leads = $st->fetchAll();

// Daftar Staff
if ($u['role'] === 'admin') {
    $staffRows = $pdo->query("SELECT id, username, full_name, initials FROM users WHERE role = 'staff' AND is_active = 1 ORDER BY id ASC")->fetchAll();
} else {
    $stS = $pdo->prepare('SELECT id, username, full_name, initials FROM users WHERE id = :id LIMIT 1');
    $stS->execute([':id' => (int)($u['user_id'] ?? 0)]);
    $staffRows = $stS->fetchAll();
}

$remarksKeys = array_keys(REMARKS_TAXONOMY);
$matrix = [];
foreach ($staffRows as $sr) {
    $counts = array_fill_keys($remarksKeys, 0);
    $matrix[(int)$sr['id']] = [
        'user_id'   => (int)$sr['id'],
        'username'  => (string)$sr['username'],
        'full_name' => (string)$sr['full_name'],
        'initials'  => (string)$sr['initials'],
        'counts'    => $counts,
        'total'     => 0,
    ];
}

$bottlenecks = ['fat_full' => 0, 'call_again' => 0, 'invalid_number' => 0];
$convLeads = [];
$phonesToCheck = [];

foreach ($leads as $l) {
    $aid = (int)$l['agent_id'];
    $rem = (string)$l['remarks'];
    $sub = (string)$l['sub_reason'];
    if (isset($matrix[$aid]) && isset($matrix[$aid]['counts'][$rem])) {
        $matrix[$aid]['counts'][$rem]++;
        $matrix[$aid]['total']++;
    }
    if ($sub === 'FAT Full') $bottlenecks['fat_full']++;
    elseif (str_starts_with($sub, 'Call Again')) $bottlenecks['call_again']++;
    elseif (str_starts_with($sub, 'Invalid Number')) $bottlenecks['invalid_number']++;

    if ($rem === 'PAID' || $rem === 'ACTIVE') {
        $convLeads[] = $l;
        if (!empty($l['phone_normalized'])) {
            $phonesToCheck[(string)$l['phone_normalized']] = true;
        }
    }
}

$saByPhone = [];
if (!empty($phonesToCheck)) {
    foreach (array_chunk(array_keys($phonesToCheck), 500) as $phoneChunk) {
        $phMarks = implode(',', array_fill(0, count($phoneChunk), '?'));
        $stSa = $pdo->prepare("SELECT * FROM sales_active WHERE phone_normalized IN ({$phMarks}) ORDER BY updated_at DESC");
        $stSa->execute($phoneChunk);
        foreach ($stSa->fetchAll() as $sa) {
            $p = (string)$sa['phone_normalized'];
            if (!isset($saByPhone[$p])) {
                $saByPhone[$p] = $sa;
            }
        }
    }
}

$autoMatch = [];
$matchedCount = 0;
foreach ($convLeads as $cl) {
    $p = (string)$cl['phone_normalized'];
    $match = $saByPhone[$p] ?? null;
    if ($match) {
        $matchedCount++;
    }
    $autoMatch[] = [
        'lead_id'          => (int)$cl['id'],
        'lead_code'        => $cl['lead_code'],
        'lead_date'        => $cl['lead_date'],
        'agent_name'       => $cl['agent_name'],
        'customer_name'    => $cl['customer_name'],
        'phone_normalized' => $p,
        'remarks'          => $cl['remarks'],
        'sub_reason'       => $cl['sub_reason'],
        'match_status'     => $match ? 'MATCHED' : 'UNMATCHED',
        'sa_order_id'      => $match['order_id'] ?? null,
        'sa_package_name'  => $match['package_name'] ?? null,
        'sa_status'        => $match['status'] ?? null,
        'sa_paid_date'     => $match['paid_date'] ?? null,
        'sa_active_date'   => $match['active_date'] ?? null,
        'sa_net_amount'    => $match ? (float)$match['net_amount'] : null,
    ];
}

$totalsRow = array_fill_keys($remarksKeys, 0);
$grandTotal = 0;
foreach ($matrix as $m) {
    foreach ($remarksKeys as $rk) {
        $totalsRow[$rk] += $m['counts'][$rk];
    }
    $grandTotal += $m['total'];
}

json_response(true, [
    'remarks_columns' => $remarksKeys,
    'staff_matrix'    => array_values($matrix),
    'matrix_totals'   => ['counts' => $totalsRow, 'total' => $grandTotal],
    'bottlenecks'     => $bottlenecks,
    'auto_match'      => [
        'total_conversion_leads' => count($autoMatch),
        'matched'                => $matchedCount,
        'unmatched'              => count($autoMatch) - $matchedCount,
        'rows'                   => $autoMatch,
    ],
]);
