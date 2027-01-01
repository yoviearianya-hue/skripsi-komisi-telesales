<?php
/**
 * /api/sa_komisi.php
 * - GET      : Hitung SA & Komisi sesuai filter basis tanggal (active_date/paid_date/create_date) & bulan/range
 * - PUT/POST : Admin update commission_configs (PPN, Target, Tier Mode/Rate) & toggle Lock/Tutup Buku
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/komisi_service.php';
require_once __DIR__ . '/../lib/portal_sa_sync.php';

$u = require_api_auth();
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $portalPoolPath = dirname(__DIR__) . '/uploads/prospect_pool.json.gz';
    // Lazy auto-sync SEKALI saja ketika sales_active masih kosong & belum pernah ada riwayat sync/upload/rollback!
    $saCountNow = (int)$pdo->query('SELECT COUNT(*) FROM sales_active')->fetchColumn();
    $autoSynced = null;
    if ($saCountNow === 0 && is_file($portalPoolPath)) {
        $hasHistory = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('PORTAL_SA_SYNC','ROLLBACK_BATCH','SA_UPLOAD_BATCH_CHUNK')")->fetchColumn();
        if ($hasHistory === 0) {
            $autoSynced = sync_sales_active_from_portal_pool($pdo, $portalPoolPath, !empty($u['user_id']) ? (int)$u['user_id'] : null);
        }
    }

    $params = [
        'period_month'  => $_GET['period_month'] ?? current_month_wib(),
        'date_basis'    => $_GET['date_basis'] ?? 'active_date',
        'date_from'     => $_GET['date_from'] ?? null,
        'date_to'       => $_GET['date_to'] ?? null,
        'hari_berjalan' => $_GET['hari_berjalan'] ?? null,
        'rasio_paid'    => $_GET['rasio_paid'] ?? 1.25,
    ];
    if ($u['role'] !== 'admin' && !empty($u['user_id'])) {
        $params['staff_user_id'] = (int)$u['user_id'];
    }
    $res = hitung_rekap_sa_komisi($pdo, $params);
    $res['portal_pool_available'] = is_file($portalPoolPath);
    if ($autoSynced !== null) {
        $res['auto_synced_from_portal'] = $autoSynced;
    }
    if ($u['role'] !== 'admin') {
        $res['batches'] = [];
        // Jangan bocorkan angka/tier leader tim ke tampilan Staff
        unset($res['summary']['leader_komisi']);
    }
    json_response(true, $res);
}

if ($method === 'PUT' || $method === 'POST') {
    if ($u['role'] !== 'admin') {
        json_response(false, null, 'Hanya Admin yang dapat mengubah konfigurasi komisi atau status kunci periode.', ['auth' => 'forbidden'], 403);
    }
    $body = read_json_input();
    require_csrf_api($body);

    $periodMonth = trim((string)($body['period_month'] ?? current_month_wib()));
    if (!preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
        json_response(false, null, 'Format period_month harus YYYY-MM.', ['period_month' => 'invalid'], 422);
    }

    $action = (string)($body['action'] ?? 'save_config');
    if ($action === 'sync_from_portal') {
        $portalPoolPath = dirname(__DIR__) . '/uploads/prospect_pool.json.gz';
        $sr = sync_sales_active_from_portal_pool($pdo, $portalPoolPath, !empty($u['user_id']) ? (int)$u['user_id'] : null);
        if (empty($sr['ok'])) {
            json_response(false, $sr, (string)$sr['message'], ['portal_sync' => 'failed'], 422);
        }
        json_response(true, $sr, (string)$sr['message']);
    }

    $curCfg = ambil_commission_config($pdo, $periodMonth);

    if ($action === 'toggle_lock') {
        $newLock = !empty($body['is_locked']) ? 1 : 0;
        if (db_driver() === 'sqlite') {
            $sql = 'INSERT INTO commission_configs (period_month, ppn_percent, target_reguler, target_tahunan, tier_1_rate, tier_2_rate, tier_mode, is_locked, updated_by, updated_at)
                    VALUES (:pm, :ppn, :tr, :ty, :t1, :t2, :tm, :lck, :uby, :uat)
                    ON CONFLICT(period_month) DO UPDATE SET is_locked = excluded.is_locked, updated_by = excluded.updated_by, updated_at = excluded.updated_at';
            $st = $pdo->prepare($sql);
            $st->execute([
                ':pm'  => $periodMonth,
                ':ppn' => (float)$curCfg['ppn_percent'],
                ':tr'  => (int)$curCfg['target_reguler'],
                ':ty'  => (int)$curCfg['target_tahunan'],
                ':t1'  => (float)$curCfg['tier_1_rate'],
                ':t2'  => (float)$curCfg['tier_2_rate'],
                ':tm'  => (string)($curCfg['tier_mode'] ?? 'official_fp'),
                ':lck' => $newLock,
                ':uby' => !empty($u['user_id']) ? (int)$u['user_id'] : null,
                ':uat' => now_wib(),
            ]);
        } else {
            $sql = 'INSERT INTO commission_configs (period_month, ppn_percent, target_reguler, target_tahunan, tier_1_rate, tier_2_rate, tier_mode, is_locked, updated_by, updated_at)
                    VALUES (:pm, :ppn, :tr, :ty, :t1, :t2, :tm, :lck, :uby, :uat)
                    ON DUPLICATE KEY UPDATE is_locked = :u_lck, updated_by = :u_uby, updated_at = :u_uat';
            $st = $pdo->prepare($sql);
            $uidNow = !empty($u['user_id']) ? (int)$u['user_id'] : null;
            $now = now_wib();
            $st->execute([
                ':pm'    => $periodMonth,
                ':ppn'   => (float)$curCfg['ppn_percent'],
                ':tr'    => (int)$curCfg['target_reguler'],
                ':ty'    => (int)$curCfg['target_tahunan'],
                ':t1'    => (float)$curCfg['tier_1_rate'],
                ':t2'    => (float)$curCfg['tier_2_rate'],
                ':tm'    => (string)($curCfg['tier_mode'] ?? 'official_fp'),
                ':lck'   => $newLock,
                ':uby'   => $uidNow,
                ':uat'   => $now,
                ':u_lck' => $newLock,
                ':u_uby' => $uidNow,
                ':u_uat' => $now,
            ]);
        }
        write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, $newLock ? 'PERIOD_LOCK' : 'PERIOD_UNLOCK', 'commission_configs', $periodMonth, ['is_locked' => $newLock]);
        json_response(true, ['config' => ambil_commission_config($pdo, $periodMonth)], $newLock ? "Periode {$periodMonth} berhasil dikunci (Tutup Buku)." : "Kunci periode {$periodMonth} dibuka.");
    }

    if ((int)($curCfg['is_locked'] ?? 0) === 1) {
        json_response(false, null, "Periode {$periodMonth} sedang dikunci (Tutup Buku). Buka kunci terlebih dahulu untuk mengubah konfigurasi.", ['locked' => true], 423);
    }

    $ppn = max(0.0, min(30.0, (float)($body['ppn_percent'] ?? $curCfg['ppn_percent'])));
    $tReg = max(0, min(500, (int)($body['target_reguler'] ?? $curCfg['target_reguler'])));
    $tYr = max(0, min(100, (int)($body['target_tahunan'] ?? $curCfg['target_tahunan'])));
    $t1 = max(0.0, min(100.0, (float)($body['tier_1_rate'] ?? $curCfg['tier_1_rate'])));
    $t2 = max(0.0, min(100.0, (float)($body['tier_2_rate'] ?? $curCfg['tier_2_rate'])));
    $tierMode = in_array((string)($body['tier_mode'] ?? 'official_fp'), ['official_fp', 'simple_target'], true)
        ? (string)$body['tier_mode']
        : 'official_fp';
    $uidNow = !empty($u['user_id']) ? (int)$u['user_id'] : null;
    $now = now_wib();

    if (db_driver() === 'sqlite') {
        $sql = 'INSERT INTO commission_configs (period_month, ppn_percent, target_reguler, target_tahunan, tier_1_rate, tier_2_rate, tier_mode, is_locked, updated_by, updated_at)
                VALUES (:pm, :ppn, :tr, :ty, :t1, :t2, :tm, 0, :uby, :uat)
                ON CONFLICT(period_month) DO UPDATE SET
                    ppn_percent = excluded.ppn_percent,
                    target_reguler = excluded.target_reguler,
                    target_tahunan = excluded.target_tahunan,
                    tier_1_rate = excluded.tier_1_rate,
                    tier_2_rate = excluded.tier_2_rate,
                    tier_mode = excluded.tier_mode,
                    updated_by = excluded.updated_by,
                    updated_at = excluded.updated_at';
        $st = $pdo->prepare($sql);
        $st->execute([
            ':pm' => $periodMonth, ':ppn' => $ppn, ':tr' => $tReg, ':ty' => $tYr,
            ':t1' => $t1, ':t2' => $t2, ':tm' => $tierMode, ':uby' => $uidNow, ':uat' => $now,
        ]);
    } else {
        $sql = 'INSERT INTO commission_configs (period_month, ppn_percent, target_reguler, target_tahunan, tier_1_rate, tier_2_rate, tier_mode, is_locked, updated_by, updated_at)
                VALUES (:pm, :ppn, :tr, :ty, :t1, :t2, :tm, 0, :uby, :uat)
                ON DUPLICATE KEY UPDATE
                    ppn_percent = :u_ppn,
                    target_reguler = :u_tr,
                    target_tahunan = :u_ty,
                    tier_1_rate = :u_t1,
                    tier_2_rate = :u_t2,
                    tier_mode = :u_tm,
                    updated_by = :u_uby,
                    updated_at = :u_uat';
        $st = $pdo->prepare($sql);
        $st->execute([
            ':pm' => $periodMonth, ':ppn' => $ppn, ':tr' => $tReg, ':ty' => $tYr,
            ':t1' => $t1, ':t2' => $t2, ':tm' => $tierMode, ':uby' => $uidNow, ':uat' => $now,
            ':u_ppn' => $ppn, ':u_tr' => $tReg, ':u_ty' => $tYr,
            ':u_t1' => $t1, ':u_t2' => $t2, ':u_tm' => $tierMode, ':u_uby' => $uidNow, ':u_uat' => $now,
        ]);
    }

    write_audit_log($pdo, $uidNow, 'COMMISSION_CONFIG_UPDATE', 'commission_configs', $periodMonth, [
        'ppn_percent' => $ppn, 'target_reguler' => $tReg, 'target_tahunan' => $tYr,
        'tier_1_rate' => $t1, 'tier_2_rate' => $t2, 'tier_mode' => $tierMode,
    ]);
    json_response(true, ['config' => ambil_commission_config($pdo, $periodMonth)], "Konfigurasi komisi periode {$periodMonth} disimpan.");
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
