<?php
/**
 * Service SA & Komisi Terpadu
 * Mempertahankan 100% rumus asli perhitungan SA, PPN, normalisasi Revenue FP,
 * tiering komisi resmi (`index.php` / `engine.php`), serta shortfall harian/mingguan,
 * sambil mendukung konfigurasi dinamis per periode (`commission_configs`) & penguncian periode.
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../engine.php';

function ambil_commission_config(PDO $pdo, string $periodMonth): array
{
    $st = $pdo->prepare('SELECT * FROM commission_configs WHERE period_month = :pm LIMIT 1');
    $st->execute([':pm' => $periodMonth]);
    $cfg = $st->fetch();
    if ($cfg) {
        return $cfg;
    }
    $stLast = $pdo->query('SELECT * FROM commission_configs ORDER BY period_month DESC LIMIT 1');
    $last = $stLast ? $stLast->fetch() : null;
    if ($last) {
        $last['period_month'] = $periodMonth;
        $last['is_locked'] = 0;
        return $last;
    }
    return [
        'period_month'   => $periodMonth,
        'ppn_percent'    => 11.00,
        'target_reguler' => 50,
        'target_tahunan' => 5,
        'tier_1_rate'    => 35.00,
        'tier_2_rate'    => 20.00,
        'tier_mode'      => 'official_fp',
        'is_locked'      => 0,
        'updated_by'     => null,
        'updated_at'     => now_wib(),
    ];
}

function cek_periode_terkunci(PDO $pdo, string $periodMonth): bool
{
    $st = $pdo->prepare('SELECT is_locked FROM commission_configs WHERE period_month = :pm LIMIT 1');
    $st->execute([':pm' => $periodMonth]);
    return (int)$st->fetchColumn() === 1;
}

function deteksi_package_type(string $packageName): string
{
    $up = u_upper(trim($packageName));
    if ($up === '') {
        return 'Monthly';
    }
    if (str_contains($up, '3 MONTH') || str_contains($up, '3MONTH') || str_contains($up, 'TRIWULAN')) {
        return '3 Monthly';
    }
    if (str_contains($up, 'SEMESTER')) {
        return 'Semesterly';
    }
    if (str_contains($up, 'YEAR') || str_contains($up, 'TAHUN')) {
        return 'Yearly';
    }
    return 'Monthly';
}

function hitung_rekap_sa_komisi(PDO $pdo, array $params): array
{
    $periodMonth = (string)($params['period_month'] ?? current_month_wib());
    if (!preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
        $periodMonth = current_month_wib();
    }
    [$yrInt, $moInt] = array_map('intval', explode('-', $periodMonth));
    $totalHari = cal_days_in_month_aman($moInt, $yrInt);
    $todayNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $defaultHari = ($periodMonth === $todayNow->format('Y-m')) ? (int)$todayNow->format('j') : $totalHari;
    $hariBerjalan = isset($params['hari_berjalan']) && (int)$params['hari_berjalan'] > 0
        ? max(1, min($totalHari, (int)$params['hari_berjalan']))
        : max(1, min($totalHari, $defaultHari));

    $dateBasis = in_array((string)($params['date_basis'] ?? 'active_date'), ['active_date', 'paid_date', 'create_date'], true)
        ? (string)$params['date_basis']
        : 'active_date';
    $dateFrom = isset($params['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$params['date_from'])
        ? (string)$params['date_from']
        : null;
    $dateTo = isset($params['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$params['date_to'])
        ? (string)$params['date_to']
        : null;
    $rasioPaid = isset($params['rasio_paid']) ? max(1.0, min(2.5, (float)$params['rasio_paid'])) : 1.25;
    $staffFilterId = isset($params['staff_user_id']) ? (int)$params['staff_user_id'] : 0;

    $cfg = ambil_commission_config($pdo, $periodMonth);
    $ppnPct = (float)$cfg['ppn_percent'];
    $ppnFactor = 1.0 + ($ppnPct / 100.0);
    $defTargetReg = (int)$cfg['target_reguler'];
    $defTargetYr  = (int)$cfg['target_tahunan'];
    $tierMode = (string)($cfg['tier_mode'] ?? 'official_fp');
    $t1Rate = (float)$cfg['tier_1_rate'];
    $t2Rate = (float)$cfg['tier_2_rate'];

    // Ambil daftar staff resmi (12 Staff ALFA WOLF SQUAD) + target per bulan bila tersedia
    $staffRows = $pdo->query("SELECT id, username, full_name, initials, agent_key, leader_scope FROM users WHERE role = 'staff' AND is_active = 1 ORDER BY id ASC")->fetchAll();
    $targetMap = [];
    $stTgt = $pdo->prepare('SELECT * FROM agent_monthly_targets WHERE period_month = :pm');
    $stTgt->execute([':pm' => $periodMonth]);
    foreach ($stTgt->fetchAll() as $tr) {
        $targetMap[(int)$tr['agent_id']] = $tr;
    }

    // Ambil transaksi sales_active sesuai basis tanggal & filter
    $monthExpr = db_month_expr($dateBasis);
    $where = ["{$dateBasis} IS NOT NULL"];
    $bind = [];
    if ($dateFrom !== null && $dateTo !== null) {
        $where[] = "{$dateBasis} BETWEEN :dfrom AND :dto";
        $bind[':dfrom'] = $dateFrom;
        $bind[':dto'] = $dateTo;
    } else {
        $where[] = "{$monthExpr} = :pm";
        $bind[':pm'] = $periodMonth;
    }
    if ($staffFilterId > 0) {
        $where[] = 'agent_id = :aid';
        $bind[':aid'] = $staffFilterId;
    }

    $sqlSa = 'SELECT * FROM sales_active WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $dateBasis . ' DESC, order_id DESC';
    $stSa = $pdo->prepare($sqlSa);
    $stSa->execute($bind);
    $txRows = $stSa->fetchAll();

    // Siapkan agregasi per staff
    $agg = [];
    foreach ($staffRows as $sr) {
        if ($staffFilterId > 0 && (int)$sr['id'] !== $staffFilterId) {
            continue;
        }
        $uid = (int)$sr['id'];
        $tRow = $targetMap[$uid] ?? null;
        $tReg = $tRow ? (int)$tRow['target_reguler'] : $defTargetReg;
        $tYr  = $tRow ? (int)$tRow['target_yearly'] : $defTargetYr;
        $tAll = $tRow ? (int)$tRow['target_all'] : ($tReg + $tYr);
        $lvl  = $tRow ? (string)$tRow['level_name'] : ($tAll >= 55 ? 'SENIOR' : 'ASSOCIATE');
        $dNorm = $tRow ? (int)$tRow['daily_paid_norm'] : ($tAll >= 55 ? 3 : 2);

        $agg[$uid] = [
            'user_id'        => $uid,
            'username'       => (string)$sr['username'],
            'name'           => (string)$sr['full_name'],
            'initials'       => (string)$sr['initials'],
            'leader'         => (string)($sr['leader_scope'] ?? 'Yovi Arian'),
            'level'          => $lvl,
            'target_reguler' => $tReg,
            'target_yearly'  => $tYr,
            'target_all'     => $tAll,
            'daily_norm'     => $dNorm,
            'sa_count'       => 0,
            'paid_count'     => 0,
            'so_count'       => 0,
            'p_3m'           => 0,
            'p_m'            => 0,
            'p_sem'          => 0,
            'p_yr'           => 0,
            'gross_total'    => 0.0,
            'rev_fp'         => 0.0,
        ];
    }

    // Hitung jumlah SO & Paid per agent pada bulan/range berjalan juga
    $soCounts = [];
    $paidCounts = [];
    $soWhere = ($dateFrom !== null && $dateTo !== null)
        ? 'create_date BETWEEN :df AND :dt'
        : (db_month_expr('create_date') . ' = :pm');
    $stSo = $pdo->prepare("SELECT agent_id, COUNT(*) AS cnt FROM sales_active WHERE create_date IS NOT NULL AND {$soWhere} GROUP BY agent_id");
    $stSo->execute($dateFrom !== null && $dateTo !== null ? [':df' => $dateFrom, ':dt' => $dateTo] : [':pm' => $periodMonth]);
    foreach ($stSo->fetchAll() as $rSo) {
        if ($rSo['agent_id'] !== null) {
            $soCounts[(int)$rSo['agent_id']] = (int)$rSo['cnt'];
        }
    }

    $paidWhere = ($dateFrom !== null && $dateTo !== null)
        ? 'paid_date BETWEEN :df AND :dt'
        : (db_month_expr('paid_date') . ' = :pm');
    $stPd = $pdo->prepare("SELECT agent_id, COUNT(*) AS cnt FROM sales_active WHERE paid_date IS NOT NULL AND {$paidWhere} GROUP BY agent_id");
    $stPd->execute($dateFrom !== null && $dateTo !== null ? [':df' => $dateFrom, ':dt' => $dateTo] : [':pm' => $periodMonth]);
    foreach ($stPd->fetchAll() as $rPd) {
        if ($rPd['agent_id'] !== null) {
            $paidCounts[(int)$rPd['agent_id']] = (int)$rPd['cnt'];
        }
    }

    $filteredTxOut = [];
    foreach ($txRows as $tx) {
        $aid = $tx['agent_id'] !== null ? (int)$tx['agent_id'] : 0;
        $statusWo = (string)($tx['status'] ?? '');
        $isActiveSa = apakah_status_aktif_sa($statusWo);

        // Pada basis active_date, pertahankan aturan engine.php: exclude status pra-aktif (On Installation, Waiting WO, dll.)
        if ($dateBasis === 'active_date' && !$isActiveSa) {
            continue;
        }
        $filteredTxOut[] = $tx;

        if ($aid > 0 && isset($agg[$aid])) {
            $tpRaw = (string)($tx['package_type'] ?: deteksi_package_type((string)$tx['package_name']));
            $tpUp = u_upper(trim($tpRaw));
            $gross = (float)$tx['gross_amount'];
            $net = (float)$tx['net_amount'];

            // Hitung Net exc PPN bila gross tersedia, atau pakai net_amount tersimpan
            $netBase = ($gross > 0.0 && $ppnFactor > 0.0) ? ($gross / $ppnFactor) : $net;
            // Selaraskan dengan normalisasi_rev_fp_row (dinamis mengikuti ppn_percent di commission_configs):
            // 3 Monthly (/ppn/3), Semesterly (/ppn/6), Yearly (/ppn/12) sebelum dikali tiering!
            $revFpRow = normalisasi_rev_fp_row($tpRaw, $netBase, $gross > 0.0 ? $gross : ($netBase * $ppnFactor), $ppnFactor);

            $agg[$aid]['sa_count']++;
            $agg[$aid]['gross_total'] += ($gross > 0.0 ? $gross : round($netBase * $ppnFactor, 2));
            $agg[$aid]['rev_fp'] += $revFpRow;

            if ($tpUp === '3 MONTHLY' || $tpUp === '3MONTHLY') {
                $agg[$aid]['p_3m']++;
            } elseif ($tpUp === 'SEMESTERLY') {
                $agg[$aid]['p_sem']++;
            } elseif ($tpUp === 'YEARLY') {
                $agg[$aid]['p_yr']++;
            } else {
                $agg[$aid]['p_m']++;
            }
        }
    }

    $sisaHari = max(1, $totalHari - $hariBerjalan);
    $sisaMinggu = max(1, (int)ceil($sisaHari / 7.0));
    $targetPersenMtd = round_excel(($hariBerjalan / (float)max(1, $totalHari)) * 100.0);

    $agentRows = [];
    $sumSa = 0;
    $sumTarget = 0;
    $sumRevFp = 0.0;
    $sumGross = 0.0;
    $sumKomisi = 0.0;
    $sumYr = 0;

    foreach ($agg as $uid => $a) {
        $sa = (int)$a['sa_count'];
        $paid = (int)($paidCounts[$uid] ?? $sa);
        $so = (int)($soCounts[$uid] ?? $sa);
        $revFp = (float)$a['rev_fp'];
        $pYr = (int)$a['p_yr'];
        $tAll = (int)$a['target_all'];

        $gap = $sa - $tAll;
        $pct = $tAll > 0 ? round_excel(($sa / (float)$tAll) * 100.0) : 0;
        $runrate = round_excel(((float)$sa * (float)$totalHari) / (float)max(1, $hariBerjalan));
        $targetSaMtd = (int)ceil($tAll * ((float)$hariBerjalan / (float)max(1, $totalHari)));
        $kurangMtd = max(0, $targetSaMtd - $sa);
        $sisaSa = max(0, $tAll - $sa);
        $harusSaDes = $sisaSa / (float)$sisaHari;
        $harusSa = (int)ceil($harusSaDes);
        $harusPaid = max($harusSa, (int)ceil($harusSaDes * $rasioPaid));
        $harusSo = (int)ceil($harusPaid * 1.25);
        $saMgg = (int)ceil($sisaSa / (float)$sisaMinggu);
        $paidMgg = (int)ceil($saMgg * $rasioPaid);

        if ($tierMode === 'simple_target') {
            $pctFloat = ($sa >= $tAll ? $t1Rate : $t2Rate) / 100.0;
            $pctInt = (int)round($pctFloat * 100);
            $insFp = round($revFp * $pctFloat, 0);
            $insYr = 0.0;
            $kom = [
                'tier'            => $sa >= $tAll ? 'Tier 1' : 'Tier 2',
                'pct'             => $pctFloat,
                'pct_int'         => $pctInt,
                'tier_komisi'     => sprintf('%s (%d%%)', $sa >= $tAll ? 'Target Tercapai' : 'Under Target', $pctInt),
                'insentif_fp'     => $insFp,
                'insentif_yearly' => $insYr,
                'est_komisi'      => $insFp,
            ];
        } else {
            // Rumus resmi index.php / engine.php (Hitung Insentif FP)
            $kom = hitung_komisi_agen_resmi($sa, $revFp, $pYr);
        }

        $agentRows[] = [
            'user_id'        => $uid,
            'username'       => $a['username'],
            'name'           => $a['name'],
            'initials'       => $a['initials'],
            'leader'         => $a['leader'],
            'level'          => $a['level'],
            'target_all'     => $tAll,
            'target_reguler' => $a['target_reguler'],
            'target_yearly'  => $a['target_yearly'],
            'sa'             => $sa,
            'paid'           => $paid,
            'so'             => $so,
            'gap_sa'         => $gap,
            'persen'         => $pct,
            'status_mtd'     => $pct < $targetPersenMtd
                ? 'KURANG (-' . ($targetPersenMtd - $pct) . '%)'
                : 'ON-TRACK (>= ' . $targetPersenMtd . '%)',
            'is_kurang_mtd'  => $pct < $targetPersenMtd,
            'kurang_sa_mtd'  => $kurangMtd,
            'sisa_sa'        => $sisaSa,
            'harus_paid_hr'  => $harusPaid,
            'harus_sa_hr'    => $harusSa,
            'harus_so_hr'    => $harusSo,
            'harus_paid_mgg' => $paidMgg,
            'harus_sa_mgg'   => $saMgg,
            'daily_norm'     => $a['daily_norm'],
            'runrate'        => $runrate,
            'p_3m'           => $a['p_3m'],
            'p_m'            => $a['p_m'],
            'p_sem'          => $a['p_sem'],
            'p_yr'           => $pYr,
            'gross_total'    => round($a['gross_total'], 0),
            'rev_fp'         => round($revFp, 0),
            'tier_label'     => $kom['tier'],
            'pct_insentif'   => $kom['pct_int'],
            'tier_komisi'    => $kom['tier_komisi'],
            'insentif_fp'    => $kom['insentif_fp'],
            'insentif_yearly'=> $kom['insentif_yearly'],
            'est_komisi'     => $kom['est_komisi'],
        ];

        $sumSa += $sa;
        $sumTarget += $tAll;
        $sumRevFp += $revFp;
        $sumGross += (float)$a['gross_total'];
        $sumKomisi += (float)$kom['est_komisi'];
        $sumYr += $pYr;
    }

    usort($agentRows, static fn($x, $y) => [$y['persen'], $y['sa']] <=> [$x['persen'], $x['sa']]);

    $leaderKom = hitung_komisi_leader_resmi($sumSa, $sumRevFp);
    $lastUpload = $pdo->query('SELECT MAX(uploaded_at) FROM upload_batches')->fetchColumn();
    $mExprAvail = db_month_expr($dateBasis);
    $availRows = $pdo->query("SELECT DISTINCT {$mExprAvail} AS pm FROM sales_active WHERE {$dateBasis} IS NOT NULL ORDER BY pm DESC")->fetchAll(PDO::FETCH_COLUMN);
    $availableMonths = array_values(array_filter(array_map('strval', $availRows), static fn($m) => preg_match('/^\d{4}-\d{2}$/', $m)));
    $batches = $pdo->query(
        'SELECT b.*, u.full_name AS uploaded_by_name
         FROM upload_batches b
         LEFT JOIN users u ON u.id = b.uploaded_by
         ORDER BY b.uploaded_at DESC LIMIT 30'
    )->fetchAll();

    return [
        'period_month'           => $periodMonth,
        'date_basis'             => $dateBasis,
        'hari_berjalan'          => $hariBerjalan,
        'total_hari'             => $totalHari,
        'sisa_hari'              => $sisaHari,
        'target_persen_mtd'      => $targetPersenMtd,
        'config'                 => $cfg,
        'last_sa_upload_wib'     => $lastUpload ?: null,
        'available_months'       => $availableMonths,
        'latest_available_month' => $availableMonths[0] ?? null,
        'summary' => [
            'total_target_all' => $sumTarget,
            'total_sa'         => $sumSa,
            'gap_sa'           => $sumSa - $sumTarget,
            'persen'           => $sumTarget > 0 ? round_excel(($sumSa / (float)$sumTarget) * 100.0) : 0,
            'total_gross'      => round($sumGross, 0),
            'total_rev_fp'     => round($sumRevFp, 0),
            'total_yearly'     => $sumYr,
            'total_komisi_agent' => round($sumKomisi, 0),
            'leader_komisi'    => $leaderKom,
        ],
        'agent_rows'         => $agentRows,
        'batches'            => $batches,
        'transactions'       => array_slice($filteredTxOut, 0, 500),
    ];
}
