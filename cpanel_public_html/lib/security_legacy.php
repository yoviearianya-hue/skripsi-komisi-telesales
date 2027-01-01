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
            'SQL Injection (SQLi)' => '/(\b(union\s+select|select\s+.*\s+from|insert\s+into|drop\s+table|delete\s+from|sleep\s*\(|benchmark\s*\(|information_schema|load_file\s*\(|into\s+outfile)\b|\'\s*or\s*\'1\'\s*=\s*\'1|\'\s*or\s*1\s*=\s*1|--\s|\/\*.*\*\/)/i',
            'Cross-Site Scripting (XSS)' => '/(<\s*script\b|javascript\s*:|vbscript\s*:|onerror\s*=|onload\s*=|onclick\s*=|onmouseover\s*=|<\s*iframe\b|<\s*svg\b.*on\w+|alert\s*\(|document\.cookie)/i',
            'Path Traversal / RCE / Wrapper' => '/(\.\.\/|\.\.\\\\|\/etc\/passwd|cmd\.exe|powershell\.exe|php:\/\/|phar:\/\/|expect:\/\/|data:\/\/text\/html|\bbase64_decode\s*\(|\beval\s*\(|\x00)/i',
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

if (!function_exists('user_rate_hash')) {
    function user_rate_hash(string $u): string
    {
        $un = strtolower(trim($u));
        return $un !== '' ? ('u:' . hash('sha256', $un . '|oxygen_waf_2026')) : '';
    }
}

if (!function_exists('waf_with_rate_file')) {
    /** Membaca & memperbarui file rate-limit secara atomik menggunakan flock(). */
    function waf_with_rate_file(string $rateFile, callable $fn)
    {
        $dir = dirname($rateFile);
        if (!@is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $fp = @fopen($rateFile, 'c+');
        if (!$fp) {
            $data = load_json_safe($rateFile, []);
            [$res, $dirty] = $fn($data);
            if ($dirty) {
                @file_put_contents($rateFile, json_encode($data), LOCK_EX);
            }
            return $res;
        }
        @flock($fp, LOCK_EX);
        $raw = stream_get_contents($fp);
        $data = ($raw !== false && trim($raw) !== '') ? (json_decode($raw, true) ?: []) : [];
        if (!is_array($data)) {
            $data = [];
        }
        [$res, $dirty] = $fn($data);
        if ($dirty) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data));
            fflush($fp);
        }
        @flock($fp, LOCK_UN);
        fclose($fp);
        return $res;
    }
}

if (!function_exists('rate_limit_status')) {
    function rate_limit_status(string $rateFile, string $username = ''): array
    {
        $ipKey = client_ip_hash();
        $uKey = user_rate_hash($username);
        $now = time();
        $sessUntil = (int)($_SESSION['waf_lockout_until'] ?? 0);
        $data = load_json_safe($rateFile, []);
        $ipUntil = (int)($data[$ipKey]['until'] ?? 0);
        $uUntil = ($uKey !== '') ? (int)($data[$uKey]['until'] ?? 0) : 0;
        $until = max($sessUntil, $ipUntil, $uUntil);
        if ($now < $until) {
            return [true, $until - $now];
        }
        return [false, 0];
    }
}

if (!function_exists('rate_limit_fail')) {
    /** Progressive brute-force lockout per IP DAN per username (5->3m, 10->15m, 15+->60m). */
    function rate_limit_fail(string $rateFile, string $logFile, string $u): array
    {
        $ipKey = client_ip_hash();
        $uKey = user_rate_hash($u);
        $now = time();

        $result = waf_with_rate_file($rateFile, static function (array &$data) use ($ipKey, $uKey, $now) {
            foreach ($data as $k => $v) {
                if ((int)($v['ts'] ?? 0) < $now - 7200 && (int)($v['until'] ?? 0) < $now) {
                    unset($data[$k]);
                }
            }
            $ipRec = $data[$ipKey] ?? ['fails' => 0, 'total' => 0, 'until' => 0, 'ts' => $now];
            $uRec = ($uKey !== '') ? ($data[$uKey] ?? ['fails' => 0, 'total' => 0, 'until' => 0, 'ts' => $now]) : null;

            $ipTotal = (int)($ipRec['total'] ?? $ipRec['fails'] ?? 0) + 1;
            $uTotal = $uRec ? ((int)($uRec['total'] ?? $uRec['fails'] ?? 0) + 1) : 0;
            $fails = max((int)($_SESSION['waf_failed_attempts'] ?? 0), (int)($ipRec['fails'] ?? 0)) + 1;

            $lockSec = 0;
            if ($ipTotal >= 15 || $uTotal >= 15) {
                $lockSec = 3600;
            } elseif ($ipTotal >= 10 || $uTotal >= 10) {
                $lockSec = 900;
            } elseif ($fails >= 5 || $uTotal >= 5) {
                $lockSec = 180;
            }

            $locked = $lockSec > 0;
            $until = $locked ? ($now + $lockSec) : 0;
            $data[$ipKey] = ['fails' => $locked ? 0 : $fails, 'total' => $ipTotal, 'until' => $until, 'ts' => $now];
            if ($uKey !== '') {
                $data[$uKey] = ['fails' => $locked ? 0 : $uTotal, 'total' => $uTotal, 'until' => $until, 'ts' => $now];
            }
            return [[$fails, $locked, $lockSec, $until], true];
        });

        [$fails, $locked, $lockSec, $until] = $result;
        if ($locked) {
            $_SESSION['waf_lockout_until'] = $until;
            $_SESSION['waf_failed_attempts'] = 0;
            waf_log_event($logFile, 'BRUTE-FORCE-LOCKOUT', $u, "IP/Akun dikunci {$lockSec} detik (percobaan gagal berulang)");
        } else {
            $_SESSION['waf_failed_attempts'] = $fails;
            waf_log_event($logFile, 'AUTH-FAIL', $u, "Gagal login ke-{$fails}/5");
        }
        return [$fails, $locked, $lockSec];
    }
}

if (!function_exists('rate_limit_clear')) {
    function rate_limit_clear(string $rateFile, string $username = ''): void
    {
        $_SESSION['waf_failed_attempts'] = 0;
        $_SESSION['waf_lockout_until'] = 0;
        $ipKey = client_ip_hash();
        $uKey = user_rate_hash($username);
        waf_with_rate_file($rateFile, static function (array &$data) use ($ipKey, $uKey) {
            $dirty = false;
            if (isset($data[$ipKey])) { unset($data[$ipKey]); $dirty = true; }
            if ($uKey !== '' && isset($data[$uKey])) { unset($data[$uKey]); $dirty = true; }
            return [true, $dirty];
        });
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
