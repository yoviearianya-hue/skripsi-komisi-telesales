<?php
/**
 * /api/leads.php
 * CRUD Input Lead Data (sumber Qiscus) + Status Input TMS + Export CSV (tanpa kolom Paket)
 * - source dipaksa 'Qiscus'
 * - phone_normalized selalu 628...
 * - alamat_lengkap wajib, remarks wajib dari 11 Remarks Baku, sub_reason kontekstual wajib
 * - coords wajib jika remarks IN (COVER, UNCOVERAGE, PAID, ACTIVE) + auto-parse URL Google Maps
 * - tms_status: 'Belum Input' | 'Sudah Input' (untuk kroscek & koreksi ulang oleh staff/admin)
 */

require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../lib/remarks.php';
require_once __DIR__ . '/../lib/gsheet_push.php';

$u = require_api_auth();
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function normalize_tms_status(?string $raw): string
{
    $v = strtolower(trim((string)($raw ?? '')));
    if (in_array($v, ['sudah input', 'sudah tms', 'sudah', 'done', 'yes', '1', 'true'], true)) {
        return 'Sudah Input';
    }
    return 'Belum Input';
}

/**
 * Pastikan kolom tms_status, tms_updated_at, tms_updated_by tersedia (SQLite & MySQL/MariaDB).
 * Mencegah error 500 bila kode baru di-deploy sebelum migrasi 002_add_tms_status.sql dijalankan manual.
 */
function ensure_qiscus_tms_columns(PDO $pdo): bool
{
    static $checked = null;
    if ($checked !== null) {
        return $checked;
    }
    $isSqlite = db_driver() === 'sqlite';
    try {
        if ($isSqlite) {
            $cols = array_column($pdo->query('PRAGMA table_info(qiscus_leads)')->fetchAll(), 'name');
            if (!in_array('tms_status', $cols, true)) {
                $pdo->exec("ALTER TABLE qiscus_leads ADD COLUMN tms_status TEXT NOT NULL DEFAULT 'Belum Input'");
            }
            if (!in_array('tms_updated_at', $cols, true)) {
                $pdo->exec('ALTER TABLE qiscus_leads ADD COLUMN tms_updated_at TEXT NULL');
            }
            if (!in_array('tms_updated_by', $cols, true)) {
                $pdo->exec('ALTER TABLE qiscus_leads ADD COLUMN tms_updated_by INTEGER NULL');
            }
            $checked = true;
            return true;
        }

        $hasCol = static function (PDO $pdo, string $col): bool {
            $st = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'qiscus_leads' AND COLUMN_NAME = :c"
            );
            $st->execute([':c' => $col]);
            return ((int)$st->fetchColumn()) > 0;
        };
        if (!$hasCol($pdo, 'tms_status')) {
            $pdo->exec("ALTER TABLE `qiscus_leads` ADD COLUMN `tms_status` VARCHAR(24) NOT NULL DEFAULT 'Belum Input' AFTER `notes`");
        }
        if (!$hasCol($pdo, 'tms_updated_at')) {
            $pdo->exec('ALTER TABLE `qiscus_leads` ADD COLUMN `tms_updated_at` DATETIME NULL AFTER `tms_status`');
        }
        if (!$hasCol($pdo, 'tms_updated_by')) {
            $pdo->exec('ALTER TABLE `qiscus_leads` ADD COLUMN `tms_updated_by` INT(11) NULL AFTER `tms_updated_at`');
        }
        $checked = true;
        return true;
    } catch (Throwable $e) {
        $checked = false;
        return false;
    }
}

$hasTms = ensure_qiscus_tms_columns($pdo);

