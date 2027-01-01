<?php
/**
 * Layanan Telegram NoticeTelesalesBOT (On-Demand Admin & Cron CLI)
 * Menggunakan token & chat_id dari secrets.php di luar public_html (tanpa hardcode).
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/komisi_service.php';
require_once __DIR__ . '/remarks.php';

/**
 * Menyusun pratinjau pesan rekap harian + MTD untuk NoticeTelesalesBOT.
 * @return array{html:string,metrics:array<string,mixed>}
 */
function build_alfa_wolf_telegram_recap(PDO $pdo, string $periodMonth, string $workDate): array
{
    $esc = static fn($s) => htmlspecialchars((string)$s, ENT_NOQUOTES, 'UTF-8');

    // 1. Absensi Hari Berjalan
    $stAtt = $pdo->prepare(
        "SELECT u.full_name, a.status, a.login_time, a.schedule_label
         FROM users u
         LEFT JOIN attendance a ON a.user_id = u.id AND a.work_date = :wd
         WHERE u.role = 'staff' AND u.is_active = 1
         ORDER BY u.id ASC"
    );
    $stAtt->execute([':wd' => $workDate]);
    $attRows = $stAtt->fetchAll();
    $attCounts = ['Hadir' => 0, 'Terlambat' => 0, 'Izin' => 0, 'Sakit' => 0, 'Alpha' => 0, 'Belum Login' => 0];
    $lateList = [];
    foreach ($attRows as $ar) {
        $st = $ar['status'] ?: 'Belum Login';
        $attCounts[$st] = ($attCounts[$st] ?? 0) + 1;
        if ($st === 'Terlambat') {
            $lateList[] = $ar['full_name'] . ' (' . substr((string)$ar['login_time'], 0, 5) . ')';
        }
    }

    // 2. Qiscus Leads Hari Berjalan & Bulan Berjalan
    $mExpr = db_month_expr('lead_date');
    $stLeadDay = $pdo->prepare('SELECT remarks, sub_reason, COUNT(*) AS cnt FROM qiscus_leads WHERE lead_date = :wd GROUP BY remarks, sub_reason');
    $stLeadDay->execute([':wd' => $workDate]);
    $dayTotal = 0;
    $dayPipeline = 0;
    $dayConv = 0;
    foreach ($stLeadDay->fetchAll() as $ld) {
        $c = (int)$ld['cnt'];
        $dayTotal += $c;
        $cat = REMARKS_TAXONOMY[$ld['remarks']]['category'] ?? '';
        if ($cat === 'pipeline') $dayPipeline += $c;
        if ($cat === 'conversion') $dayConv += $c;
    }

    $stLeadMon = $pdo->prepare("SELECT remarks, sub_reason, COUNT(*) AS cnt FROM qiscus_leads WHERE {$mExpr} = :pm GROUP BY remarks, sub_reason");
    $stLeadMon->execute([':pm' => $periodMonth]);
    $monTotal = 0;
    $fatFull = 0;
    $callAgain = 0;
    $invalidNum = 0;
    foreach ($stLeadMon->fetchAll() as $lm) {
        $c = (int)$lm['cnt'];
        $monTotal += $c;
        $sr = (string)$lm['sub_reason'];
        if ($sr === 'FAT Full') $fatFull += $c;
        if (str_starts_with($sr, 'Call Again')) $callAgain += $c;
        if (str_starts_with($sr, 'Invalid Number')) $invalidNum += $c;
    }

    // 3. Ringkasan SA & Komisi MTD
    $saData = hitung_rekap_sa_komisi($pdo, ['period_month' => $periodMonth, 'date_basis' => 'active_date']);
    $sum = $saData['summary'];
    $lastSa = $saData['last_sa_upload_wib'] ?: 'Belum ada batch SA';

    $lines = [];
    $lines[] = "🐺 <b>ALPHA WOLF SQUAD — REKAP HARIAN &amp; MTD</b>";
    $lines[] = "🌐 Portal: <b>https://laporantelesalesoxygen.my.id</b>";
    $lines[] = "📅 Tanggal: <b>" . $esc($workDate) . "</b> | Periode: <b>" . $esc($periodMonth) . "</b>";
    $lines[] = "🕒 Update SA Terakhir: <b>" . $esc($lastSa) . " WIB</b>";
    $lines[] = "━━━━━━━━━━━━━━━━━━━━━━";
    $lines[] = "🕒 <b>ABSENSI TIM (" . count($attRows) . " Staff)</b>";
    $lines[] = "• Hadir: <b>{$attCounts['Hadir']}</b> | Terlambat: <b>{$attCounts['Terlambat']}</b> | Izin/Sakit: <b>" . ($attCounts['Izin'] + $attCounts['Sakit']) . "</b> | Alpha/Belum: <b>" . ($attCounts['Alpha'] + $attCounts['Belum Login']) . "</b>";
    if ($lateList) {
        $lines[] = "• Terlambat: " . $esc(implode(', ', $lateList));
    }
    $lines[] = "━━━━━━━━━━━━━━━━━━━━━━";
    $lines[] = "📥 <b>LEAD QISCUS (Hari Ini: {$dayTotal} | MTD: {$monTotal})</b>";
    $lines[] = "• Hari Ini — Pipeline Aktif: <b>{$dayPipeline}</b> | Conversion PAID/ACTIVE: <b>{$dayConv}</b>";
    $lines[] = "• Bottleneck MTD — FAT Full: <b>{$fatFull}</b> | Call Again: <b>{$callAgain}</b> | Invalid Number: <b>{$invalidNum}</b>";
    $lines[] = "━━━━━━━━━━━━━━━━━━━━━━";
    $lines[] = "🏆 <b>SA &amp; KOMISI MTD ({$saData['hari_berjalan']}/{$saData['total_hari']} hari | Target {$saData['target_persen_mtd']}%)</b>";
    $lines[] = "• Total SA Tim: <b>{$sum['total_sa']} / {$sum['total_target_all']}</b> ({$sum['persen']}%) | Gap: <b>{$sum['gap_sa']}</b>";
    $lines[] = "• Net Revenue FP: <b>Rp " . number_format((float)$sum['total_rev_fp'], 0, ',', '.') . "</b>";
    $lines[] = "• Total Est. Komisi Staff: <b>Rp " . number_format((float)$sum['total_komisi_agent'], 0, ',', '.') . "</b>";
    $lines[] = "";

    $no = 1;
    foreach ($saData['agent_rows'] as $ag) {
        $stIco = $ag['is_kurang_mtd'] ? '⚠️' : '✅';
        $komStr = 'Rp ' . number_format((float)$ag['est_komisi'], 0, ',', '.');
        $lines[] = "<b>{$no}. {$esc($ag['name'])}</b> — SA <b>{$ag['sa']}/{$ag['target_all']}</b> ({$ag['persen']}% {$stIco}) | Wajib: <b>{$ag['harus_paid_hr']} Paid/hr</b> &amp; <b>{$ag['harus_sa_hr']} SA/hr</b> | {$komStr}";
        $no++;
    }

    return [
        'html' => implode("\n", $lines),
        'metrics' => [
            'work_date' => $workDate,
            'period_month' => $periodMonth,
            'attendance' => $attCounts,
            'leads_today' => $dayTotal,
            'leads_month' => $monTotal,
            'sa_summary' => $sum,
        ],
    ];
}

