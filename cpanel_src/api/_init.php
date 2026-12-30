<?php
/**
 * Inisialisasi Umum Seluruh Endpoint REST JSON API (/api/*.php)
 */

define('APP_BOOT', true);

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

bootstrap_session();
send_security_headers(true);

function api_legacy_paths(): array
{
    $uploadsDir = dirname(__DIR__) . '/uploads';
    return [
        'uploads_dir'         => $uploadsDir,
        'superadmin_store'    => $uploadsDir . '/superadmin_store.json',
        'roles_store'         => $uploadsDir . '/roles_store.json',
        'rate_limit'          => $uploadsDir . '/.waf_ratelimit.json',
        'leader_locks'        => $uploadsDir . '/.leader_device_locks.json',
        'leader_dual_reports' => $uploadsDir . '/.leader_dual_login_reports.json',
        'audit_log'           => $uploadsDir . '/security_audit.log',
        'device_token'        => get_or_init_device_token(true),
    ];
}