function build_leads_query(array $u, array $qParams, bool $hasTms, bool $includeTmsFilter = true): array
{
    $filterMode = (($qParams['filter_mode'] ?? 'month') === 'range') ? 'range' : 'month';
    $month = preg_match('/^\d{4}-\d{2}$/', (string)($qParams['month'] ?? '')) ? (string)$qParams['month'] : current_month_wib();
    $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($qParams['date_from'] ?? '')) ? (string)$qParams['date_from'] : ($month . '-01');
    $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($qParams['date_to'] ?? '')) ? (string)$qParams['date_to'] : today_wib();
    $remarks = trim((string)($qParams['remarks'] ?? ''));
    $subReason = trim((string)($qParams['sub_reason'] ?? ''));
    $search = trim((string)($qParams['search'] ?? ''));
    $tmsFilter = trim((string)($qParams['tms_status'] ?? ''));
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
    if ($includeTmsFilter && $hasTms && in_array($tmsFilter, ['Belum Input', 'Sudah Input'], true)) {
        $where[] = 'q.tms_status = :tms_st';
        $bind[':tms_st'] = $tmsFilter;
    }
    if ($search !== '') {
        $where[] = "(q.customer_name LIKE :q1 OR q.phone_normalized LIKE :q2 OR q.alamat_lengkap LIKE :q3 OR COALESCE(q.coords, '') LIKE :q4 OR COALESCE(q.notes, '') LIKE :q5 OR q.lead_code LIKE :q6)";
        $like = '%' . $search . '%';
        for ($i = 1; $i <= 6; $i++) {
            $bind[":q{$i}"] = $like;
        }
    }

    $tmsSelect = $hasTms
        ? 'q.tms_status, q.tms_updated_at, q.tms_updated_by'
        : "'Belum Input' AS tms_status, NULL AS tms_updated_at, NULL AS tms_updated_by";

    $sortKey = strtolower(trim((string)($qParams['sort'] ?? 'newest')));
    $sortMap = [
        'newest'      => 'q.lead_date DESC, q.created_at_wib DESC, q.id DESC',
        'oldest'      => 'q.lead_date ASC, q.created_at_wib ASC, q.id ASC',
        'name_asc'    => 'q.customer_name ASC, q.id DESC',
        'remarks_asc' => 'q.remarks ASC, q.lead_date DESC, q.id DESC',
    ];
    $orderBy = $sortMap[$sortKey] ?? $sortMap['newest'];

    $sql = "SELECT q.*, {$tmsSelect}, u.full_name AS agent_name, u.username AS agent_username, u.initials AS agent_initials
            FROM qiscus_leads q
            JOIN users u ON u.id = q.agent_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY {$orderBy}";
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
    $tmsStatus = array_key_exists('tms_status', $body)
        ? normalize_tms_status((string)$body['tms_status'])
        : normalize_tms_status((string)($existing['tms_status'] ?? 'Belum Input'));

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
            'tms_status'       => $tmsStatus,
            'lead_date'        => $leadDate,
        ],
    ];
}

function fetch_lead_row_by_id(PDO $pdo, int $id, bool $hasTms): ?array
{
    $tmsSelect = $hasTms
        ? 'q.tms_status, q.tms_updated_at, q.tms_updated_by'
        : "'Belum Input' AS tms_status, NULL AS tms_updated_at, NULL AS tms_updated_by";
    $stRow = $pdo->prepare(
        "SELECT q.*, {$tmsSelect}, u.full_name AS agent_name, u.username AS agent_username, u.initials AS agent_initials
         FROM qiscus_leads q JOIN users u ON u.id = q.agent_id WHERE q.id = :id LIMIT 1"
    );
    $stRow->execute([':id' => $id]);
    $row = $stRow->fetch();
    return $row ?: null;
}

