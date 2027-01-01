<?php
/**
 * /api/attendance.php
 * - GET : Daftar absensi harian/bulanan (Staff hanya miliknya, Admin semua 12 staff)
 * - PUT : Ubah status & catatan absensi (Khusus Admin)
 */

require_once __DIR__ . '/_init.php';

$u = require_api_auth();
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $mode = ($_GET['mode'] ?? 'day') === 'month' ? 'month' : 'day';
    $workDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : today_wib();
    $month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : current_month_wib();
    $filterAgentId = ($u['role'] === 'admin' && !empty($_GET['agent_id'])) ? (int)$_GET['agent_id'] : 0;

    if ($mode === 'day') {
        $schedDefault = schedule_for_date($workDate);
        if ($u['role'] === 'admin') {
            $sql = "SELECT u.id AS user_id, u.username, u.full_name, u.initials,
                           a.id AS attendance_id, :wd AS work_date, a.login_time,
                           COALESCE(a.schedule_label, :sch) AS schedule_label,
                           COALESCE(a.status, 'Belum Login') AS status,
                           a.notes, a.updated_at
                    FROM users u
                    LEFT JOIN attendance a ON a.user_id = u.id AND a.work_date = :wd2
                    WHERE u.role = 'staff' AND u.is_active = 1";
            $bind = [':wd' => $workDate, ':sch' => $schedDefault, ':wd2' => $workDate];
            if ($filterAgentId > 0) {
                $sql .= ' AND u.id = :aid';
                $bind[':aid'] = $filterAgentId;
            }
            $sql .= ' ORDER BY u.id ASC';
        } else {
            $sql = "SELECT u.id AS user_id, u.username, u.full_name, u.initials,
                           a.id AS attendance_id, :wd AS work_date, a.login_time,
                           COALESCE(a.schedule_label, :sch) AS schedule_label,
                           COALESCE(a.status, 'Belum Login') AS status,
                           a.notes, a.updated_at
                    FROM users u
                    LEFT JOIN attendance a ON a.user_id = u.id AND a.work_date = :wd2
                    WHERE u.id = :self_id";
            $bind = [':wd' => $workDate, ':sch' => $schedDefault, ':wd2' => $workDate, ':self_id' => (int)$u['user_id']];
        }
        $st = $pdo->prepare($sql);
        $st->execute($bind);
        $rows = $st->fetchAll();
    } else {
        $mExpr = db_month_expr('a.work_date');
        $where = ["{$mExpr} = :pm"];
        $bind = [':pm' => $month];
        if ($u['role'] !== 'admin') {
            $where[] = 'a.user_id = :self_id';
            $bind[':self_id'] = (int)$u['user_id'];
        } elseif ($filterAgentId > 0) {
            $where[] = 'a.user_id = :aid';
            $bind[':aid'] = $filterAgentId;
        }
        $st = $pdo->prepare(
            'SELECT a.*, a.id AS attendance_id, u.username, u.full_name, u.initials
             FROM attendance a
             JOIN users u ON u.id = a.user_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY a.work_date DESC, u.id ASC'
        );
        $st->execute($bind);
        $rows = $st->fetchAll();
    }

    json_response(true, [
        'mode'           => $mode,
        'work_date'      => $workDate,
        'month'          => $month,
        'schedule_today' => schedule_for_date($workDate),
        'device_check'   => detect_device_is_desktop(),
        'rows'           => $rows,
    ]);
}

if ($method === 'PUT' || $method === 'POST') {
    $body = read_json_input();
    require_csrf_api($body);
    $action = strtolower(trim((string)($body['action'] ?? 'admin_update')));

    // Staff absen mandiri hari ini (wajib Laptop / PC saja — HP / Tablet ditolak 403)
    if ($action === 'checkin_self') {
        $clientDev = is_array($body['client_device'] ?? null) ? $body['client_device'] : [];
        $devCheck = detect_device_is_desktop($clientDev);
        if (!$devCheck['is_desktop']) {
            write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'ATTENDANCE_BLOCKED_NON_PC', 'attendance', today_wib(), [
                'username'    => (string)($u['username'] ?? ''),
                'device_type' => $devCheck['device_type'],
            ]);
            json_response(false, ['device_check' => $devCheck], $devCheck['reason'], ['device' => 'desktop_only'], 403);
        }
        $selfUid = (int)($u['user_id'] ?? 0);
        if ($selfUid <= 0) {
            json_response(false, null, 'Akun Anda belum terhubung ke tabel users.', ['user_id' => 'missing'], 422);
        }
        $rec = record_staff_attendance_on_login($pdo, $selfUid);
        json_response(true, ['attendance' => $rec, 'device_check' => $devCheck], 'Absensi hari ini berhasil tercatat melalui Laptop / PC.');
    }

    if ($u['role'] !== 'admin') {
        json_response(false, null, 'Hanya Admin yang dapat mengubah status absensi tim.', ['auth' => 'forbidden'], 403);
    }

    $targetUserId = (int)($body['user_id'] ?? 0);
    $workDate = trim((string)($body['work_date'] ?? ''));
    $status = trim((string)($body['status'] ?? ''));
    $notes = trim((string)($body['notes'] ?? ''));
    $allowedStatus = ['Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpha'];

    if ($targetUserId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
        json_response(false, null, 'Parameter user_id atau work_date tidak valid.', ['attendance' => 'invalid_params'], 422);
    }
    if (!in_array($status, $allowedStatus, true)) {
        json_response(false, null, 'Status absensi harus salah satu dari: ' . implode(', ', $allowedStatus), ['status' => 'invalid'], 422);
    }

    $stUser = $pdo->prepare("SELECT id, full_name FROM users WHERE id = :id AND role = 'staff' LIMIT 1");
    $stUser->execute([':id' => $targetUserId]);
    if (!$stUser->fetch()) {
        json_response(false, null, 'Staff tidak ditemukan.', ['user_id' => 'not_found'], 404);
    }

    $sched = schedule_for_date($workDate);
    db_upsert_attendance($pdo, $targetUserId, $workDate, null, $sched, $status, $notes !== '' ? $notes : null, (int)($u['user_id'] ?? 0) ?: null);
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'ATTENDANCE_UPDATE', 'attendance', "{$targetUserId}:{$workDate}", [
        'status' => $status,
        'notes' => $notes,
    ]);

    json_response(true, [
        'user_id'        => $targetUserId,
        'work_date'      => $workDate,
        'schedule_label' => $sched,
        'status'         => $status,
        'notes'          => $notes,
    ], 'Status absensi berhasil diperbarui.');
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
