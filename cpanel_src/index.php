<?php
/**
 * ALFA WOLF SQUAD — Command Center Telesales + Portal Terpadu laporantelesalesoxygen.my.id
 * Entry point publik tunggal (1 Domain, 1 Database, 1 Sesi Login RBAC).
 */

define('APP_BOOT', true);

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/remarks.php';

bootstrap_session();
send_security_headers(false);

$paths = [
    'superadmin_store'    => __DIR__ . '/uploads/superadmin_store.json',
    'roles_store'         => __DIR__ . '/uploads/roles_store.json',
    'rate_limit'          => __DIR__ . '/uploads/.waf_ratelimit.json',
    'leader_locks'        => __DIR__ . '/uploads/.leader_device_locks.json',
    'leader_dual_reports' => __DIR__ . '/uploads/.leader_dual_login_reports.json',
    'audit_log'           => __DIR__ . '/uploads/security_audit.log',
    'device_token'        => get_or_init_device_token(true),
];

if (isset($_GET['logout'])) {
    $uCur = current_auth_user();
    if ($uCur && ($uCur['legacy_role'] ?? '') === 'Leader' && empty($uCur['is_admin_master'])) {
        $locks = load_json_safe($paths['leader_locks'], []);
        $uk = strtolower(trim((string)($uCur['username'] ?? '')));
        if ($uk !== '' && isset($locks[$uk]) && is_array($locks[$uk])) {
            $locks[$uk]['active_logged_in'] = false;
            $locks[$uk]['active_session_id'] = '';
            @file_put_contents($paths['leader_locks'], json_encode($locks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cp = session_get_cookie_params();
        @setcookie(session_name(), '', time() - 42000, $cp['path'], $cp['domain'], $cp['secure'], $cp['httponly']);
    }
    @session_destroy();
    header('Location: index.php');
    exit;
}

// Kompatibilitas endpoint sync_ke_server.py (POST action=api_sync langsung ke index.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'api_sync') {
    require __DIR__ . '/legacy_portal.php';
    exit;
}

$authUser = current_auth_user();

// Leader tim lain / Finance yang tidak memiliki akses Command Center langsung diarahkan ke Portal 11 Leader & WO dengan sesi yang sama
if ($authUser && empty($authUser['can_access_command_center']) && !empty($authUser['can_access_legacy_portal'])) {
    header('Location: legacy_portal.php');
    exit;
}

$csrfToken = get_csrf_token();
$isLocalDemo = is_local_env();
$bootState = [
    'authenticated' => $authUser !== null,
    'user'          => $authUser,
    'csrf_token'    => $csrfToken,
    'app_env'       => $isLocalDemo ? 'local' : 'production',
    'today_wib'     => today_wib(),
    'month_wib'     => current_month_wib(),
    'taxonomy'      => REMARKS_TAXONOMY,
];
@session_write_close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ALFA WOLF SQUAD — Command Center Telesales Oxygen.id</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%230B1324'/%3E%3Cpath d='M16 14L26 26H38L48 14L50 34L32 52L14 34Z' fill='%230EA5E9'/%3E%3Cpolygon points='24,33 29,31 27,36' fill='%23FBBF24'/%3E%3Cpolygon points='40,33 35,31 37,36' fill='%23FBBF24'/%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif'],
                        display: ['"Plus Jakarta Sans"', 'Inter', 'sans-serif'],
                    },
                    colors: {
                        wolfNavy: '#0B1324',
                        wolfSlate: '#131F38',
                        oxyCyan: '#0EA5E9',
                        oxyCyanLight: '#38BDF8',
                        wolfGold: '#F59E0B',
                        wolfGoldLight: '#FBBF24',
                        canvasLight: '#F4F7FB',
                    }
                }
            }
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <style>
        body { background-color: #F4F7FB; font-family: 'Inter', system-ui, sans-serif; color: #0F172A; }
        h1, h2, h3, .font-display { font-family: 'Plus Jakarta Sans', 'Inter', sans-serif; }
        .line-clamp-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .sidebar-scroll::-webkit-scrollbar { width: 5px; }
        .sidebar-scroll::-webkit-scrollbar-thumb { background: rgba(148,163,184,0.28); border-radius: 999px; }
        .nav-item.active {
            background: linear-gradient(90deg, rgba(14,165,233,0.22) 0%, rgba(14,165,233,0.06) 100%);
            border-left: 3px solid #38BDF8;
            color: #FFFFFF;
        }
    </style>
</head>
<body class="min-h-screen antialiased">

<!-- TOAST CONTAINER -->
<div id="toast-container" class="fixed top-4 right-4 z-[90] flex flex-col gap-2 max-w-sm w-full pointer-events-none"></div>

<!-- CUSTOM CONFIRM MODAL (Pengganti alert/confirm bawaan browser) -->
<div id="confirm-modal" class="hidden fixed inset-0 z-[80] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-md w-full p-6">
        <div class="flex items-start gap-3">
            <div id="confirm-icon" class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center font-bold text-lg shrink-0">!</div>
            <div class="flex-1">
                <h3 id="confirm-title" class="text-lg font-bold text-slate-900 font-display">Konfirmasi Aksi</h3>
                <p id="confirm-message" class="text-sm text-slate-600 mt-1"></p>
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <button id="confirm-cancel" type="button" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50">Batal</button>
            <button id="confirm-ok" type="button" class="px-4 py-2 rounded-xl bg-sky-600 text-white text-sm font-semibold hover:bg-sky-700">Ya, Lanjutkan</button>
        </div>
    </div>
</div>

<!-- CHANGE PASSWORD MODAL -->
<div id="password-modal" class="hidden fixed inset-0 z-[75] bg-slate-950/65 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-md w-full p-6">
        <h3 class="text-lg font-bold text-slate-900 font-display">Ganti Password Akun</h3>
        <p id="password-modal-sub" class="text-xs text-slate-500 mt-1">Minimal 8 karakter dengan kombinasi huruf dan angka.</p>
        <form id="password-form" class="mt-4 space-y-3">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Password Saat Ini</label>
                <input id="pw-current" type="password" required class="w-full h-[42px] px-3 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500 focus:border-sky-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Password Baru</label>
                <input id="pw-new" type="password" minlength="8" required class="w-full h-[42px] px-3 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500 focus:border-sky-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Konfirmasi Password Baru</label>
                <input id="pw-confirm" type="password" minlength="8" required class="w-full h-[42px] px-3 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500 focus:border-sky-500">
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button id="pw-cancel-btn" type="button" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50">Tutup</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-sky-600 text-white text-sm font-semibold hover:bg-sky-700">Simpan Password</button>
            </div>
        </form>
    </div>
</div>

<!-- LOGIN VIEW -->
<div id="login-view" class="min-h-screen bg-[#0B1324] flex items-center justify-center p-4 <?= $authUser ? 'hidden' : '' ?>">
    <div class="max-w-md w-full bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden">
        <div class="bg-gradient-to-br from-[#0B1324] via-[#132242] to-[#0E3A5F] px-7 py-7 text-white text-center relative">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-sky-500/15 border border-sky-400/30 mb-3">
                <!-- Logo SVG Geometris Original ALFA WOLF SQUAD -->
                <svg viewBox="0 0 64 64" class="w-11 h-11" fill="none" xmlns="http://www.w3.org/2000/svg" aria-label="ALFA WOLF SQUAD">
                    <path d="M12 10L24 22L32 16L40 22L52 10L48 34L32 54L16 34L12 10Z" fill="#0F172A" stroke="#38BDF8" stroke-width="2.5" stroke-linejoin="round"/>
                    <path d="M20 28L28 31L24 36L20 28Z" fill="#FBBF24"/>
                    <path d="M44 28L36 31L40 36L44 28Z" fill="#FBBF24"/>
                    <path d="M26 40L32 45L38 40L32 52L26 40Z" fill="#38BDF8"/>
                </svg>
            </div>
            <h1 class="text-xl font-extrabold tracking-tight font-display">ALFA WOLF SQUAD</h1>
            <p class="text-xs text-sky-200 mt-1">Command Center Telesales Oxygen.id &bull; laporantelesalesoxygen.my.id</p>
        </div>
        <div class="p-7">
            <div id="login-error" class="hidden mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold"></div>
            <form id="login-form" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Username / ID Pengguna</label>
                    <input id="login-username" type="text" autocomplete="username" required placeholder="Contoh: yovi atau askih" class="w-full h-[44px] px-3.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500 focus:border-sky-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Password</label>
                    <input id="login-password" type="password" autocomplete="current-password" required placeholder="Masukkan password..." class="w-full h-[44px] px-3.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500 focus:border-sky-500">
                </div>
                <button id="login-submit-btn" type="submit" class="w-full h-[44px] rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold text-sm shadow-lg shadow-sky-600/20 transition">
                    Masuk ke Command Center
                </button>
            </form>

            <?php if ($isLocalDemo): ?>
            <div class="mt-5 pt-4 border-t border-slate-200">
                <p class="text-[11px] font-bold text-amber-600 uppercase tracking-wider mb-2">Mode Local Dev: Quick Switcher</p>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" onclick="window.__awDemoSwitch('yovi')" class="px-3 py-2 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">Admin (Yovi)</button>
                    <button type="button" onclick="window.__awDemoSwitch('askih')" class="px-3 py-2 rounded-lg bg-sky-100 text-sky-900 text-xs font-semibold hover:bg-sky-200">Staff (Askih)</button>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- MAIN COMMAND CENTER APP -->
<div id="app-view" class="min-h-screen flex <?= $authUser ? '' : 'hidden' ?>">

    <!-- Mobile Backdrop -->
    <div id="sidebar-backdrop" class="hidden fixed inset-0 bg-slate-950/60 z-40 lg:hidden"></div>

    <!-- SIDEBAR NAVY GELAP (#0B1324) -->
    <aside id="sidebar" class="fixed lg:static inset-y-0 left-0 z-50 w-72 bg-[#0B1324] text-slate-200 flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-200 shrink-0">
        <div class="px-5 py-5 border-b border-slate-800/80 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-sky-500/15 border border-sky-400/30 flex items-center justify-center shrink-0">
                <svg viewBox="0 0 64 64" class="w-7 h-7" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M12 10L24 22L32 16L40 22L52 10L48 34L32 54L16 34L12 10Z" fill="#0F172A" stroke="#38BDF8" stroke-width="3" stroke-linejoin="round"/>
                    <path d="M20 28L28 31L24 36L20 28Z" fill="#FBBF24"/>
                    <path d="M44 28L36 31L40 36L44 28Z" fill="#FBBF24"/>
                    <path d="M26 40L32 45L38 40L32 52L26 40Z" fill="#38BDF8"/>
                </svg>
            </div>
            <div class="min-w-0">
                <div class="text-sm font-extrabold text-white tracking-wide font-display truncate">ALFA WOLF SQUAD</div>
                <div class="text-[11px] text-sky-400 font-semibold truncate">Command Center Oxygen.id</div>
            </div>
        </div>

        <nav class="flex-1 overflow-y-auto sidebar-scroll py-4 px-3 space-y-1">
            <button type="button" data-page="overview" class="nav-item active w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-300 hover:bg-slate-800/60 transition text-left">
                <span class="w-6 h-6 rounded-lg bg-slate-800 text-sky-400 flex items-center justify-center text-xs font-bold">1</span>
                <span>1. Overview</span>
            </button>
            <button type="button" data-page="attendance" class="nav-item w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-300 hover:bg-slate-800/60 transition text-left">
                <span class="w-6 h-6 rounded-lg bg-slate-800 text-sky-400 flex items-center justify-center text-xs font-bold">2</span>
                <span>2. Absensi Tim</span>
            </button>
            <button type="button" data-page="leads" class="nav-item w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-300 hover:bg-slate-800/60 transition text-left">
                <span class="w-6 h-6 rounded-lg bg-slate-800 text-sky-400 flex items-center justify-center text-xs font-bold">3</span>
                <span>3. Input Lead Data</span>
            </button>
            <button type="button" data-page="progres" class="nav-item w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-300 hover:bg-slate-800/60 transition text-left">
                <span class="w-6 h-6 rounded-lg bg-slate-800 text-sky-400 flex items-center justify-center text-xs font-bold">4</span>
                <span>4. Progres &amp; Remarks</span>
            </button>
            <button type="button" data-page="sa_komisi" class="nav-item w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-300 hover:bg-slate-800/60 transition text-left">
                <span class="w-6 h-6 rounded-lg bg-slate-800 text-amber-400 flex items-center justify-center text-xs font-bold">5</span>
                <span>5. SA &amp; Komisi</span>
            </button>
            <button type="button" data-page="packages" class="nav-item w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-300 hover:bg-slate-800/60 transition text-left">
                <span class="w-6 h-6 rounded-lg bg-slate-800 text-sky-400 flex items-center justify-center text-xs font-bold">6</span>
                <span>6. Info Paket</span>
            </button>
            <button type="button" data-page="area_terms" class="nav-item w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-300 hover:bg-slate-800/60 transition text-left">
                <span class="w-6 h-6 rounded-lg bg-slate-800 text-sky-400 flex items-center justify-center text-xs font-bold">7</span>
                <span>7. S&amp;K Area</span>
            </button>
            <button id="nav-users-btn" type="button" data-page="users" class="nav-item hidden w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-300 hover:bg-slate-800/60 transition text-left">
                <span class="w-6 h-6 rounded-lg bg-amber-500/20 text-amber-400 flex items-center justify-center text-xs font-bold">8</span>
                <span>8. Kelola Akun</span>
            </button>

            <div class="pt-4 mt-4 border-t border-slate-800/80">
                <div class="px-3 mb-2 text-[10px] font-bold uppercase tracking-wider text-slate-500">Portal Existing Terhubung</div>
                <a href="legacy_portal.php" class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold bg-sky-500/15 text-sky-300 border border-sky-500/30 hover:bg-sky-500/25 transition">
                    <span>Portal 11 Leader &amp; WO</span>
                    <span>&rarr;</span>
                </a>
            </div>
        </nav>

        <div class="p-4 border-t border-slate-800/80 space-y-2">
            <button id="open-pw-modal-btn" type="button" class="w-full py-2 px-3 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-200 transition">
                Ganti Password
            </button>
            <button id="logout-btn" type="button" class="w-full py-2 px-3 rounded-xl bg-rose-600/20 hover:bg-rose-600/35 border border-rose-500/30 text-xs font-bold text-rose-300 transition">
                Logout Sesi
            </button>
        </div>
    </aside>

    <!-- CONTENT WORKSPACE (#F4F7FB) -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- HEADER GLOBAL -->
        <header class="bg-white border-b border-slate-200 px-4 lg:px-7 py-3.5 flex items-center justify-between gap-4 sticky top-0 z-30">
            <div class="flex items-center gap-3 min-w-0">
                <button id="mobile-menu-btn" type="button" class="lg:hidden p-2 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="min-w-0">
                    <h2 id="header-page-title" class="text-base lg:text-lg font-extrabold text-slate-900 font-display truncate">1. Overview</h2>
                    <p id="header-page-sub" class="text-xs text-slate-500 truncate">Ringkasan Funnel Qiscus, Bottleneck &amp; Tren Performa Tim</p>
                </div>
            </div>
            <div class="flex items-center gap-3 shrink-0">
                <span id="header-sa-badge" class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span id="header-sa-badge-text">Update Terakhir SA: Memuat...</span>
                </span>
                <div class="flex items-center gap-2.5 pl-2 border-l border-slate-200">
                    <div id="header-avatar" class="w-9 h-9 rounded-full bg-sky-600 text-white font-bold text-xs flex items-center justify-center">AW</div>
                    <div class="hidden md:block leading-tight">
                        <div id="header-user-name" class="text-xs font-bold text-slate-900">-</div>
                        <span id="header-user-role" class="inline-block mt-0.5 px-2 py-0.5 rounded-md bg-slate-900 text-amber-300 text-[10px] font-extrabold tracking-wider">STAFF</span>
                    </div>
                </div>
            </div>
        </header>

        <!-- MAIN PAGE CONTAINER -->
        <main id="page-root" class="flex-1 p-4 lg:p-7 space-y-6 max-w-[1600px] w-full mx-auto">
            <!-- Konten dirender dinamis oleh assets/app.js -->
        </main>
    </div>
</div>

<!-- MODAL EDIT LEAD (Menu 3) -->
<div id="lead-edit-modal" class="hidden fixed inset-0 z-[70] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-2xl w-full p-6 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <h3 class="text-lg font-bold text-slate-900 font-display">Edit Lead Data</h3>
            <button type="button" onclick="window.__closeModal('lead-edit-modal')" class="text-slate-400 hover:text-slate-700 font-bold text-xl">&times;</button>
        </div>
        <form id="lead-edit-form" class="mt-4 space-y-3">
            <input type="hidden" id="edit-lead-id">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Pelanggan *</label>
                    <input id="edit-lead-name" type="text" required class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">No. HP (Auto 628...) *</label>
                    <input id="edit-lead-phone" type="text" required class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Titik Koordinat / Link Maps</label>
                    <input id="edit-lead-coords" type="text" placeholder="-6.2088, 106.8456" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Alamat Lengkap *</label>
                <input id="edit-lead-alamat" type="text" required class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Remarks *</label>
                    <select id="edit-lead-remarks" required class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white"></select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Sub-Reason *</label>
                    <select id="edit-lead-sub" required class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white"></select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jadwal FU</label>
                    <input id="edit-lead-fu" type="datetime-local" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                    <input id="edit-lead-notes" type="text" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Status Input TMS</label>
                    <select id="edit-lead-tms" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white font-semibold">
                        <option value="Belum Input">Belum Input</option>
                        <option value="Sudah Input">Sudah Input</option>
                    </select>
                </div>
            </div>
            <div class="pt-3 flex justify-end gap-2">
                <button type="button" onclick="window.__closeModal('lead-edit-modal')" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-sky-600 text-white text-sm font-bold hover:bg-sky-700">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL POP-UP KROSCEK & STATUS SUDAH TMS (Menu 3) -->
<div id="lead-tms-modal" class="hidden fixed inset-0 z-[72] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-lg w-full p-6">
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3">
            <div>
                <span id="tms-modal-badge" class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-amber-100 text-amber-800">Kroscek Data TMS</span>
                <h3 id="tms-modal-title" class="text-lg font-bold text-slate-900 font-display mt-1">Konfirmasi Input TMS</h3>
                <p id="tms-modal-sub" class="text-xs text-slate-500 mt-0.5">Periksa kembali seluruh data pelanggan sebelum menandai Sudah Input TMS.</p>
            </div>
            <button type="button" onclick="window.__closeModal('lead-tms-modal')" class="text-slate-400 hover:text-slate-700 font-bold text-xl">&times;</button>
        </div>
        <div id="tms-modal-summary" class="mt-4 rounded-xl bg-slate-50 border border-slate-200 p-4 text-xs space-y-2"></div>
        <div class="mt-5 flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200">
            <button id="tms-modal-edit-btn" type="button" class="px-4 py-2 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-900 text-xs font-extrabold">Koreksi Data</button>
            <div class="flex items-center gap-2">
                <button type="button" onclick="window.__closeModal('lead-tms-modal')" class="px-3.5 py-2 rounded-xl border border-slate-300 text-slate-700 text-xs font-semibold">Tutup</button>
                <button id="tms-modal-confirm-btn" type="button" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold">Ya, Sudah Sesuai &amp; Tandai Sudah TMS</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL EDIT ABSENSI (Menu 2 Admin) -->
<div id="att-edit-modal" class="hidden fixed inset-0 z-[70] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-md w-full p-6">
        <h3 class="text-lg font-bold text-slate-900 font-display">Ubah Status Absensi Staff</h3>
        <p id="att-edit-sub" class="text-xs text-slate-500 mt-1"></p>
        <form id="att-edit-form" class="mt-4 space-y-3">
            <input type="hidden" id="att-edit-uid">
            <input type="hidden" id="att-edit-date">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                <select id="att-edit-status" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white">
                    <option value="Hadir">Hadir</option>
                    <option value="Terlambat">Terlambat</option>
                    <option value="Izin">Izin</option>
                    <option value="Sakit">Sakit</option>
                    <option value="Alpha">Alpha</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Admin</label>
                <input id="att-edit-notes" type="text" placeholder="Keterangan izin/sakit/koreksi..." class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="window.__closeModal('att-edit-modal')" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-sky-600 text-white text-sm font-bold hover:bg-sky-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL PREVIEW & KIRIM TELEGRAM (Menu 5 Admin) -->
<div id="tg-preview-modal" class="hidden fixed inset-0 z-[70] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-2xl w-full p-6 max-h-[90vh] flex flex-col">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div>
                <h3 class="text-lg font-bold text-slate-900 font-display">Pratinjau Kirim NoticeTelesalesBOT</h3>
                <p id="tg-config-status" class="text-xs text-slate-500"></p>
            </div>
            <button type="button" onclick="window.__closeModal('tg-preview-modal')" class="text-slate-400 hover:text-slate-700 font-bold text-xl">&times;</button>
        </div>
        <pre id="tg-preview-body" class="mt-4 p-4 rounded-xl bg-slate-950 text-emerald-300 text-xs overflow-y-auto whitespace-pre-wrap font-mono flex-1 max-h-[52vh]"></pre>
        <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-3 border-t border-slate-200">
            <input id="tg-chat-override" type="text" placeholder="Chat ID Override (opsional jika sudah di secrets.php)" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs flex-1">
            <div class="flex justify-end gap-2">
                <button type="button" onclick="window.__closeModal('tg-preview-modal')" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Tutup</button>
                <button id="tg-send-now-btn" type="button" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold">Kirim ke Telegram</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL CREATE / EDIT AKUN ADMIN & STAFF (Menu 8 Admin) -->
<div id="user-form-modal" class="hidden fixed inset-0 z-[70] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-2xl w-full p-6 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div>
                <h3 id="user-modal-title" class="text-lg font-bold text-slate-900 font-display">Tambah Akun Baru</h3>
                <p id="user-modal-sub" class="text-xs text-slate-500">Buat akun Admin atau Staff/Agent untuk login Command Center ALFA WOLF SQUAD.</p>
            </div>
            <button type="button" onclick="window.__closeModal('user-form-modal')" class="text-slate-400 hover:text-slate-700 font-bold text-xl">&times;</button>
        </div>
        <form id="user-manage-form" class="mt-4 space-y-3">
            <input type="hidden" id="um-id">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label for="um-username" class="block text-xs font-semibold text-slate-700 mb-1">Username *</label>
                    <input id="um-username" type="text" required autocomplete="off" placeholder="contoh: budi.oxy" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm font-mono lowercase">
                    <p class="text-[11px] text-slate-400 mt-0.5">3-40 karakter: huruf kecil, angka, titik, <code>_</code>, atau <code>-</code>.</p>
                </div>
                <div>
                    <label for="um-fullname" class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap *</label>
                    <input id="um-fullname" type="text" required autocomplete="off" placeholder="contoh: Budi Santoso" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label for="um-role" class="block text-xs font-semibold text-slate-700 mb-1">Role Akun *</label>
                    <select id="um-role" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white font-semibold">
                        <option value="staff">Staff / Agent</option>
                        <option value="admin">Admin / Leader</option>
                    </select>
                </div>
                <div>
                    <label for="um-initials" class="block text-xs font-semibold text-slate-700 mb-1">Inisial Avatar</label>
                    <input id="um-initials" type="text" maxlength="10" placeholder="Otomatis" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm uppercase">
                </div>
                <div>
                    <label for="um-leader" class="block text-xs font-semibold text-slate-700 mb-1">Scope Leader</label>
                    <input id="um-leader" type="text" placeholder="Yovi Arian / Semua Leader" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                </div>
            </div>
            <div id="um-staff-fields" class="grid grid-cols-1 md:grid-cols-12 gap-3 bg-slate-50 border border-slate-200 rounded-xl p-3">
                <div class="md:col-span-5">
                    <label for="um-agent-key" class="block text-xs font-semibold text-slate-700 mb-1">Agent Key (Pencocokan SA Excel)</label>
                    <input id="um-agent-key" type="text" placeholder="Otomatis HURUF BESAR dari Nama" class="w-full h-[42px] px-3 rounded-xl border border-slate-300 text-xs font-mono uppercase bg-white">
                </div>
                <div class="md:col-span-4">
                    <label for="um-target-level" class="block text-xs font-semibold text-slate-700 mb-1">Level Target</label>
                    <select id="um-target-level" class="w-full h-[42px] px-3 rounded-xl border border-slate-300 text-xs bg-white font-semibold">
                        <option value="SENIOR">SENIOR (50+5)</option>
                        <option value="ASSOCIATE">ASSOCIATE (46+4)</option>
                        <option value="TRAINEE">TRAINEE (39+3)</option>
                        <option value="PROBATION III">PROBATION III (38+2)</option>
                        <option value="PROBATION II">PROBATION II (33+2)</option>
                        <option value="PROBATION I">PROBATION I (28+2)</option>
                    </select>
                </div>
                <div class="md:col-span-3 grid grid-cols-2 gap-2">
                    <div>
                        <label for="um-target-reg" class="block text-xs font-semibold text-slate-700 mb-1">Reg</label>
                        <input id="um-target-reg" type="number" min="0" value="50" class="w-full h-[42px] px-2.5 rounded-xl border border-slate-300 text-xs bg-white">
                    </div>
                    <div>
                        <label for="um-target-yr" class="block text-xs font-semibold text-slate-700 mb-1">Yearly</label>
                        <input id="um-target-yr" type="number" min="0" value="5" class="w-full h-[42px] px-2.5 rounded-xl border border-slate-300 text-xs bg-white">
                    </div>
                </div>
                <div class="md:col-span-12">
                    <label for="um-gsheet-url" class="block text-xs font-semibold text-slate-700 mb-1">Link Google Sheet Staff (Opsional — untuk Sync Input Lead Data)</label>
                    <input id="um-gsheet-url" type="url" placeholder="https://docs.google.com/spreadsheets/d/.../edit?gid=..." class="w-full h-[42px] px-3 rounded-xl border border-slate-300 text-xs font-mono bg-white">
                </div>
            </div>
            <div id="um-password-box" class="bg-sky-50/70 border border-sky-200 rounded-xl p-3 space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <label for="um-password" class="text-xs font-bold text-sky-900">Password Awal * (min 8 karakter, huruf + angka)</label>
                    <div class="flex items-center gap-1.5">
                        <button id="um-pw-gen" type="button" class="px-2.5 py-1 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-bold">Generate Kuat</button>
                        <button id="um-pw-toggle" type="button" class="px-2.5 py-1 rounded-lg bg-white border border-sky-300 text-sky-800 text-[11px] font-semibold">Lihat</button>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    <input id="um-password" type="password" autocomplete="new-password" placeholder="Masukkan password awal..." class="w-full h-[42px] px-3 rounded-xl border border-sky-300 text-sm bg-white">
                    <input id="um-password-confirm" type="password" autocomplete="new-password" placeholder="Ulangi password awal..." class="w-full h-[42px] px-3 rounded-xl border border-sky-300 text-sm bg-white">
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-5 pt-1">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                    <input id="um-active" type="checkbox" checked class="w-4 h-4 rounded border-slate-300 text-sky-600">
                    <span>Akun Aktif (diizinkan login)</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                    <input id="um-must-change" type="checkbox" checked class="w-4 h-4 rounded border-slate-300 text-amber-500">
                    <span>Wajib ganti password saat login pertama</span>
                </label>
            </div>
            <div class="pt-3 flex justify-end gap-2 border-t border-slate-200">
                <button type="button" onclick="window.__closeModal('user-form-modal')" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Batal</button>
                <button id="um-submit-btn" type="submit" class="px-5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-sm font-bold">Simpan Akun</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL RESET PASSWORD AKUN ADMIN / STAFF (Menu 8 Admin) -->
<div id="user-pw-modal" class="hidden fixed inset-0 z-[70] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-md w-full p-6">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div>
                <h3 class="text-lg font-bold text-slate-900 font-display">Reset Password Akun</h3>
                <p id="upw-sub" class="text-xs text-slate-500 mt-0.5"></p>
            </div>
            <button type="button" onclick="window.__closeModal('user-pw-modal')" class="text-slate-400 hover:text-slate-700 font-bold text-xl">&times;</button>
        </div>
        <form id="user-pw-form" class="mt-4 space-y-3">
            <input type="hidden" id="upw-id">
            <input type="hidden" id="upw-username">
            <div class="flex items-center justify-between gap-2">
                <label for="upw-new" class="text-xs font-bold text-slate-700">Password Baru * (huruf + angka, min 8)</label>
                <div class="flex items-center gap-1.5">
                    <button id="upw-gen" type="button" class="px-2.5 py-1 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-bold">Generate Kuat</button>
                    <button id="upw-toggle" type="button" class="px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-300 text-slate-700 text-[11px] font-semibold">Lihat</button>
                </div>
            </div>
            <input id="upw-new" type="password" minlength="8" required autocomplete="new-password" placeholder="Masukkan password baru..." class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
            <input id="upw-confirm" type="password" minlength="8" required autocomplete="new-password" placeholder="Ulangi password baru..." class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                <input id="upw-must-change" type="checkbox" checked class="w-4 h-4 rounded border-slate-300 text-amber-500">
                <span>Wajib user ganti password saat login berikutnya</span>
            </label>
            <div class="pt-2 flex justify-end gap-2 border-t border-slate-200">
                <button type="button" onclick="window.__closeModal('user-pw-modal')" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-sm font-bold">Simpan Password Baru</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL SALIN KREDENSIAL SEMENTARA (Tidak disimpan di server/localStorage) -->
<div id="user-cred-modal" class="hidden fixed inset-0 z-[75] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-md w-full p-6">
        <h3 class="text-lg font-bold text-emerald-700 font-display">Kredensial Siap Dibagikan</h3>
        <p class="text-xs text-slate-500 mt-1">Password hanya tampil sekali ini di browser Anda (server menyimpan hash BCrypt aman).</p>
        <pre id="ucred-text" class="mt-3 p-3.5 rounded-xl bg-slate-900 text-emerald-300 text-xs font-mono whitespace-pre-wrap select-all"></pre>
        <div class="mt-4 flex justify-end gap-2">
            <button type="button" onclick="window.__closeModal('user-cred-modal')" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Tutup</button>
            <button id="ucred-copy-btn" type="button" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold">Salin Kredensial</button>
        </div>
    </div>
</div>

<!-- MODAL HAPUS / ARSIP STAFF RESIGN (Data Historis Tetap Tersimpan Aman) -->
<div id="user-resign-modal" class="hidden fixed inset-0 z-[75] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-md w-full p-6">
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3">
            <div>
                <span class="inline-block px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-extrabold uppercase">Hapus Staff Resign (Arsip Aman)</span>
                <h3 class="text-lg font-bold text-slate-900 font-display mt-1">Hapus Akun dari Daftar Aktif?</h3>
                <p id="urs-sub" class="text-xs text-slate-500 mt-0.5"></p>
            </div>
            <button type="button" onclick="window.__closeModal('user-resign-modal')" class="text-slate-400 hover:text-slate-700 font-bold text-xl">&times;</button>
        </div>
        <form id="user-resign-form" class="mt-4 space-y-3">
            <input type="hidden" id="urs-id">
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3 text-xs text-emerald-900 font-medium">
                <strong>Data historis tetap 100% aman:</strong> Akun dihapus dari daftar aktif &amp; akses login diblokir, namun seluruh data <strong>Lead, Absensi, Target &amp; SA</strong> tetap tersimpan di database dan bisa dipulihkan kapan saja dari filter <strong>Arsip / Resign</strong>.
            </div>
            <div>
                <label for="urs-reason" class="block text-xs font-semibold text-slate-700 mb-1">Alasan / Tanggal Resign (Opsional)</label>
                <input id="urs-reason" type="text" placeholder="contoh: Resign per 31 Des 2026" class="w-full h-[42px] px-3 rounded-xl border border-slate-300 text-sm">
            </div>
            <div class="pt-2 flex justify-end gap-2 border-t border-slate-200">
                <button type="button" onclick="window.__closeModal('user-resign-modal')" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-bold">Hapus (Simpan Historis)</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL SYNC GOOGLE SHEET / IMPORT EXCEL PER STAFF (Menu 3 Input Lead Data) -->
<div id="lead-sync-modal" class="hidden fixed inset-0 z-[72] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-2xl w-full p-6 max-h-[92vh] overflow-y-auto">
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3">
            <div>
                <h3 class="text-lg font-bold text-slate-900 font-display">Sync Google Sheet / Import Excel Lead Data</h3>
                <p class="text-xs text-slate-500 mt-0.5">Kolom otomatis: <code>NO | TANGGAL | NAMA | NO HP | ALAMAT | TIKOR | REMARKS | NOTES | INPUT TMS</code>. Aman dari duplikasi (upsert berdasarkan <b>Agent + Tanggal + No. HP</b>).</p>
            </div>
            <button type="button" onclick="window.__closeModal('lead-sync-modal')" class="text-slate-400 hover:text-slate-700 font-bold text-xl">&times;</button>
        </div>

        <div class="mt-4 space-y-4">
            <div>
                <label for="ls-agent" class="block text-xs font-bold text-slate-700 mb-1">Pilih Staff / Agent Tujuan *</label>
                <select id="ls-agent" class="w-full h-[42px] px-3 rounded-xl border border-slate-300 text-sm bg-white font-semibold"></select>
            </div>

            <!-- Opsi A: Tarik langsung dari Link Google Sheet -->
            <div class="rounded-2xl bg-sky-50/70 border border-sky-200 p-4 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="text-xs font-extrabold text-sky-900">Opsi 1 &mdash; Tarik Langsung dari Link Google Sheet</div>
                    <button id="ls-use-default-btn" type="button" class="px-2.5 py-1 rounded-lg bg-white border border-sky-300 text-sky-800 text-[11px] font-bold hover:bg-sky-100">Pakai Link Default</button>
                </div>
                <input id="ls-url" type="url" placeholder="https://docs.google.com/spreadsheets/d/.../edit?gid=..." class="w-full h-[42px] px-3 rounded-xl border border-sky-300 text-xs font-mono bg-white">
                <p class="text-[11px] text-sky-800">Pastikan akses di Google Sheet: <b>Bagikan &rarr; Akses Umum &rarr; Siapa saja yang memiliki link: Pelihat</b>. Setiap staff bisa memiliki tab <code>gid=...</code> berbeda.</p>
                <div class="flex flex-wrap gap-2">
                    <button id="ls-save-url-btn" type="button" class="px-4 py-2 rounded-xl bg-white border border-sky-300 hover:bg-sky-100 text-sky-900 text-xs font-bold">Simpan Link ke Staff</button>
                    <button id="ls-sync-url-btn" type="button" class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-extrabold">Tarik &amp; Sync dari GSheet</button>
                    <button id="ls-sync-all-btn" type="button" class="hidden px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-amber-300 text-xs font-extrabold">Sync Semua Staff Aktif</button>
                    <button id="ls-push-url-btn" type="button" class="hidden px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold">Push Sistem &rarr; GSheet</button>
                    <button id="ls-fix-typo-btn" type="button" class="hidden px-3 py-2 rounded-xl bg-amber-100 border border-amber-300 hover:bg-amber-200 text-amber-900 text-xs font-bold">Rapikan Typo Tahun</button>
                </div>
                <div id="ls-two-way-status" class="text-[11px] font-semibold text-slate-600"></div>
                <div id="ls-sync-all-progress" class="hidden rounded-xl bg-white border border-sky-200 p-3 text-[11px] font-semibold text-slate-700 space-y-1 max-h-40 overflow-y-auto"></div>
            </div>

            <!-- Opsi B: Upload Excel / CSV via SheetJS -->
            <div class="rounded-2xl bg-emerald-50/70 border border-emerald-200 p-4 space-y-2.5">
                <div class="text-xs font-extrabold text-emerald-900">Opsi 2 &mdash; Upload File Excel / CSV (.xlsx / .xls / .csv)</div>
                <p class="text-[11px] text-emerald-800">Cocok bila Google Sheet masih <b>Private</b>. File diproses di browser lalu dikirim per <b>200 baris</b> (hemat RAM ArenHost Student).</p>
                <input id="ls-file" type="file" accept=".xlsx,.xls,.csv" class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-emerald-600 file:text-white file:font-bold">
                <div id="ls-file-preview" class="hidden rounded-xl bg-white border border-emerald-200 p-3 text-xs space-y-2">
                    <div id="ls-file-summary" class="font-bold text-slate-800"></div>
                    <div class="flex items-center gap-2">
                        <button id="ls-import-go-btn" type="button" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold">Import Sekarang (Chunk 200)</button>
                        <span id="ls-import-progress" class="text-slate-600 font-semibold"></span>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-2 border-t border-slate-200">
                <button type="button" onclick="window.__closeModal('lead-sync-modal')" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
window.__ALFA_BOOT = <?= json_encode($bootState, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="assets/reference_data.js?v=<?= (int)@filemtime(__DIR__ . '/assets/reference_data.js') ?>"></script>
<script src="assets/app.js?v=<?= (int)@filemtime(__DIR__ . '/assets/app.js') ?>"></script>
</body>
</html>