if ($method === 'GET') {
    $isCsvExport = (($_GET['export'] ?? '') === 'csv');
    [$sql, $bind] = build_leads_query($u, $_GET, $hasTms, true);

    // Hitung summary & total baris terfilter dengan GROUP BY ringan (tanpa fetch ulang q.*)
    $summary = ['total' => 0, 'sudah_tms' => 0, 'belum_tms' => 0];
    $filteredTotal = 0;
    if ($hasTms) {
        [$sumSql, $sumBind] = build_leads_query($u, $_GET, $hasTms, false);
        $fromPos = strpos($sumSql, 'FROM qiscus_leads q');
        $ordPos = strrpos($sumSql, 'ORDER BY');
        if ($fromPos !== false && $ordPos !== false) {
            $midClause = substr($sumSql, $fromPos, $ordPos - $fromPos);
            $aggSql = "SELECT COALESCE(q.tms_status, 'Belum Input') AS tms_st, COUNT(*) AS cnt {$midClause} GROUP BY COALESCE(q.tms_status, 'Belum Input')";
            $stSum = $pdo->prepare($aggSql);
            $stSum->execute($sumBind);
            foreach ($stSum->fetchAll() as $sr) {
                $cnt = (int)$sr['cnt'];
                $summary['total'] += $cnt;
                if ($sr['tms_st'] === 'Sudah Input') {
                    $summary['sudah_tms'] += $cnt;
                } else {
                    $summary['belum_tms'] += $cnt;
                }
            }
        }
        $tmsFilter = trim((string)($_GET['tms_status'] ?? ''));
        if ($tmsFilter === 'Sudah Input') {
            $filteredTotal = $summary['sudah_tms'];
        } elseif ($tmsFilter === 'Belum Input') {
            $filteredTotal = $summary['belum_tms'];
        } else {
            $filteredTotal = $summary['total'];
        }
    }

    // Pagination server-side (default 25 data terakhir; 'all' dibatasi 5.000 baris JSON agar hemat RAM Paket Student)
    $perPageRaw = strtolower(trim((string)($_GET['per_page'] ?? '25')));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $sortKey = strtolower(trim((string)($qSort = $_GET['sort'] ?? 'newest')));
    if (!in_array($sortKey, ['newest', 'oldest', 'name_asc', 'remarks_asc'], true)) {
        $sortKey = 'newest';
    }

    $pagination = null;
    if (!$isCsvExport) {
        if (!$hasTms) {
            $fromPos2 = strpos($sql, 'FROM qiscus_leads q');
            $ordPos2 = strrpos($sql, 'ORDER BY');
            if ($fromPos2 !== false && $ordPos2 !== false) {
                $cntSql = 'SELECT COUNT(*) ' . substr($sql, $fromPos2, $ordPos2 - $fromPos2);
                $stCnt = $pdo->prepare($cntSql);
                $stCnt->execute($bind);
                $filteredTotal = (int)$stCnt->fetchColumn();
                $summary['total'] = $filteredTotal;
                $summary['belum_tms'] = $filteredTotal;
            }
        }
        if ($perPageRaw === 'all') {
            $limit = 5000;
            $offset = 0;
            $page = 1;
            $totalPages = 1;
            $perPageOut = 'all';
        } else {
            $limit = in_array((int)$perPageRaw, [25, 50, 100], true) ? (int)$perPageRaw : 25;
            $totalPages = max(1, (int)ceil($filteredTotal / $limit));
            if ($page > $totalPages) {
                $page = $totalPages;
            }
            $offset = ($page - 1) * $limit;
            $perPageOut = $limit;
        }
        $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
        $st = $pdo->prepare($sql);
        $st->execute($bind);
        $rows = $st->fetchAll();

        $cntRows = count($rows);
        $pagination = [
            'page'         => $page,
            'per_page'     => $perPageOut,
            'sort'         => $sortKey,
            'total_rows'   => $filteredTotal,
            'total_pages'  => $totalPages,
            'showing_from' => $cntRows > 0 ? ($offset + 1) : 0,
            'showing_to'   => $cntRows > 0 ? ($offset + $cntRows) : 0,
            'capped'       => ($perPageRaw === 'all' && $filteredTotal > 5000),
        ];
    } else {
        $st = $pdo->prepare($sql);
        $st->execute($bind);
        $rows = $st->fetchAll();
    }

    if ($isCsvExport) {
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="lead_data_' . today_wib() . '.csv"');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        // Header resmi TANPA kolom Paket (dengan Input TMS)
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
            'Input TMS',
            'Update TMS (WIB)',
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
                $r['tms_status'] ?? 'Belum Input',
                $r['tms_updated_at'] ?: '-',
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
        'rows'        => $rows,
        'total'       => $filteredTotal,
        'summary'     => $summary,
        'pagination'  => $pagination,
        'tms_enabled' => $hasTms,
        'staff'       => $staffList,
        'taxonomy'    => REMARKS_TAXONOMY,
    ]);
}

$body = read_json_input();
require_csrf_api($body);
$actorId = !empty($u['user_id']) ? (int)$u['user_id'] : null;

