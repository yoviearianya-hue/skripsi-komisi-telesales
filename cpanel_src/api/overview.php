<?php
/**
 * /api/overview.php
 * Data Menu 1: Overview Funnel KPI, 3 Highlight Sub-Reason, & Data Grafik Chart.js
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/remarks.php';
require_once __DIR__ . '/../lib/komisi_service.php';

$u = require_api_auth();
$pdo = db_require();

$filterMode = (($_GET['filter_mode'] ?? 'month') === 'range') ? 'range' : 'month';
$month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : current_month_wib();
$dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date_from'] ?? '')) ? (string)$_GET['date_from'] : ($month . '-01');
$dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date_to'] ?? '')) ? (string)$_GET['date_to'] : today_wib();

$mExpr = db_month_expr('q.lead_date');
$where = [];
$bind = [];
if ($filterMode === 'range') {
    $where[] = 'q.lead_date BETWEEN :df AND :dt';
    $bind[':df'] = $dateFrom;
    $bind[':dt'] = $dateTo;
} else {
    $where[] = "{$mExpr} = :pm";
    $bind[':pm'] = $month;
}

if ($u['role'] !== 'admin' && !empty($u['user_id'])) {
    $where[] = 'q.agent_id = :aid';
    $bind[':aid'] = (int)$u['user_id'];
}

$sql = "SELECT q.lead_date, q.agent_id, q.remarks, q.sub_reason, u.full_name AS agent_name, u.initials
        FROM qiscus_leads q
        JOIN users u ON u.id = q.agent_id
        WHERE " . implode(' AND ', $where) . '
        ORDER BY q.lead_date ASC';
$st = $pdo->prepare($sql);
$st->execute($bind);
$rows = $st->fetchAll();

$kpi = [
    'total_leads'   => count($rows),
    'pipeline'      => 0,
    'conversion'    => 0,
    'non_qualified' => 0,
    'loss_cem'      => 0,
];
$highlights = [
    'fat_full'       => 0,
    'call_again'     => 0,
    'invalid_number' => 0,
];
$remarksCounts = array_fill_keys(array_keys(REMARKS_TAXONOMY), 0);
$agentFunnel = [];
$trendLeads = [];

foreach ($rows as $r) {
    $rem = (string)$r['remarks'];
    $sub = (string)$r['sub_reason'];
    $aid = (int)$r['agent_id'];
    $ld = (string)$r['lead_date'];

    $cat = REMARKS_TAXONOMY[$rem]['category'] ?? 'non_qualified';
    if (isset($kpi[$cat])) {
        $kpi[$cat]++;
    }
    if (isset($remarksCounts[$rem])) {
        $remarksCounts[$rem]++;
    }
    if ($sub === 'FAT Full') {
        $highlights['fat_full']++;
    } elseif (str_starts_with($sub, 'Call Again')) {
        $highlights['call_again']++;
    } elseif (str_starts_with($sub, 'Invalid Number')) {
        $highlights['invalid_number']++;
    }

    if (!isset($agentFunnel[$aid])) {
        $agentFunnel[$aid] = [
            'agent_id'      => $aid,
            'agent_name'    => (string)$r['agent_name'],
            'pipeline'      => 0,
            'conversion'    => 0,
            'non_qualified' => 0,
            'loss_cem'      => 0,
            'total'         => 0,
        ];
    }
    $agentFunnel[$aid][$cat]++;
    $agentFunnel[$aid]['total']++;

    $trendLeads[$ld] = ($trendLeads[$ld] ?? 0) + 1;
}

// Data SA harian untuk grafik Tren Lead vs SA Harian
$saMExpr = db_month_expr('active_date');
$saWhere = ['active_date IS NOT NULL'];
$saBind = [];
if ($filterMode === 'range') {
    $saWhere[] = 'active_date BETWEEN :df AND :dt';
    $saBind[':df'] = $dateFrom;
    $saBind[':dt'] = $dateTo;
} else {
    $saWhere[] = "{$saMExpr} = :pm";
    $saBind[':pm'] = $month;
}
if ($u['role'] !== 'admin' && !empty($u['user_id'])) {
    $saWhere[] = 'agent_id = :aid';
    $saBind[':aid'] = (int)$u['user_id'];
}
$stSa = $pdo->prepare('SELECT active_date, status FROM sales_active WHERE ' . implode(' AND ', $saWhere));
$stSa->execute($saBind);
$trendSa = [];
foreach ($stSa->fetchAll() as $sr) {
    if (!apakah_status_aktif_sa((string)($sr['status'] ?? ''))) {
        continue;
    }
    $ad = (string)$sr['active_date'];
    $trendSa[$ad] = ($trendSa[$ad] ?? 0) + 1;
}

$allDates = array_values(array_unique(array_merge(array_keys($trendLeads), array_keys($trendSa))));
sort($allDates);
$trendSeries = [];
foreach ($allDates as $dt) {
    $trendSeries[] = [
        'date'  => $dt,
        'leads' => (int)($trendLeads[$dt] ?? 0),
        'sa'    => (int)($trendSa[$dt] ?? 0),
    ];
}

$agentList = array_values($agentFunnel);
usort($agentList, static fn($a, $b) => $b['total'] <=> $a['total']);
$lastSaUpload = $pdo->query('SELECT MAX(uploaded_at) FROM upload_batches')->fetchColumn();

json_response(true, [
    'filter'             => ['mode' => $filterMode, 'month' => $month, 'date_from' => $dateFrom, 'date_to' => $dateTo],
    'kpi'                => $kpi,
    'highlights'         => $highlights,
    'remarks_breakdown'  => $remarksCounts,
    'agent_funnel'       => $agentList,
    'daily_trend'        => $trendSeries,
    'last_sa_upload_wib' => $lastSaUpload ?: null,
]);
