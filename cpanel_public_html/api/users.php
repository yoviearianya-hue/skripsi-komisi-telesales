<?php
/**
 * /api/users.php
 * Manajemen Akun Admin & Staff/Agent (Khusus Admin — RBAC 403 untuk Staff)
 * - GET    : Daftar seluruh akun `users` (tanpa password_hash) + target bulan berjalan + ringkasan
 * - POST   : Buat akun baru (admin / staff) + password BCrypt + target awal untuk staff
 * - PUT    : Update profil/role/status/target ATAU reset password (`action: 'reset_password'`)
 * - DELETE : Nonaktifkan akun secara aman (soft-deactivate `is_active = 0`, menjaga FK `qiscus_leads`)
 */

require_once __DIR__ . '/_init.php';

$u = require_api_auth(['admin']);
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$actorId = !empty($u['user_id']) ? (int)$u['user_id'] : null;

function derive_initials(string $fullName): string
{
    $words = preg_split('/\s+/', trim($fullName)) ?: [];
    if (empty($words)) {
        return 'AW';
    }
    $first = strtoupper(substr($words[0], 0, 1));
    $second = isset($words[1])
        ? strtoupper(substr($words[1], 0, 1))
        : strtoupper(substr($words[0], 1, 1));
    $init = $first . $second;
    return $init !== '' ? substr($init, 0, 10) : 'AW';
}

function validate_strong_password(string $pw): ?string
{
    if (strlen($pw) < 8) {
        return 'Password minimal 8 karakter.';
    }
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/[0-9]/', $pw)) {
        return 'Password wajib mengandung kombinasi huruf dan angka.';
    }
    if (strlen($pw) > 128) {
        return 'Password maksimal 128 karakter.';
    }
    return null;
}

function count_active_admins(PDO $pdo): int
{
    return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
}

function upsert_agent_target_portable(
    PDO $pdo,
    string $periodMonth,
    int $agentId,
    string $levelName,
    int $targetReg,
    int $targetYearly
): void {
    $level = strtoupper(trim($levelName)) === 'ASSOCIATE' ? 'ASSOCIATE' : 'SENIOR';
    $tReg = max(0, $targetReg);
    $tYr = max(0, $targetYearly);
    $tAll = $tReg + $tYr;
    $dailyNorm = $level === 'ASSOCIATE' ? 2 : 3;

    $chk = $pdo->prepare('SELECT id FROM agent_monthly_targets WHERE period_month = :pm AND agent_id = :aid LIMIT 1');
    $chk->execute([':pm' => $periodMonth, ':aid' => $agentId]);
    $existingId = $chk->fetchColumn();
    if ($existingId) {
        $pdo->prepare(
            'UPDATE agent_monthly_targets
             SET level_name = :lv, target_reguler = :tr, target_yearly = :ty, target_all = :ta, daily_paid_norm = :dn
             WHERE id = :id'
        )->execute([
            ':lv' => $level,
            ':tr' => $tReg,
            ':ty' => $tYr,
            ':ta' => $tAll,
            ':dn' => $dailyNorm,
            ':id' => (int)$existingId,
        ]);
    } else {
        $pdo->prepare(
            'INSERT INTO agent_monthly_targets (period_month, agent_id, level_name, target_reguler, target_yearly, target_all, daily_paid_norm)
             VALUES (:pm, :aid, :lv, :tr, :ty, :ta, :dn)'
        )->execute([
            ':pm'  => $periodMonth,
            ':aid' => $agentId,
            ':lv'  => $level,
            ':tr'  => $tReg,
            ':ty'  => $tYr,
            ':ta'  => $tAll,
            ':dn'  => $dailyNorm,
        ]);
    }
}

