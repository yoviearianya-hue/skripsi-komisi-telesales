<?php
/**
 * Bridge Sinkronisasi Portal 11 Leader (uploads/prospect_pool.json.gz) -> MySQL `sales_active`
 * Memungkinkan Menu 5 (SA & Komisi) langsung menampilkan data SA/Paid/SO asli milik
 * 12 Staff ALFA WOLF SQUAD dari Portal 11 Leader tanpa upload ulang manual.
 * Upsert idempoten berbasis `order_id` — aman dipanggil berulang kali tanpa duplikasi.
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/komisi_service.php';

function portal_pool_int_to_ymd($val): ?string
{
    if ($val === null || $val === '' || (int)$val <= 0) {
        return null;
    }
    $s = (string)(int)$val;
    if (strlen($s) !== 8) {
        return null;
    }
    $y = (int)substr($s, 0, 4);
    $m = (int)substr($s, 4, 2);
    $d = (int)substr($s, 6, 2);
    if ($y < 2000 || $y > 2099 || !checkdate($m, $d, $y)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $y, $m, $d);
}

function portal_match_staff_id(string $salesNameRaw, array $staffIndex): ?int
{
    $norm = normalisasi_nama_agen($salesNameRaw);
    $norm = str_replace('NAFFA', 'NAFA', $norm);
    if ($norm === '') {
        return null;
    }
    if (isset($staffIndex['exact'][$norm])) {
        return $staffIndex['exact'][$norm];
    }
    foreach ($staffIndex['prefixes'] as $entry) {
        $pref = $entry['norm'];
        if ($pref !== '' && str_starts_with($norm, $pref . ' ')) {
            return $entry['id'];
        }
    }
    return null;
}

/**
 * Menyinkronkan baris milik staff ALFA WOLF SQUAD dari `uploads/prospect_pool.json.gz` ke `sales_active`.
 * @return array{ok:bool,added:int,updated:int,skipped:int,batch_id:?string,message:string}
 */
