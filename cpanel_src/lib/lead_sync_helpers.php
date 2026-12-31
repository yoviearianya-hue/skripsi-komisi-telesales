<?php
/**
 * Helper Bersama Sinkronisasi Lead Data (Dipakai /api/leads_sync.php & /api/gsheet_webhook.php)
 * Hemat RAM/CPU untuk cPanel ArenHost Paket Student (preload map + batch multi-row INSERT 100 baris).
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/remarks.php';

function sync_ensure_columns(PDO $pdo): array
{
    $hasTms = false;
    $hasGs = false;
    try {
        if (db_driver() === 'sqlite') {
            $qc = array_column($pdo->query('PRAGMA table_info(qiscus_leads)')->fetchAll(), 'name');
            if (!in_array('tms_status', $qc, true)) $pdo->exec("ALTER TABLE qiscus_leads ADD COLUMN tms_status TEXT NOT NULL DEFAULT 'Belum Input'");
            if (!in_array('tms_updated_at', $qc, true)) $pdo->exec('ALTER TABLE qiscus_leads ADD COLUMN tms_updated_at TEXT NULL');
            if (!in_array('tms_updated_by', $qc, true)) $pdo->exec('ALTER TABLE qiscus_leads ADD COLUMN tms_updated_by INTEGER NULL');
            $hasTms = true;

            $uc = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
            if (!in_array('gsheet_url', $uc, true)) $pdo->exec('ALTER TABLE users ADD COLUMN gsheet_url TEXT NULL');
            $hasGs = true;
        } else {
            $chk = static function (PDO $pdo, string $tbl, string $col): bool {
                $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
                $st->execute([':t' => $tbl, ':c' => $col]);
                return ((int)$st->fetchColumn()) > 0;
            };
            if (!$chk($pdo, 'qiscus_leads', 'tms_status')) $pdo->exec("ALTER TABLE `qiscus_leads` ADD COLUMN `tms_status` VARCHAR(24) NOT NULL DEFAULT 'Belum Input' AFTER `notes`");
            if (!$chk($pdo, 'qiscus_leads', 'tms_updated_at')) $pdo->exec('ALTER TABLE `qiscus_leads` ADD COLUMN `tms_updated_at` DATETIME NULL AFTER `tms_status`');
            if (!$chk($pdo, 'qiscus_leads', 'tms_updated_by')) $pdo->exec('ALTER TABLE `qiscus_leads` ADD COLUMN `tms_updated_by` INT(11) NULL AFTER `tms_updated_at`');
            $hasTms = true;

            if (!$chk($pdo, 'users', 'gsheet_url')) $pdo->exec('ALTER TABLE `users` ADD COLUMN `gsheet_url` VARCHAR(500) NULL AFTER `must_change_password`');
            $hasGs = true;
        }
    } catch (Throwable $e) {
        // Fallback aman tanpa crash
    }
    return ['has_tms' => $hasTms, 'has_gsheet' => $hasGs];
}

function parse_gsheet_export_url(string $rawUrl): ?string
{
    $url = trim($rawUrl);
    if (!preg_match('#^https://docs\.google\.com/spreadsheets/d/([A-Za-z0-9_-]+)#i', $url, $m)) {
        return null;
    }
    $sheetId = $m[1];
    $gid = '0';
    if (preg_match('/[?&#]gid=(\d+)/', $url, $mg)) {
        $gid = $mg[1];
    }
    return "https://docs.google.com/spreadsheets/d/{$sheetId}/export?format=csv&gid={$gid}";
}

function extract_gsheet_gid(?string $rawUrl): ?string
{
    $s = trim((string)($rawUrl ?? ''));
    if ($s === '') return null;
    if (preg_match('/[?&#]gid=(\d+)/', $s, $m)) {
        return $m[1];
    }
    return null;
}

function sync_cut_utf8(string $s, int $max): string
{
    if ($max <= 0 || $s === '') return '';
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

function sync_norm_date($raw): string
{
    $s = trim((string)($raw ?? ''));
    if ($s === '') return today_wib();
    if (is_numeric($s) && (float)$s > 20000 && (float)$s < 80000) {
        $ts = (int)round(((float)$s - 25569) * 86400);
        return gmdate('Y-m-d', $ts);
    }
    if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', $s, $m)) {
        $yr = (int)$m[1]; $mo = (int)$m[2]; $dy = (int)$m[3];
        // Normalisasi otomatis typo tahun yang jelas dari hasil audit sheet (0202, 0206, 1026 -> 2026)
        if (in_array($m[1], ['0202', '0206', '1026'], true)) {
            $yr = 2026;
        }
        if ($yr >= 1000 && $yr <= 9999 && checkdate($mo, $dy, $yr)) {
            return sprintf('%04d-%02d-%02d', $yr, $mo, $dy);
        }
        return today_wib();
    }
    if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/', $s, $m)) {
        $dy = (int)$m[1]; $mo = (int)$m[2]; $yr = (int)$m[3];
        if ($yr >= 1000 && $yr <= 9999 && checkdate($mo, $dy, $yr)) {
            return sprintf('%04d-%02d-%02d', $yr, $mo, $dy);
        }
        if ($yr >= 1000 && $yr <= 9999 && checkdate($dy, $mo, $yr)) {
            return sprintf('%04d-%02d-%02d', $yr, $dy, $mo);
        }
        return today_wib();
    }
    $dt = strtotime($s);
    return $dt ? date('Y-m-d', $dt) : today_wib();
}

function sync_norm_tms($raw): string
{
    $v = strtolower(trim((string)($raw ?? '')));
    if (in_array($v, ['sudah input', 'sudah tms', 'sudah', 'done', 'yes', '1', 'true', 'ok'], true)) {
        return 'Sudah Input';
    }
    return 'Belum Input';
}

function sync_norm_remarks(string $rawRem, string $rawSub = ''): array
{
    $up = strtoupper(trim(preg_replace('/\s+/', ' ', $rawRem) ?: ''));
    $aliases = [
        'NO RESPONSE' => 'NBP',
        'NOT COVER'   => 'UNCOVERAGE',
        'UNCOVER'     => 'UNCOVERAGE',
        'UNCOVERED'   => 'UNCOVERAGE',
        'TIDAK MINAT' => 'NOT INTEREST',
        'NO INTEREST' => 'NOT INTEREST',
        'ALREADY'     => 'ALREADY ACTIVE',
        'AKTIF'       => 'ACTIVE',
        'COMPLAINS'   => 'COMPLAINT',
    ];
    $rem = $aliases[$up] ?? $up;
    if (!remarks_is_valid($rem)) {
        $rem = 'NBP';
    }
    $sub = trim($rawSub);
    if ($sub === '' || !sub_reason_is_valid($rem, $sub)) {
        $allowed = REMARKS_TAXONOMY[$rem]['sub_reasons'] ?? ['Tidak diangkat'];
        $sub = $allowed[0];
    }
    return [$rem, $sub];
}

function sync_pick_field(array $row, array $candidates): string
{
    $norm = [];
    foreach ($row as $k => $v) {
        $nk = strtolower(trim(preg_replace('/[^a-z0-9]+/i', ' ', (string)$k) ?: ''));
        $norm[$nk] = trim((string)($v ?? ''));
    }
    foreach ($candidates as $c) {
        if (array_key_exists($c, $norm) && $norm[$c] !== '') {
            return $norm[$c];
        }
    }
    return '';
}

function sync_upsert_lead_rows(PDO $pdo, array $rows, int $agentId, ?int $actorId, bool $hasTms, string $filterMonth = ''): array
{
    $added = 0;
    $updated = 0;
    $unchanged = 0;
    $skipped = 0;
    $errors = [];
    $now = now_wib();
    $timePart = substr($now, 11);
    $datePrefix = preg_match('/^\d{4}-\d{2}$/', $filterMonth) ? $filterMonth : '';

    $selCols = $hasTms
        ? 'id, lead_date, phone_normalized, customer_name, alamat_lengkap, coords, remarks, sub_reason, notes, tms_status, tms_updated_at, tms_updated_by'
        : 'id, lead_date, phone_normalized, customer_name, alamat_lengkap, coords, remarks, sub_reason, notes';
    $selSql = $datePrefix !== ''
        ? "SELECT {$selCols} FROM qiscus_leads WHERE agent_id = :aid AND lead_date LIKE :dp"
        : "SELECT {$selCols} FROM qiscus_leads WHERE agent_id = :aid";
    $selSt = $pdo->prepare($selSql);
    $selParams = [':aid' => $agentId];
    if ($datePrefix !== '') {
        $selParams[':dp'] = $datePrefix . '-%';
    }
    $selSt->execute($selParams);

    $existingMap = [];
    while ($er = $selSt->fetch()) {
        $k = ((string)$er['lead_date']) . '|' . ((string)$er['phone_normalized']);
        $existingMap[$k] = $er;
    }

    $pendingInserts = [];
    $usedCodes = [];
    $nextUniqueCode = static function () use (&$usedCodes): string {
        do {
            $code = generate_lead_code();
        } while (isset($usedCodes[$code]));
        $usedCodes[$code] = true;
        return $code;
    };

    $updSql = $hasTms
        ? 'UPDATE qiscus_leads
           SET customer_name = :cn, alamat_lengkap = :alm, coords = :crd, remarks = :rem,
               sub_reason = :sub, notes = :nt, tms_status = :tms, tms_updated_at = :tuat,
               tms_updated_by = :tuby, updated_at = :uat
           WHERE id = :id'
        : 'UPDATE qiscus_leads
           SET customer_name = :cn, alamat_lengkap = :alm, coords = :crd, remarks = :rem,
               sub_reason = :sub, notes = :nt, updated_at = :uat
           WHERE id = :id';
    $updSt = $pdo->prepare($updSql);

    foreach ($rows as $idx => $raw) {
        if (!is_array($raw)) { $skipped++; continue; }
        $phoneRaw = sync_pick_field($raw, ['no hp', 'nohp', 'phone', 'phone normalized', 'hp', 'nomor hp', 'no wa', 'wa']);
        $phoneNorm = normalize_phone_id($phoneRaw);
        if ($phoneNorm === '') {
            $skipped++;
            if (count($errors) < 10) $errors[] = 'Baris #' . ($idx + 1) . ": No. HP kosong/tidak valid ('{$phoneRaw}').";
            continue;
        }
        $leadDate = sync_norm_date(sync_pick_field($raw, ['tanggal', 'lead date', 'date', 'tgl']));
        if ($datePrefix !== '' && !str_starts_with($leadDate, $datePrefix . '-')) {
            $skipped++;
            continue;
        }
        $name = sync_pick_field($raw, ['nama', 'nama pelanggan', 'customer name', 'name']);
        if ($name === '') $name = 'Tanpa Nama';
        $name = sync_cut_utf8($name, 120);

        $alamat = sync_pick_field($raw, ['alamat', 'alamat lengkap', 'address']);
        $tikorRaw = sync_pick_field($raw, ['tikor', 'titik koordinat', 'koordinat', 'coords', 'maps', 'shareloc']);
        $coords = null;
        if ($tikorRaw !== '') {
            $parsed = extract_and_validate_coords($tikorRaw);
            if ($parsed !== null) {
                $coords = $parsed;
            } else {
                $coords = sync_cut_utf8($tikorRaw, 64);
                $tikorLen = function_exists('mb_strlen') ? mb_strlen($tikorRaw, 'UTF-8') : strlen($tikorRaw);
                if ($tikorLen > 64) {
                    $alamat = trim($alamat . ' | Tikor: ' . $tikorRaw);
                }
            }
        }
        if ($alamat === '') $alamat = '-';

        $remRaw = sync_pick_field($raw, ['remarks', 'remark', 'status']);
        $subRaw = sync_pick_field($raw, ['sub reason', 'subreason', 'sub']);
        [$remarks, $subReason] = sync_norm_remarks($remRaw, $subRaw);
        $notesRaw = sync_pick_field($raw, ['notes', 'note', 'catatan', 'keterangan']);
        $notesVal = $notesRaw !== '' ? $notesRaw : null;
        $tmsRaw = sync_pick_field($raw, ['input tms', 'tms status', 'tms', 'sudah tms']);
        $tmsStatus = sync_norm_tms($tmsRaw);

        $key = $leadDate . '|' . $phoneNorm;
        if (isset($existingMap[$key])) {
            $ex = $existingMap[$key];
            // Jangan menimpa sub_reason spesifik yang sudah diedit di aplikasi jika sumber sheet tidak menyertakan kolom sub_reason
            if ($subRaw === '' && (string)$ex['remarks'] === $remarks && !empty($ex['sub_reason']) && sub_reason_is_valid($remarks, (string)$ex['sub_reason'])) {
                $subReason = (string)$ex['sub_reason'];
            }
            $same = (
                (string)$ex['customer_name'] === $name &&
                (string)$ex['alamat_lengkap'] === $alamat &&
                ($ex['coords'] ?? null) === $coords &&
                (string)$ex['remarks'] === $remarks &&
                (string)$ex['sub_reason'] === $subReason &&
                ($ex['notes'] ?? null) === $notesVal &&
                (!$hasTms || (string)($ex['tms_status'] ?? 'Belum Input') === $tmsStatus)
            );
            if ($same) {
                $unchanged++;
                continue;
            }
            if ($hasTms) {
                $tmsChanged = ((string)($ex['tms_status'] ?? 'Belum Input') !== $tmsStatus);
                $newTuat = $tmsChanged ? $now : ($ex['tms_updated_at'] ?? null);
                $newTuby = $tmsChanged ? $actorId : ($ex['tms_updated_by'] ?? null);
                $updSt->execute([
                    ':cn' => $name, ':alm' => $alamat, ':crd' => $coords, ':rem' => $remarks,
                    ':sub' => $subReason, ':nt' => $notesVal, ':tms' => $tmsStatus,
                    ':tuat' => $newTuat, ':tuby' => $newTuby, ':uat' => $now, ':id' => (int)$ex['id'],
                ]);
                $existingMap[$key]['tms_status'] = $tmsStatus;
                $existingMap[$key]['tms_updated_at'] = $newTuat;
                $existingMap[$key]['tms_updated_by'] = $newTuby;
            } else {
                $updSt->execute([
                    ':cn' => $name, ':alm' => $alamat, ':crd' => $coords, ':rem' => $remarks,
                    ':sub' => $subReason, ':nt' => $notesVal, ':uat' => $now, ':id' => (int)$ex['id'],
                ]);
            }
            $existingMap[$key]['customer_name'] = $name;
            $existingMap[$key]['alamat_lengkap'] = $alamat;
            $existingMap[$key]['coords'] = $coords;
            $existingMap[$key]['remarks'] = $remarks;
            $existingMap[$key]['sub_reason'] = $subReason;
            $existingMap[$key]['notes'] = $notesVal;
            $updated++;
        } else {
            $isSudah = ($tmsStatus === 'Sudah Input');
            if (isset($pendingInserts[$key])) {
                $pendingInserts[$key]['customer_name'] = $name;
                $pendingInserts[$key]['alamat_lengkap'] = $alamat;
                $pendingInserts[$key]['coords'] = $coords;
                $pendingInserts[$key]['remarks'] = $remarks;
                $pendingInserts[$key]['sub_reason'] = $subReason;
                $pendingInserts[$key]['notes'] = $notesVal;
                $pendingInserts[$key]['tms_status'] = $tmsStatus;
                $pendingInserts[$key]['tms_updated_at'] = $isSudah ? $now : null;
                $pendingInserts[$key]['tms_updated_by'] = $isSudah ? $actorId : null;
                $updated++;
            } else {
                $pendingInserts[$key] = [
                    'lead_code'      => $nextUniqueCode(),
                    'created_at_wib' => $leadDate . ' ' . $timePart,
                    'lead_date'      => $leadDate,
                    'agent_id'       => $agentId,
                    'source'         => 'Qiscus',
                    'customer_name'  => $name,
                    'phone_norm'     => $phoneNorm,
                    'alamat_lengkap' => $alamat,
                    'coords'         => $coords,
                    'remarks'        => $remarks,
                    'sub_reason'     => $subReason,
                    'notes'          => $notesVal,
                    'tms_status'     => $tmsStatus,
                    'tms_updated_at' => $isSudah ? $now : null,
                    'tms_updated_by' => $isSudah ? $actorId : null,
                    'updated_at'     => $now,
                ];
                $added++;
            }
        }
    }

    if (!empty($pendingInserts)) {
        $chunks = array_chunk(array_values($pendingInserts), 100);
        foreach ($chunks as $chunk) {
            $placeholders = [];
            $params = [];
            foreach ($chunk as $item) {
                if ($hasTms) {
                    $placeholders[] = '(?,?,?,?,?,?,?,?,?,?,?,NULL,?,?,?,?,?)';
                    array_push(
                        $params,
                        $item['lead_code'], $item['created_at_wib'], $item['lead_date'], $item['agent_id'],
                        $item['source'], $item['customer_name'], $item['phone_norm'], $item['alamat_lengkap'],
                        $item['coords'], $item['remarks'], $item['sub_reason'], $item['notes'],
                        $item['tms_status'], $item['tms_updated_at'], $item['tms_updated_by'], $item['updated_at']
                    );
                } else {
                    $placeholders[] = '(?,?,?,?,?,?,?,?,?,?,?,NULL,?,?)';
                    array_push(
                        $params,
                        $item['lead_code'], $item['created_at_wib'], $item['lead_date'], $item['agent_id'],
                        $item['source'], $item['customer_name'], $item['phone_norm'], $item['alamat_lengkap'],
                        $item['coords'], $item['remarks'], $item['sub_reason'], $item['notes'], $item['updated_at']
                    );
                }
            }
            $colList = $hasTms
                ? '(lead_code, created_at_wib, lead_date, agent_id, source, customer_name, phone_normalized, alamat_lengkap, coords, remarks, sub_reason, fu_datetime, notes, tms_status, tms_updated_at, tms_updated_by, updated_at)'
                : '(lead_code, created_at_wib, lead_date, agent_id, source, customer_name, phone_normalized, alamat_lengkap, coords, remarks, sub_reason, fu_datetime, notes, updated_at)';
            $pdo->prepare("INSERT INTO qiscus_leads {$colList} VALUES " . implode(', ', $placeholders))->execute($params);
        }
    }

    return [
        'added'     => $added,
        'updated'   => $updated,
        'unchanged' => $unchanged,
        'skipped'   => $skipped,
        'errors'    => $errors,
    ];
}

function parse_csv_to_assoc(string $csvText): array
{
    $csvText = preg_replace('/^\xEF\xBB\xBF/', '', $csvText) ?: $csvText;
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, $csvText);
    rewind($fp);
    $header = fgetcsv($fp);
    if (!is_array($header) || empty($header)) {
        fclose($fp);
        return [];
    }
    $cleanHeader = array_map(static fn($h) => trim((string)$h), $header);
    $out = [];
    while (($line = fgetcsv($fp)) !== false) {
        if (count(array_filter($line, static fn($v) => trim((string)$v) !== '')) === 0) continue;
        $assoc = [];
        foreach ($cleanHeader as $i => $h) {
            if ($h === '') continue;
            $assoc[$h] = isset($line[$i]) ? trim((string)$line[$i]) : '';
        }
        $out[] = $assoc;
    }
    fclose($fp);
    return $out;
}
