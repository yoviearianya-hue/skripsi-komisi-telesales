<?php
/**
 * /api/users.php
 * Manajemen Akun Admin & Staff/Agent (Khusus Admin — RBAC 403 untuk Staff)
 * - GET    : Daftar akun `users` (tanpa password_hash) + target bulan berjalan + link GSheet + ringkasan
 * - POST   : Buat akun baru (admin / staff) + password BCrypt + target awal untuk staff
 * - PUT    : Update profil/role/status/gsheet_url/target, `action: 'reset_password'`, atau `action: 'restore'`
 * - DELETE : Hapus (Soft-Archive Resign): menyembunyikan dari roster & blokir login, SEMUA data historis tetap tersimpan aman
 */

require_once __DIR__ . '/_init.php';

$u = require_api_auth(['admin']);
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$actorId = !empty($u['user_id']) ? (int)$u['user_id'] : null;

function ensure_user_ext_columns(PDO $pdo): bool
{
    static $checked = null;
    if ($checked !== null) {
        return $checked;
    }
    try {
        if (db_driver() === 'sqlite') {
            $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
            if (!in_array('is_archived', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN is_archived INTEGER NOT NULL DEFAULT 0');
            if (!in_array('archived_at', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN archived_at TEXT NULL');
            if (!in_array('archived_by', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN archived_by INTEGER NULL');
            if (!in_array('resign_reason', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN resign_reason TEXT NULL');
            if (!in_array('gsheet_url', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN gsheet_url TEXT NULL');
            $checked = true;
            return true;
        }
        $hasCol = static function (PDO $pdo, string $col): bool {
            $st = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = :c"
            );
            $st->execute([':c' => $col]);
            return ((int)$st->fetchColumn()) > 0;
        };
        if (!$hasCol($pdo, 'is_archived')) $pdo->exec('ALTER TABLE `users` ADD COLUMN `is_archived` TINYINT(1) NOT NULL DEFAULT 0 AFTER `must_change_password`');
        if (!$hasCol($pdo, 'archived_at')) $pdo->exec('ALTER TABLE `users` ADD COLUMN `archived_at` DATETIME NULL AFTER `is_archived`');
        if (!$hasCol($pdo, 'archived_by')) $pdo->exec('ALTER TABLE `users` ADD COLUMN `archived_by` INT(11) NULL AFTER `archived_at`');
        if (!$hasCol($pdo, 'resign_reason')) $pdo->exec('ALTER TABLE `users` ADD COLUMN `resign_reason` VARCHAR(255) NULL AFTER `archived_by`');
        if (!$hasCol($pdo, 'gsheet_url')) $pdo->exec('ALTER TABLE `users` ADD COLUMN `gsheet_url` VARCHAR(500) NULL AFTER `resign_reason`');
        $checked = true;
        return true;
    } catch (Throwable $e) {
        $checked = false;
        return false;
    }
}

$hasExt = ensure_user_ext_columns($pdo);

function derive_initials(string $fullName): string
{
    $words = preg_split('/\s+/', trim($fullName)) ?: [];
    if (empty($words)) return 'AW';
    $first = strtoupper(substr($words[0], 0, 1));
    $second = isset($words[1]) ? strtoupper(substr($words[1], 0, 1)) : strtoupper(substr($words[0], 1, 1));
    $init = $first . $second;
    return $init !== '' ? substr($init, 0, 10) : 'AW';
}

function validate_strong_password(string $pw): ?string
{
    if (strlen($pw) < 8) return 'Password minimal 8 karakter.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/[0-9]/', $pw)) return 'Password wajib mengandung kombinasi huruf dan angka.';
    if (strlen($pw) > 128) return 'Password maksimal 128 karakter.';
    return null;
}

function clean_gsheet_url(?string $raw): ?string
{
    $s = trim((string)($raw ?? ''));
    if ($s === '') return null;
    if (!preg_match('#^https://docs\.google\.com/spreadsheets/d/[A-Za-z0-9_-]+#i', $s)) {
        return null;
    }
    return substr($s, 0, 500);
}

function count_active_admins(PDO $pdo, bool $hasExt): int
{
    $sql = $hasExt
        ? "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND is_archived = 0"
        : "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1";
    return (int)$pdo->query($sql)->fetchColumn();
}

const TARGET_LEVEL_DEFAULTS = [
    'SENIOR'        => ['reg' => 50, 'yr' => 5, 'daily' => 3],
    'ASSOCIATE'     => ['reg' => 46, 'yr' => 4, 'daily' => 2],
    'TRAINEE'       => ['reg' => 39, 'yr' => 3, 'daily' => 2],
    'PROBATION III' => ['reg' => 38, 'yr' => 2, 'daily' => 2],
    'PROBATION II'  => ['reg' => 33, 'yr' => 2, 'daily' => 2],
    'PROBATION I'   => ['reg' => 28, 'yr' => 2, 'daily' => 2],
];

function normalize_target_level(string $levelName): string
{
    $norm = strtoupper(trim((string)preg_replace('/\s+/', ' ', $levelName)));
    $aliases = [
        'PROBATION 1' => 'PROBATION I',
        'PROBATION 2' => 'PROBATION II',
        'PROBATION 3' => 'PROBATION III',
    ];
    if (isset($aliases[$norm])) {
        $norm = $aliases[$norm];
    }
    return isset(TARGET_LEVEL_DEFAULTS[$norm]) ? $norm : 'SENIOR';
}

function upsert_agent_target_portable(
    PDO $pdo,
    string $periodMonth,
    int $agentId,
    string $levelName,
    int $targetReg,
    int $targetYearly,
    ?int $dailyPaidOverride = null
): void {
    $level = normalize_target_level($levelName);
    $tReg = max(0, min(500, $targetReg));
    $tYr = max(0, min(100, $targetYearly));
    $tAll = $tReg + $tYr;
    $dailyNorm = $dailyPaidOverride !== null
        ? max(1, min(20, $dailyPaidOverride))
        : (int)TARGET_LEVEL_DEFAULTS[$level]['daily'];

    $chk = $pdo->prepare('SELECT id FROM agent_monthly_targets WHERE period_month = :pm AND agent_id = :aid LIMIT 1');
    $chk->execute([':pm' => $periodMonth, ':aid' => $agentId]);
    $existingId = $chk->fetchColumn();
    if ($existingId) {
        $pdo->prepare(
            'UPDATE agent_monthly_targets
             SET level_name = :lv, target_reguler = :tr, target_yearly = :ty, target_all = :ta, daily_paid_norm = :dn
             WHERE id = :id'
        )->execute([':lv' => $level, ':tr' => $tReg, ':ty' => $tYr, ':ta' => $tAll, ':dn' => $dailyNorm, ':id' => (int)$existingId]);
    } else {
        $pdo->prepare(
            'INSERT INTO agent_monthly_targets (period_month, agent_id, level_name, target_reguler, target_yearly, target_all, daily_paid_norm)
             VALUES (:pm, :aid, :lv, :tr, :ty, :ta, :dn)'
        )->execute([':pm' => $periodMonth, ':aid' => $agentId, ':lv' => $level, ':tr' => $tReg, ':ty' => $tYr, ':ta' => $tAll, ':dn' => $dailyNorm]);
    }
}

if ($method === 'GET') {
    $periodMonth = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['period_month'] ?? ''))
        ? (string)$_GET['period_month']
        : current_month_wib();
    $roleFilter = strtolower(trim((string)($_GET['role'] ?? '')));
    $statusFilter = strtolower(trim((string)($_GET['status'] ?? ''))); // '' | active | inactive | archived
    $search = strtolower(trim((string)($_GET['search'] ?? '')));

    $extSelect = $hasExt
        ? 'u.is_archived, u.archived_at, u.resign_reason, u.gsheet_url,'
        : '0 AS is_archived, NULL AS archived_at, NULL AS resign_reason, NULL AS gsheet_url,';

    $st = $pdo->prepare(
        "SELECT u.id, u.username, u.full_name, u.initials, u.role, u.agent_key, u.leader_scope,
                u.is_active, u.must_change_password, {$extSelect} u.created_at,
                t.level_name AS target_level, t.target_reguler, t.target_yearly, t.target_all
         FROM users u
         LEFT JOIN agent_monthly_targets t
           ON t.agent_id = u.id AND t.period_month = :pm
         ORDER BY CASE WHEN u.role = 'admin' THEN 0 ELSE 1 END ASC, u.is_active DESC, u.full_name ASC"
    );
    $st->execute([':pm' => $periodMonth]);
    $allRows = $st->fetchAll();

    $summary = [
        'total'       => 0,
        'admins'      => 0,
        'staff'       => 0,
        'active'      => 0,
        'inactive'    => 0,
        'archived'    => 0,
        'must_change' => 0,
    ];
    $filtered = [];
    foreach ($allRows as $r) {
        $isArch = (int)($r['is_archived'] ?? 0) === 1;
        if ($isArch) {
            $summary['archived']++;
        } else {
            $summary['total']++;
            if ($r['role'] === 'admin') $summary['admins']++; else $summary['staff']++;
            if ((int)$r['is_active'] === 1) $summary['active']++; else $summary['inactive']++;
            if ((int)$r['must_change_password'] === 1) $summary['must_change']++;
        }

        // Default tampilan menyembunyikan staff yang sudah resign/arsip agar daftar bersih
        if ($statusFilter === 'archived') {
            if (!$isArch) continue;
        } else {
            if ($isArch) continue;
            if ($statusFilter === 'active' && (int)$r['is_active'] !== 1) continue;
            if ($statusFilter === 'inactive' && (int)$r['is_active'] !== 0) continue;
        }
        if (in_array($roleFilter, ['admin', 'staff'], true) && $r['role'] !== $roleFilter) continue;
        if ($search !== '') {
            $hay = strtolower(implode(' ', [
                (string)$r['username'],
                (string)$r['full_name'],
                (string)($r['agent_key'] ?? ''),
                (string)($r['leader_scope'] ?? ''),
                (string)($r['resign_reason'] ?? ''),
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
            'is_archived'          => $isArch ? 1 : 0,
            'archived_at'          => (string)($r['archived_at'] ?? ''),
            'resign_reason'        => (string)($r['resign_reason'] ?? ''),
            'gsheet_url'           => (string)($r['gsheet_url'] ?? ''),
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
    $gsheetRaw = trim((string)($body['gsheet_url'] ?? ''));
    $gsheetUrl = $gsheetRaw !== '' ? clean_gsheet_url($gsheetRaw) : null;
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
    if ($gsheetRaw !== '' && $gsheetUrl === null) {
        $errs['gsheet_url'] = 'URL Google Sheet harus dimulai dengan https://docs.google.com/spreadsheets/d/...';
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
        json_response(false, null, "Username '{$username}' sudah terdaftar (cek juga tab Arsip / Resign bila pernah dihapus).", ['username' => 'duplicate'], 409);
    }

    $initials = $initialsIn !== '' ? substr(preg_replace('/[^A-Z0-9]/', '', $initialsIn) ?: 'AW', 0, 10) : derive_initials($fullName);
    $agentKey = $role === 'staff'
        ? ($agentKeyIn !== '' ? substr($agentKeyIn, 0, 120) : strtoupper(substr($fullName, 0, 120)))
        : ($agentKeyIn !== '' ? substr($agentKeyIn, 0, 120) : null);
    $leaderScope = $leaderScopeIn !== '' ? substr($leaderScopeIn, 0, 120) : ($role === 'admin' ? 'Semua Leader' : 'Yovi Arian');
    $hash = password_hash($password, PASSWORD_BCRYPT);

    if ($hasExt) {
        $pdo->prepare(
            'INSERT INTO users (username, password_hash, full_name, initials, role, agent_key, leader_scope, is_active, must_change_password, is_archived, gsheet_url, created_at)
             VALUES (:u, :ph, :fn, :in, :rl, :ak, :ls, :act, :mc, 0, :gs, :ca)'
        )->execute([
            ':u' => $username, ':ph' => $hash, ':fn' => $fullName, ':in' => $initials,
            ':rl' => $role, ':ak' => $agentKey, ':ls' => $leaderScope, ':act' => $isActive,
            ':mc' => $mustChange, ':gs' => $gsheetUrl, ':ca' => now_wib(),
        ]);
    } else {
        $pdo->prepare(
            'INSERT INTO users (username, password_hash, full_name, initials, role, agent_key, leader_scope, is_active, must_change_password, created_at)
             VALUES (:u, :ph, :fn, :in, :rl, :ak, :ls, :act, :mc, :ca)'
        )->execute([
            ':u' => $username, ':ph' => $hash, ':fn' => $fullName, ':in' => $initials,
            ':rl' => $role, ':ak' => $agentKey, ':ls' => $leaderScope, ':act' => $isActive,
            ':mc' => $mustChange, ':ca' => now_wib(),
        ]);
    }
    $newId = (int)$pdo->lastInsertId();

    if ($role === 'staff') {
        $tLevel = normalize_target_level((string)($body['target_level'] ?? 'SENIOR'));
        $tDef = TARGET_LEVEL_DEFAULTS[$tLevel];
        $tReg = array_key_exists('target_reguler', $body) && $body['target_reguler'] !== '' ? (int)$body['target_reguler'] : (int)$tDef['reg'];
        $tYr = array_key_exists('target_yearly', $body) && $body['target_yearly'] !== '' ? (int)$body['target_yearly'] : (int)$tDef['yr'];
        upsert_agent_target_portable($pdo, $periodMonth, $newId, $tLevel, $tReg, $tYr);
    }

    write_audit_log($pdo, $actorId, 'USER_CREATE', 'users', (string)$newId, [
        'username' => $username, 'full_name' => $fullName, 'role' => $role,
        'leader_scope' => $leaderScope, 'is_active' => $isActive, 'must_change_password' => $mustChange,
    ]);

    json_response(true, ['id' => $newId, 'username' => $username, 'full_name' => $fullName, 'role' => $role], "Akun '{$username}' ({$role}) berhasil dibuat.", [], 201);
}

if ($method === 'PUT') {
    $id = (int)($body['id'] ?? 0);
    $action = strtolower(trim((string)($body['action'] ?? 'update')));
    if ($id <= 0) {
        json_response(false, null, 'ID pengguna tidak valid.', ['id' => 'invalid'], 422);
    }

    $st = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $id]);
    $target = $st->fetch();
    if (!$target) {
        json_response(false, null, 'Akun pengguna tidak ditemukan.', ['id' => 'not_found'], 404);
    }

    if ($action === 'restore') {
        if ($hasExt) {
            $pdo->prepare('UPDATE users SET is_archived = 0, is_active = 1, archived_at = NULL, archived_by = NULL, resign_reason = NULL WHERE id = :id')
                ->execute([':id' => $id]);
        } else {
            $pdo->prepare('UPDATE users SET is_active = 1 WHERE id = :id')->execute([':id' => $id]);
        }
        write_audit_log($pdo, $actorId, 'USER_RESTORE', 'users', (string)$id, ['username' => (string)$target['username']]);
        json_response(true, ['id' => $id], "Akun '{$target['username']}' dipulihkan kembali ke daftar aktif.");
    }

    if ($action === 'reset_password') {
        $newPw = (string)($body['new_password'] ?? '');
        $confirmPw = isset($body['confirm_password']) ? (string)$body['confirm_password'] : $newPw;
        $mustChange = array_key_exists('must_change_password', $body) ? ((int)!empty($body['must_change_password'])) : 1;

        $pwErr = validate_strong_password($newPw);
        if ($pwErr !== null) json_response(false, null, $pwErr, ['new_password' => $pwErr], 422);
        if ($confirmPw !== $newPw) json_response(false, null, 'Konfirmasi password baru tidak sama.', ['confirm_password' => 'mismatch'], 422);

        $hash = password_hash($newPw, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password_hash = :ph, must_change_password = :mc WHERE id = :id')
            ->execute([':ph' => $hash, ':mc' => $mustChange, ':id' => $id]);
        write_audit_log($pdo, $actorId, 'USER_RESET_PASSWORD', 'users', (string)$id, [
            'username' => (string)$target['username'], 'must_change_password' => $mustChange,
        ]);
        json_response(true, ['id' => $id, 'username' => (string)$target['username']], "Password untuk '{$target['username']}' berhasil direset.");
    }

    $fullName = array_key_exists('full_name', $body) ? trim((string)$body['full_name']) : (string)$target['full_name'];
    $role = array_key_exists('role', $body) ? strtolower(trim((string)$body['role'])) : (string)$target['role'];
    $initialsIn = array_key_exists('initials', $body) ? strtoupper(trim((string)$body['initials'])) : (string)$target['initials'];
    $agentKeyIn = array_key_exists('agent_key', $body) ? strtoupper(trim((string)$body['agent_key'])) : (string)($target['agent_key'] ?? '');
    $leaderScopeIn = array_key_exists('leader_scope', $body) ? trim((string)$body['leader_scope']) : (string)($target['leader_scope'] ?? '');
    $gsheetProvided = array_key_exists('gsheet_url', $body);
    $gsheetRaw = $gsheetProvided ? trim((string)$body['gsheet_url']) : (string)($target['gsheet_url'] ?? '');
    $gsheetUrl = $gsheetRaw !== '' ? clean_gsheet_url($gsheetRaw) : null;
    if ($gsheetProvided && $gsheetRaw !== '' && $gsheetUrl === null) {
        json_response(false, null, 'URL Google Sheet harus dimulai dengan https://docs.google.com/spreadsheets/d/...', ['gsheet_url' => 'invalid'], 422);
    }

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
    if ($isSelfMysql && $isActive === 0) json_response(false, null, 'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang login.', ['is_active' => 'self'], 422);
    if ($isSelfMysql && $role !== 'admin') json_response(false, null, 'Anda tidak dapat menurunkan role akun Admin Anda sendiri.', ['role' => 'self'], 422);

    $wasActiveAdmin = ($target['role'] === 'admin' && (int)$target['is_active'] === 1 && (int)($target['is_archived'] ?? 0) === 0);
    $willBeActiveAdmin = ($role === 'admin' && $isActive === 1 && (int)($target['is_archived'] ?? 0) === 0);
    if ($wasActiveAdmin && !$willBeActiveAdmin && count_active_admins($pdo, $hasExt) <= 1) {
        json_response(false, null, 'Sistem wajib memiliki minimal 1 akun Admin aktif.', ['admin' => 'last_admin'], 422);
    }

    $initials = $initialsIn !== '' ? substr(preg_replace('/[^A-Z0-9]/', '', $initialsIn) ?: 'AW', 0, 10) : derive_initials($fullName);
    $agentKey = $role === 'staff'
        ? ($agentKeyIn !== '' ? substr($agentKeyIn, 0, 120) : strtoupper(substr($fullName, 0, 120)))
        : ($agentKeyIn !== '' ? substr($agentKeyIn, 0, 120) : null);
    $leaderScope = $leaderScopeIn !== '' ? substr($leaderScopeIn, 0, 120) : ($role === 'admin' ? 'Semua Leader' : 'Yovi Arian');

    if ($hasExt) {
        $pdo->prepare(
            'UPDATE users
             SET full_name = :fn, initials = :in, role = :rl, agent_key = :ak, leader_scope = :ls,
                 is_active = :act, must_change_password = :mc, gsheet_url = :gs
             WHERE id = :id'
        )->execute([
            ':fn' => $fullName, ':in' => $initials, ':rl' => $role, ':ak' => $agentKey,
            ':ls' => $leaderScope, ':act' => $isActive, ':mc' => $mustChange, ':gs' => $gsheetUrl, ':id' => $id,
        ]);
    } else {
        $pdo->prepare(
            'UPDATE users
             SET full_name = :fn, initials = :in, role = :rl, agent_key = :ak, leader_scope = :ls,
                 is_active = :act, must_change_password = :mc
             WHERE id = :id'
        )->execute([
            ':fn' => $fullName, ':in' => $initials, ':rl' => $role, ':ak' => $agentKey,
            ':ls' => $leaderScope, ':act' => $isActive, ':mc' => $mustChange, ':id' => $id,
        ]);
    }

    if ($role === 'staff' && (array_key_exists('target_level', $body) || array_key_exists('target_reguler', $body) || array_key_exists('target_yearly', $body))) {
        $tLevel = normalize_target_level((string)($body['target_level'] ?? 'SENIOR'));
        $tDef = TARGET_LEVEL_DEFAULTS[$tLevel];
        $tReg = array_key_exists('target_reguler', $body) && $body['target_reguler'] !== '' ? (int)$body['target_reguler'] : (int)$tDef['reg'];
        $tYr = array_key_exists('target_yearly', $body) && $body['target_yearly'] !== '' ? (int)$body['target_yearly'] : (int)$tDef['yr'];
        upsert_agent_target_portable($pdo, $periodMonth, $id, $tLevel, $tReg, $tYr);
    }

    write_audit_log($pdo, $actorId, 'USER_UPDATE', 'users', (string)$id, [
        'username' => (string)$target['username'], 'role' => $role, 'is_active' => $isActive,
        'must_change_password' => $mustChange, 'leader_scope' => $leaderScope,
    ]);
    json_response(true, ['id' => $id], "Akun '{$target['username']}' berhasil diperbarui.");
}

if ($method === 'DELETE') {
    $id = (int)($body['id'] ?? $_GET['id'] ?? 0);
    $mode = strtolower(trim((string)($body['mode'] ?? 'archive'))); // 'deactivate' | 'archive'
    $reason = substr(trim((string)($body['reason'] ?? 'Resign')), 0, 255);
    if ($id <= 0) {
        json_response(false, null, 'ID pengguna tidak valid.', ['id' => 'invalid'], 422);
    }
    $st = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $id]);
    $target = $st->fetch();
    if (!$target) {
        json_response(false, null, 'Akun pengguna tidak ditemukan.', ['id' => 'not_found'], 404);
    }

    $isSelfMysql = (($u['auth_source'] ?? '') === 'mysql_users') && ((int)$u['user_id'] === $id);
    if ($isSelfMysql) {
        json_response(false, null, 'Anda tidak dapat menghapus atau menonaktifkan akun Anda sendiri.', ['id' => 'self'], 422);
    }
    if ($target['role'] === 'admin' && (int)$target['is_active'] === 1 && (int)($target['is_archived'] ?? 0) === 0 && count_active_admins($pdo, $hasExt) <= 1) {
        json_response(false, null, 'Sistem wajib memiliki minimal 1 akun Admin aktif.', ['admin' => 'last_admin'], 422);
    }

    if ($mode === 'archive' && $hasExt) {
        $pdo->prepare(
            'UPDATE users SET is_active = 0, is_archived = 1, archived_at = :aa, archived_by = :ab, resign_reason = :rr WHERE id = :id'
        )->execute([
            ':aa' => now_wib(),
            ':ab' => $actorId,
            ':rr' => $reason !== '' ? $reason : 'Resign',
            ':id' => $id,
        ]);
        write_audit_log($pdo, $actorId, 'USER_ARCHIVE_RESIGN', 'users', (string)$id, [
            'username' => (string)$target['username'],
            'reason'   => $reason !== '' ? $reason : 'Resign',
        ]);
        json_response(true, ['archived_id' => $id], "Akun '{$target['username']}' dipindahkan ke Arsip / Resign. Seluruh data Lead, Absensi, Target & SA tetap tersimpan aman.");
    }

    $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute([':id' => $id]);
    write_audit_log($pdo, $actorId, 'USER_DEACTIVATE', 'users', (string)$id, ['username' => (string)$target['username']]);
    json_response(true, ['deactivated_id' => $id], "Akun '{$target['username']}' dinonaktifkan (histori tetap aman).");
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