/** @return array{ok:bool,http_code:int,description:string} */
function send_telegram_html_message(string $botToken, string $chatId, string $htmlMessage): array
{
    if ($botToken === '' || $chatId === '') {
        return ['ok' => false, 'http_code' => 0, 'description' => 'TELEGRAM_BOT_TOKEN atau TELEGRAM_CHAT_ID belum diatur di secrets.php.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http_code' => 0, 'description' => 'Ekstensi PHP cURL belum aktif di server.'];
    }

    $chunks = [];
    if (strlen($htmlMessage) <= 3900) {
        $chunks[] = $htmlMessage;
    } else {
        $buf = '';
        foreach (explode("\n", $htmlMessage) as $line) {
            if (strlen($buf) + strlen($line) + 1 > 3800) {
                if ($buf !== '') $chunks[] = $buf;
                $buf = $line;
            } else {
                $buf = $buf === '' ? $line : ($buf . "\n" . $line);
            }
        }
        if ($buf !== '') $chunks[] = $buf;
    }

    $url = "https://api.telegram.org/bot{$botToken}/sendMessage";
    foreach ($chunks as $chunk) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'chat_id' => $chatId,
                'text' => $chunk,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => 'true',
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code < 200 || $code >= 300) {
            $dec = is_string($resp) ? json_decode($resp, true) : null;
            return [
                'ok' => false,
                'http_code' => $code,
                'description' => $dec['description'] ?? ($err !== '' ? $err : "HTTP {$code}"),
            ];
        }
        $dec = json_decode((string)$resp, true);
        if (empty($dec['ok'])) {
            return [
                'ok' => false,
                'http_code' => $code,
                'description' => (string)($dec['description'] ?? 'Respon Telegram gagal'),
            ];
        }
    }

    return ['ok' => true, 'http_code' => 200, 'description' => 'Terkirim (' . count($chunks) . ' pesan)'];
}
