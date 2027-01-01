<?php
/**
 * Modul Autentikasi Terpadu, RBAC, Auto-Absensi WIB, WAF & Leader 1-Device/IP Lock
 * Menyatukan akun MySQL `users` (ALFA WOLF SQUAD) + akun store existing (11 Leader, 112 Agen, Finance, Super Admin).
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/security_legacy.php';

function client_real_ip(): string
{
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = (string)$_SERVER['HTTP_CF_CONNECTING_IP'];
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']) as $part) {
            $candidates[] = trim($part);
        }
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $candidates[] = (string)$_SERVER['REMOTE_ADDR'];
    }
    foreach ($candidates as $ip) {
        $ip = trim($ip);
        if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1') {
            return '127.0.0.1';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '127.0.0.1';
}

function load_json_safe(string $path, array $fallback = []): array
{
    if (!is_file($path)) {
        return $fallback;
    }
    $raw = @file_get_contents($path);
    $dec = $raw !== false ? json_decode($raw, true) : null;
    return is_array($dec) ? $dec : $fallback;
}

function get_or_init_device_token(bool $setCookieIfMissing = true): string
{
    $cur = strtolower(trim((string)($_COOKIE['oxy_leader_dev'] ?? '')));
    if (preg_match('/^[a-f0-9]{64}$/', $cur)) {
        return $cur;
    }
    $tok = bin2hex(random_bytes(32));
    if ($setCookieIfMissing && !headers_sent() && PHP_SAPI !== 'cli') {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        @setcookie('oxy_leader_dev', $tok, [
            'expires'  => time() + 31536000,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE['oxy_leader_dev'] = $tok;
    return $tok;
}

function check_and_bind_leader_device(
    string $username,
    string $leaderScope,
    string $locksFile,
    string $reportsFile,
    string $auditLogFile,
    string $devToken,
    string $sessId,
    bool $bindIfUnlocked = true
): array {
    $u = strtolower(trim($username));
    if ($u === '') {
        return [false, 'Username Leader tidak valid.'];
    }
    $ipNow = client_real_ip();
    $devHash = hash('sha256', $devToken);
    $uaHash = substr(hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 24);
    $locks = load_json_safe($locksFile, []);
    $now = date('Y-m-d H:i:s');

    if (!isset($locks[$u]) || !is_array($locks[$u])) {
        if (!$bindIfUnlocked) {
            return [false, 'Kunci perangkat Leader tidak ditemukan atau telah direset Super Admin. Silakan login ulang.'];
        }
        $locks[$u] = [
            'leader_scope'      => $leaderScope,
            'locked_ip'         => $ipNow,
            'device_token_hash' => $devHash,
            'device_prefix'     => substr($devHash, 0, 8),
            'ua_hash'           => $uaHash,
            'active_session_id' => $sessId,
            'active_logged_in'  => true,
            'bound_at'          => $now,
            'last_seen_at'      => $now,
        ];
        @file_put_contents($locksFile, json_encode($locks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        waf_log_event($auditLogFile, 'LEADER-LOCK-BIND', $u, "Kunci 1 Device & IP aktif: IP={$ipNow} dev=" . substr($devHash, 0, 8));
        return [true, ''];
    }

    $rec = $locks[$u];
    $lockedIp  = (string)($rec['locked_ip'] ?? '');
    $lockedDev = (string)($rec['device_token_hash'] ?? '');
    $lockedUa  = (string)($rec['ua_hash'] ?? '');
    $ipMatch   = ($lockedIp !== '' && hash_equals($lockedIp, $ipNow));
    $devMatch  = ($lockedDev !== '' && hash_equals($lockedDev, $devHash));
    $uaMatch   = ($lockedUa === '' || hash_equals($lockedUa, $uaHash));

    $reasons = [];
    if (!$ipMatch) $reasons[] = "IP berbeda (terkunci: {$lockedIp}, akses: {$ipNow})";
    if (!$devMatch) $reasons[] = 'Perangkat/Browser berbeda (Dual-Login / > 1 Device dilarang)';
    if ($devMatch && !$uaMatch) $reasons[] = 'Fingerprint browser berbeda';

    if ($reasons) {
        $reasonTxt = implode(' | ', $reasons);
        $reports = load_json_safe($reportsFile, []);
        array_unshift($reports, [
            'time'           => $now,
            'username'       => $u,
            'leader_scope'   => $leaderScope,
            'locked_ip'      => $lockedIp,
            'attempt_ip'     => $ipNow,
            'locked_device'  => substr($lockedDev, 0, 12),
            'attempt_device' => substr($devHash, 0, 12),
            'reason'         => $reasonTxt,
            'status'         => 'WAJIB_LAPOR',
        ]);
        @file_put_contents($reportsFile, json_encode(array_slice($reports, 0, 200), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        waf_log_event($auditLogFile, 'DUAL-LOGIN-WAJIB-LAPOR', $u, "BLOKIR ({$leaderScope}): {$reasonTxt}");
        return [
            false,
            "AKSES DITOLAK — KUNCI 1 PERANGKAT & IP AKTIF. Akun Leader '{$u}' terkunci pada IP {$lockedIp}. "
            . "Deteksi: {$reasonTxt}. Silakan lapor ke Super Admin untuk reset kunci perangkat.",
        ];
    }

    $rec['last_seen_at'] = $now;
    $rec['active_logged_in'] = true;
    if ($sessId !== '') $rec['active_session_id'] = $sessId;
    $locks[$u] = $rec;
    @file_put_contents($locksFile, json_encode($locks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    return [true, ''];
}

/**
 * Deteksi apakah perangkat yang melakukan request adalah Laptop / PC (Desktop) vs HP / Tablet.
 * Catatan: Dashboard boleh dibuka dari semua perangkat, tetapi ABSENSI hanya boleh dari Laptop / PC.
 * Menggabungkan:
 *  1) Header Client Hint (`Sec-CH-UA-Mobile`)
 *  2) Header `User-Agent`
 *  3) Sinyal client JS (`client_device` opsional: pointer coarse / maxTouchPoints / screen_min / iPadOS Mac spoof)
 *
 * @param array<string,mixed> $clientDevice
 * @return array{is_desktop:bool,device_type:string,reason:string}
 */