function sync_sales_active_from_portal_pool(PDO $pdo, string $poolGzPath, ?int $actorId = null): array
{
    if (!is_file($poolGzPath) || !is_readable($poolGzPath)) {
        return ['ok' => false, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'batch_id' => null, 'message' => 'File uploads/prospect_pool.json.gz belum tersedia di server.'];
    }
    if (!function_exists('gzopen')) {
        return ['ok' => false, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'batch_id' => null, 'message' => 'Ekstensi zlib PHP tidak aktif di server.'];
    }

    // Baca gzip secara streaming ke string (file ~740 KB -> ~2.8 MB teks)
    $rawGz = @file_get_contents($poolGzPath);
    if ($rawGz === false || $rawGz === '') {
        return ['ok' => false, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'batch_id' => null, 'message' => 'Gagal membaca file prospect_pool.json.gz.'];
    }
    $rawJson = @gzdecode($rawGz);
    unset($rawGz);
    if ($rawJson === false || $rawJson === '') {
        return ['ok' => false, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'batch_id' => null, 'message' => 'Gagal mendekompresi prospect_pool.json.gz.'];
    }
    $pool = json_decode($rawJson, true);
    unset($rawJson);
    if (!is_array($pool) || empty($pool)) {
        return ['ok' => false, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'batch_id' => null, 'message' => 'Isi prospect_pool.json.gz kosong atau tidak valid.'];
    }

    // Indeks seluruh staff (termasuk arsip seperti naffa agar histori SA tetap tertaut FK)
    $staffRows = $pdo->query("SELECT id, username, full_name, agent_key FROM users WHERE role = 'staff'")->fetchAll();
    $staffIndex = ['exact' => [], 'prefixes' => []];
    foreach ($staffRows as $sr) {
        $uid = (int)$sr['id'];
        $nFull = str_replace('NAFFA', 'NAFA', normalisasi_nama_agen((string)$sr['full_name']));
        $nKey = str_replace('NAFFA', 'NAFA', normalisasi_nama_agen((string)($sr['agent_key'] ?? '')));
        if ($nFull !== '') {
            $staffIndex['exact'][$nFull] = $uid;
            $staffIndex['prefixes'][] = ['norm' => $nFull, 'id' => $uid];
        }
        if ($nKey !== '') {
            $staffIndex['exact'][$nKey] = $uid;
            if ($nKey !== $nFull) {
                $staffIndex['prefixes'][] = ['norm' => $nKey, 'id' => $uid];
            }
        }
    }

    // Cache bulan terkunci agar hormati Tutup Buku
    $lockedMonths = [];
    foreach ($pdo->query('SELECT period_month, is_locked FROM commission_configs')->fetchAll() as $cfgRow) {
        $lockedMonths[(string)$cfgRow['period_month']] = ((int)$cfgRow['is_locked'] === 1);
    }

    $batchId = 'PORTAL-SYNC-' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Ymd-His');
    $nowWib = now_wib();
    $uploaderId = ($actorId && $actorId > 0) ? $actorId : (int)($pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);

    // Deduplikasi dalam memory per order_id sebelum tulis batch ke DB
    $records = [];
    $skipped = 0;
    foreach ($pool as $r) {
        if (!is_array($r)) {
            continue;
        }
        $slsRaw = trim((string)($r[P_SLS] ?? ''));
        $agentId = portal_match_staff_id($slsRaw, $staffIndex);
        if ($agentId === null) {
            continue; // Lewati data tim leader lain agar DB Paket Student tetap ringan
        }

        $oid = trim((string)($r[P_PROSPECT_NO] ?? ''));
        if ($oid === '') {
            $oid = trim((string)($r[P_CUST_NO] ?? ''));
        }
        if ($oid === '') {
            $skipped++;
            continue;
        }
        $oid = substr($oid, 0, 80);

        $createDate = portal_pool_int_to_ymd($r[P_CREATED] ?? null);
        $paidDate   = portal_pool_int_to_ymd($r[P_PAYMENT] ?? null);
        $activeDate = portal_pool_int_to_ymd($r[P_ACTIVE] ?? null);
        $refDate    = $activeDate ?? $paidDate ?? $createDate;
        if ($refDate !== null && !empty($lockedMonths[substr($refDate, 0, 7)])) {
            $skipped++;
            continue;
        }

        $pkgType = trim((string)($r[P_TIPE] ?? ''));
        if ($pkgType === '') {
            $pkgType = 'Monthly';
        }
        $gross = (float)($r[P_AMOUNT] ?? 0.0);
        $net   = (float)($r[P_HARGA] ?? 0.0);
        if ($gross <= 0.0 && $net > 0.0) {
            $gross = round($net * 1.11, 2);
        }
        if ($net <= 0.0 && $gross > 0.0) {
            $net = round($gross / 1.11, 2);
        }
        $statusWo = trim((string)($r[P_STATUS_WO] ?? ''));
        if ($statusWo === '') {
            $statusWo = trim((string)($r[P_STATUS] ?? ''));
        }
        $ldrName = normalisasi_nama_leader((string)($r[P_LDR] ?? ''));

        $records[$oid] = [
            'order_id'         => $oid,
            'agent_id'         => $agentId,
            'salesname_raw'    => substr($slsRaw, 0, 120),
            'leader_name'      => substr($ldrName, 0, 120),
            'phone_normalized' => '',
            'package_name'     => $pkgType,
            'package_type'     => $pkgType,
            'gross_amount'     => round($gross, 2),
            'net_amount'       => round($net, 2),
            'create_date'      => $createDate,
            'paid_date'        => $paidDate,
            'active_date'      => $activeDate,
            'status'           => substr($statusWo, 0, 60),
            'batch_id'         => $batchId,
        ];
    }
    unset($pool);

    if (empty($records)) {
        return ['ok' => false, 'added' => 0, 'updated' => 0, 'skipped' => $skipped, 'batch_id' => null, 'message' => 'Tidak ada transaksi staff ALPHA WOLF SQUAD yang cocok di prospect_pool.json.gz.'];
    }

    // Hitung order_id existing untuk laporan added vs updated akurat
    $existingIds = [];
    foreach ($pdo->query('SELECT order_id FROM sales_active')->fetchAll(PDO::FETCH_COLUMN) as $eid) {
        $existingIds[(string)$eid] = true;
    }

    $added = 0;
    $updated = 0;
    foreach (array_keys($records) as $k) {
        if (isset($existingIds[$k])) {
            $updated++;
        } else {
            $added++;
        }
    }

    $pdo->beginTransaction();
    try {
        if (db_driver() === 'sqlite') {
            $pdo->prepare(
                'INSERT INTO upload_batches (batch_id, uploaded_by, file_name, rows_added, rows_updated, rows_error, uploaded_at)
                 VALUES (:bid, :uby, :fn, :ra, :ru, :re, :uat)
                 ON CONFLICT(batch_id) DO UPDATE SET rows_added = excluded.rows_added, rows_updated = excluded.rows_updated, rows_error = excluded.rows_error, uploaded_at = excluded.uploaded_at'
            )->execute([':bid' => $batchId, ':uby' => $uploaderId, ':fn' => 'Portal 11 Leader (prospect_pool.json.gz)', ':ra' => $added, ':ru' => $updated, ':re' => $skipped, ':uat' => $nowWib]);
        } else {
            $pdo->prepare(
                'INSERT INTO upload_batches (batch_id, uploaded_by, file_name, rows_added, rows_updated, rows_error, uploaded_at)
                 VALUES (:bid, :uby, :fn, :ra, :ru, :re, :uat)
                 ON DUPLICATE KEY UPDATE rows_added = :u_ra, rows_updated = :u_ru, rows_error = :u_re, uploaded_at = :u_uat'
            )->execute([
                ':bid' => $batchId, ':uby' => $uploaderId, ':fn' => 'Portal 11 Leader (prospect_pool.json.gz)',
                ':ra' => $added, ':ru' => $updated, ':re' => $skipped, ':uat' => $nowWib,
                ':u_ra' => $added, ':u_ru' => $updated, ':u_re' => $skipped, ':u_uat' => $nowWib,
            ]);
        }

        // Batch multi-row upsert per 100 baris (2.319 baris -> 24 query saja!)
        $isSqlite = db_driver() === 'sqlite';
        foreach (array_chunk(array_values($records), 100) as $chunk) {
            $phs = [];
            $params = [];
            foreach ($chunk as $item) {
                $phs[] = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
                array_push(
                    $params,
                    $item['order_id'], $item['agent_id'], $item['salesname_raw'], $item['leader_name'],
                    $item['phone_normalized'], $item['package_name'], $item['package_type'],
                    $item['gross_amount'], $item['net_amount'], $item['create_date'],
                    $item['paid_date'], $item['active_date'], $item['status'], $item['batch_id'], $nowWib
                );
            }
            if ($isSqlite) {
                $sql = 'INSERT INTO sales_active
                            (order_id, agent_id, salesname_raw, leader_name, phone_normalized, package_name, package_type,
                             gross_amount, net_amount, create_date, paid_date, active_date, status, batch_id, updated_at)
                        VALUES ' . implode(', ', $phs) . '
                        ON CONFLICT(order_id) DO UPDATE SET
                            agent_id = excluded.agent_id, salesname_raw = excluded.salesname_raw,
                            leader_name = excluded.leader_name, package_name = excluded.package_name,
                            package_type = excluded.package_type, gross_amount = excluded.gross_amount,
                            net_amount = excluded.net_amount, create_date = excluded.create_date,
                            paid_date = excluded.paid_date, active_date = excluded.active_date,
                            status = excluded.status, batch_id = excluded.batch_id, updated_at = excluded.updated_at';
            } else {
                $sql = 'INSERT INTO sales_active
                            (order_id, agent_id, salesname_raw, leader_name, phone_normalized, package_name, package_type,
                             gross_amount, net_amount, create_date, paid_date, active_date, status, batch_id, updated_at)
                        VALUES ' . implode(', ', $phs) . '
                        ON DUPLICATE KEY UPDATE
                            agent_id = VALUES(agent_id), salesname_raw = VALUES(salesname_raw),
                            leader_name = VALUES(leader_name), package_name = VALUES(package_name),
                            package_type = VALUES(package_type), gross_amount = VALUES(gross_amount),
                            net_amount = VALUES(net_amount), create_date = VALUES(create_date),
                            paid_date = VALUES(paid_date), active_date = VALUES(active_date),
                            status = VALUES(status), batch_id = VALUES(batch_id), updated_at = VALUES(updated_at)';
            }
            $pdo->prepare($sql)->execute($params);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'added' => 0, 'updated' => 0, 'skipped' => $skipped, 'batch_id' => null, 'message' => 'Gagal menyimpan sync SA: ' . $e->getMessage()];
    }

    write_audit_log($pdo, $actorId, 'PORTAL_SA_SYNC', 'upload_batches', $batchId, [
        'added' => $added, 'updated' => $updated, 'skipped' => $skipped,
    ]);

    return [
        'ok'       => true,
        'added'    => $added,
        'updated'  => $updated,
        'skipped'  => $skipped,
        'batch_id' => $batchId,
        'message'  => "Sync SA dari Portal 11 Leader selesai: +{$added} baru, {$updated} update, {$skipped} dilewati.",
    ];
}
