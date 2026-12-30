<?php
/**
 * Fungsi Keamanan WAF, Rate-Limiter & Verifikasi Kredensial Store Legacy
 * Digunakan bersama oleh `auth.php` dan `legacy_portal.php` tanpa duplikasi fungsi.
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

if (!function_exists('load_json_safe')) {
    function load_json_safe(string $path, array $fallback = []): array
    {
        if (!file_exists($path)) {
            return $fallback;
        }
        $raw = @file_get_contents($path);
        $dec = $raw !== false ? json_decode($raw, true) : null;
        return is_array($dec) ? $dec : $fallback;
    }
}

if (!function_exists('client_ip_hash')) {
    function client_ip_hash(): string
    {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return hash('sha256', (string)$ip . '|oxygen_waf_2026');
    }
}

if (!function_exists('waf_log_event')) {
    function waf_log_event(string $logFile, string $category, string $user, string $msg): void
    {
        if ($logFile === '') {
            return;
        }
        $u = substr(preg_replace('/[\r\n\t]/', ' ', $user ?: '-'), 0, 50);
        $m = substr(preg_replace('/[\r\n\t]/', ' ', $msg ?: '-'), 0, 220);
        $line = '[' . date('Y-m-d H:i:s') . "] [{$category}] user={$u} | {$m}\n";
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('waf_read_logs')) {
    function waf_read_logs(string $logFile, int $limit = 20): array
    {
        if (!file_exists($logFile)) {
            return ['[INFO] WAF Firewall & Audit Log Aktif di Server.'];
        }
        $lines = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) {
            return ['[INFO] Belum ada aktivitas tercatat.'];
        }
        return array_reverse(array_slice($lines, -$limit));
    }
}

if (!function_exists('waf_inspect_input')) {
    function waf_inspect_input($val, string $logFile = ''): array
    {
        if (!is_string($val) || $val === '') {
            return [true, ''];
        }
        if (strlen($val) > 400) {
            if ($logFile) {
                waf_log_event($logFile, 'WAF-BLOCK', '-', 'Payload melebihi batas panjang karakter');
            }
            return [false, 'WAF Firewall: Input melebihi batas panjang karakter aman!'];
        }
        $patterns = [
            'SQL Injection (SQLi)' => '/(\b(union\s+select|select\s+.*\s+from|insert\s+into|drop\s+table|delete\s+from|sleep\s*\(|benchmark\s*\(|information_schema)\b|\'\s*or\s*\'1\'\s*=\s*\'1|\'\s*or\s*1\s*=\s*1|--\s|\/\*.*\*\/)/i',
            'Cross-Site Scripting (XSS)' => '/(<\s*script\b|javascript\s*:|onerror\s*=|onload\s*=|<\s*iframe\b|alert\s*\(|document\.cookie)/i',
            'Path Traversal (LFI)' => '/(\.\.\/|\.\.\\\\|\/etc\/passwd|cmd\.exe|powershell\.exe)/i',
        ];
        foreach ($patterns as $type => $regex) {
            if (preg_match($regex, $val)) {
                if ($logFile) {
                    waf_log_event($logFile, 'WAF-BLOCK', '-', "Serangan {$type}: " . substr($val, 0, 60));
                }
                return [false, "WAF Firewall Aktif: Permintaan diblokir karena terdeteksi pola serangan ({$type})!"];
            }
        }
        return [true, ''];
    }
}

if (!function_exists('rate_limit_status')) {
    function rate_limit_status(string $rateFile): array
    {
        $ipKey = client_ip_hash();
        $now = time();
        $sessUntil = (int)($_SESSION['waf_lockout_until'] ?? 0);
        $data = load_json_safe($rateFile, []);
        $rec = $data[$ipKey] ?? ['fails' => 0, 'until' => 0];
        $until = max($sessUntil, (int)($rec['until'] ?? 0));
        if ($now < $until) {
            return [true, $until - $now];
        }
        return [false, 0];
    }
}

if (!function_exists('rate_limit_fail')) {
    function rate_limit_fail(string $rateFile, string $logFile, string $u): array
    {
        $ipKey = client_ip_hash();
        $now = time();
        $data = load_json_safe($rateFile, []);
        foreach ($data as $k => $v) {
            if (($v['ts'] ?? 0) < $now - 3600) {
                unset($data[$k]);
            }
        }
        $rec = $data[$ipKey] ?? ['fails' => 0, 'until' => 0, 'ts' => $now];
        $fails = max((int)($_SESSION['waf_failed_attempts'] ?? 0), (int)$rec['fails']) + 1;
        $_SESSION['waf_failed_attempts'] = $fails;
        $locked = false;
        if ($fails >= 5) {
            $until = $now + 180;
            $_SESSION['waf_lockout_until'] = $until;
            $_SESSION['waf_failed_attempts'] = 0;
            $data[$ipKey] = ['fails' => 0, 'until' => $until, 'ts' => $now];
            $locked = true;
            waf_log_event($logFile, 'BRUTE-FORCE-LOCKOUT', $u, 'IP/Sesi dikunci 180 detik setelah 5x gagal');
        } else {
            $data[$ipKey] = ['fails' => $fails, 'until' => 0, 'ts' => $now];
            waf_log_event($logFile, 'AUTH-FAIL', $u, "Gagal login ke-{$fails}/5");
        }
        @file_put_contents($rateFile, json_encode($data), LOCK_EX);
        return [$fails, $locked];
    }
}

if (!function_exists('rate_limit_clear')) {
    function rate_limit_clear(string $rateFile): void
    {
        $_SESSION['waf_failed_attempts'] = 0;
        $_SESSION['waf_lockout_until'] = 0;
        $ipKey = client_ip_hash();
        $data = load_json_safe($rateFile, []);
        if (isset($data[$ipKey])) {
            unset($data[$ipKey]);
            @file_put_contents($rateFile, json_encode($data), LOCK_EX);
        }
    }
}

if (!function_exists('is_blocked_legacy_cred')) {
    function is_blocked_legacy_cred(string $u, string $p): bool
    {
        $oldUsers = ['admin', 'administrator', 'root', 'superadmin', 'yovi_master', 'superadmin.yovi', 'finance', 'keuangan', 'komisi'];
        $oldPass = ['admin123', 'Master@Yovi2026', 'Yovi#SuperAdmin2026!', 'finance123', 'leader123', 'agen123'];
        return in_array($u, $oldUsers, true) || in_array($p, $oldPass, true);
    }
}

if (!function_exists('verify_super_admin_cfg')) {
    function verify_super_admin_cfg(string $uInput, string $pInput, array $cfg): bool
    {
        $u = strtolower(trim($uInput));
        $p = trim($pInput);
        if ($u === '' || $p === '' || is_blocked_legacy_cred($u, $p)) {
            return false;
        }
        $uOk = hash_equals(strtolower(trim((string)$cfg['username'])), $u);
        $calc = hash_pbkdf2('sha256', $p, (string)$cfg['salt'], (int)$cfg['iterations'], 64, false);
        return $uOk && hash_equals((string)$cfg['hash'], $calc);
    }
}

if (!function_exists('authenticate_user')) {
    function authenticate_user(string $rawU, string $rawP, array $saCfg, array $rolesCfg): ?array
    {
        $u = strtolower(trim($rawU));
        $p = trim($rawP);
        if ($u === '' || $p === '' || is_blocked_legacy_cred($u, $p)) {
            return null;
        }

        if (!empty($saCfg['username']) && verify_super_admin_cfg($u, $p, $saCfg)) {
            return [
                'role'            => 'Admin',
                'is_admin_master' => true,
                'username'        => $u,
                'display_name'    => 'Yovi Arian (Super Admin)',
                'leader_scope'    => 'Semua Leader',
                'agent_name'      => '',
                'agent_key'       => '',
            ];
        }

        $pHash = hash('sha256', $p);

        $fin = $rolesCfg['finance'] ?? [];
        if (!empty($fin['username']) && !empty($fin['hash'])) {
            if (hash_equals(strtolower((string)$fin['username']), $u) && hash_equals((string)$fin['hash'], $pHash)) {
                return [
                    'role'            => 'Finance',
                    'is_admin_master' => false,
                    'username'        => $u,
                    'display_name'    => 'Divisi Finance & Komisi',
                    'leader_scope'    => 'Semua Leader',
                    'agent_name'      => '',
                    'agent_key'       => '',
                ];
            }
        }

        $leaders = $rolesCfg['leaders'] ?? [];
        if (isset($leaders[$u]) && is_array($leaders[$u])) {
            $ldrHash = (string)($leaders[$u]['hash'] ?? ($rolesCfg['leader_default_hash'] ?? ''));
            if ($ldrHash !== '' && hash_equals($ldrHash, $pHash)) {
                $ldrName = (string)$leaders[$u]['leader'];
                return [
                    'role'            => 'Leader',
                    'is_admin_master' => false,
                    'username'        => $u,
                    'display_name'    => $ldrName,
                    'leader_scope'    => $ldrName,
                    'agent_name'      => '',
                    'agent_key'       => '',
                ];
            }
        }

        $agens = $rolesCfg['agen_accounts'] ?? [];
        if (isset($agens[$u]) && is_array($agens[$u])) {
            $agHash = (string)($agens[$u]['hash'] ?? ($rolesCfg['agen_default_hash'] ?? ''));
            if ($agHash !== '' && hash_equals($agHash, $pHash)) {
                return [
                    'role'            => 'Agen',
                    'is_admin_master' => false,
                    'username'        => $u,
                    'display_name'    => (string)$agens[$u]['name'],
                    'leader_scope'    => (string)$agens[$u]['leader'],
                    'agent_name'      => (string)$agens[$u]['name'],
                    'agent_key'       => (string)($agens[$u]['agent_key'] ?? ''),
                ];
            }
        }

        return null;
    }
}
