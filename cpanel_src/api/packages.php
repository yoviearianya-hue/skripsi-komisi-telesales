<?php
/**
 * /api/packages.php
 * CRUD Katalog Paket OxyLite (Admin edit, Staff read-only)
 */

require_once __DIR__ . '/_init.php';

$u = require_api_auth();
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $rows = $pdo->query('SELECT * FROM packages ORDER BY price ASC, id ASC')->fetchAll();
    json_response(true, ['rows' => $rows]);
}

if ($u['role'] !== 'admin') {
    json_response(false, null, 'Hanya Admin yang dapat mengubah katalog paket.', ['auth' => 'forbidden'], 403);
}

$body = read_json_input();
require_csrf_api($body);

if ($method === 'POST' || $method === 'PUT') {
    $id = (int)($body['id'] ?? 0);
    $name = trim((string)($body['name'] ?? ''));
    $speed = trim((string)($body['speed'] ?? ''));
    $price = max(0.0, (float)($body['price'] ?? 0));
    $category = trim((string)($body['category'] ?? 'OxyLite Home'));
    $promo = trim((string)($body['promo'] ?? ''));
    $isActive = isset($body['is_active']) ? ((int)!empty($body['is_active'])) : 1;

    if ($name === '' || $speed === '' || $price <= 0) {
        json_response(false, null, 'Nama paket, kecepatan, dan harga wajib diisi.', ['package' => 'invalid'], 422);
    }
    $now = now_wib();
    if ($id > 0) {
        $pdo->prepare(
            'UPDATE packages SET name = :nm, speed = :sp, price = :pr, category = :cat, promo = :pm, is_active = :act, updated_at = :uat WHERE id = :id'
        )->execute([':nm' => $name, ':sp' => $speed, ':pr' => $price, ':cat' => $category, ':pm' => $promo, ':act' => $isActive, ':uat' => $now, ':id' => $id]);
        write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'PACKAGE_UPDATE', 'packages', (string)$id, ['name' => $name, 'price' => $price]);
        json_response(true, ['id' => $id], 'Paket berhasil diperbarui.');
    }

    $pdo->prepare(
        'INSERT INTO packages (name, speed, price, category, promo, is_active, updated_at) VALUES (:nm, :sp, :pr, :cat, :pm, :act, :uat)'
    )->execute([':nm' => $name, ':sp' => $speed, ':pr' => $price, ':cat' => $category, ':pm' => $promo, ':act' => $isActive, ':uat' => $now]);
    $newId = (int)$pdo->lastInsertId();
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'PACKAGE_CREATE', 'packages', (string)$newId, ['name' => $name, 'price' => $price]);
    json_response(true, ['id' => $newId], 'Paket baru berhasil ditambahkan.', [], 201);
}

if ($method === 'DELETE') {
    $id = (int)($body['id'] ?? $_GET['id'] ?? 0);
    if ($id <= 0) {
        json_response(false, null, 'ID paket tidak valid.', [], 422);
    }
    $pdo->prepare('DELETE FROM packages WHERE id = :id')->execute([':id' => $id]);
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'PACKAGE_DELETE', 'packages', (string)$id);
    json_response(true, ['deleted_id' => $id], 'Paket dihapus.');
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