function detect_device_is_desktop(array $clientDevice = []): array
{
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $chMobile = trim((string)($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? ''));

    // 1. Client Hint resmi browser Chromium
    if ($chMobile === '?1') {
        return [
            'is_desktop'  => false,
            'device_type' => 'Mobile/Tablet',
            'reason'      => 'Absensi hanya dapat dilakukan melalui Laptop / PC (terdeteksi header perangkat mobile).',
        ];
    }

    // 2. Pola User-Agent HP / Tablet
    $mobileRegex = '/(android|iphone|ipad|ipod|blackberry|bb10|iemobile|opera mini|opera mobi|windows phone|webos|silk|kindle|playbook|mobile|tablet|harmonyos|kaios|symbian|fennec|maemo|palm|meego|ucbrowser|mobi)/i';
    if ($ua !== '' && preg_match($mobileRegex, $ua)) {
        $label = preg_match('/(ipad|tablet|playbook|silk|kindle)/i', $ua) ? 'Tablet' : 'HP / Mobile';
        return [
            'is_desktop'  => false,
            'device_type' => $label,
            'reason'      => "Absensi hanya dapat dilakukan melalui Laptop / PC (terdeteksi {$label}).",
        ];
    }

    // 3. Sinyal client JS (menangkap iPadOS Safari mode Desktop & Android "Situs Desktop")
    if (!empty($clientDevice)) {
        $jsMobile = !empty($clientDevice['ua_data_mobile']) || !empty($clientDevice['is_mobile_or_tablet']);
        $touchPts = (int)($clientDevice['max_touch_points'] ?? 0);
        $screenMin = (int)($clientDevice['screen_min'] ?? 0);
        $coarse = !empty($clientDevice['pointer_coarse']);
        $platform = strtolower((string)($clientDevice['platform'] ?? ''));

        if ($jsMobile) {
            return [
                'is_desktop'  => false,
                'device_type' => 'Mobile/Tablet',
                'reason'      => 'Absensi hanya dapat dilakukan melalui Laptop / PC (terdeteksi perangkat mobile/tablet).',
            ];
        }
        // iPadOS 13+ menyamar sebagai Macintosh tetapi memiliki multi-touch (>1 titik sentuh)
        if ($touchPts > 1 && (str_contains($platform, 'mac') || preg_match('/Macintosh/i', $ua))) {
            return [
                'is_desktop'  => false,
                'device_type' => 'Tablet (iPad)',
                'reason'      => 'Absensi hanya dapat dilakukan melalui Laptop / PC (terdeteksi iPad / Tablet).',
            ];
        }
        // Ponsel/Tablet kecil yang mengaktifkan mode "Situs Desktop"
        if ($coarse && $touchPts > 0 && $screenMin > 0 && $screenMin < 768) {
            return [
                'is_desktop'  => false,
                'device_type' => 'Mobile/Tablet',
                'reason'      => 'Absensi hanya dapat dilakukan melalui Laptop / PC (layar sentuh berukuran mobile/tablet).',
            ];
        }
    }

    return [
        'is_desktop'  => true,
        'device_type' => 'Laptop/PC',
        'reason'      => '',
    ];
}

