<?php
/**
 * /api/auth.php
 * - GET              : Cek sesi aktif + status absensi hari ini
 * - POST login       : Login terpadu (MySQL users + store legacy) + auto-absensi WIB untuk Staff
 * - POST logout      : Logout sesi aman
 * - POST change_password : Ubah password (wajib saat must_change_password=1 atau sukarela)
 * - POST demo_switch : Hanya aktif saat APP_ENV=local (tersembunyi di produksi)
 */

require_once __DIR__ . '/_init.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$paths = api_legacy_paths();

if ($method === 'GET') {
    $u = current_auth_user();
    $attToday = null;
    if ($u && !empty($u['user_id'])) {
        $pdo = db_conn();
        if ($pdo) {
            $st = $pdo->prepare('SELECT * FROM attendance WHERE user_id = :uid AND work_date = :wd LIMIT 1');
            $st->execute([':uid' => (int)$u['user_id'], ':wd' => today_wib()]);
            $attToday = $st->fetch() ?: null;
        }
    }
    json_response(true, [
        'authenticated'    => $u !== null,
        'user'             => $u,
        'csrf_token'       => get_csrf_token(),
        'app_env'          => is_local_env() ? 'local' : 'production',
        'attendance_today' => $attToday,
        'server_time_wib'  => now_wib(),
    ], $u ? 'Sesi aktif' : 'Belum login');
}

if ($method !== 'POST') {
    json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
}

$body = read_json_input();
require_csrf_api($body);
$action = strtolower(trim((string)($body['action'] ?? 'login')));