if ($method === 'GET') {
    $periodMonth = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['period_month'] ?? ''))
        ? (string)$_GET['period_month']
        : current_month_wib();
    $roleFilter = strtolower(trim((string)($_GET['role'] ?? '')));
    $statusFilter = strtolower(trim((string)($_GET['status'] ?? '')));
    $search = strtolower(trim((string)($_GET['search'] ?? '')));

    $st = $pdo->prepare(
        'SELECT u.id, u.username, u.full_name, u.initials, u.role, u.agent_key, u.leader_scope,
                u.is_active, u.must_change_password, u.created_at,
                t.level_name AS target_level, t.target_reguler, t.target_yearly, t.target_all
         FROM users u
         LEFT JOIN agent_monthly_targets t
           ON t.agent_id = u.id AND t.period_month = :pm
         ORDER BY CASE WHEN u.role = \'admin\' THEN 0 ELSE 1 END ASC, u.is_active DESC, u.full_name ASC'
    );
    $st->execute([':pm' => $periodMonth]);
    $allRows = $st->fetchAll();

    $summary = [
        'total'       => 0,
        'admins'      => 0,
        'staff'       => 0,
        'active'      => 0,
        'inactive'    => 0,
        'must_change' => 0,
    ];
    $filtered = [];
    foreach ($allRows as $r) {
        $summary['total']++;
        if ($r['role'] === 'admin') $summary['admins']++; else $summary['staff']++;
        if ((int)$r['is_active'] === 1) $summary['active']++; else $summary['inactive']++;
        if ((int)$r['must_change_password'] === 1) $summary['must_change']++;

        if (in_array($roleFilter, ['admin', 'staff'], true) && $r['role'] !== $roleFilter) continue;
        if ($statusFilter === 'active' && (int)$r['is_active'] !== 1) continue;
        if ($statusFilter === 'inactive' && (int)$r['is_active'] !== 0) continue;
        if ($search !== '') {
            $hay = strtolower(implode(' ', [
                (string)$r['username'],
                (string)$r['full_name'],
                (string)($r['agent_key'] ?? ''),
                (string)($r['leader_scope'] ?? ''),
            ]));
            if (!str_contains($hay, $search)) continue;
        }

        $filtered[] = [
            'id'                   => (int)$r['id'],
            'username'             => (string)$r['username'],
            'full_name'            => (string)$r['full_name'],
            'initials'             => (string)$r['initials'],
            'role'                 => (string)$r['role'],
            'agent_key'            => (string)($r['agent_key'] ?? ''),
            'leader_scope'         => (string)($r['leader_scope'] ?? ''),
            'is_active'            => (int)$r['is_active'],
            'must_change_password' => (int)$r['must_change_password'],
            'created_at'           => (string)($r['created_at'] ?? ''),
            'target_level'         => (string)($r['target_level'] ?? ''),
            'target_reguler'       => $r['target_reguler'] !== null ? (int)$r['target_reguler'] : null,
            'target_yearly'        => $r['target_yearly'] !== null ? (int)$r['target_yearly'] : null,
            'target_all'           => $r['target_all'] !== null ? (int)$r['target_all'] : null,
        ];
    }

    json_response(true, [
        'period_month' => $periodMonth,
        'summary'      => $summary,
        'rows'         => $filtered,
        'current_uid'  => (($u['auth_source'] ?? '') === 'mysql_users') ? (int)$u['user_id'] : 0,
    ]);
}

$body = read_json_input();
require_csrf_api($body);

