<?php
/**
 * Whitelist Resmi 11 Remarks Baku + Sub-Reason Kontekstual + Normalisasi HP & Koordinat
 * Harus 100% identik antara Backend API dan Frontend UI.
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

const REMARKS_TAXONOMY = [
    'COVER' => [
        'label' => 'COVER',
        'category' => 'pipeline',
        'require_coords' => true,
        'fu_active' => true,
        'is_cem' => false,
        'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
        'sub_reasons' => [
            'Cek paket',
            'Menunggu alamat/shareloc',
            'Konfirmasi slot teknisi',
            'Area UMKM/Corporate',
        ],
    ],
    'UNCOVERAGE' => [
        'label' => 'UNCOVERAGE',
        'category' => 'non_qualified',
        'require_coords' => true,
        'fu_active' => false,
        'is_cem' => false,
        'badge' => 'bg-slate-200 text-slate-800 border-slate-300',
        'sub_reasons' => [
            'Belum ada jaringan',
            'Jarak non-standar',
            'FAT Full',
            'Closed Area (Suite/Partnership)',
            'FAT tidak ditemukan',
        ],
    ],
    'NBP' => [
        'label' => 'NBP',
        'category' => 'pipeline',
        'require_coords' => false,
        'fu_active' => true,
        'is_cem' => false,
        'badge' => 'bg-sky-100 text-sky-800 border-sky-300',
        'sub_reasons' => [
            'Tidak diangkat',
            'WA tidak dibalas',
            'Drop call/dimatikan',
        ],
    ],
    'THINKING' => [
        'label' => 'THINKING',
        'category' => 'pipeline',
        'require_coords' => false,
        'fu_active' => true,
        'is_cem' => false,
        'badge' => 'bg-amber-100 text-amber-800 border-amber-300',
        'sub_reasons' => [
            'Diskusi keluarga',
            'Tunggu gajian/awal bulan',
            'Izin pemilik kontrakan',
            'Bandingkan harga',
            'Sedang di luar kota',
            'Call Again (jadwal ulang)',
            'Menunggu dokumen/bayar',
        ],
    ],
    'PAID' => [
        'label' => 'PAID',
        'category' => 'conversion',
        'require_coords' => true,
        'fu_active' => false,
        'is_cem' => false,
        'badge' => 'bg-cyan-100 text-cyan-800 border-cyan-300',
        'sub_reasons' => [
            'Menunggu jadwal teknisi',
            'Menunggu survey/validasi',
        ],
    ],
    'ACTIVE' => [
        'label' => 'ACTIVE',
        'category' => 'conversion',
        'require_coords' => true,
        'fu_active' => false,
        'is_cem' => false,
        'badge' => 'bg-green-100 text-green-800 border-green-400',
        'sub_reasons' => [
            'Reguler',
            'Tahunan (Yearly)',
            '3 Monthly',
            'Semesterly',
        ],
    ],
    'NOT INTEREST' => [
        'label' => 'NOT INTEREST',
        'category' => 'non_qualified',
        'require_coords' => false,
        'fu_active' => false,
        'is_cem' => false,
        'badge' => 'bg-zinc-200 text-zinc-800 border-zinc-300',
        'sub_reasons' => [
            'Sudah pasang provider lain',
            'Harga tinggi / cari 100rb-an',
            'Tolak bayar di awal',
            'Iseng/kepencet iklan',
            'Kecewa layanan',
            'Tidak merasa daftar',
            'Invalid Number / Salah sambung',
            'Tidak mau dihubungi (DNC)',
        ],
    ],
    'CANCEL' => [
        'label' => 'CANCEL',
        'category' => 'loss_cem',
        'require_coords' => false,
        'fu_active' => false,
        'is_cem' => false,
        'badge' => 'bg-rose-100 text-rose-800 border-rose-300',
        'sub_reasons' => [
            'Batal sebelum bayar',
            'Batal sebelum pasang',
            'Gagal koordinasi teknisi',
            'Double/Sleding',
        ],
    ],
    'REFUND' => [
        'label' => 'REFUND',
        'category' => 'loss_cem',
        'require_coords' => false,
        'fu_active' => false,
        'is_cem' => false,
        'badge' => 'bg-orange-100 text-orange-800 border-orange-300',
        'sub_reasons' => [
            'Gagal pasang (jarak/FAT)',
            'Batal setelah bayar',
            'Kendala teknis lokasi',
        ],
    ],
    'ALREADY ACTIVE' => [
        'label' => 'ALREADY ACTIVE',
        'category' => 'non_qualified',
        'require_coords' => false,
        'fu_active' => false,
        'is_cem' => false,
        'badge' => 'bg-indigo-100 text-indigo-800 border-indigo-300',
        'sub_reasons' => [
            'Pelanggan eksisting (info paket/bayar)',
            'Pindah alamat',
            'Request upgrade/downgrade',
            'Double data',
            'Aktif pakai data keluarga',
        ],
    ],
    'COMPLAINT' => [
        'label' => 'COMPLAINT',
        'category' => 'loss_cem',
        'require_coords' => false,
        'fu_active' => false,
        'is_cem' => true,
        'badge' => 'bg-red-600 text-white border-red-700',
        'sub_reasons' => [
            'Internet mati',
            'Loss merah',
            'Speed tidak sesuai/lemot',
            'Penanganan lama',
            'Billing/tagihan',
        ],
    ],
];

function remarks_is_valid(string $remarks): bool
{
    return isset(REMARKS_TAXONOMY[$remarks]);
}

function sub_reason_is_valid(string $remarks, string $subReason): bool
{
    if (!isset(REMARKS_TAXONOMY[$remarks])) {
        return false;
    }
    return in_array($subReason, REMARKS_TAXONOMY[$remarks]['sub_reasons'], true);
}

function remarks_requires_coords(string $remarks): bool
{
    return !empty(REMARKS_TAXONOMY[$remarks]['require_coords']);
}

/** Menormalkan nomor telepon Indonesia selalu ke format 628xxxxxxxxx. */
function normalize_phone_id(string $raw): string
{
    $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0062')) {
        $digits = '62' . substr($digits, 4);
    } elseif (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    }
    if (!preg_match('/^628\d{7,12}$/', $digits)) {
        return '';
    }
    return $digits;
}

/** Mengekstrak dan memvalidasi koordinat lat,lng dari input manual maupun URL Google Maps. */
function extract_and_validate_coords(string $raw): ?string
{
    $txt = trim($raw);
    if ($txt === '') {
        return null;
    }

    $patterns = [
        '/@(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/',
        '/[?&](?:q|ll|query|destination|origin)=(-?\d{1,2}\.\d+)\s*(?:,|%2C)\s*(-?\d{1,3}\.\d+)/i',
        '/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/',
        '/^\s*\(?\s*(-?\d{1,2}(?:\.\d+)?)\s*[,\s]\s*(-?\d{1,3}(?:\.\d+)?)\s*\)?\s*$/',
    ];

    foreach ($patterns as $pat) {
        if (preg_match($pat, $txt, $m)) {
            $lat = (float)$m[1];
            $lng = (float)$m[2];
            if ($lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0 && !($lat == 0.0 && $lng == 0.0)) {
                return sprintf('%.6f, %.6f', $lat, $lng);
            }
        }
    }
    return null;
}

function generate_lead_code(): string
{
    return 'QSC-' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('ymdHis') . '-' . strtoupper(bin2hex(random_bytes(4)));
}