if ($method === 'POST') {
    $val = validate_and_sanitize_lead_payload($body, $u, $pdo);
    if (!empty($val['errors'])) {
        json_response(false, null, reset($val['errors']), $val['errors'], 422);
    }
    $d = $val['data'];
    $now = now_wib();
    $code = generate_lead_code();
    if ($hasTms) {
        $ins = $pdo->prepare(
            'INSERT INTO qiscus_leads
                (lead_code, created_at_wib, lead_date, agent_id, source, customer_name, phone_normalized,
                 alamat_lengkap, coords, remarks, sub_reason, fu_datetime, notes, tms_status, tms_updated_at, tms_updated_by, updated_at)
             VALUES
                (:lc, :cat, :ld, :aid, :src, :cn, :ph, :alm, :crd, :rem, :sub, :fu, :nt, :tms, :tuat, :tuby, :uat)'
        );
        $isSudah = ($d['tms_status'] === 'Sudah Input');
        $ins->execute([
            ':lc'   => $code,
            ':cat'  => $now,
            ':ld'   => $d['lead_date'],
            ':aid'  => $d['agent_id'],
            ':src'  => 'Qiscus',
            ':cn'   => $d['customer_name'],
            ':ph'   => $d['phone_normalized'],
            ':alm'  => $d['alamat_lengkap'],
            ':crd'  => $d['coords'],
            ':rem'  => $d['remarks'],
            ':sub'  => $d['sub_reason'],
            ':fu'   => $d['fu_datetime'],
            ':nt'   => $d['notes'],
            ':tms'  => $d['tms_status'],
            ':tuat' => $isSudah ? $now : null,
            ':tuby' => $isSudah ? $actorId : null,
            ':uat'  => $now,
        ]);
    } else {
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
    }
    $newId = (int)$pdo->lastInsertId();
    write_audit_log($pdo, $actorId, 'LEAD_CREATE', 'qiscus_leads', (string)$newId, [
        'lead_code'  => $code,
        'remarks'    => $d['remarks'],
        'sub_reason' => $d['sub_reason'],
        'tms_status' => $d['tms_status'],
    ]);

    $createdRow = fetch_lead_row_by_id($pdo, $newId, $hasTms);
    $gsPush = $createdRow ? gsheet_push_lead_event($pdo, 'upsert', $createdRow) : ['sent' => false];
    $msgCreate = !empty($gsPush['sent'])
        ? 'Lead Data berhasil disimpan & disinkronkan ke Google Sheet.'
        : 'Lead Data berhasil disimpan.';
    json_response(true, ['lead' => $createdRow, 'gsheet_sync' => $gsPush], $msgCreate, [], 201);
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

    // Aksi cepat kroscek / toggle status Sudah TMS
    if (strtolower(trim((string)($body['action'] ?? ''))) === 'toggle_tms') {
        if (!$hasTms) {
            json_response(false, null, 'Kolom tms_status belum tersedia. Jalankan migrasi 002_add_tms_status.sql di phpMyAdmin.', ['tms' => 'missing_column'], 500);
        }
        $newTms = normalize_tms_status((string)($body['tms_status'] ?? 'Sudah Input'));
        $now = now_wib();
        $pdo->prepare(
            'UPDATE qiscus_leads
             SET tms_status = :tms, tms_updated_at = :tuat, tms_updated_by = :tuby, updated_at = :uat
             WHERE id = :id'
        )->execute([
            ':tms'  => $newTms,
            ':tuat' => $now,
            ':tuby' => $actorId,
            ':uat'  => $now,
            ':id'   => $leadId,
        ]);
        write_audit_log($pdo, $actorId, 'LEAD_TMS_UPDATE', 'qiscus_leads', (string)$leadId, [
            'lead_code'  => $existing['lead_code'],
            'tms_status' => $newTms,
        ]);
        $updatedTmsRow = fetch_lead_row_by_id($pdo, $leadId, $hasTms);
        $gsPush = $updatedTmsRow ? gsheet_push_lead_event($pdo, 'upsert', $updatedTmsRow) : ['sent' => false];
        $msg = $newTms === 'Sudah Input'
            ? "Data '{$existing['customer_name']}' telah dikroscek & ditandai Sudah Input TMS."
            : "Status TMS '{$existing['customer_name']}' dikembalikan ke Belum Input untuk koreksi ulang.";
        if (!empty($gsPush['sent'])) $msg .= ' (Tersinkron ke GSheet)';
        json_response(true, ['lead' => $updatedTmsRow, 'gsheet_sync' => $gsPush], $msg);
    }

    $val = validate_and_sanitize_lead_payload($body, $u, $pdo, $existing);
    if (!empty($val['errors'])) {
        json_response(false, null, reset($val['errors']), $val['errors'], 422);
    }
    $d = $val['data'];
    $now = now_wib();
    if ($hasTms) {
        $prevTms = (string)($existing['tms_status'] ?? 'Belum Input');
        $tmsChanged = ($prevTms !== $d['tms_status']);
        $pdo->prepare(
            'UPDATE qiscus_leads
             SET agent_id = :aid, source = :src, customer_name = :cn, phone_normalized = :ph,
                 alamat_lengkap = :alm, coords = :crd, remarks = :rem, sub_reason = :sub,
                 fu_datetime = :fu, notes = :nt, tms_status = :tms,
                 tms_updated_at = :tuat, tms_updated_by = :tuby, updated_at = :uat
             WHERE id = :id'
        )->execute([
            ':aid'  => $d['agent_id'],
            ':src'  => 'Qiscus',
            ':cn'   => $d['customer_name'],
            ':ph'   => $d['phone_normalized'],
            ':alm'  => $d['alamat_lengkap'],
            ':crd'  => $d['coords'],
            ':rem'  => $d['remarks'],
            ':sub'  => $d['sub_reason'],
            ':fu'   => $d['fu_datetime'],
            ':nt'   => $d['notes'],
            ':tms'  => $d['tms_status'],
            ':tuat' => $tmsChanged ? $now : ($existing['tms_updated_at'] ?? null),
            ':tuby' => $tmsChanged ? $actorId : ($existing['tms_updated_by'] ?? null),
            ':uat'  => $now,
            ':id'   => $leadId,
        ]);
    } else {
        $pdo->prepare(
            'UPDATE qiscus_leads
             SET agent_id = :aid, source = :src, customer_name = :cn, phone_normalized = :ph,
                 alamat_lengkap = :alm, coords = :crd, remarks = :rem, sub_reason = :sub,
                 fu_datetime = :fu, notes = :nt, updated_at = :uat
             WHERE id = :id'
        )->execute([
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
            ':id'  => $leadId,
        ]);
    }
    write_audit_log($pdo, $actorId, 'LEAD_UPDATE', 'qiscus_leads', (string)$leadId, [
        'remarks'    => $d['remarks'],
        'sub_reason' => $d['sub_reason'],
        'tms_status' => $d['tms_status'],
    ]);

    $updatedRow = fetch_lead_row_by_id($pdo, $leadId, $hasTms);
    $gsPush = $updatedRow ? gsheet_push_lead_event($pdo, 'upsert', $updatedRow, [
        'lead_date'        => (string)$existing['lead_date'],
        'phone_normalized' => (string)$existing['phone_normalized'],
    ]) : ['sent' => false];
    $msgUpd = !empty($gsPush['sent'])
        ? 'Lead Data berhasil diperbarui & disinkronkan ke Google Sheet.'
        : 'Lead Data berhasil diperbarui.';
    json_response(true, ['lead' => $updatedRow, 'gsheet_sync' => $gsPush], $msgUpd);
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
    write_audit_log($pdo, $actorId, 'LEAD_DELETE', 'qiscus_leads', (string)$leadId, [
        'lead_code' => $existing['lead_code'],
    ]);
    $gsPush = gsheet_push_lead_event($pdo, 'delete', $existing);
    $msgDel = !empty($gsPush['sent'])
        ? 'Lead Data berhasil dihapus & disinkronkan ke Google Sheet.'
        : 'Lead Data berhasil dihapus.';
    json_response(true, ['deleted_id' => $leadId, 'gsheet_sync' => $gsPush], $msgDel);
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