if ($method === 'POST') {
    $username = strtolower(trim((string)($body['username'] ?? '')));
    $fullName = trim((string)($body['full_name'] ?? ''));
    $role = strtolower(trim((string)($body['role'] ?? 'staff')));
    $password = (string)($body['password'] ?? '');
    $confirm = isset($body['password_confirm']) ? (string)$body['password_confirm'] : $password;
    $initialsIn = strtoupper(trim((string)($body['initials'] ?? '')));
    $agentKeyIn = strtoupper(trim((string)($body['agent_key'] ?? '')));
    $leaderScopeIn = trim((string)($body['leader_scope'] ?? ''));
    $isActive = array_key_exists('is_active', $body) ? ((int)!empty($body['is_active'])) : 1;
    $mustChange = array_key_exists('must_change_password', $body) ? ((int)!empty($body['must_change_password'])) : 1;
    $periodMonth = preg_match('/^\d{4}-\d{2}$/', (string)($body['period_month'] ?? ''))
        ? (string)$body['period_month']
        : current_month_wib();

    $errs = [];
    if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/', $username)) {
        $errs['username'] = 'Username 3-40 karakter, hanya huruf kecil, angka, titik, garis bawah, atau strip.';
    }
    if (strlen($fullName) < 2 || strlen($fullName) > 120) {
        $errs['full_name'] = 'Nama lengkap wajib 2-120 karakter.';
    }
    if (!in_array($role, ['admin', 'staff'], true)) {
        $errs['role'] = 'Role wajib admin atau staff.';
    }
    $pwErr = validate_strong_password($password);
    if ($pwErr !== null) {
        $errs['password'] = $pwErr;
    } elseif ($confirm !== $password) {
        $errs['password_confirm'] = 'Konfirmasi password tidak sama.';
    }
    if (!empty($errs)) {
        json_response(false, null, implode(' ', array_values($errs)), $errs, 422);
    }

    $chkDup = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = :u LIMIT 1');
    $chkDup->execute([':u' => $username]);
    if ($chkDup->fetchColumn()) {
        json_response(false, null, "Username '{$username}' sudah terdaftar.", ['username' => 'duplicate'], 409);
    }

    $initials = $initialsIn !== '' ? substr(preg_replace('/[^A-Z0-9]/', '', $initialsIn) ?: 'AW', 0, 10) : derive_initials($fullName);
    $agentKey = $role === 'staff'
        ? ($agentKeyIn !== '' ? substr($agentKeyIn, 0, 120) : strtoupper(substr($fullName, 0, 120)))
        : ($agentKeyIn !== '' ? substr($agentKeyIn, 0, 120) : null);
    $leaderScope = $leaderScopeIn !== ''
        ? substr($leaderScopeIn, 0, 120)
        : ($role === 'admin' ? 'Semua Leader' : 'Yovi Arian');
    $hash = password_hash($password, PASSWORD_BCRYPT);

    $pdo->prepare(
        'INSERT INTO users (username, password_hash, full_name, initials, role, agent_key, leader_scope, is_active, must_change_password, created_at)
         VALUES (:u, :ph, :fn, :in, :rl, :ak, :ls, :act, :mc, :ca)'
    )->execute([
        ':u'   => $username,
        ':ph'  => $hash,
        ':fn'  => $fullName,
        ':in'  => $initials,
        ':rl'  => $role,
        ':ak'  => $agentKey,
        ':ls'  => $leaderScope,
        ':act' => $isActive,
        ':mc'  => $mustChange,
        ':ca'  => now_wib(),
    ]);
    $newId = (int)$pdo->lastInsertId();

    if ($role === 'staff') {
        $tLevel = strtoupper(trim((string)($body['target_level'] ?? 'SENIOR'))) === 'ASSOCIATE' ? 'ASSOCIATE' : 'SENIOR';
        $tReg = array_key_exists('target_reguler', $body) && $body['target_reguler'] !== '' ? (int)$body['target_reguler'] : ($tLevel === 'ASSOCIATE' ? 46 : 50);
        $tYr = array_key_exists('target_yearly', $body) && $body['target_yearly'] !== '' ? (int)$body['target_yearly'] : ($tLevel === 'ASSOCIATE' ? 4 : 5);
        upsert_agent_target_portable($pdo, $periodMonth, $newId, $tLevel, $tReg, $tYr);
    }

    write_audit_log($pdo, $actorId, 'USER_CREATE', 'users', (string)$newId, [
        'username'             => $username,
        'full_name'            => $fullName,
        'role'                 => $role,
        'leader_scope'         => $leaderScope,
        'is_active'            => $isActive,
        'must_change_password' => $mustChange,
    ]);

    json_response(true, [
        'id'        => $newId,
        'username'  => $username,
        'full_name' => $fullName,
        'role'      => $role,
    ], "Akun '{$username}' ({$role}) berhasil dibuat.", [], 201);
}

