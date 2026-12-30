<?php
/**
 * Layer Database PDO Aman (MariaDB 10.x / MySQL 8.x di cPanel; SQLite hanya untuk uji lokal)
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

function db_driver(): string
{
    return strtolower((string)app_cfg('DB_DRIVER', 'mysql'));
}

function db_conn(?string &$errMsg = null): ?PDO
{
    static $pdo = null;
    static $tried = false;
    static $lastErr = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if ($tried) {
        $errMsg = $lastErr;
        return null;
    }
    $tried = true;

    $drv = db_driver();
    try {
        if ($drv === 'sqlite' && (is_local_host_request() || PHP_SAPI === 'cli')) {
            $sqPath = (string)app_cfg('DB_SQLITE_PATH', '');
            if ($sqPath === '') {
                throw new RuntimeException('DB_SQLITE_PATH belum dikonfigurasi.');
            }
            $pdo = new PDO('sqlite:' . $sqPath, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            return $pdo;
        }

        $host = (string)app_cfg('DB_HOST', 'localhost');
        $port = (string)app_cfg('DB_PORT', '3306');
        $name = (string)app_cfg('DB_NAME', '');
        $user = (string)app_cfg('DB_USER', '');
        $pass = (string)app_cfg('DB_PASS', '');
        $charset = (string)app_cfg('DB_CHARSET', 'utf8mb4');

        if ($name === '' || $user === '') {
            throw new RuntimeException('Konfigurasi DB_NAME / DB_USER di secrets.php belum diisi.');
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
        return $pdo;
    } catch (Throwable $e) {
        $lastErr = $e->getMessage();
        $errMsg = $lastErr;
        return null;
    }
}

function db_require(): PDO
{
    $err = null;
    $pdo = db_conn($err);
    if (!$pdo) {
        json_response(
            false,
            null,
            'Koneksi database MySQL/MariaDB belum siap. Periksa /home/<USER_CPANEL>/alfa_wolf_private/config/secrets.php dan pastikan migrasi SQL sudah dijalankan.',
            ['database' => $err ?? 'unavailable'],
            503
        );
    }
    return $pdo;
}

function db_month_expr(string $column): string
{
    return db_driver() === 'sqlite'
        ? "strftime('%Y-%m', {$column})"
        : "DATE_FORMAT({$column}, '%Y-%m')";
}

function db_upsert_attendance(
    PDO $pdo,
    int $userId,
    string $workDate,
    ?string $loginTime,
    string $scheduleLabel,
    string $status,
    ?string $notes,
    ?int $updatedBy
): void {
    $now = now_wib();
    if (db_driver() === 'sqlite') {
        $sql = 'INSERT INTO attendance (user_id, work_date, login_time, schedule_label, status, notes, updated_by, updated_at)
                VALUES (:uid, :wdate, :ltime, :sched, :status, :notes, :uby, :uat)
                ON CONFLICT(user_id, work_date) DO UPDATE SET
                    schedule_label = excluded.schedule_label,
                    status = excluded.status,
                    notes = excluded.notes,
                    updated_by = excluded.updated_by,
                    updated_at = excluded.updated_at';
        $st = $pdo->prepare($sql);
        $st->execute([
            ':uid' => $userId,
            ':wdate' => $workDate,
            ':ltime' => $loginTime,
            ':sched' => $scheduleLabel,
            ':status' => $status,
            ':notes' => $notes,
            ':uby' => $updatedBy,
            ':uat' => $now,
        ]);
        return;
    }

    // Sintaks eksplisit dengan parameter terpisah: 100% kompatibel MariaDB 10.x & MySQL 8.x
    $sql = 'INSERT INTO attendance (user_id, work_date, login_time, schedule_label, status, notes, updated_by, updated_at)
            VALUES (:uid, :wdate, :ltime, :sched, :status, :notes, :uby, :uat)
            ON DUPLICATE KEY UPDATE
                schedule_label = :u_sched,
                status = :u_status,
                notes = :u_notes,
                updated_by = :u_uby,
                updated_at = :u_uat';
    $st = $pdo->prepare($sql);
    $st->execute([
        ':uid' => $userId,
        ':wdate' => $workDate,
        ':ltime' => $loginTime,
        ':sched' => $scheduleLabel,
        ':status' => $status,
        ':notes' => $notes,
        ':uby' => $updatedBy,
        ':uat' => $now,
        ':u_sched' => $scheduleLabel,
        ':u_status' => $status,
        ':u_notes' => $notes,
        ':u_uby' => $updatedBy,
        ':u_uat' => $now,
    ]);
}

function db_upsert_sales_active(PDO $pdo, array $row): string
{
    $chk = $pdo->prepare('SELECT order_id FROM sales_active WHERE order_id = :oid LIMIT 1');
    $chk->execute([':oid' => $row['order_id']]);
    $existed = (bool)$chk->fetchColumn();

    $now = now_wib();
    if (db_driver() === 'sqlite') {
        $sql = 'INSERT INTO sales_active
                    (order_id, agent_id, salesname_raw, leader_name, phone_normalized, package_name, package_type,
                     gross_amount, net_amount, create_date, paid_date, active_date, status, batch_id, updated_at)
                VALUES
                    (:order_id, :agent_id, :salesname_raw, :leader_name, :phone_normalized, :package_name, :package_type,
                     :gross_amount, :net_amount, :create_date, :paid_date, :active_date, :status, :batch_id, :updated_at)
                ON CONFLICT(order_id) DO UPDATE SET
                    agent_id = excluded.agent_id,
                    salesname_raw = excluded.salesname_raw,
                    leader_name = excluded.leader_name,
                    phone_normalized = excluded.phone_normalized,
                    package_name = excluded.package_name,
                    package_type = excluded.package_type,
                    gross_amount = excluded.gross_amount,
                    net_amount = excluded.net_amount,
                    create_date = excluded.create_date,
                    paid_date = excluded.paid_date,
                    active_date = excluded.active_date,
                    status = excluded.status,
                    batch_id = excluded.batch_id,
                    updated_at = excluded.updated_at';
        $st = $pdo->prepare($sql);
        $st->execute([
            ':order_id' => $row['order_id'],
            ':agent_id' => $row['agent_id'],
            ':salesname_raw' => $row['salesname_raw'],
            ':leader_name' => $row['leader_name'],
            ':phone_normalized' => $row['phone_normalized'],
            ':package_name' => $row['package_name'],
            ':package_type' => $row['package_type'],
            ':gross_amount' => $row['gross_amount'],
            ':net_amount' => $row['net_amount'],
            ':create_date' => $row['create_date'],
            ':paid_date' => $row['paid_date'],
            ':active_date' => $row['active_date'],
            ':status' => $row['status'],
            ':batch_id' => $row['batch_id'],
            ':updated_at' => $now,
        ]);
        return $existed ? 'updated' : 'added';
    }

    // Sintaks parameter eksplisit: 100% bebas deprecation di MySQL 8 & bebas error di MariaDB 10.x
    $sql = 'INSERT INTO sales_active
                (order_id, agent_id, salesname_raw, leader_name, phone_normalized, package_name, package_type,
                 gross_amount, net_amount, create_date, paid_date, active_date, status, batch_id, updated_at)
            VALUES
                (:order_id, :agent_id, :salesname_raw, :leader_name, :phone_normalized, :package_name, :package_type,
                 :gross_amount, :net_amount, :create_date, :paid_date, :active_date, :status, :batch_id, :updated_at)
            ON DUPLICATE KEY UPDATE
                agent_id = :u_agent_id,
                salesname_raw = :u_salesname_raw,
                leader_name = :u_leader_name,
                phone_normalized = :u_phone_normalized,
                package_name = :u_package_name,
                package_type = :u_package_type,
                gross_amount = :u_gross_amount,
                net_amount = :u_net_amount,
                create_date = :u_create_date,
                paid_date = :u_paid_date,
                active_date = :u_active_date,
                status = :u_status,
                batch_id = :u_batch_id,
                updated_at = :u_updated_at';
    $st = $pdo->prepare($sql);
    $st->execute([
        ':order_id' => $row['order_id'],
        ':agent_id' => $row['agent_id'],
        ':salesname_raw' => $row['salesname_raw'],
        ':leader_name' => $row['leader_name'],
        ':phone_normalized' => $row['phone_normalized'],
        ':package_name' => $row['package_name'],
        ':package_type' => $row['package_type'],
        ':gross_amount' => $row['gross_amount'],
        ':net_amount' => $row['net_amount'],
        ':create_date' => $row['create_date'],
        ':paid_date' => $row['paid_date'],
        ':active_date' => $row['active_date'],
        ':status' => $row['status'],
        ':batch_id' => $row['batch_id'],
        ':updated_at' => $now,
        ':u_agent_id' => $row['agent_id'],
        ':u_salesname_raw' => $row['salesname_raw'],
        ':u_leader_name' => $row['leader_name'],
        ':u_phone_normalized' => $row['phone_normalized'],
        ':u_package_name' => $row['package_name'],
        ':u_package_type' => $row['package_type'],
        ':u_gross_amount' => $row['gross_amount'],
        ':u_net_amount' => $row['net_amount'],
        ':u_create_date' => $row['create_date'],
        ':u_paid_date' => $row['paid_date'],
        ':u_active_date' => $row['active_date'],
        ':u_status' => $row['status'],
        ':u_batch_id' => $row['batch_id'],
        ':u_updated_at' => $now,
    ]);
    return $existed ? 'updated' : 'added';
}

function write_audit_log(?PDO $pdo, ?int $userId, string $action, string $entityType, ?string $entityId = null, $payload = null): void
{
    if (!$pdo) {
        return;
    }
    try {
        $json = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
        $st = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, payload_json, created_at)
             VALUES (:uid, :act, :et, :eid, :pj, :cat)'
        );
        $st->execute([
            ':uid' => $userId,
            ':act' => $action,
            ':et'  => $entityType,
            ':eid' => $entityId,
            ':pj'  => $json,
            ':cat' => now_wib(),
        ]);
    } catch (Throwable $e) {
        // Jangan gagalkan alur utama hanya karena penulisan audit log
    }
}