if ($action === 'logout') {
    $uCur = current_auth_user();
    if ($uCur && ($uCur['legacy_role'] ?? '') === 'Leader' && empty($uCur['is_admin_master'])) {
        $locks = load_json_safe($paths['leader_locks'], []);
        $uk = strtolower(trim((string)($uCur['username'] ?? '')));
        if ($uk !== '' && isset($locks[$uk]) && is_array($locks[$uk])) {
            $locks[$uk]['active_logged_in'] = false;
            $locks[$uk]['active_session_id'] = '';
            @file_put_contents($paths['leader_locks'], json_encode($locks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }
    $pdo = db_conn();
    if ($pdo && $uCur) {
        write_audit_log($pdo, !empty($uCur['user_id']) ? (int)$uCur['user_id'] : null, 'AUTH_LOGOUT', 'users', (string)($uCur['username'] ?? ''));
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies') && PHP_SAPI !== 'cli') {
        $p = session_get_cookie_params();
        @setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (PHP_SAPI !== 'cli') {
        @session_destroy();
        @session_start();
    }
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    json_response(true, ['csrf_token' => $_SESSION['csrf_token']], 'Berhasil logout.');
}

if ($action === 'change_password') {
    $uCur = require_api_auth();
    if (($uCur['auth_source'] ?? '') !== 'mysql_users' || empty($uCur['user_id'])) {
        json_response(false, null, 'Perubahan password akun store legacy dilakukan melalui panel Super Admin di Portal 11 Leader.', [], 400);
    }
    $curPass = (string)($body['current_password'] ?? '');
    $newPass = trim((string)($body['new_password'] ?? ''));
    $confPass = trim((string)($body['confirm_password'] ?? ''));
    if ($curPass === '' || strlen($newPass) < 8 || !preg_match('/[A-Za-z]/', $newPass) || !preg_match('/[0-9]/', $newPass) || $newPass !== $confPass) {
        json_response(false, null, 'Password baru minimal 8 karakter, wajib kombinasi huruf dan angka, dan konfirmasi harus sama.', ['password' => 'invalid'], 422);
    }
    $pdo = db_require();
    $st = $pdo->prepare('SELECT id, password_hash FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => (int)$uCur['user_id']]);
    $row = $st->fetch();
    if (!$row || !password_verify($curPass, (string)$row['password_hash'])) {
        json_response(false, null, 'Password lama tidak sesuai.', ['current_password' => 'mismatch'], 422);
    }
    $newHash = password_hash($newPass, PASSWORD_BCRYPT);
    $upd = $pdo->prepare('UPDATE users SET password_hash = :ph, must_change_password = 0 WHERE id = :id');
    $upd->execute([':ph' => $newHash, ':id' => (int)$row['id']]);
    $_SESSION['auth_user']['must_change_password'] = 0;
    write_audit_log($pdo, (int)$row['id'], 'AUTH_CHANGE_PASSWORD', 'users', (string)$row['id'], ['username' => $uCur['username']]);
    json_response(true, ['user' => $_SESSION['auth_user']], 'Password berhasil diperbarui.');
}

if ($action === 'demo_switch') {
    if (!is_local_env()) {
        json_response(false, null, 'Demo quick-switcher dinonaktifkan pada mode produksi.', [], 403);
    }
    $targetUser = strtolower(trim((string)($body['username'] ?? '')));
    $pdo = db_require();
    $st = $pdo->prepare('SELECT * FROM users WHERE LOWER(username) = :u AND is_active = 1 LIMIT 1');
    $st->execute([':u' => $targetUser]);
    $row = $st->fetch();
    if (!$row) {
        json_response(false, null, 'Akun demo tidak ditemukan.', [], 404);
    }
    if (PHP_SAPI !== 'cli') {
        @session_regenerate_id(true);
    }
    $role = (string)$row['role'];
    $uSess = [
        'logged_in'                 => true,
        'user_id'                   => (int)$row['id'],
        'username'                  => (string)$row['username'],
        'full_name'                 => (string)$row['full_name'],
        'display_name'              => (string)$row['full_name'],
        'initials'                  => (string)$row['initials'],
        'role'                      => $role,
        'must_change_password'      => 0,
        'agent_key'                 => (string)($row['agent_key'] ?? ''),
        'leader_scope'              => (string)($row['leader_scope'] ?? ($role === 'admin' ? 'Semua Leader' : 'Yovi Arian')),
        'legacy_role'               => $role === 'admin' ? 'Admin' : 'Agen',
        'is_admin_master'           => $role === 'admin',
        'can_access_command_center' => true,
        'can_access_legacy_portal'  => true,
        'auth_source'               => 'demo_local',
    ];
    $_SESSION['auth_user'] = $uSess;
    $clientDev = is_array($body['client_device'] ?? null) ? $body['client_device'] : [];
    $devCheck = detect_device_is_desktop($clientDev);
    $att = null;
    if ($role === 'staff' && $devCheck['is_desktop']) {
        $att = record_staff_attendance_on_login($pdo, (int)$row['id']);
    }
    json_response(true, [
        'user'                      => $uSess,
        'attendance_today'          => $att,
        'attendance_blocked_device' => ($role === 'staff' && !$devCheck['is_desktop']),
        'attendance_block_reason'   => ($role === 'staff' && !$devCheck['is_desktop']) ? $devCheck['reason'] : '',
        'device_check'              => $devCheck,
        'csrf_token'                => get_csrf_token(),
    ], 'Demo switch aktif.');
}

// Default: action === 'login'
$rawUser = trim((string)($body['username'] ?? ''));
$rawPass = trim((string)($body['password'] ?? ''));
list($locked, $remain) = rate_limit_status($paths['rate_limit'], $rawUser);
if ($locked) {
    json_response(false, null, "Terlalu banyak percobaan login gagal. Coba lagi dalam {$remain} detik.", ['rate_limit' => $remain], 429);
}

list($okU, $msgU) = waf_inspect_input($rawUser, $paths['audit_log']);
list($okP, $msgP) = waf_inspect_input($rawPass, $paths['audit_log']);
if (!$okU || !$okP) {
    json_response(false, null, $okU ? $msgP : $msgU, ['waf' => 'blocked'], 403);
}

$clientDevice = is_array($body['client_device'] ?? null) ? $body['client_device'] : [];
$pdo = db_conn();
$res = authenticate_unified($rawUser, $rawPass, $pdo, $paths, $clientDevice);
if (!$res['user']) {
    $rlFail = rate_limit_fail($paths['rate_limit'], $paths['audit_log'], $rawUser);
    $fails = (int)$rlFail[0];
    $kenaLock = !empty($rlFail[1]);
    $lockSec = (int)($rlFail[2] ?? 180);
    $msg = $kenaLock
        ? "Login gagal berulang kali. IP/akun dikunci sementara selama {$lockSec} detik."
        : ($res['error'] . ' (Percobaan ' . $fails . '/5)');
    json_response(false, null, $msg, ['auth' => 'invalid_credentials'], $kenaLock ? 429 : 401);
}

rate_limit_clear($paths['rate_limit'], $rawUser);
if (PHP_SAPI !== 'cli') {
    @session_regenerate_id(true);
}
$_SESSION['auth_user'] = $res['user'];
$_SESSION['_sess_last_activity'] = time();
$_SESSION['_sess_ua_hash'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'cli'));
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

json_response(true, [
    'user'                      => $res['user'],
    'attendance_today'          => $res['attendance'],
    'attendance_blocked_device' => !empty($res['att_blocked']),
    'attendance_block_reason'   => (string)($res['att_block_reason'] ?? ''),
    'device_check'              => $res['device_check'] ?? null,
    'csrf_token'                => $_SESSION['csrf_token'],
], 'Login berhasil.');
