<?php
/**
 * /api/leads.php
 * CRUD Lead Qiscus + Export CSV (tanpa kolom Paket)
 * - source dipaksa 'Qiscus'
 * - phone_normalized selalu 628...
 * - alamat_lengkap wajib, remarks wajib dari 11 Remarks Baku, sub_reason kontekstual wajib
 * - coords wajib jika remarks IN (COVER, UNCOVERAGE, PAID, ACTIVE) + auto-parse URL Google Maps
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/remarks.php';

$u = require_api_auth();
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function build_leads_query(array $u, array $qParams): array
{
    $filterMode = (($qParams['filter_mode'] ?? 'month') === 'range') ? 'range' : 'month';
    $month = preg_match('/^\d{4}-\d{2}$/', (string)($qParams['month'] ?? '')) ? (string)$qParams['month'] : current_month_wib();
    $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($qParams['date_from'] ?? '')) ? (string)$qParams['date_from'] : ($month . '-01');
    $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($qParams['date_to'] ?? '')) ? (string)$qParams['date_to'] : today_wib();
    $remarks = trim((string)($qParams['remarks'] ?? ''));
    $subReason = trim((string)($qParams['sub_reason'] ?? ''));
    $search = trim((string)($qParams['search'] ?? ''));
    $agentFilter = ($u['role'] === 'admin' && !empty($qParams['agent_id'])) ? (int)$qParams['agent_id'] : 0;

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

    if ($u['role'] !== 'admin') {
        $where[] = 'q.agent_id = :self_aid';
        $bind[':self_aid'] = (int)$u['user_id'];
    } elseif ($agentFilter > 0) {
        $where[] = 'q.agent_id = :f_aid';
        $bind[':f_aid'] = $agentFilter;
    }

    if ($remarks !== '') {
        $where[] = 'q.remarks = :rem';
        $bind[':rem'] = $remarks;
    }
    if ($subReason !== '') {
        if ($subReason === 'Call Again') {
            $where[] = 'q.sub_reason LIKE :sub_like';
            $bind[':sub_like'] = 'Call Again%';
        } elseif ($subReason === 'Invalid Number') {
            $where[] = 'q.sub_reason LIKE :sub_like';
            $bind[':sub_like'] = 'Invalid Number%';
        } else {
            $where[] = 'q.sub_reason = :sub';
            $bind[':sub'] = $subReason;
        }
    }
    if ($search !== '') {
        $where[] = '(q.customer_name LIKE :q1 OR q.phone_normalized LIKE :q2 OR q.alamat_lengkap LIKE :q3 OR COALESCE(q.coords, "") LIKE :q4 OR COALESCE(q.notes, "") LIKE :q5 OR q.lead_code LIKE :q6)';
        $like = '%' . $search . '%';
        for ($i = 1; $i <= 6; $i++) {
            $bind[":q{$i}"] = $like;
        }
    }

    $sql = 'SELECT q.*, u.full_name AS agent_name, u.username AS agent_username, u.initials AS agent_initials
            FROM qiscus_leads q
            JOIN users u ON u.id = q.agent_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY q.created_at_wib DESC, q.id DESC';
    return [$sql, $bind];
}

function validate_and_sanitize_lead_payload(array $body, array $u, PDO $pdo, ?array $existing = null): array
{
    $errors = [];
    $customerName = trim((string)($body['customer_name'] ?? ''));
    $phoneRaw = trim((string)($body['phone'] ?? ($body['phone_normalized'] ?? '')));
    $alamat = trim((string)($body['alamat_lengkap'] ?? ''));
    $coordsRaw = trim((string)($body['coords'] ?? ''));
    $remarks = trim((string)($body['remarks'] ?? ''));
    $subReason = trim((string)($body['sub_reason'] ?? ''));
    $fuRaw = trim((string)($body['fu_datetime'] ?? ''));
    $notes = trim((string)($body['notes'] ?? ''));

    if ($customerName === '') {
        $errors['customer_name'] = 'Nama pelanggan wajib diisi.';
    }
    $phoneNorm = normalize_phone_id($phoneRaw);
    if ($phoneNorm === '') {
        $errors['phone'] = 'No. HP tidak valid. Gunakan format Indonesia (08xx / +628xx / 628xx).';
    }
    if ($alamat === '') {
        $errors['alamat_lengkap'] = 'Alamat lengkap wajib diisi.';
    }
    if (!remarks_is_valid($remarks)) {
        $errors['remarks'] = 'Remarks wajib dipilih dari 11 status baku.';
    } elseif (!sub_reason_is_valid($remarks, $subReason)) {
        $errors['sub_reason'] = "Sub-Reason '{$subReason}' tidak sesuai dengan Remarks '{$remarks}'.";
    }

    $coordsNorm = null;
    if ($coordsRaw !== '') {
        $coordsNorm = extract_and_validate_coords($coordsRaw);
        if ($coordsNorm === null) {
            $errors['coords'] = 'Format koordinat / URL Google Maps tidak valid. Contoh valid: -6.208800, 106.845600.';
        }
    }
    if (remarks_is_valid($remarks) && remarks_requires_coords($remarks) && $coordsNorm === null) {
        $errors['coords'] = "Titik koordinat wajib diisi untuk Remarks '{$remarks}'.";
    }

    $fuSql = null;
    if ($fuRaw !== '') {
        $fuClean = str_replace('T', ' ', $fuRaw);
        if (strlen($fuClean) === 16) {
            $fuClean .= ':00';
        }
        $dtFu = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $fuClean, new DateTimeZone('Asia/Jakarta'))
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $fuRaw, new DateTimeZone('Asia/Jakarta'));
        if (!$dtFu) {
            $errors['fu_datetime'] = 'Format Jadwal Follow-Up tidak valid.';
        } else {
            $fuSql = $dtFu->format('Y-m-d H:i:s');
        }
    }

    // Penentuan agent_id: Staff dikunci ke dirinya sendiri; Admin dapat memilih staff target
    $agentId = (int)($u['user_id'] ?? 0);
    if ($u['role'] === 'admin') {
        $reqAid = (int)($body['agent_id'] ?? ($existing['agent_id'] ?? $agentId));
        if ($reqAid > 0) {
            $stA = $pdo->prepare('SELECT id FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
            $stA->execute([':id' => $reqAid]);
            if ($stA->fetchColumn()) {
                $agentId = $reqAid;
            }
        }
    }
    if ($agentId <= 0) {
        $errors['agent_id'] = 'Akun agent belum tertaut ke tabel users.';
    }

    $leadDate = trim((string)($body['lead_date'] ?? ($existing['lead_date'] ?? today_wib())));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $leadDate)) {
        $leadDate = today_wib();
    }

    return [
        'errors' => $errors,
        'data' => [
            'agent_id'         => $agentId,
            'source'           => 'Qiscus', // Dipaksa di server
            'customer_name'    => $customerName,
            'phone_normalized' => $phoneNorm,
            'alamat_lengkap'   => $alamat,
            'coords'           => $coordsNorm,
            'remarks'          => $remarks,
            'sub_reason'       => $subReason,
            'fu_datetime'      => $fuSql,
            'notes'            => $notes !== '' ? $notes : null,
            'lead_date'        => $leadDate,
        ],
    ];
}

if ($method === 'GET') {
    [$sql, $bind] = build_leads_query($u, $_GET);
    $st = $pdo->prepare($sql);
    $st->execute($bind);
    $rows = $st->fetchAll();

    if (($_GET['export'] ?? '') === 'csv') {
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="qiscus_leads_' . today_wib() . '.csv"');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        // Header resmi TANPA kolom Paket
        fputcsv($out, [
            'No',
            'Waktu Input (WIB)',
            'Agent',
            'Sumber',
            'Nama Pelanggan',
            'No. HP',
            'Alamat Lengkap',
            'Titik Koordinat',
            'Remarks',
            'Sub-Reason',
            'Jadwal FU',
            'Catatan',
        ]);
        $safeCsvCell = static function (?string $val, bool $isCoord = false): string {
            $s = (string)($val ?? '');
            if ($s === '') {
                return '';
            }
            if (!$isCoord && preg_match('/^[=+@\-\t\r]/', $s)) {
                return "'" . $s;
            }
            return $s;
        };
        $no = 1;
        foreach ($rows as $r) {
            fputcsv($out, [
                $no++,
                $r['created_at_wib'],
                $safeCsvCell($r['agent_name']),
                'Qiscus',
                $safeCsvCell($r['customer_name']),
                $r['phone_normalized'],
                $safeCsvCell($r['alamat_lengkap']),
                $safeCsvCell($r['coords'], true),
                $r['remarks'],
                $r['sub_reason'],
                $r['fu_datetime'] ?: '-',
                $safeCsvCell($r['notes']),
            ]);
        }
        fclose($out);
        exit;
    }

    $staffList = [];
    if ($u['role'] === 'admin') {
        $staffList = $pdo->query("SELECT id, username, full_name, initials FROM users WHERE role = 'staff' AND is_active = 1 ORDER BY id ASC")->fetchAll();
    }
    json_response(true, [
        'rows'     => $rows,
        'total'    => count($rows),
        'staff'    => $staffList,
        'taxonomy' => REMARKS_TAXONOMY,
    ]);
}

$body = read_json_input();
require_csrf_api($body);

if ($method === 'POST') {
    $val = validate_and_sanitize_lead_payload($body, $u, $pdo);
    if (!empty($val['errors'])) {
        json_response(false, null, reset($val['errors']), $val['errors'], 422);
    }
    $d = $val['data'];
    $now = now_wib();
    $code = generate_lead_code();
    $ins = $pdo->prepare(
        'INSERT INTO qiscus_leads
            (lead_code, created_at_wib, lead_date, agent_id, source, customer_name, phone_normalized,
             alamat_lengkap, coords, remarks, sub_reason, fu_datetime, notes, updated_at)
         VALUES
            (:lc, :cat, :ld, :aid, :src, :cn, :ph, :alm, :crd, :rem, :sub, :fu, :nt, :uat)'
    );
    $ins->execute([
        ':lc'  => $code,
        ':cat' => $now,
        ':ld'  => $d['lead_date'],
        ':aid' => $d['agent_id'],
        ':src' => 'Qiscus',
        ':cn'  => $d['customer_name'],
        ':ph'  => $d['phone_normalized'],
        ':alm' => $d['alamat_lengkap'],
        ':crd' => $d['coords'],
        ':rem' => $d['remarks'],
        ':sub' => $d['sub_reason'],
        ':fu'  => $d['fu_datetime'],
        ':nt'  => $d['notes'],
        ':uat' => $now,
    ]);
    $newId = (int)$pdo->lastInsertId();
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'LEAD_CREATE', 'qiscus_leads', (string)$newId, [
        'lead_code' => $code,
        'remarks' => $d['remarks'],
        'sub_reason' => $d['sub_reason'],
    ]);

    $stRow = $pdo->prepare('SELECT q.*, u.full_name AS agent_name, u.username AS agent_username, u.initials AS agent_initials FROM qiscus_leads q JOIN users u ON u.id = q.agent_id WHERE q.id = :id');
    $stRow->execute([':id' => $newId]);
    json_response(true, ['lead' => $stRow->fetch()], 'Lead Qiscus berhasil disimpan.', [], 201);
}

if ($method === 'PUT') {
    $leadId = (int)($body['id'] ?? $_GET['id'] ?? 0);
    if ($leadId <= 0) {
        json_response(false, null, 'ID lead tidak valid.', ['id' => 'required'], 422);
    }
    $stEx = $pdo->prepare('SELECT * FROM qiscus_leads WHERE id = :id LIMIT 1');
    $stEx->execute([':id' => $leadId]);
    $existing = $stEx->fetch();
    if (!$existing) {
        json_response(false, null, 'Lead tidak ditemukan.', ['id' => 'not_found'], 404);
    }
    if ($u['role'] !== 'admin' && (int)$existing['agent_id'] !== (int)($u['user_id'] ?? 0)) {
        json_response(false, null, 'Anda tidak berhak mengubah lead milik agent lain.', ['auth' => 'forbidden'], 403);
    }

    $val = validate_and_sanitize_lead_payload($body, $u, $pdo, $existing);
    if (!empty($val['errors'])) {
        json_response(false, null, reset($val['errors']), $val['errors'], 422);
    }
    $d = $val['data'];
    $upd = $pdo->prepare(
        'UPDATE qiscus_leads
         SET agent_id = :aid, source = :src, customer_name = :cn, phone_normalized = :ph,
             alamat_lengkap = :alm, coords = :crd, remarks = :rem, sub_reason = :sub,
             fu_datetime = :fu, notes = :nt, updated_at = :uat
         WHERE id = :id'
    );
    $upd->execute([
        ':aid' => $d['agent_id'],
        ':src' => 'Qiscus',
        ':cn'  => $d['customer_name'],
        ':ph'  => $d['phone_normalized'],
        ':alm' => $d['alamat_lengkap'],
        ':crd' => $d['coords'],
        ':rem' => $d['remarks'],
        ':sub' => $d['sub_reason'],
        ':fu'  => $d['fu_datetime'],
        ':nt'  => $d['notes'],
        ':uat' => now_wib(),
        ':id'  => $leadId,
    ]);
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'LEAD_UPDATE', 'qiscus_leads', (string)$leadId, [
        'remarks' => $d['remarks'],
        'sub_reason' => $d['sub_reason'],
    ]);

    $stRow = $pdo->prepare('SELECT q.*, u.full_name AS agent_name, u.username AS agent_username, u.initials AS agent_initials FROM qiscus_leads q JOIN users u ON u.id = q.agent_id WHERE q.id = :id');
    $stRow->execute([':id' => $leadId]);
    json_response(true, ['lead' => $stRow->fetch()], 'Lead Qiscus berhasil diperbarui.');
}

if ($method === 'DELETE') {
    $leadId = (int)($body['id'] ?? $_GET['id'] ?? 0);
    if ($leadId <= 0) {
        json_response(false, null, 'ID lead tidak valid.', ['id' => 'required'], 422);
    }
    $stEx = $pdo->prepare('SELECT * FROM qiscus_leads WHERE id = :id LIMIT 1');
    $stEx->execute([':id' => $leadId]);
    $existing = $stEx->fetch();
    if (!$existing) {
        json_response(false, null, 'Lead tidak ditemukan.', ['id' => 'not_found'], 404);
    }
    if ($u['role'] !== 'admin' && (int)$existing['agent_id'] !== (int)($u['user_id'] ?? 0)) {
        json_response(false, null, 'Anda tidak berhak menghapus lead milik agent lain.', ['auth' => 'forbidden'], 403);
    }
    $del = $pdo->prepare('DELETE FROM qiscus_leads WHERE id = :id');
    $del->execute([':id' => $leadId]);
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'LEAD_DELETE', 'qiscus_leads', (string)$leadId, [
        'lead_code' => $existing['lead_code'],
    ]);
    json_response(true, ['deleted_id' => $leadId], 'Lead berhasil dihapus.');
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