/** Jadwal kerja resmi: Senin-Jumat 08:30-17:30 WIB; Sabtu & Minggu 08:30-15:00 WIB. */
function schedule_for_date(string $workDate): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $workDate, new DateTimeZone('Asia/Jakarta'));
    if (!$dt) {
        return '08:30-17:30 WIB';
    }
    $dow = (int)$dt->format('N'); // 6 = Sabtu, 7 = Minggu
    return ($dow >= 6) ? '08:30-15:00 WIB' : '08:30-17:30 WIB';
}

/**
 * Auto-record absensi saat login pertama kali di hari berjalan (WIB) untuk Staff.
 * Minggu mengikuti jam kerja Sabtu (08:30-15:00 WIB).
 * Lewat 08:30 WIB -> Terlambat, selain itu Hadir.
 */
function record_staff_attendance_on_login(?PDO $pdo, int $userId, ?DateTimeImmutable $overrideNow = null): ?array
{
    if (!$pdo || $userId <= 0) {
        return null;
    }
    try {
        $tz = new DateTimeZone('Asia/Jakarta');
        $now = $overrideNow ?? new DateTimeImmutable('now', $tz);
        $workDate = $now->format('Y-m-d');
        $loginTime = $now->format('H:i:s');
        $hm = $now->format('H:i');

        $chk = $pdo->prepare('SELECT * FROM attendance WHERE user_id = :uid AND work_date = :wd LIMIT 1');
        $chk->execute([':uid' => $userId, ':wd' => $workDate]);
        $existing = $chk->fetch();
        if ($existing) {
            return $existing;
        }

        $scheduleLabel = schedule_for_date($workDate);
        $status = ($hm > '08:30') ? 'Terlambat' : 'Hadir';
        $ins = $pdo->prepare(
            'INSERT INTO attendance (user_id, work_date, login_time, schedule_label, status, notes, updated_by, updated_at)
             VALUES (:uid, :wd, :lt, :sch, :st, :nt, :uby, :uat)'
        );
        $ins->execute([
            ':uid' => $userId,
            ':wd'  => $workDate,
            ':lt'  => $loginTime,
            ':sch' => $scheduleLabel,
            ':st'  => $status,
            ':nt'  => 'Auto-record saat login pertama WIB',
            ':uby' => $userId,
            ':uat' => $now->format('Y-m-d H:i:s'),
        ]);
        write_audit_log($pdo, $userId, 'AUTO_ATTENDANCE', 'attendance', $workDate, [
            'login_time' => $loginTime,
            'schedule'   => $scheduleLabel,
            'status'     => $status,
        ]);

        $chk->execute([':uid' => $userId, ':wd' => $workDate]);
        return $chk->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Mencari user yang sesuai di tabel `users` MySQL jika user login memakai store legacy (sa_yovi_2026 / agt_*).
 * @return array<string,mixed>|null
 */
function lookup_db_user_by_identity(?PDO $pdo, string $username, string $agentKey = '', string $legacyRole = ''): ?array
{
    if (!$pdo) {
        return null;
    }
    try {
        $st = $pdo->prepare('SELECT * FROM users WHERE LOWER(username) = :u AND is_active = 1 LIMIT 1');
        $st->execute([':u' => strtolower(trim($username))]);
        $row = $st->fetch();
        if ($row) {
            return $row;
        }
        if ($agentKey !== '') {
            $st2 = $pdo->prepare('SELECT * FROM users WHERE UPPER(agent_key) = :ak AND is_active = 1 LIMIT 1');
            $st2->execute([':ak' => strtoupper(trim($agentKey))]);
            $row2 = $st2->fetch();
            if ($row2) {
                return $row2;
            }
        }
        if ($legacyRole === 'Admin') {
            $st3 = $pdo->query("SELECT * FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id ASC LIMIT 1");
            $row3 = $st3 ? $st3->fetch() : null;
            if ($row3) {
                return $row3;
            }
        }
    } catch (Throwable $e) {
        return null;
    }
    return null;
}

/**
 * Autentikasi Terpadu:
 * 1) Tabel MySQL `users` (`yovi` + 12 staff ALFA WOLF SQUAD, password_verify)
 * 2) Store existing `superadmin_store.json` (`sa_yovi_2026`) & `roles_store.json` (`fin_oxygen26`, 11 `ldr_*`, 112 `agt_*`)
 *
 * @return array{user:?array<string,mixed>,error:string,attendance:?array<string,mixed>}
 */
function authenticate_unified(
    string $username,
    string $password,
    ?PDO $pdo,
    array $paths,
    array $clientDevice = []
): array {
    $u = strtolower(trim($username));
    $p = trim($password);
    if ($u === '' || $p === '') {
        return ['user' => null, 'error' => 'Username dan password wajib diisi.', 'attendance' => null, 'device_check' => null];
    }

    $devCheck = detect_device_is_desktop($clientDevice);

    // 1. Cek tabel MySQL `users` (ALFA WOLF SQUAD)
    if ($pdo) {
        try {
            $st = $pdo->prepare('SELECT * FROM users WHERE LOWER(username) = :u LIMIT 1');
            $st->execute([':u' => $u]);
            $dbUser = $st->fetch();
            if (!$dbUser) {
                // Timing guard: mencegah attackers menebak username valid lewat selisih waktu respons BCrypt
                password_verify($p, '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.');
            }
            $isNotArchived = !array_key_exists('is_archived', $dbUser ?: []) || (int)($dbUser['is_archived'] ?? 0) === 0;
            if ($dbUser && (int)$dbUser['is_active'] === 1 && $isNotArchived && password_verify($p, (string)$dbUser['password_hash'])) {
                $role = (string)$dbUser['role']; // admin | staff
                $userSession = [
                    'logged_in'            => true,
                    'user_id'              => (int)$dbUser['id'],
                    'username'             => (string)$dbUser['username'],
                    'full_name'            => (string)$dbUser['full_name'],
                    'display_name'         => (string)$dbUser['full_name'],
                    'initials'             => (string)$dbUser['initials'],
                    'role'                 => $role,
                    'must_change_password' => (int)$dbUser['must_change_password'],
                    'agent_key'            => (string)($dbUser['agent_key'] ?? ''),
                    'leader_scope'         => (string)($dbUser['leader_scope'] ?? ($role === 'admin' ? 'Semua Leader' : 'Yovi Arian')),
                    'legacy_role'          => $role === 'admin' ? 'Admin' : 'Agen',
                    'is_admin_master'      => $role === 'admin',
                    'can_access_command_center' => true,
                    'can_access_legacy_portal'  => true,
                    'auth_source'          => 'mysql_users',
                    'login_device_type'    => $devCheck['device_type'],
                    'login_is_desktop'     => $devCheck['is_desktop'],
                ];
                $att = null;
                $attBlocked = false;
                $attBlockReason = '';
                if ($role === 'staff') {
                    if ($devCheck['is_desktop']) {
                        $att = record_staff_attendance_on_login($pdo, (int)$dbUser['id']);
                    } else {
                        $attBlocked = true;
                        $attBlockReason = $devCheck['reason'];
                        write_audit_log($pdo, (int)$dbUser['id'], 'AUTH_LOGIN_NON_PC_NO_ATTENDANCE', 'attendance', today_wib(), [
                            'username'    => $u,
                            'device_type' => $devCheck['device_type'],
                        ]);
                    }
                }
                write_audit_log($pdo, (int)$dbUser['id'], 'AUTH_LOGIN', 'users', (string)$dbUser['id'], [
                    'username'    => $u,
                    'source'      => 'mysql_users',
                    'device_type' => $devCheck['device_type'],
                ]);
                return [
                    'user'            => $userSession,
                    'error'           => '',
                    'attendance'      => $att,
                    'device_check'    => $devCheck,
                    'att_blocked'     => $attBlocked,
                    'att_block_reason'=> $attBlockReason,
                ];
            }
        } catch (Throwable $e) {
            // Lanjut ke fallback store existing bila tabel users belum dimigrasi
        }
    }

    // 2. Cek store existing (`superadmin_store.json` & `roles_store.json`)
    $saCfg = load_json_safe($paths['superadmin_store'] ?? '', []);
    if (empty($saCfg['username']) && !empty($paths['superadmin_fallback'])) {
        $saCfg = $paths['superadmin_fallback'];
    }
    $rolesCfg = load_json_safe($paths['roles_store'] ?? '', []);
    $foundLegacy = (!empty($saCfg['username'])) ? authenticate_user($username, $password, $saCfg, $rolesCfg) : null;

    if ($foundLegacy) {
        $lRole = (string)($foundLegacy['role'] ?? '');
        $lScope = (string)($foundLegacy['leader_scope'] ?? '');
        $lAgentKey = (string)($foundLegacy['agent_key'] ?? '');

        if ($lRole === 'Leader' && empty($foundLegacy['is_admin_master']) && !empty($paths['leader_locks'])) {
            $devTok = $paths['device_token'] ?? get_or_init_device_token(true);
            $sessId = session_id();
            list($okLock, $errLock) = check_and_bind_leader_device(
                (string)$foundLegacy['username'],
                $lScope,
                (string)$paths['leader_locks'],
                (string)$paths['leader_dual_reports'],
                (string)$paths['audit_log'],
                $devTok,
                $sessId,
                true
            );
            if (!$okLock) {
                return ['user' => null, 'error' => $errLock, 'attendance' => null];
            }
        }

        $linkedDb = lookup_db_user_by_identity($pdo, (string)$foundLegacy['username'], $lAgentKey, $lRole);
        $ccRole = ($lRole === 'Admin' || ($lRole === 'Leader' && $lScope === 'Yovi Arian')) ? 'admin' : 'staff';
        $canCc = ($lRole === 'Admin')
            || ($lRole === 'Leader' && $lScope === 'Yovi Arian')
            || ($linkedDb !== null);

        $disp = (string)($foundLegacy['display_name'] ?? $foundLegacy['username']);
        $words = preg_split('/\s+/', trim($disp)) ?: ['AW'];
        $init = strtoupper(substr($words[0], 0, 1) . (isset($words[1]) ? substr($words[1], 0, 1) : substr($words[0], 1, 1)));

        $userSession = [
            'logged_in'                 => true,
            'user_id'                   => $linkedDb ? (int)$linkedDb['id'] : 0,
            'username'                  => (string)$foundLegacy['username'],
            'full_name'                 => $disp,
            'display_name'              => $disp,
            'initials'                  => $init !== '' ? $init : 'AW',
            'role'                      => $ccRole,
            'must_change_password'      => 0,
            'agent_key'                 => $lAgentKey !== '' ? $lAgentKey : (string)($linkedDb['agent_key'] ?? ''),
            'leader_scope'              => $lScope,
            'legacy_role'               => $lRole,
            'is_admin_master'           => !empty($foundLegacy['is_admin_master']),
            'can_access_command_center' => $canCc,
            'can_access_legacy_portal'  => true,
            'auth_source'               => 'legacy_store',
            'login_device_type'         => $devCheck['device_type'],
            'login_is_desktop'          => $devCheck['is_desktop'],
        ];
        if (!empty($foundLegacy['is_admin_master'])) {
            $_SESSION['_sa_vault_key'] = $p;
        }
        $att = null;
        $attBlocked = false;
        $attBlockReason = '';
        if ($ccRole === 'staff' && $linkedDb && $pdo) {
            if ($devCheck['is_desktop']) {
                $att = record_staff_attendance_on_login($pdo, (int)$linkedDb['id']);
            } else {
                $attBlocked = true;
                $attBlockReason = $devCheck['reason'];
                write_audit_log($pdo, (int)$linkedDb['id'], 'AUTH_LOGIN_NON_PC_NO_ATTENDANCE', 'attendance', today_wib(), [
                    'username'    => (string)$foundLegacy['username'],
                    'device_type' => $devCheck['device_type'],
                ]);
            }
        }
        if ($pdo) {
            write_audit_log($pdo, $linkedDb ? (int)$linkedDb['id'] : null, 'AUTH_LOGIN', 'legacy_store', (string)$foundLegacy['username'], [
                'legacy_role' => $lRole,
                'device_type' => $devCheck['device_type'],
            ]);
        }
        return [
            'user'            => $userSession,
            'error'           => '',
            'attendance'      => $att,
            'device_check'    => $devCheck,
            'att_blocked'     => $attBlocked,
            'att_block_reason'=> $attBlockReason,
        ];
    }

    return ['user' => null, 'error' => 'Username atau password tidak valid.', 'attendance' => null];
}

function current_auth_user(): ?array
{
    bootstrap_session();
    $u = $_SESSION['auth_user'] ?? null;
    if (!is_array($u) || empty($u['logged_in'])) {
        return null;
    }
    // Idle timeout 2 jam + validasi hash User-Agent untuk mencegah pembajakan cookie sesi
    $now = time();
    $last = (int)($_SESSION['_sess_last_activity'] ?? $now);
    $uaHashSaved = (string)($_SESSION['_sess_ua_hash'] ?? '');
    $uaHashCur = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'cli'));
    if (($now - $last) > 7200 || ($uaHashSaved !== '' && PHP_SAPI !== 'cli' && !hash_equals($uaHashSaved, $uaHashCur))) {
        $_SESSION = [];
        return null;
    }
    $_SESSION['_sess_last_activity'] = $now;
    if ($uaHashSaved === '') {
        $_SESSION['_sess_ua_hash'] = $uaHashCur;
    }
    return $u;
}

function require_api_auth(?array $allowedRoles = null): array
{
    $u = current_auth_user();
    if (!$u) {
        json_response(false, null, 'Sesi tidak valid atau belum login. Silakan login terlebih dahulu.', ['auth' => 'unauthenticated'], 401);
    }
    if ($allowedRoles !== null && !in_array($u['role'], $allowedRoles, true)) {
        json_response(false, null, 'Akses ditolak untuk peran Anda.', ['auth' => 'forbidden'], 403);
    }
    return $u;
}
