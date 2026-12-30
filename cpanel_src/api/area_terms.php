<?php
/**
 * /api/area_terms.php
 * CRUD 7 S&K Area Target (Admin edit, Staff read-only)
 */

require_once __DIR__ . '/_init.php';

$u = require_api_auth();
$pdo = db_require();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $rows = $pdo->query('SELECT * FROM area_terms ORDER BY id ASC')->fetchAll();
    json_response(true, ['rows' => $rows]);
}

if ($u['role'] !== 'admin') {
    json_response(false, null, 'Hanya Admin yang dapat mengubah S&K Area.', ['auth' => 'forbidden'], 403);
}

$body = read_json_input();
require_csrf_api($body);

if ($method === 'POST' || $method === 'PUT') {
    $id = (int)($body['id'] ?? 0);
    $city = trim((string)($body['city'] ?? ''));
    $coords = trim((string)($body['coords'] ?? ''));
    $status = trim((string)($body['status'] ?? 'Open Coverage'));
    $docs = trim((string)($body['docs'] ?? ''));
    $eta = trim((string)($body['eta'] ?? ''));
    $promo = trim((string)($body['promo'] ?? ''));

    if ($city === '' || $status === '') {
        json_response(false, null, 'Kota dan status wajib diisi.', ['area' => 'invalid'], 422);
    }
    $now = now_wib();
    if ($id > 0) {
        $pdo->prepare(
            'UPDATE area_terms SET city = :ct, coords = :cr, status = :st, docs = :dc, eta = :et, promo = :pm, updated_at = :uat WHERE id = :id'
        )->execute([':ct' => $city, ':cr' => $coords, ':st' => $status, ':dc' => $docs, ':et' => $eta, ':pm' => $promo, ':uat' => $now, ':id' => $id]);
        write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'AREA_UPDATE', 'area_terms', (string)$id, ['city' => $city]);
        json_response(true, ['id' => $id], 'S&K Area berhasil diperbarui.');
    }

    $pdo->prepare(
        'INSERT INTO area_terms (city, coords, status, docs, eta, promo, updated_at) VALUES (:ct, :cr, :st, :dc, :et, :pm, :uat)'
    )->execute([':ct' => $city, ':cr' => $coords, ':st' => $status, ':dc' => $docs, ':et' => $eta, ':pm' => $promo, ':uat' => $now]);
    $newId = (int)$pdo->lastInsertId();
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'AREA_CREATE', 'area_terms', (string)$newId, ['city' => $city]);
    json_response(true, ['id' => $newId], 'S&K Area baru ditambahkan.', [], 201);
}

if ($method === 'DELETE') {
    $id = (int)($body['id'] ?? $_GET['id'] ?? 0);
    if ($id <= 0) {
        json_response(false, null, 'ID area tidak valid.', [], 422);
    }
    $pdo->prepare('DELETE FROM area_terms WHERE id = :id')->execute([':id' => $id]);
    write_audit_log($pdo, !empty($u['user_id']) ? (int)$u['user_id'] : null, 'AREA_DELETE', 'area_terms', (string)$id);
    json_response(true, ['deleted_id' => $id], 'S&K Area dihapus.');
}

json_response(false, null, 'Metode HTTP tidak didukung.', [], 405);