if ($method === 'PUT') {
    $id = (int)($body['id'] ?? 0);
    $action = strtolower(trim((string)($body['action'] ?? 'update')));
    if ($id <= 0) {
        json_response(false, null, 'ID pengguna tidak valid.', ['id' => 'invalid'], 422);
    }

    $st = $pdo->prepare('SELECT id, username, full_name, initials, role, agent_key, leader_scope, is_active, must_change_password FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $id]);
    $target = $st->fetch();
    if (!$target) {
        json_response(false, null, 'Akun pengguna tidak ditemukan.', ['id' => 'not_found'], 404);
    }

    if ($action === 'reset_password') {
        $newPw = (string)($body['new_password'] ?? '');
        $confirmPw = isset($body['confirm_password']) ? (string)$body['confirm_password'] : $newPw;
        $mustChange = array_key_exists('must_change_password', $body) ? ((int)!empty($body['must_change_password'])) : 1;

        $pwErr = validate_strong_password($newPw);
        if ($pwErr !== null) {
            json_response(false, null, $pwErr, ['new_password' => $pwErr], 422);
        }
        if ($confirmPw !== $newPw) {
            json_response(false, null, 'Konfirmasi password baru tidak sama.', ['confirm_password' => 'mismatch'], 422);
        }

        $hash = password_hash($newPw, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password_hash = :ph, must_change_password = :mc WHERE id = :id')
            ->execute([':ph' => $hash, ':mc' => $mustChange, ':id' => $id]);

        write_audit_log($pdo, $actorId, 'USER_RESET_PASSWORD', 'users', (string)$id, [
            'username'             => (string)$target['username'],
            'must_change_password' => $mustChange,
        ]);

        json_response(true, [
            'id'       => $id,
            'username' => (string)$target['username'],
        ], "Password untuk '{$target['username']}' berhasil direset.");
    }

    // Update profil / role / status / target
    $fullName = array_key_exists('full_name', $body) ? trim((string)$body['full_name']) : (string)$target['full_name'];
    $role = array_key_exists('role', $body) ? strtolower(trim((string)$body['role'])) : (string)$target['role'];
    $initialsIn = array_key_exists('initials', $body) ? strtoupper(trim((string)$body['initials'])) : (string)$target['initials'];
    $agentKeyIn = array_key_exists('agent_key', $body) ? strtoupper(trim((string)$body['agent_key'])) : (string)($target['agent_key'] ?? '');
    $leaderScopeIn = array_key_exists('leader_scope', $body) ? trim((string)$body['leader_scope']) : (string)($target['leader_scope'] ?? '');
    $isActive = array_key_exists('is_active', $body) ? ((int)!empty($body['is_active'])) : (int)$target['is_active'];
    $mustChange = array_key_exists('must_change_password', $body) ? ((int)!empty($body['must_change_password'])) : (int)$target['must_change_password'];
    $periodMonth = preg_match('/^\d{4}-\d{2}$/', (string)($body['period_month'] ?? ''))
        ? (string)$body['period_month']
        : current_month_wib();

    if (strlen($fullName) < 2 || strlen($fullName) > 120) {
        json_response(false, null, 'Nama lengkap wajib 2-120 karakter.', ['full_name' => 'invalid'], 422);
    }
    if (!in_array($role, ['admin', 'staff'], true)) {
        json_response(false, null, 'Role wajib admin atau staff.', ['role' => 'invalid'], 422);
    }

    $isSelfMysql = (($u['auth_source'] ?? '') === 'mysql_users') && ((int)$u['user_id'] === $id);
    if ($isSelfMysql && $isActive === 0) {
        json_response(false, null, 'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang login.', ['is_active' => 'self'], 422);
    }
    if ($isSelfMysql && $role !== 'admin') {
        json_response(false, null, 'Anda tidak dapat menurunkan role akun Admin Anda sendiri.', ['role' => 'self'], 422);
    }

    $wasActiveAdmin = ($target['role'] === 'admin' && (int)$target['is_active'] === 1);
    $willBeActiveAdmin = ($role === 'admin' && $isActive === 1);
    if ($wasActiveAdmin && !$willBeActiveAdmin && count_active_admins($pdo) <= 1) {
        json_response(false, null, 'Sistem wajib memiliki minimal 1 akun Admin aktif.', ['admin' => 'last_admin'], 422);
    }

    $initials = $initialsIn !== '' ? substr(preg_replace('/[^A-Z0-9]/', '', $initialsIn) ?: 'AW', 0, 10) : derive_initials($fullName);
    $agentKey = $role === 'staff'
        ? ($agentKeyIn !== '' ? substr($agentKeyIn, 0, 120) : strtoupper(substr($fullName, 0, 120)))
        : ($agentKeyIn !== '' ? substr($agentKeyIn, 0, 120) : null);
    $leaderScope = $leaderScopeIn !== '' ? substr($leaderScopeIn, 0, 120) : ($role === 'admin' ? 'Semua Leader' : 'Yovi Arian');

    $pdo->prepare(
        'UPDATE users
         SET full_name = :fn, initials = :in, role = :rl, agent_key = :ak, leader_scope = :ls, is_active = :act, must_change_password = :mc
         WHERE id = :id'
    )->execute([
        ':fn'  => $fullName,
        ':in'  => $initials,
        ':rl'  => $role,
        ':ak'  => $agentKey,
        ':ls'  => $leaderScope,
        ':act' => $isActive,
        ':mc'  => $mustChange,
        ':id'  => $id,
    ]);

    if ($role === 'staff' && (array_key_exists('target_level', $body) || array_key_exists('target_reguler', $body) || array_key_exists('target_yearly', $body))) {
        $tLevel = strtoupper(trim((string)($body['target_level'] ?? 'SENIOR'))) === 'ASSOCIATE' ? 'ASSOCIATE' : 'SENIOR';
        $tReg = array_key_exists('target_reguler', $body) && $body['target_reguler'] !== '' ? (int)$body['target_reguler'] : ($tLevel === 'ASSOCIATE' ? 46 : 50);
        $tYr = array_key_exists('target_yearly', $body) && $body['target_yearly'] !== '' ? (int)$body['target_yearly'] : ($tLevel === 'ASSOCIATE' ? 4 : 5);
        upsert_agent_target_portable($pdo, $periodMonth, $id, $tLevel, $tReg, $tYr);
    }

    write_audit_log($pdo, $actorId, 'USER_UPDATE', 'users', (string)$id, [
        'username'             => (string)$target['username'],
        'role'                 => $role,
        'is_active'            => $isActive,
        'must_change_password' => $mustChange,
        'leader_scope'         => $leaderScope,
    ]);

    json_response(true, ['id' => $id], "Akun '{$target['username']}' berhasil diperbarui.");
}

if ($method === 'DELETE') {
    $id = (int)($body['id'] ?? $_GET['id'] ?? 0);
    if ($id <= 0) {
        json_response(false, null, 'ID pengguna tidak valid.', ['id' => 'invalid'], 422);
    }
    $st = $pdo->prepare('SELECT id, username, role, is_active FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $id]);
    $target = $st->fetch();
    if (!$target) {
        json_response(false, null, 'Akun pengguna tidak ditemukan.', ['id' => 'not_found'], 404);
    }

    $isSelfMysql = (($u['auth_source'] ?? '') === 'mysql_users') && ((int)$u['user_id'] === $id);
    if ($isSelfMysql) {
        json_response(false, null, 'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang login.', ['id' => 'self'], 422);
    }
    if ($target['role'] === 'admin' && (int)$target['is_active'] === 1 && count_active_admins($pdo) <= 1) {
        json_response(false, null, 'Sistem wajib memiliki minimal 1 akun Admin aktif.', ['admin' => 'last_admin'], 422);
    }

    $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute([':id' => $id]);
    write_audit_log($pdo, $actorId, 'USER_DEACTIVATE', 'users', (string)$id, ['username' => (string)$target['username']]);
    json_response(true, ['deactivated_id' => $id], "Akun '{$target['username']}' dinonaktifkan (histori lead & absensi tetap aman).");
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
