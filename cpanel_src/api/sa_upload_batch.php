<?php
/**
 * /api/sa_upload_batch.php
 * - POST   : Terima JSON chunk (rekomendasi 200 baris hasil parse SheetJS di browser, hemat RAM paket Student) -> Upsert transaksional via order_id
 * - DELETE : Rollback seluruh baris sales_active untuk batch_id tertentu (Khusus Admin)
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/remarks.php';
require_once __DIR__ . '/../lib/komisi_service.php';

$u = require_api_auth(['admin']);
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function parse_flexible_date_ymd($raw): ?string
{
    if ($raw === null || $raw === '') {
        return null;
    }
    if (is_numeric($raw)) {
        $serial = (float)$raw;
        if ($serial > 20000 && $serial < 90000) {
            $dt = xlsx_serial_ke_tanggal($serial);
            return $dt->format('Y-m-d');
        }
    }
    $s = trim((string)$raw);
    if ($s === '' || $s === '-' || in_array(u_upper($s), ['NAN', 'NULL', 'NONE'], true)) {
        return null;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }
    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $s, $m)) {
        $d = (int)$m[1];
        $mo = (int)$m[2];
        $y = (int)$m[3];
        if (checkdate($mo, $d, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }
    try {
        $dt = new DateTimeImmutable($s, new DateTimeZone('Asia/Jakarta'));
        return $dt->format('Y-m-d');
    } catch (Throwable $e) {
        return null;
    }
}

function parse_flexible_amount($raw): float
{
    if ($raw === null || $raw === '') {
        return 0.0;
    }
    if (is_int($raw) || is_float($raw)) {
        return (float)$raw;
    }
    $s = trim((string)$raw);
    $s = preg_replace('/[^0-9.,\-]/', '', $s) ?? '';
    if ($s === '') {
        return 0.0;
    }
    // Tangani pemisah ribuan Indonesia (mis. 150.000) vs desimal (150000.00)
    if (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
        $s = str_replace('.', '', $s);
    } elseif (str_contains($s, ',') && !str_contains($s, '.')) {
        $s = str_replace(',', '.', $s);
    } else {
        $s = str_replace(',', '', $s);
    }
    return is_numeric($s) ? (float)$s : 0.0;
}

if ($method === 'DELETE') {
    $body = read_json_input();
    require_csrf_api($body);
    $batchId = trim((string)($body['batch_id'] ?? $_GET['batch_id'] ?? ''));
    if ($batchId === '') {
        json_response(false, null, 'batch_id wajib diisi untuk rollback.', ['batch_id' => 'required'], 422);
    }

    $stChk = $pdo->prepare('SELECT * FROM upload_batches WHERE batch_id = :bid LIMIT 1');
    $stChk->execute([':bid' => $batchId]);
    if (!$stChk->fetch()) {
        json_response(false, null, 'Batch upload tidak ditemukan.', ['batch_id' => 'not_found'], 404);
    }

    // Pastikan tidak ada baris pada batch ini yang masuk periode terkunci
    $mExpr = db_month_expr('COALESCE(active_date, paid_date, create_date)');
    $stMonths = $pdo->prepare("SELECT DISTINCT {$mExpr} AS pm FROM sales_active WHERE batch_id = :bid AND COALESCE(active_date, paid_date, create_date) IS NOT NULL");
    $stMonths->execute([':bid' => $batchId]);
    foreach ($stMonths->fetchAll() as $mr) {
        $pm = (string)($mr['pm'] ?? '');
        if ($pm !== '' && cek_periode_terkunci($pdo, $pm)) {
            json_response(false, null, "Tidak dapat rollback: periode {$pm} sudah dikunci (Tutup Buku).", ['locked_period' => $pm], 423);
        }
    }

    $pdo->beginTransaction();
    try {
        $delSa = $pdo->prepare('DELETE FROM sales_active WHERE batch_id = :bid');
        $delSa->execute([':bid' => $batchId]);
        $deletedRows = $delSa->rowCount();

        $delBatch = $pdo->prepare('DELETE FROM upload_batches WHERE batch_id = :bid');
        $delBatch->execute([':bid' => $batchId]);

        write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'ROLLBACK_BATCH', 'upload_batches', $batchId, [
            'deleted_sales_rows' => $deletedRows,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(false, null, 'Gagal melakukan rollback batch: ' . $e->getMessage(), [], 500);
    }

    json_response(true, ['batch_id' => $batchId, 'deleted_rows' => $deletedRows], "Batch {$batchId} berhasil di-rollback ({$deletedRows} baris dihapus).");
}

if ($method !== 'POST') {
    json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
}

$body = read_json_input();
require_csrf_api($body);

$rows = $body['rows'] ?? null;
if (!is_array($rows) || empty($rows)) {
    json_response(false, null, 'Payload rows kosong.', ['rows' => 'empty'], 422);
}
if (count($rows) > 500) {
    json_response(false, null, 'Ukuran chunk melebihi batas maksimal 500 baris per request (rekomendasi 200 baris untuk paket Student).', ['rows' => 'too_large'], 422);
}

$periodMonthIn = preg_match('/^\d{4}-\d{2}$/', (string)($body['period_month'] ?? '')) ? (string)$body['period_month'] : '';
if ($periodMonthIn !== '' && cek_periode_terkunci($pdo, $periodMonthIn)) {
    json_response(false, null, "Periode {$periodMonthIn} sudah dikunci (Tutup Buku). Upload SA ditolak.", ['locked' => true], 423);
}

$fileName = substr(trim((string)($body['file_name'] ?? 'upload_sa.xlsx')), 0, 250);
$batchId = trim((string)($body['batch_id'] ?? ''));
if ($batchId === '') {
    $batchId = 'BATCH-' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

// Bangun peta staff untuk pencocokan agent_id
$staffMap = [];
$stUsers = $pdo->query("SELECT id, username, full_name, agent_key FROM users WHERE role = 'staff' AND is_active = 1");
foreach ($stUsers->fetchAll() as $usr) {
    $ak = normalisasi_nama_agen((string)($usr['agent_key'] ?: $usr['full_name']));
    $staffMap[$ak] = (int)$usr['id'];
    $staffMap[u_upper(trim((string)$usr['username']))] = (int)$usr['id'];
    $staffMap[normalisasi_nama_agen((string)$usr['full_name'])] = (int)$usr['id'];
}
// Pastikan alias NAFFA <-> NAFA juga tertangkap
if (isset($staffMap['NAFA DESTIANA PUTRI'])) {
    $staffMap['NAFFA DESTIANA PUTRI'] = $staffMap['NAFA DESTIANA PUTRI'];
}

$added = 0;
$updated = 0;
$errorsCount = 0;
$errorSamples = [];
$lockedMonthsCache = [];

$pdo->beginTransaction();
try {
    $nowWib = now_wib();
    $uploaderId = !empty($u['user_id']) ? (int)$u['user_id'] : 1;

    // Pastikan record upload_batches ada sebelum upsert baris agar riwayat tetap konsisten
    if (db_driver() === 'sqlite') {
        $pdo->prepare(
            'INSERT INTO upload_batches (batch_id, uploaded_by, file_name, rows_added, rows_updated, rows_error, uploaded_at)
             VALUES (:bid, :uby, :fn, 0, 0, 0, :uat)
             ON CONFLICT(batch_id) DO UPDATE SET uploaded_at = excluded.uploaded_at'
        )->execute([':bid' => $batchId, ':uby' => $uploaderId, ':fn' => $fileName, ':uat' => $nowWib]);
    } else {
        $pdo->prepare(
            'INSERT INTO upload_batches (batch_id, uploaded_by, file_name, rows_added, rows_updated, rows_error, uploaded_at)
             VALUES (:bid, :uby, :fn, 0, 0, 0, :uat)
             ON DUPLICATE KEY UPDATE uploaded_at = :u_uat'
        )->execute([':bid' => $batchId, ':uby' => $uploaderId, ':fn' => $fileName, ':uat' => $nowWib, ':u_uat' => $nowWib]);
    }

    foreach ($rows as $idx => $rawRow) {
        if (!is_array($rawRow)) {
            $errorsCount++;
            continue;
        }
        $orderId = trim((string)($rawRow['order_id'] ?? $rawRow['prospect_no'] ?? $rawRow['customer_no'] ?? ''));
        if ($orderId === '') {
            $errorsCount++;
            if (count($errorSamples) < 10) {
                $errorSamples[] = "Baris chunk #" . ($idx + 1) . ": order_id / Prospect No kosong.";
            }
            continue;
        }

        $createDate = parse_flexible_date_ymd($rawRow['create_date'] ?? null);
        $paidDate   = parse_flexible_date_ymd($rawRow['paid_date'] ?? null);
        $activeDate = parse_flexible_date_ymd($rawRow['active_date'] ?? null);
        $refDate    = $activeDate ?? $paidDate ?? $createDate;

        if ($refDate !== null) {
            $rowPm = substr($refDate, 0, 7);
            if (!isset($lockedMonthsCache[$rowPm])) {
                $lockedMonthsCache[$rowPm] = cek_periode_terkunci($pdo, $rowPm);
            }
            if ($lockedMonthsCache[$rowPm]) {
                throw new RuntimeException("Periode {$rowPm} sudah dikunci (Tutup Buku). Upload dibatalkan.");
            }
        }

        $cfgMonth = $refDate !== null ? substr($refDate, 0, 7) : ($periodMonthIn !== '' ? $periodMonthIn : current_month_wib());
        $cfg = ambil_commission_config($pdo, $cfgMonth);
        $ppnPct = (float)($cfg['ppn_percent'] ?? 11.0);
        $ppnDiv = 1.0 + ($ppnPct / 100.0);

        $salesNameRaw = trim((string)($rawRow['agent_name'] ?? $rawRow['salesname'] ?? ''));
        $agentKeyNorm = normalisasi_nama_agen($salesNameRaw);
        $agentId = $staffMap[$agentKeyNorm] ?? ($staffMap[u_upper($salesNameRaw)] ?? null);
        if ($agentId === null && !empty($rawRow['agent_id'])) {
            $candId = (int)$rawRow['agent_id'];
            if ($candId > 0) {
                $agentId = $candId;
            }
        }

        $phoneNorm = normalize_phone_id((string)($rawRow['phone'] ?? $rawRow['phone_normalized'] ?? ''));
        $pkgName = trim((string)($rawRow['package_name'] ?? $rawRow['paket'] ?? ''));
        $pkgType = trim((string)($rawRow['package_type'] ?? $rawRow['tipe_paket'] ?? ''));
        if ($pkgType === '') {
            $pkgType = deteksi_package_type($pkgName);
        }

        $gross = parse_flexible_amount($rawRow['gross_amount'] ?? $rawRow['amount'] ?? 0);
        $netIn = parse_flexible_amount($rawRow['net_amount'] ?? $rawRow['service_price'] ?? 0);
        if ($gross <= 0.0 && $netIn > 0.0) {
            $gross = round($netIn * $ppnDiv, 2);
        }
        $net = $netIn > 0.0 ? $netIn : ($gross > 0.0 ? round($gross / $ppnDiv, 2) : 0.0);

        $status = trim((string)($rawRow['status'] ?? $rawRow['status_payment'] ?? ''));
        $leaderName = normalisasi_nama_leader((string)($rawRow['leader_name'] ?? $rawRow['sales_leader'] ?? ''));

        $resUpsert = db_upsert_sales_active($pdo, [
            'order_id'         => $orderId,
            'agent_id'         => $agentId,
            'salesname_raw'    => $salesNameRaw !== '' ? $salesNameRaw : null,
            'leader_name'      => $leaderName !== '' ? $leaderName : null,
            'phone_normalized' => $phoneNorm,
            'package_name'     => $pkgName,
            'package_type'     => $pkgType,
            'gross_amount'     => round($gross, 2),
            'net_amount'       => round($net, 2),
            'create_date'      => $createDate,
            'paid_date'        => $paidDate,
            'active_date'      => $activeDate,
            'status'           => $status,
            'batch_id'         => $batchId,
        ]);
        if ($resUpsert === 'updated') {
            $updated++;
        } else {
            $added++;
        }
    }

    $pdo->prepare(
        'UPDATE upload_batches
         SET rows_added = rows_added + :ra,
             rows_updated = rows_updated + :ru,
             rows_error = rows_error + :re,
             uploaded_at = :uat
         WHERE batch_id = :bid'
    )->execute([
        ':ra'  => $added,
        ':ru'  => $updated,
        ':re'  => $errorsCount,
        ':uat' => $nowWib,
        ':bid' => $batchId,
    ]);

    write_audit_log($pdo, $uploaderId, 'SA_UPLOAD_BATCH_CHUNK', 'upload_batches', $batchId, [
        'file_name' => $fileName,
        'added'     => $added,
        'updated'   => $updated,
        'errors'    => $errorsCount,
    ]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $code = str_contains($e->getMessage(), 'dikunci') ? 423 : 500;
    json_response(false, null, $e->getMessage(), ['upload' => 'failed'], $code);
}

json_response(true, [
    'batch_id'     => $batchId,
    'file_name'    => $fileName,
    'rows_added'   => $added,
    'rows_updated' => $updated,
    'rows_error'   => $errorsCount,
    'error_samples'=> $errorSamples,
    'uploaded_at'  => $nowWib,
], "Chunk berhasil diproses: +{$added} baru, {$updated} update, {$errorsCount} error.");
