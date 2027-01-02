/* ALPHA WOLF SQUAD — Command Center Frontend (Zero localStorage/alert/confirm; Pure PHP+MySQL API) */
(function () {
    'use strict';

    const BOOT = window.__ALFA_BOOT || {};
    const REF = window.__ALFA_REF || {};
    const TAXONOMY = BOOT.taxonomy || {};
    const REMARKS_LIST = Object.keys(TAXONOMY);

    const state = {
        user: BOOT.user || null,
        csrf: BOOT.csrf_token || '',
        page: 'overview',
        filters: {
            mode: 'month',
            month: BOOT.month_wib || new Date().toISOString().slice(0, 7),
            dateFrom: (BOOT.month_wib || new Date().toISOString().slice(0, 7)) + '-01',
            dateTo: BOOT.today_wib || new Date().toISOString().slice(0, 10),
            remarks: '',
            subReason: '',
            agentId: '',
            tmsStatus: '',
            search: '',
            leadSort: 'newest',
            leadPerPage: '25',
            leadPage: 1,
            attMode: 'day',
            attDate: BOOT.today_wib || new Date().toISOString().slice(0, 10),
            saBasis: 'active_date',
            saHari: new Date().getDate(),
        },
        charts: {},
        leadsCache: [],
        staffCache: [],
        saPreviewRows: [],
        saPreviewErrors: [],
        saPreviewFile: '',
        userFilters: { role: '', status: '', search: '' },
        usersCache: [],
        areaTab: 'clusters',
        caFilters: { area: '', party: '', paket: '', search: '', onlyNotes: false },
    };

    const PAGE_META = {
        overview:   { title: '1. Overview',           sub: '5 KPI Funnel Qiscus, Highlight Sub-Reason & 3 Grafik Analitik' },
        attendance: { title: '2. Absensi Tim',        sub: 'Auto-Absensi Login WIB (Sen-Jum 08:30-17:30, Sab & Min 08:30-15:00)' },
        leads:      { title: '3. Input Lead Data',    sub: 'Input Lead Data Sumber Qiscus, Validasi 11 Remarks, Alamat Lengkap, Koordinat & Status Input TMS' },
        progres:    { title: '4. Progres & Remarks',  sub: 'Matriks 12 Staff x 11 Remarks, Bottleneck & Auto-Match Sales Active' },
        sa_komisi:  { title: '5. SA & Komisi',        sub: 'Perhitungan SA/PPN/Tier Resmi, Upload Batch SheetJS, Lock & NoticeTelesalesBOT' },
        packages:   { title: '6. Info Paket',         sub: 'OxyLite Nataru 2026, Stream & Stream+ (Reguler & Area Khusus*), Promo 12.12 & Capitol Park' },
        area_terms: { title: '7. S&K Area',           sub: 'Panduan Close Area, Update AP3/Biaya BM, Email BM ITC & 7 Kota Target Coverage' },
        users:      { title: '8. Kelola Akun',        sub: 'Buat Akun Admin/Staff, Atur Role, Agent Key, Target & Reset Password' },
    };

    function esc(v) {
        return String(v == null ? '' : v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function collectClientDeviceInfo() {
        const ua = navigator.userAgent || '';
        const touchPts = Number(navigator.maxTouchPoints || 0);
        const screenMin = Math.min(Number(window.screen ? window.screen.width : 0), Number(window.screen ? window.screen.height : 0));
        const pointerCoarse = Boolean(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
        const uaDataMobile = Boolean(navigator.userAgentData && navigator.userAgentData.mobile);
        const platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || '';
        const isIpadSpoof = touchPts > 1 && (/mac/i.test(platform) || /Macintosh/i.test(ua));
        const isMobileUa = /(android|iphone|ipad|ipod|blackberry|bb10|iemobile|opera mini|opera mobi|windows phone|webos|silk|kindle|playbook|mobile|tablet|harmonyos|kaios|mobi)/i.test(ua);
        return {
            ua_data_mobile: uaDataMobile,
            pointer_coarse: pointerCoarse,
            max_touch_points: touchPts,
            screen_min: screenMin,
            platform: platform,
            is_mobile_or_tablet: Boolean(uaDataMobile || isMobileUa || isIpadSpoof || (pointerCoarse && touchPts > 0 && screenMin > 0 && screenMin < 768)),
        };
    }

    function fmtRp(n) {
        return 'Rp ' + Math.round(Number(n || 0)).toLocaleString('id-ID');
    }

    function toast(msg, type = 'success') {
        const box = document.getElementById('toast-container');
        if (!box) return;
        const colors = {
            success: 'bg-emerald-600 text-white border-emerald-500',
            error:   'bg-rose-600 text-white border-rose-500',
            info:    'bg-sky-600 text-white border-sky-500',
            warning: 'bg-amber-500 text-slate-950 border-amber-400',
        };
        const el = document.createElement('div');
        el.className = `pointer-events-auto px-4 py-3 rounded-xl shadow-lg border text-xs font-semibold transition-all ${colors[type] || colors.info}`;
        el.textContent = msg;
        box.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 250);
        }, 3600);
    }

    function askConfirm(title, message, okLabel = 'Ya, Lanjutkan', danger = false) {
        return new Promise((resolve) => {
            const m = document.getElementById('confirm-modal');
            const t = document.getElementById('confirm-title');
            const msg = document.getElementById('confirm-message');
            const ok = document.getElementById('confirm-ok');
            const cancel = document.getElementById('confirm-cancel');
            const ico = document.getElementById('confirm-icon');
            t.textContent = title;
            msg.textContent = message;
            ok.textContent = okLabel;
            ok.className = danger
                ? 'px-4 py-2 rounded-xl bg-rose-600 text-white text-sm font-semibold hover:bg-rose-700'
                : 'px-4 py-2 rounded-xl bg-sky-600 text-white text-sm font-semibold hover:bg-sky-700';
            ico.className = danger
                ? 'w-10 h-10 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center font-bold text-lg shrink-0'
                : 'w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center font-bold text-lg shrink-0';
            m.classList.remove('hidden');

            const cleanup = (res) => {
                m.classList.add('hidden');
                ok.removeEventListener('click', onOk);
                cancel.removeEventListener('click', onCancel);
                resolve(res);
            };
            const onOk = () => cleanup(true);
            const onCancel = () => cleanup(false);
            ok.addEventListener('click', onOk);
            cancel.addEventListener('click', onCancel);
        });
    }

    window.__closeModal = function (id) {
        const el = document.getElementById(id);
        if (el) el.classList.add('hidden');
    };

    async function refreshCsrfToken() {
        const resp = await fetch('api/auth.php', {
            method: 'GET',
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        const json = await resp.json().catch(() => null);
        if (json && json.ok && json.data && json.data.csrf_token) {
            state.csrf = json.data.csrf_token;
            return json.data;
        }
        return null;
    }

    async function api(url, opts = {}) {
        const method = (opts.method || 'GET').toUpperCase();
        const isRetried = Boolean(opts._csrfRetried);
        const fetchOpts = Object.assign({}, opts);
        delete fetchOpts._csrfRetried;

        const headers = Object.assign({ 'Accept': 'application/json' }, fetchOpts.headers || {});
        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-Token'] = state.csrf;
            if (typeof fetchOpts.body === 'string' && fetchOpts.body.trim().startsWith('{')) {
                try {
                    const parsed = JSON.parse(fetchOpts.body);
                    if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
                        parsed.csrf_token = state.csrf;
                        fetchOpts.body = JSON.stringify(parsed);
                    }
                } catch (_) { /* Biarkan body apa adanya */ }
            }
        }
        const resp = await fetch(url, Object.assign({}, fetchOpts, { headers, credentials: 'same-origin', cache: 'no-store' }));
        const json = await resp.json().catch(() => null);
        if (!json) throw new Error(`HTTP ${resp.status}: Respon server tidak valid.`);
        if (!resp.ok || !json.ok) {
            // Auto-sinkron CSRF sekali jika tab lama / multi-tab / sesi sempat ter-rotate
            if (resp.status === 403 && json.errors && json.errors.csrf === 'invalid' && method !== 'GET' && !isRetried) {
                const authInfo = await refreshCsrfToken().catch(() => null);
                if (authInfo && authInfo.csrf_token) {
                    const isAuthCall = url.includes('auth.php');
                    if (isAuthCall || authInfo.authenticated) {
                        return api(url, Object.assign({}, opts, { _csrfRetried: true }));
                    }
                    state.user = null;
                    syncAuthChrome();
                    throw new Error('Sesi Anda telah berakhir. Silakan login kembali.');
                }
            }
            if (resp.status === 401 && !url.includes('auth.php')) {
                state.user = null;
                syncAuthChrome();
            }
            throw new Error(json.message || `HTTP ${resp.status}`);
        }
        return json;
    }

    function normalizePhoneClient(raw) {
        let d = String(raw || '').replace(/\D+/g, '');
        if (!d) return '';
        if (d.startsWith('0062')) d = '62' + d.slice(4);
        else if (d.startsWith('0')) d = '62' + d.slice(1);
        else if (d.startsWith('8')) d = '62' + d;
        return d;
    }

    function extractCoordsClient(raw) {
        const t = String(raw || '').trim();
        if (!t) return '';
        const pats = [
            /@(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/,
            /[?&](?:q|ll|query|destination|origin)=(-?\d{1,2}\.\d+)\s*(?:,|%2C)\s*(-?\d{1,3}\.\d+)/i,
            /!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/,
            /^\s*\(?\s*(-?\d{1,2}(?:\.\d+)?)\s*[,\s]\s*(-?\d{1,3}(?:\.\d+)?)\s*\)?\s*$/,
        ];
        for (const re of pats) {
            const m = t.match(re);
            if (m) {
                const lat = parseFloat(m[1]);
                const lng = parseFloat(m[2]);
                if (lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180 && !(lat === 0 && lng === 0)) {
                    return `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                }
            }
        }
        return t;
    }

    function syncAuthChrome() {
        const loginView = document.getElementById('login-view');
        const appView = document.getElementById('app-view');
        if (!state.user) {
            loginView.classList.remove('hidden');
            appView.classList.add('hidden');
            return;
        }
        loginView.classList.add('hidden');
        appView.classList.remove('hidden');
        document.getElementById('header-avatar').textContent = state.user.initials || 'AW';
        document.getElementById('header-user-name').textContent = state.user.full_name || state.user.username;
        const roleBadge = document.getElementById('header-user-role');
        const isAdm = state.user.role === 'admin';
        roleBadge.textContent = isAdm ? 'ADMIN' : 'STAFF';
        roleBadge.className = isAdm
            ? 'inline-block mt-0.5 px-2 py-0.5 rounded-md bg-amber-400 text-slate-950 text-[10px] font-extrabold tracking-wider'
            : 'inline-block mt-0.5 px-2 py-0.5 rounded-md bg-sky-600 text-white text-[10px] font-extrabold tracking-wider';

        const navUsersBtn = document.getElementById('nav-users-btn');
        if (navUsersBtn) navUsersBtn.classList.toggle('hidden', !isAdm);

        if (Number(state.user.must_change_password) === 1 && state.user.auth_source === 'mysql_users') {
            openPasswordModal(true);
        }
    }

    function openPasswordModal(mandatory = false) {
        const m = document.getElementById('password-modal');
        const cancelBtn = document.getElementById('pw-cancel-btn');
        const sub = document.getElementById('password-modal-sub');
        sub.textContent = mandatory
            ? 'Keamanan Produksi: Anda wajib mengganti password default pada login pertama.'
            : 'Minimal 8 karakter dengan kombinasi huruf dan angka.';
        cancelBtn.classList.toggle('hidden', mandatory);
        m.classList.remove('hidden');
    }

    function updateHeaderBadge(lastSaWib) {
        const el = document.getElementById('header-sa-badge');
        const txt = document.getElementById('header-sa-badge-text');
        if (!el || !txt) return;
        el.classList.remove('hidden');
        txt.textContent = lastSaWib
            ? `Update Terakhir SA: ${lastSaWib} WIB`
            : 'Update Terakhir SA: Belum ada batch';
    }

    function destroyCharts() {
        Object.keys(state.charts).forEach((k) => {
            if (state.charts[k]) {
                state.charts[k].destroy();
                delete state.charts[k];
            }
        });
    }

    function setActivePage(page) {
        state.page = page;
        document.querySelectorAll('.nav-item').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.page === page);
        });
        const meta = PAGE_META[page] || PAGE_META.overview;
        document.getElementById('header-page-title').textContent = meta.title;
        document.getElementById('header-page-sub').textContent = meta.sub;
        closeMobileSidebar();
        renderCurrentPage();
    }

    function closeMobileSidebar() {
        const sb = document.getElementById('sidebar');
        const bd = document.getElementById('sidebar-backdrop');
        if (sb) sb.classList.add('-translate-x-full');
        if (bd) bd.classList.add('hidden');
    }

    function renderFilterControlsHtml(extra = '') {
        const isRange = state.filters.mode === 'range';
        return `
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Mode Filter</label>
                    <div class="inline-flex rounded-xl border border-slate-200 p-0.5 bg-slate-100">
                        <button type="button" data-fmode="month" class="fmode-btn px-3 py-1.5 rounded-lg text-xs font-bold ${!isRange ? 'bg-white text-sky-700 shadow-sm' : 'text-slate-600'}">Per Bulan</button>
                        <button type="button" data-fmode="range" class="fmode-btn px-3 py-1.5 rounded-lg text-xs font-bold ${isRange ? 'bg-white text-sky-700 shadow-sm' : 'text-slate-600'}">Rentang Tanggal</button>
                    </div>
                </div>
                ${!isRange ? `
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Bulan</label>
                        <input id="flt-month" type="month" value="${esc(state.filters.month)}" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold">
                    </div>
                ` : `
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Dari Tanggal</label>
                        <input id="flt-from" type="date" value="${esc(state.filters.dateFrom)}" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Sampai Tanggal</label>
                        <input id="flt-to" type="date" value="${esc(state.filters.dateTo)}" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold">
                    </div>
                `}
                ${extra}
                <button id="flt-apply-btn" type="button" class="h-[40px] px-4 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold">Terapkan</button>
            </div>
        `;
    }

    function bindFilterBar(onApply) {
        document.querySelectorAll('.fmode-btn').forEach((b) => {
            b.addEventListener('click', () => {
                state.filters.mode = b.dataset.fmode;
                renderCurrentPage();
            });
        });
        const m = document.getElementById('flt-month');
        const df = document.getElementById('flt-from');
        const dt = document.getElementById('flt-to');
        if (m) m.addEventListener('change', () => { state.filters.month = m.value; });
        if (df) df.addEventListener('change', () => { state.filters.dateFrom = df.value; });
        if (dt) dt.addEventListener('change', () => { state.filters.dateTo = dt.value; });
        const btn = document.getElementById('flt-apply-btn');
        if (btn) btn.addEventListener('click', onApply);
    }

    function periodQueryParams() {
        if (state.filters.mode === 'range') {
            return `filter_mode=range&date_from=${encodeURIComponent(state.filters.dateFrom)}&date_to=${encodeURIComponent(state.filters.dateTo)}`;
        }
        return `filter_mode=month&month=${encodeURIComponent(state.filters.month)}`;
    }

    async function renderCurrentPage() {
        if (!state.user) return;
        destroyCharts();
        const root = document.getElementById('page-root');
        root.innerHTML = `<div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500 font-semibold">Memuat data...</div>`;
        try {
            if (state.page === 'overview') await renderOverview(root);
            else if (state.page === 'attendance') await renderAttendance(root);
            else if (state.page === 'leads') await renderLeads(root);
            else if (state.page === 'progres') await renderProgres(root);
            else if (state.page === 'sa_komisi') await renderSaKomisi(root);
            else if (state.page === 'packages') await renderPackages(root);
            else if (state.page === 'area_terms') await renderAreaTerms(root);
            else if (state.page === 'users') {
                if (state.user.role !== 'admin') { setActivePage('overview'); return; }
                await renderUsers(root);
            }
        } catch (err) {
            root.innerHTML = `<div class="bg-rose-50 border border-rose-200 rounded-2xl p-6 text-rose-800 text-sm font-semibold">${esc(err.message)}</div>`;
        }
    }

    /* ==================== 1. OVERVIEW ==================== */
    async function renderOverview(root) {
        const res = await api(`api/overview.php?${periodQueryParams()}`);
        const d = res.data;
        updateHeaderBadge(d.last_sa_upload_wib);
        const k = d.kpi;
        const h = d.highlights;

        root.innerHTML = `
            ${renderFilterControlsHtml()}
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-sky-500 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-slate-500">Total Lead Data</div>
                    <div class="text-2xl font-extrabold text-slate-900 mt-1 font-display">${k.total_leads}</div>
                    <div class="text-[11px] text-slate-500 mt-1">Sumber Qiscus Tervalidasi</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-amber-500 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-slate-500">Pipeline Aktif</div>
                    <div class="text-2xl font-extrabold text-amber-600 mt-1 font-display">${k.pipeline}</div>
                    <div class="text-[11px] text-slate-500 mt-1">COVER + NBP + THINKING</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-emerald-500 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-slate-500">Conversion PAID / ACTIVE</div>
                    <div class="text-2xl font-extrabold text-emerald-600 mt-1 font-display">${k.conversion}</div>
                    <div class="text-[11px] text-slate-500 mt-1">PAID + ACTIVE</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-slate-400 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-slate-500">Non-Qualified</div>
                    <div class="text-2xl font-extrabold text-slate-700 mt-1 font-display">${k.non_qualified}</div>
                    <div class="text-[11px] text-slate-500 mt-1">UNCOVERAGE / NOT INTEREST / ALREADY</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-rose-600 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-slate-500">Loss &amp; CEM</div>
                    <div class="text-2xl font-extrabold text-rose-600 mt-1 font-display">${k.loss_cem}</div>
                    <div class="text-[11px] text-slate-500 mt-1">CANCEL + REFUND + COMPLAINT</div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs font-bold text-amber-800 uppercase">Highlight: FAT Full</div>
                        <div class="text-[11px] text-amber-700 mt-0.5">Sub-reason kendala kapasitas FAT</div>
                    </div>
                    <div class="text-2xl font-extrabold text-amber-900 font-display">${h.fat_full}</div>
                </div>
                <div class="bg-sky-50 border border-sky-200 rounded-2xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs font-bold text-sky-800 uppercase">Highlight: Call Again</div>
                        <div class="text-[11px] text-sky-700 mt-0.5">Prioritas Follow-Up THINKING</div>
                    </div>
                    <div class="text-2xl font-extrabold text-sky-900 font-display">${h.call_again}</div>
                </div>
                <div class="bg-rose-50 border border-rose-200 rounded-2xl p-4 flex items-center justify-between">
                    <div>
                        <div class="text-xs font-bold text-rose-800 uppercase">Highlight: Invalid Number</div>
                        <div class="text-[11px] text-rose-700 mt-0.5">Nomor salah sambung / invalid</div>
                    </div>
                    <div class="text-2xl font-extrabold text-rose-900 font-display">${h.invalid_number}</div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-900 mb-3 font-display">Distribusi 11 Remarks Baku</h3>
                    <div class="h-72"><canvas id="chart-remarks"></canvas></div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-900 mb-3 font-display">Funnel per Agent (Stacked)</h3>
                    <div class="h-72"><canvas id="chart-agent-funnel"></canvas></div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <h3 class="text-sm font-bold text-slate-900 mb-3 font-display">Tren Lead Data vs SA Harian</h3>
                <div class="h-72"><canvas id="chart-trend"></canvas></div>
            </div>
        `;

        bindFilterBar(() => renderCurrentPage());

        const remLabels = Object.keys(d.remarks_breakdown);
        const remVals = Object.values(d.remarks_breakdown);
        state.charts.remarks = new Chart(document.getElementById('chart-remarks'), {
            type: 'bar',
            data: {
                labels: remLabels,
                datasets: [{ label: 'Jumlah Lead', data: remVals, backgroundColor: '#0EA5E9', borderRadius: 6 }],
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } },
        });

        const agLabels = d.agent_funnel.map((a) => a.agent_name);
        state.charts.funnel = new Chart(document.getElementById('chart-agent-funnel'), {
            type: 'bar',
            data: {
                labels: agLabels,
                datasets: [
                    { label: 'Conversion', data: d.agent_funnel.map((a) => a.conversion), backgroundColor: '#10B981' },
                    { label: 'Pipeline', data: d.agent_funnel.map((a) => a.pipeline), backgroundColor: '#F59E0B' },
                    { label: 'Non-Qualified', data: d.agent_funnel.map((a) => a.non_qualified), backgroundColor: '#94A3B8' },
                    { label: 'Loss/CEM', data: d.agent_funnel.map((a) => a.loss_cem), backgroundColor: '#E11D48' },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } },
            },
        });

        state.charts.trend = new Chart(document.getElementById('chart-trend'), {
            type: 'line',
            data: {
                labels: d.daily_trend.map((t) => t.date),
                datasets: [
                    { label: 'Lead Data', data: d.daily_trend.map((t) => t.leads), borderColor: '#0EA5E9', backgroundColor: 'rgba(14,165,233,0.12)', tension: 0.3, fill: true },
                    { label: 'Sales Active (SA)', data: d.daily_trend.map((t) => t.sa), borderColor: '#F59E0B', backgroundColor: 'rgba(245,158,11,0.12)', tension: 0.3, fill: true },
                ],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });
    }

    /* ==================== 2. ABSENSI TIM ==================== */
    async function renderAttendance(root) {
        const isAdm = state.user.role === 'admin';
        const q = state.filters.attMode === 'month'
            ? `mode=month&month=${encodeURIComponent(state.filters.month)}`
            : `mode=day&date=${encodeURIComponent(state.filters.attDate)}`;
        const res = await api(`api/attendance.php?${q}`);
        const d = res.data;

        const stColor = (s) => {
            if (s === 'Hadir') return 'bg-emerald-100 text-emerald-800';
            if (s === 'Terlambat') return 'bg-amber-100 text-amber-800';
            if (s === 'Izin' || s === 'Sakit') return 'bg-sky-100 text-sky-800';
            if (s === 'Alpha') return 'bg-rose-100 text-rose-800';
            return 'bg-slate-100 text-slate-600';
        };

        const clientDev = collectClientDeviceInfo();
        const isDesktopUi = !clientDev.is_mobile_or_tablet && (!d.device_check || d.device_check.is_desktop !== false);

        root.innerHTML = `
            <div class="bg-slate-900 text-slate-100 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-sky-400">Aturan Jam Kerja &amp; Perangkat Resmi (WIB)</div>
                    <div class="text-sm font-semibold mt-1">
                        Senin&ndash;Jumat: <b>08:30&ndash;17:30 WIB</b> &bull;
                        Sabtu: <b>08:30&ndash;15:00 WIB</b> &bull;
                        Minggu mengikuti jam kerja Sabtu: <b>08:30&ndash;15:00 WIB</b>
                    </div>
                    <div class="text-xs text-slate-400 mt-1">
                        Login Staff lewat 08:30 WIB otomatis tercatat <b>Terlambat</b>; selain itu <b>Hadir</b>.
                        Dashboard bisa dibuka di <b>semua perangkat</b>, namun <b>absensi HANYA berlaku melalui Laptop / PC</b>.
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-3 py-1.5 rounded-xl bg-sky-500/20 border border-sky-400/30 text-sky-300 text-xs font-bold">Jadwal Hari Terpilih: ${esc(d.schedule_today)}</span>
                    ${!isAdm ? `<button id="att-self-checkin-btn" type="button" class="px-3.5 py-1.5 rounded-xl ${isDesktopUi ? 'bg-emerald-500 hover:bg-emerald-400 text-slate-950' : 'bg-slate-700 text-slate-300 cursor-not-allowed'} text-xs font-extrabold transition">Catat Absensi Hari Ini (PC/Laptop)</button>` : ''}
                    ${isAdm ? `<button id="att-open-users-btn" type="button" class="px-3.5 py-1.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 text-xs font-extrabold transition">Kelola Akun &amp; Password</button>` : ''}
                </div>
            </div>

            ${!isDesktopUi ? `
                <div class="bg-amber-50 border border-amber-300 text-amber-900 rounded-2xl px-4 py-3 text-xs font-semibold flex items-center gap-2">
                    <span class="font-extrabold">Perhatian Perangkat:</span>
                    <span>Anda membuka dari HP/Tablet. Seluruh menu kerja tetap bisa diakses, tetapi <b>absensi hanya dapat dilakukan melalui Laptop / PC</b>.</span>
                </div>
            ` : ''}

            <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tampilan</label>
                    <select id="att-mode" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                        <option value="day" ${d.mode === 'day' ? 'selected' : ''}>Harian (Per Tanggal)</option>
                        <option value="month" ${d.mode === 'month' ? 'selected' : ''}>Riwayat Bulanan</option>
                    </select>
                </div>
                ${d.mode === 'day' ? `
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tanggal</label>
                        <input id="att-date" type="date" value="${esc(state.filters.attDate)}" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold">
                    </div>
                ` : `
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Bulan</label>
                        <input id="att-month" type="month" value="${esc(state.filters.month)}" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold">
                    </div>
                `}
                <button id="att-refresh" type="button" class="h-[40px] px-4 rounded-xl bg-sky-600 text-white text-xs font-bold">Muat Absensi</button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                            <tr>
                                <th class="px-4 py-3">Staff</th>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Jadwal Kerja</th>
                                <th class="px-4 py-3">Jam Login WIB</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Catatan</th>
                                ${isAdm ? '<th class="px-4 py-3 text-right">Aksi Admin</th>' : ''}
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            ${d.rows.length ? d.rows.map((r) => `
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3 font-semibold text-slate-900">${esc(r.full_name)}</td>
                                    <td class="px-4 py-3 font-mono">${esc(r.work_date)}</td>
                                    <td class="px-4 py-3">${esc(r.schedule_label)}</td>
                                    <td class="px-4 py-3 font-mono">${esc(r.login_time || '-')}</td>
                                    <td class="px-4 py-3"><span class="px-2.5 py-1 rounded-full text-[11px] font-bold ${stColor(r.status)}">${esc(r.status)}</span></td>
                                    <td class="px-4 py-3 text-slate-600">${esc(r.notes || '-')}</td>
                                    ${isAdm ? `<td class="px-4 py-3 text-right">
                                        <button type="button" class="att-edit-btn px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-sky-100 text-slate-800 font-semibold"
                                            data-uid="${r.user_id}" data-name="${esc(r.full_name)}" data-date="${esc(r.work_date)}"
                                            data-status="${esc(r.status === 'Belum Login' ? 'Hadir' : r.status)}" data-notes="${esc(r.notes || '')}">
                                            Ubah Status
                                        </button>
                                    </td>` : ''}
                                </tr>
                            `).join('') : `<tr><td colspan="${isAdm ? 7 : 6}" class="px-4 py-8 text-center text-slate-500">Belum ada data absensi pada periode ini.</td></tr>`}
                        </tbody>
                    </table>
                </div>
            </div>
        `;

        document.getElementById('att-mode').addEventListener('change', (e) => {
            state.filters.attMode = e.target.value;
            renderCurrentPage();
        });
        document.getElementById('att-refresh').addEventListener('click', () => {
            const ad = document.getElementById('att-date');
            const am = document.getElementById('att-month');
            if (ad) state.filters.attDate = ad.value;
            if (am) state.filters.month = am.value;
            renderCurrentPage();
        });
        const btnOpenUsers = document.getElementById('att-open-users-btn');
        if (btnOpenUsers) btnOpenUsers.addEventListener('click', () => setActivePage('users'));
        const btnSelfCheckin = document.getElementById('att-self-checkin-btn');
        if (btnSelfCheckin) {
            btnSelfCheckin.addEventListener('click', async () => {
                btnSelfCheckin.disabled = true;
                try {
                    const r = await api('api/attendance.php', {
                        method: 'POST',
                        body: JSON.stringify({ action: 'checkin_self', client_device: collectClientDeviceInfo() }),
                    });
                    toast(r.message || 'Absensi hari ini tercatat!', 'success');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'warning');
                } finally {
                    btnSelfCheckin.disabled = false;
                }
            });
        }
        document.querySelectorAll('.att-edit-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('att-edit-uid').value = btn.dataset.uid;
                document.getElementById('att-edit-date').value = btn.dataset.date;
                document.getElementById('att-edit-sub').textContent = `${btn.dataset.name} (${btn.dataset.date})`;
                document.getElementById('att-edit-status').value = btn.dataset.status;
                document.getElementById('att-edit-notes').value = btn.dataset.notes;
                document.getElementById('att-edit-modal').classList.remove('hidden');
            });
        });
    }

    /* ==================== 3. INPUT LEAD DATA ==================== */
    function openLeadEditModal(row) {
        if (!row) return;
        document.getElementById('edit-lead-id').value = row.id;
        document.getElementById('edit-lead-name').value = row.customer_name;
        document.getElementById('edit-lead-phone').value = row.phone_normalized;
        document.getElementById('edit-lead-coords').value = row.coords || '';
        document.getElementById('edit-lead-alamat').value = row.alamat_lengkap;
        document.getElementById('edit-lead-fu').value = row.fu_datetime ? row.fu_datetime.replace(' ', 'T').slice(0, 16) : '';
        document.getElementById('edit-lead-notes').value = row.notes || '';
        const editTms = document.getElementById('edit-lead-tms');
        if (editTms) editTms.value = (row.tms_status === 'Sudah Input') ? 'Sudah Input' : 'Belum Input';
        populateRemarksSelect(
            document.getElementById('edit-lead-remarks'),
            document.getElementById('edit-lead-sub'),
            row.remarks,
            row.sub_reason,
            false
        );
        document.getElementById('lead-edit-modal').classList.remove('hidden');
    }

    function openLeadTmsModal(row) {
        if (!row) return;
        const isSudah = (row.tms_status === 'Sudah Input');
        const nextStatus = isSudah ? 'Belum Input' : 'Sudah Input';
        const badge = document.getElementById('tms-modal-badge');
        const title = document.getElementById('tms-modal-title');
        const sub = document.getElementById('tms-modal-sub');
        const sum = document.getElementById('tms-modal-summary');
        const editBtn = document.getElementById('tms-modal-edit-btn');
        const confirmBtn = document.getElementById('tms-modal-confirm-btn');

        badge.textContent = isSudah ? 'Sudah Input TMS' : 'Kroscek Ulang Sebelum TMS';
        badge.className = isSudah
            ? 'inline-block px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-emerald-100 text-emerald-800'
            : 'inline-block px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-amber-100 text-amber-800';
        title.textContent = isSudah ? 'Kroscek / Batalkan Status Sudah TMS?' : 'Pastikan Data Sudah Benar & Input TMS';
        sub.textContent = isSudah
            ? 'Jika ada salah ketik/koreksi data, klik Koreksi Data atau kembalikan status ke Belum Input.'
            : 'Periksa kembali Nama, No. HP, Alamat Lengkap, Titik Koordinat, dan Remarks sebelum menandai Sudah Input TMS.';

        sum.innerHTML = `
            <div class="grid grid-cols-3 gap-2"><span class="text-slate-500 font-semibold">Kode / Agent</span><span class="col-span-2 font-bold text-slate-900">${esc(row.lead_code)} &bull; ${esc(row.agent_name || '-')}</span></div>
            <div class="grid grid-cols-3 gap-2"><span class="text-slate-500 font-semibold">Nama Pelanggan</span><span class="col-span-2 font-bold text-slate-900">${esc(row.customer_name)}</span></div>
            <div class="grid grid-cols-3 gap-2"><span class="text-slate-500 font-semibold">No. HP</span><span class="col-span-2 font-mono font-bold text-slate-900">${esc(row.phone_normalized)}</span></div>
            <div class="grid grid-cols-3 gap-2"><span class="text-slate-500 font-semibold">Alamat Lengkap</span><span class="col-span-2 text-slate-800">${esc(row.alamat_lengkap)}</span></div>
            <div class="grid grid-cols-3 gap-2"><span class="text-slate-500 font-semibold">Titik Koordinat</span><span class="col-span-2 font-mono text-slate-800">${esc(row.coords || '-')}</span></div>
            <div class="grid grid-cols-3 gap-2"><span class="text-slate-500 font-semibold">Remarks / Sub</span><span class="col-span-2 font-bold text-sky-800">${esc(row.remarks)} &mdash; ${esc(row.sub_reason)}</span></div>
            <div class="grid grid-cols-3 gap-2"><span class="text-slate-500 font-semibold">Catatan</span><span class="col-span-2 text-slate-700">${esc(row.notes || '-')}</span></div>
            <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-200"><span class="text-slate-500 font-semibold">Status TMS</span><span class="col-span-2 font-extrabold ${isSudah ? 'text-emerald-700' : 'text-amber-700'}">${esc(row.tms_status || 'Belum Input')}${row.tms_updated_at ? ` (${esc(row.tms_updated_at)} WIB)` : ''}</span></div>
        `;

        confirmBtn.textContent = isSudah ? 'Kembalikan ke Belum Input' : 'Ya, Sudah Sesuai & Tandai Sudah TMS';
        confirmBtn.className = isSudah
            ? 'px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-extrabold'
            : 'px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold';

        editBtn.onclick = () => {
            window.__closeModal('lead-tms-modal');
            openLeadEditModal(row);
        };
        confirmBtn.onclick = async () => {
            confirmBtn.disabled = true;
            try {
                const r = await api('api/leads.php', {
                    method: 'PUT',
                    body: JSON.stringify({ action: 'toggle_tms', id: Number(row.id), tms_status: nextStatus }),
                });
                window.__closeModal('lead-tms-modal');
                toast(r.message || 'Status Input TMS diperbarui.', nextStatus === 'Sudah Input' ? 'success' : 'info');
                renderCurrentPage();
            } catch (err) {
                toast(err.message, 'error');
            } finally {
                confirmBtn.disabled = false;
            }
        };

        document.getElementById('lead-tms-modal').classList.remove('hidden');
    }

    function populateRemarksSelect(remEl, subEl, selectedRem = '', selectedSub = '', includeEmpty = true) {
        remEl.innerHTML = (includeEmpty ? '<option value="">— Pilih Remarks —</option>' : '')
            + REMARKS_LIST.map((r) => `<option value="${esc(r)}" ${r === selectedRem ? 'selected' : ''}>${esc(r)}</option>`).join('');
        const updateSubs = () => {
            const r = remEl.value;
            const subs = (TAXONOMY[r] && TAXONOMY[r].sub_reasons) ? TAXONOMY[r].sub_reasons : [];
            subEl.innerHTML = '<option value="">— Pilih Sub-Reason —</option>'
                + subs.map((s) => `<option value="${esc(s)}" ${s === selectedSub ? 'selected' : ''}>${esc(s)}</option>`).join('');
        };
        remEl.onchange = updateSubs;
        updateSubs();
    }

    async function renderLeads(root) {
        const isAdm = state.user.role === 'admin';
        const extra = `
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Remarks</label>
                <select id="flt-remarks" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                    <option value="">Semua Remarks</option>
                    ${REMARKS_LIST.map((r) => `<option value="${esc(r)}" ${state.filters.remarks === r ? 'selected' : ''}>${esc(r)}</option>`).join('')}
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Sub-Reason</label>
                <select id="flt-sub" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                    <option value="">Semua Sub-Reason</option>
                    <option value="FAT Full" ${state.filters.subReason === 'FAT Full' ? 'selected' : ''}>FAT Full</option>
                    <option value="Call Again" ${state.filters.subReason === 'Call Again' ? 'selected' : ''}>Call Again</option>
                    <option value="Invalid Number" ${state.filters.subReason === 'Invalid Number' ? 'selected' : ''}>Invalid Number</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Input TMS</label>
                <select id="flt-tms" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                    <option value="" ${state.filters.tmsStatus === '' ? 'selected' : ''}>Semua TMS</option>
                    <option value="Belum Input" ${state.filters.tmsStatus === 'Belum Input' ? 'selected' : ''}>Belum Input</option>
                    <option value="Sudah Input" ${state.filters.tmsStatus === 'Sudah Input' ? 'selected' : ''}>Sudah Input</option>
                </select>
            </div>
            ${isAdm ? `
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Filter Staff</label>
                <select id="flt-agent" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                    <option value="">Semua 12 Staff</option>
                </select>
            </div>` : ''}
            <div class="flex-1 min-w-[180px]">
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari (Nama / HP / Alamat / Koordinat)</label>
                <input id="flt-search" type="text" value="${esc(state.filters.search)}" placeholder="Ketik kata kunci..." class="w-full h-[40px] px-3 rounded-xl border border-slate-300 text-xs">
            </div>
        `;

        const qs = new URLSearchParams();
        qs.set('filter_mode', state.filters.mode);
        if (state.filters.mode === 'range') {
            qs.set('date_from', state.filters.dateFrom);
            qs.set('date_to', state.filters.dateTo);
        } else {
            qs.set('month', state.filters.month);
        }
        if (state.filters.remarks) qs.set('remarks', state.filters.remarks);
        if (state.filters.subReason) qs.set('sub_reason', state.filters.subReason);
        if (state.filters.tmsStatus) qs.set('tms_status', state.filters.tmsStatus);
        if (isAdm && state.filters.agentId) qs.set('agent_id', state.filters.agentId);
        if (state.filters.search) qs.set('search', state.filters.search);

        const expQs = qs.toString(); // Query Export CSV selalu mengambil SEMUA baris sesuai filter
        qs.set('sort', state.filters.leadSort || 'newest');
        qs.set('per_page', state.filters.leadPerPage || '25');
        qs.set('page', String(state.filters.leadPage || 1));

        const res = await api(`api/leads.php?${qs.toString()}`);
        state.leadsCache = res.data.rows || [];
        state.staffCache = res.data.staff || [];
        const lSum = res.data.summary || { total: state.leadsCache.length, sudah_tms: 0, belum_tms: 0 };
        const pg = res.data.pagination || {
            page: 1, per_page: state.filters.leadPerPage || '25', sort: state.filters.leadSort || 'newest',
            total_rows: lSum.total, total_pages: 1,
            showing_from: state.leadsCache.length ? 1 : 0, showing_to: state.leadsCache.length, capped: false,
        };
        state.filters.leadPage = pg.page;

        root.innerHTML = `
            <!-- FORM INPUT LEAD DATA (4 BARIS RAPI SEJAJAR h-[44px], TANPA PAKET / AREA / TARGET CALL) -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 font-display">Input Lead Data Baru</h3>
                        <p class="text-xs text-slate-500">Wajib isi Alamat Lengkap &amp; Remarks Baku. Titik Koordinat wajib untuk COVER, UNCOVERAGE, PAID, dan ACTIVE. Cek ulang lalu tandai <b>Sudah Input TMS</b> pada tabel hasil.</p>
                    </div>
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-sky-50 border border-sky-200 text-sky-700 text-xs font-bold">Sumber: Qiscus (Read-Only)</span>
                </div>

                <form id="lead-create-form" class="space-y-3">
                    <!-- Baris 1 -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Pelanggan *</label>
                            <input id="in-lead-name" type="text" required placeholder="Nama lengkap calon pelanggan" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">No. HP (Auto 628...) *</label>
                            <input id="in-lead-phone" type="text" required placeholder="0812xxxx / 62812xxxx" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Titik Koordinat / URL Maps <span id="coords-req-tag" class="text-rose-600 hidden">(Wajib)</span></label>
                            <input id="in-lead-coords" type="text" placeholder="-6.2088, 106.8456 atau paste link Google Maps" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm font-mono">
                        </div>
                    </div>
                    <!-- Baris 2 -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Alamat Lengkap *</label>
                        <input id="in-lead-alamat" type="text" required placeholder="Jalan, No. Rumah, RT/RW, Kelurahan, Kecamatan, Kota, Patokan" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                    </div>
                    <!-- Baris 3 -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Remarks (11 Status Baku) *</label>
                            <select id="in-lead-remarks" required class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white"></select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Sub-Reason (Kontekstual) *</label>
                            <select id="in-lead-sub" required class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white"></select>
                        </div>
                        <div id="in-fu-wrap">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Jadwal FU <span id="fu-priority-badge" class="hidden ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">PRIORITAS CALL AGAIN</span></label>
                            <input id="in-lead-fu" type="datetime-local" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                        </div>
                    </div>
                    <!-- Baris 4 -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                        <div class="${isAdm ? 'md:col-span-4' : 'md:col-span-7'}">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                            <input id="in-lead-notes" type="text" placeholder="Catatan tambahan percakapan..." class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm">
                        </div>
                        <div class="md:col-span-3">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Status Input TMS</label>
                            <select id="in-lead-tms" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white font-semibold">
                                <option value="Belum Input">Belum Input</option>
                                <option value="Sudah Input">Sudah Input</option>
                            </select>
                        </div>
                        ${isAdm ? `
                        <div class="md:col-span-3">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Atas Nama Staff</label>
                            <select id="in-lead-agent" class="w-full h-[44px] px-3 rounded-xl border border-slate-300 text-sm bg-white">
                                ${state.staffCache.map((s) => `<option value="${s.id}">${esc(s.full_name)}</option>`).join('')}
                            </select>
                        </div>` : ''}
                        <div class="md:col-span-2">
                            <button type="submit" class="w-full h-[44px] rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold text-sm shadow-sm">Simpan Lead</button>
                        </div>
                    </div>
                </form>
            </div>

            ${renderFilterControlsHtml(extra)}

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                        <span class="px-3 py-1 rounded-full bg-slate-100 text-slate-800">Total: <span class="text-sky-700">${lSum.total}</span> Lead Data</span>
                        <button type="button" id="chip-tms-sudah" class="px-3 py-1 rounded-full bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 transition">Sudah TMS: ${lSum.sudah_tms}</button>
                        <button type="button" id="chip-tms-belum" class="px-3 py-1 rounded-full bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-800 transition">Belum TMS: ${lSum.belum_tms}</button>
                        <span class="px-2.5 py-1 rounded-full bg-sky-50 border border-sky-200 text-sky-800 text-[11px]">Tampil: ${pg.showing_from}&ndash;${pg.showing_to} dari ${pg.total_rows}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select id="lead-sort-sel" title="Urutan data" class="h-[36px] px-2.5 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="newest" ${(state.filters.leadSort || 'newest') === 'newest' ? 'selected' : ''}>Terbaru (1&ndash;25 Terakhir)</option>
                            <option value="oldest" ${state.filters.leadSort === 'oldest' ? 'selected' : ''}>Terlama</option>
                            <option value="name_asc" ${state.filters.leadSort === 'name_asc' ? 'selected' : ''}>Nama A&ndash;Z</option>
                            <option value="remarks_asc" ${state.filters.leadSort === 'remarks_asc' ? 'selected' : ''}>Remarks A&ndash;Z</option>
                        </select>
                        <select id="lead-perpage-sel" title="Jumlah baris per halaman" class="h-[36px] px-2.5 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="25" ${String(state.filters.leadPerPage || '25') === '25' ? 'selected' : ''}>25 data</option>
                            <option value="50" ${String(state.filters.leadPerPage) === '50' ? 'selected' : ''}>50 data</option>
                            <option value="100" ${String(state.filters.leadPerPage) === '100' ? 'selected' : ''}>100 data</option>
                            <option value="all" ${String(state.filters.leadPerPage) === 'all' ? 'selected' : ''}>Lihat Semua</option>
                        </select>
                        <button type="button" id="open-lead-sync-btn" class="h-[36px] px-3.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold">Sync GSheet / Import Excel</button>
                        <a href="api/leads.php?export=csv&${expQs}" class="h-[36px] inline-flex items-center px-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">Export CSV (Tanpa Paket)</a>
                    </div>
                </div>
                ${pg.capped ? `<div class="px-5 py-2 bg-amber-50 border-b border-amber-200 text-[11px] font-semibold text-amber-900">Demi menjaga performa browser &amp; server, mode Lihat Semua dibatasi 5.000 baris pertama. Gunakan Filter tanggal atau tombol Export CSV untuk seluruh ${pg.total_rows} data.</div>` : ''}
                <div class="overflow-auto max-h-[65vh]">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-900 text-slate-100 uppercase text-[11px] sticky top-0 z-10 shadow-sm">
                            <tr>
                                <th class="px-3 py-3">Waktu (WIB)</th>
                                <th class="px-3 py-3">Agent</th>
                                <th class="px-3 py-3">Pelanggan</th>
                                <th class="px-3 py-3">No. HP</th>
                                <th class="px-3 py-3 min-w-[260px]">Alamat Lengkap</th>
                                <th class="px-3 py-3">Titik Koordinat</th>
                                <th class="px-3 py-3">Remarks</th>
                                <th class="px-3 py-3">Jadwal FU</th>
                                <th class="px-3 py-3">Catatan</th>
                                <th class="px-3 py-3 text-center">Input TMS</th>
                                <th class="px-3 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            ${state.leadsCache.length ? state.leadsCache.map((r) => {
                                const meta = TAXONOMY[r.remarks] || {};
                                const badgeCls = meta.badge || 'bg-slate-100 text-slate-800 border-slate-300';
                                const cemBadge = meta.is_cem ? '<span class="ml-1 px-1.5 py-0.5 rounded bg-red-800 text-white text-[9px] font-extrabold">CEM</span>' : '';
                                const isSudahTms = (r.tms_status === 'Sudah Input');
                                return `
                                <tr class="hover:bg-slate-50 align-top">
                                    <td class="px-3 py-3 whitespace-nowrap font-mono text-[11px] text-slate-600">${esc(r.created_at_wib)}<div class="text-[10px] text-slate-400">${esc(r.lead_code)}</div></td>
                                    <td class="px-3 py-3 whitespace-nowrap font-semibold text-slate-800">${esc(r.agent_name)}<div class="text-[10px] text-sky-600">Qiscus</div></td>
                                    <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-900">${esc(r.customer_name)}</td>
                                    <td class="px-3 py-3 whitespace-nowrap font-mono">${esc(r.phone_normalized)}</td>
                                    <td class="px-3 py-3 min-w-[260px] max-w-[340px]" title="${esc(r.alamat_lengkap)}"><div class="line-clamp-2 text-slate-700">${esc(r.alamat_lengkap)}</div></td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        ${r.coords ? `
                                            <div class="font-mono text-[11px] text-slate-700">${esc(r.coords)}</div>
                                            <div class="flex gap-1.5 mt-1">
                                                <button type="button" onclick="window.__copyText('${esc(r.coords)}')" class="px-2 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-semibold">Salin</button>
                                                <a href="https://maps.google.com/?q=${encodeURIComponent(r.coords)}" target="_blank" rel="noopener" class="px-2 py-0.5 rounded bg-sky-100 hover:bg-sky-200 text-sky-800 text-[10px] font-semibold">Maps</a>
                                            </div>
                                        ` : '<span class="text-slate-400">-</span>'}
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md border text-[11px] font-bold ${badgeCls}">${esc(r.remarks)}${cemBadge}</span>
                                        <div class="text-[11px] text-slate-600 mt-1">${esc(r.sub_reason)}</div>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap font-mono text-[11px]">${esc(r.fu_datetime || '-')}</td>
                                    <td class="px-3 py-3 max-w-[200px] text-slate-600">${esc(r.notes || '-')}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-center">
                                        <button type="button" class="lead-tms-btn px-2.5 py-1 rounded-full text-[10px] font-extrabold border transition ${isSudahTms ? 'bg-emerald-100 hover:bg-emerald-200 text-emerald-800 border-emerald-300' : 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-300'}" data-id="${r.id}">
                                            ${isSudahTms ? '&check; Sudah Input' : 'Belum Input'}
                                        </button>
                                        ${r.tms_updated_at ? `<div class="text-[9px] text-slate-400 font-mono mt-1">${esc(r.tms_updated_at.slice(5, 16))}</div>` : ''}
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-right">
                                        <button type="button" class="lead-edit-btn px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-sky-100 font-semibold mr-1" data-id="${r.id}">Edit</button>
                                        <button type="button" class="lead-del-btn px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-semibold" data-id="${r.id}">Hapus</button>
                                    </td>
                                </tr>`;
                            }).join('') : `<tr><td colspan="11" class="px-4 py-8 text-center text-slate-500">Belum ada Lead Data untuk filter ini.</td></tr>`}
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="font-semibold text-slate-600">
                        Menampilkan <b>${pg.showing_from}&ndash;${pg.showing_to}</b> dari <b>${pg.total_rows}</b> data
                        ${String(pg.per_page) === 'all' ? ' (Mode Lihat Semua)' : ` &bull; Halaman <b>${pg.page}</b> / <b>${pg.total_pages}</b>`}
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        ${String(pg.per_page) !== 'all' ? `
                            <button type="button" id="pg-first" ${pg.page <= 1 ? 'disabled' : ''} class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 disabled:opacity-40 font-semibold">&laquo; Awal</button>
                            <button type="button" id="pg-prev" ${pg.page <= 1 ? 'disabled' : ''} class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 disabled:opacity-40 font-semibold">&lsaquo; Prev</button>
                            <button type="button" id="pg-next" ${pg.page >= pg.total_pages ? 'disabled' : ''} class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 disabled:opacity-40 font-semibold">Next &rsaquo;</button>
                            <button type="button" id="pg-last" ${pg.page >= pg.total_pages ? 'disabled' : ''} class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 disabled:opacity-40 font-semibold">Akhir &raquo;</button>
                            <button type="button" id="pg-toggle-all" class="ml-1 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold">Lihat Semua</button>
                        ` : `
                            <button type="button" id="pg-toggle-all" class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white font-bold">Kembali ke 25 Data</button>
                        `}
                    </div>
                </div>
            </div>
        `;

        if (isAdm) {
            const fltAg = document.getElementById('flt-agent');
            if (fltAg) {
                fltAg.innerHTML = '<option value="">Semua 12 Staff</option>'
                    + state.staffCache.map((s) => `<option value="${s.id}" ${String(state.filters.agentId) === String(s.id) ? 'selected' : ''}>${esc(s.full_name)}</option>`).join('');
                fltAg.addEventListener('change', () => { state.filters.agentId = fltAg.value; });
            }
        }

        const remEl = document.getElementById('in-lead-remarks');
        const subEl = document.getElementById('in-lead-sub');
        populateRemarksSelect(remEl, subEl, '', '', true);

        const refreshCondUi = () => {
            const r = remEl.value;
            const s = subEl.value;
            const meta = TAXONOMY[r] || {};
            document.getElementById('coords-req-tag').classList.toggle('hidden', !meta.require_coords);
            document.getElementById('in-lead-fu').disabled = !meta.fu_active;
            document.getElementById('fu-priority-badge').classList.toggle('hidden', !s.startsWith('Call Again'));
        };
        remEl.addEventListener('change', refreshCondUi);
        subEl.addEventListener('change', refreshCondUi);
        refreshCondUi();

        document.getElementById('in-lead-phone').addEventListener('blur', (e) => {
            const n = normalizePhoneClient(e.target.value);
            if (n) e.target.value = n;
        });
        document.getElementById('in-lead-coords').addEventListener('blur', (e) => {
            const c = extractCoordsClient(e.target.value);
            if (c) e.target.value = c;
        });

        document.getElementById('lead-create-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const payload = {
                    customer_name: document.getElementById('in-lead-name').value.trim(),
                    phone: normalizePhoneClient(document.getElementById('in-lead-phone').value),
                    coords: extractCoordsClient(document.getElementById('in-lead-coords').value),
                    alamat_lengkap: document.getElementById('in-lead-alamat').value.trim(),
                    remarks: remEl.value,
                    sub_reason: subEl.value,
                    fu_datetime: document.getElementById('in-lead-fu').value,
                    notes: document.getElementById('in-lead-notes').value.trim(),
                    tms_status: document.getElementById('in-lead-tms').value,
                };
                const agSel = document.getElementById('in-lead-agent');
                if (agSel) payload.agent_id = Number(agSel.value);
                const rPost = await api('api/leads.php', { method: 'POST', body: JSON.stringify(payload) });
                const savedTms = rPost.data && rPost.data.lead ? rPost.data.lead.tms_status : payload.tms_status;
                toast(
                    savedTms === 'Sudah Input'
                        ? 'Lead Data tersimpan & ditandai Sudah Input TMS!'
                        : 'Lead Data tersimpan! Klik "Belum Input" pada kolom Input TMS setelah kroscek.',
                    'success'
                );
                renderCurrentPage();
            } catch (err) {
                toast(err.message, 'error');
            }
        });

        document.getElementById('flt-remarks').addEventListener('change', (e) => { state.filters.remarks = e.target.value; state.filters.leadPage = 1; });
        document.getElementById('flt-sub').addEventListener('change', (e) => { state.filters.subReason = e.target.value; state.filters.leadPage = 1; });
        document.getElementById('flt-tms').addEventListener('change', (e) => { state.filters.tmsStatus = e.target.value; state.filters.leadPage = 1; });
        document.getElementById('flt-search').addEventListener('input', (e) => { state.filters.search = e.target.value; state.filters.leadPage = 1; });
        document.getElementById('chip-tms-sudah').addEventListener('click', () => {
            state.filters.tmsStatus = state.filters.tmsStatus === 'Sudah Input' ? '' : 'Sudah Input';
            state.filters.leadPage = 1;
            renderCurrentPage();
        });
        document.getElementById('chip-tms-belum').addEventListener('click', () => {
            state.filters.tmsStatus = state.filters.tmsStatus === 'Belum Input' ? '' : 'Belum Input';
            state.filters.leadPage = 1;
            renderCurrentPage();
        });
        const sortSel = document.getElementById('lead-sort-sel');
        if (sortSel) sortSel.addEventListener('change', (e) => { state.filters.leadSort = e.target.value; state.filters.leadPage = 1; renderCurrentPage(); });
        const ppSel = document.getElementById('lead-perpage-sel');
        if (ppSel) ppSel.addEventListener('change', (e) => { state.filters.leadPerPage = e.target.value; state.filters.leadPage = 1; renderCurrentPage(); });
        const goPage = (p) => { state.filters.leadPage = p; renderCurrentPage(); };
        const bFirst = document.getElementById('pg-first'); if (bFirst) bFirst.addEventListener('click', () => goPage(1));
        const bPrev = document.getElementById('pg-prev'); if (bPrev) bPrev.addEventListener('click', () => goPage(Math.max(1, pg.page - 1)));
        const bNext = document.getElementById('pg-next'); if (bNext) bNext.addEventListener('click', () => goPage(Math.min(pg.total_pages, pg.page + 1)));
        const bLast = document.getElementById('pg-last'); if (bLast) bLast.addEventListener('click', () => goPage(pg.total_pages));
        const bToggleAll = document.getElementById('pg-toggle-all');
        if (bToggleAll) bToggleAll.addEventListener('click', () => {
            state.filters.leadPerPage = String(state.filters.leadPerPage) === 'all' ? '25' : 'all';
            state.filters.leadPage = 1;
            renderCurrentPage();
        });
        document.getElementById('open-lead-sync-btn').addEventListener('click', () => openLeadSyncModal());
        bindFilterBar(() => { state.filters.leadPage = 1; renderCurrentPage(); });

        document.querySelectorAll('.lead-tms-btn').forEach((b) => {
            b.addEventListener('click', () => {
                const row = state.leadsCache.find((x) => Number(x.id) === Number(b.dataset.id));
                if (row) openLeadTmsModal(row);
            });
        });

        document.querySelectorAll('.lead-edit-btn').forEach((b) => {
            b.addEventListener('click', () => {
                const row = state.leadsCache.find((x) => Number(x.id) === Number(b.dataset.id));
                openLeadEditModal(row);
            });
        });

        document.querySelectorAll('.lead-del-btn').forEach((b) => {
            b.addEventListener('click', async () => {
                const ok = await askConfirm('Hapus Lead Data', 'Data lead ini akan dihapus permanen dari database. Lanjutkan?', 'Hapus Lead', true);
                if (!ok) return;
                try {
                    await api('api/leads.php', { method: 'DELETE', body: JSON.stringify({ id: Number(b.dataset.id) }) });
                    toast('Lead berhasil dihapus.', 'info');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        });
    }

    window.__copyText = function (txt) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(txt).then(() => toast('Koordinat disalin ke clipboard.', 'info'));
        }
    };

    /* ==================== 4. PROGRES & REMARKS ==================== */
    async function renderProgres(root) {
        const isAdm = state.user.role === 'admin';
        const rekapMonth = state.filters.rekapMonth || 'all';
        const rekapSource = state.filters.rekapSource || 'qiscus';
        const [res, rkRes] = await Promise.all([
            api(`api/progres.php?${periodQueryParams()}`),
            api(`api/rekap_remarks.php?source=${encodeURIComponent(rekapSource)}&period_month=${encodeURIComponent(rekapMonth)}`).catch(() => ({ data: { rows: [], totals: {}, available_months: [], scope: isAdm ? 'all_staff' : 'self_only', source: rekapSource, source_label: '', source_title: 'Laporan Resmi: REKAP REMARKS', private_bridge_enabled: false, last_synced_wib: null, source_url: '' } })),
        ]);
        const d = res.data;
        const rk = rkRes.data || {};
        const b = d.bottlenecks;
        const cols = d.remarks_columns;

        root.innerHTML = `
            ${renderFilterControlsHtml()}

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-sm">
                    <div class="text-xs font-bold text-amber-700 uppercase">Bottleneck: FAT Full</div>
                    <div class="text-2xl font-extrabold text-slate-900 mt-1 font-display">${b.fat_full}</div>
                </div>
                <div class="bg-white rounded-2xl border border-sky-200 p-4 shadow-sm">
                    <div class="text-xs font-bold text-sky-700 uppercase">Bottleneck: Call Again</div>
                    <div class="text-2xl font-extrabold text-slate-900 mt-1 font-display">${b.call_again}</div>
                </div>
                <div class="bg-white rounded-2xl border border-rose-200 p-4 shadow-sm">
                    <div class="text-xs font-bold text-rose-700 uppercase">Bottleneck: Invalid Number</div>
                    <div class="text-2xl font-extrabold text-slate-900 mt-1 font-display">${b.invalid_number}</div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 font-bold text-sm text-slate-900 font-display">Matriks 12 Staff &times; 11 Remarks Baku</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-[11px] text-center">
                        <thead class="bg-slate-900 text-slate-100 uppercase">
                            <tr>
                                <th class="px-3 py-3 text-left sticky left-0 bg-slate-900">Staff</th>
                                ${cols.map((c) => `<th class="px-2.5 py-3 whitespace-nowrap">${esc(c)}</th>`).join('')}
                                <th class="px-3 py-3 bg-sky-900">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            ${d.staff_matrix.map((m) => `
                                <tr class="hover:bg-slate-50">
                                    <td class="px-3 py-2.5 text-left font-bold text-slate-900 whitespace-nowrap sticky left-0 bg-white">${esc(m.full_name)}</td>
                                    ${cols.map((c) => `<td class="px-2.5 py-2.5 ${m.counts[c] > 0 ? 'font-bold text-slate-900' : 'text-slate-300'}">${m.counts[c]}</td>`).join('')}
                                    <td class="px-3 py-2.5 font-extrabold text-sky-700 bg-sky-50">${m.total}</td>
                                </tr>
                            `).join('')}
                            <tr class="bg-slate-100 font-extrabold text-slate-900">
                                <td class="px-3 py-2.5 text-left sticky left-0 bg-slate-100">TOTAL</td>
                                ${cols.map((c) => `<td class="px-2.5 py-2.5">${d.matrix_totals.counts[c]}</td>`).join('')}
                                <td class="px-3 py-2.5 text-sky-900 bg-sky-100">${d.matrix_totals.total}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap justify-between gap-2">
                    <div class="font-bold text-sm text-slate-900 font-display">Auto-Match Lead PAID/ACTIVE vs Sales Active (No. HP 628...)</div>
                    <div class="text-xs font-bold">
                        <span class="text-emerald-700">Matched: ${d.auto_match.matched}</span> &bull;
                        <span class="text-rose-600">Unmatched: ${d.auto_match.unmatched}</span>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                            <tr>
                                <th class="px-3 py-3">Tanggal Lead</th>
                                <th class="px-3 py-3">Staff</th>
                                <th class="px-3 py-3">Pelanggan</th>
                                <th class="px-3 py-3">No. HP</th>
                                <th class="px-3 py-3">Remarks Lead</th>
                                <th class="px-3 py-3">Status Match</th>
                                <th class="px-3 py-3">Order ID</th>
                                <th class="px-3 py-3">Paket &amp; Status SA</th>
                                <th class="px-3 py-3">Net Amount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            ${d.auto_match.rows.length ? d.auto_match.rows.map((r) => `
                                <tr class="hover:bg-slate-50">
                                    <td class="px-3 py-2.5 font-mono">${esc(r.lead_date)}</td>
                                    <td class="px-3 py-2.5 font-semibold">${esc(r.agent_name)}</td>
                                    <td class="px-3 py-2.5 font-bold">${esc(r.customer_name)}</td>
                                    <td class="px-3 py-2.5 font-mono">${esc(r.phone_normalized)}</td>
                                    <td class="px-3 py-2.5">${esc(r.remarks)} (${esc(r.sub_reason)})</td>
                                    <td class="px-3 py-2.5">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold ${r.match_status === 'MATCHED' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">${esc(r.match_status)}</span>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono">${esc(r.sa_order_id || '-')}</td>
                                    <td class="px-3 py-2.5">${esc(r.sa_package_name || '-')} ${r.sa_status ? `(${esc(r.sa_status)})` : ''}</td>
                                    <td class="px-3 py-2.5 font-semibold">${r.sa_net_amount != null ? fmtRp(r.sa_net_amount) : '-'}</td>
                                </tr>
                            `).join('') : `<tr><td colspan="9" class="px-4 py-8 text-center text-slate-500">Belum ada lead PAID / ACTIVE pada periode ini.</td></tr>`}
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <div class="font-bold text-sm text-slate-900 font-display flex flex-wrap items-center gap-2">
                            <span>${esc(rk.source_title || 'Laporan Resmi: REKAP REMARKS 1 BULAN')}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold ${rk.scope === 'all_staff' ? 'bg-sky-100 text-sky-800' : 'bg-emerald-100 text-emerald-800'}">
                                ${rk.scope === 'all_staff' ? 'Admin: Semua Staff' : 'Staff: Data Anda Sendiri'}
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold ${rk.private_bridge_enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">
                                ${rk.private_bridge_enabled ? 'Private Bridge Aktif' : 'Private Bridge Belum Aktif'}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 mt-2">
                            <button type="button" class="rk-src-btn px-2.5 py-1 rounded-lg text-[11px] font-bold border ${rekapSource === 'qiscus' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'}" data-src="qiscus">Qiscus (gid=972519136)</button>
                            <button type="button" class="rk-src-btn px-2.5 py-1 rounded-lg text-[11px] font-bold border ${rekapSource === 'wa_ads' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'}" data-src="wa_ads">WA Ads Kantor (gid=2007179006)</button>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1.5">
                            Sync terakhir: <b>${esc(rk.last_synced_wib || 'Belum disinkronkan')}</b>
                            ${rk.source_url ? ` &bull; <a href="${esc(rk.source_url)}" target="_blank" rel="noopener" class="text-sky-700 font-semibold hover:underline">Buka Tab Sheet &nearr;</a>` : ''}
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select id="rk-month-filter" class="h-[36px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="all" ${rekapMonth === 'all' ? 'selected' : ''}>Semua Bulan (${(rk.available_months || []).length})</option>
                            ${(rk.available_months || []).map((m) => `<option value="${esc(m)}" ${rekapMonth === m ? 'selected' : ''}>${esc(m)}</option>`).join('')}
                        </select>
                        ${isAdm ? `<button id="rk-sync-btn" type="button" class="h-[36px] px-3.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-extrabold">Sync ${rekapSource === 'wa_ads' ? 'WA Ads Kantor' : 'Rekap Qiscus'}</button>` : ''}
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-[11px] text-center">
                        <thead class="bg-slate-900 text-slate-100 uppercase">
                            <tr>
                                <th class="px-3 py-2.5 text-left sticky left-0 bg-slate-900">Bulan</th>
                                <th class="px-3 py-2.5 text-left">Agent</th>
                                <th class="px-2 py-2.5">NBP</th>
                                <th class="px-2 py-2.5">COVER</th>
                                <th class="px-2 py-2.5">UNCOV</th>
                                <th class="px-2 py-2.5">ACTIVE</th>
                                <th class="px-2 py-2.5">THINK</th>
                                <th class="px-2 py-2.5">PAID</th>
                                <th class="px-2 py-2.5">NOT INT</th>
                                <th class="px-2 py-2.5">ALREADY</th>
                                <th class="px-2 py-2.5">CMPLNT</th>
                                <th class="px-2 py-2.5">REFUND</th>
                                <th class="px-2 py-2.5">CANCEL</th>
                                <th class="px-2 py-2.5">(KOSONG)</th>
                                <th class="px-2.5 py-2.5 bg-sky-900">TOTAL</th>
                                <th class="px-2.5 py-2.5">% RMK</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            ${(rk.rows || []).length ? (rk.rows || []).map((r) => `
                                <tr class="hover:bg-slate-50">
                                    <td class="px-3 py-2 text-left font-mono font-semibold sticky left-0 bg-white">${esc(r.period_month)}</td>
                                    <td class="px-3 py-2 text-left font-bold text-slate-900 whitespace-nowrap">${esc(r.agent_name_raw)}</td>
                                    <td class="px-2 py-2">${r.nbp}</td>
                                    <td class="px-2 py-2">${r.cover}</td>
                                    <td class="px-2 py-2">${r.uncoverage}</td>
                                    <td class="px-2 py-2">${r.active}</td>
                                    <td class="px-2 py-2">${r.thinking}</td>
                                    <td class="px-2 py-2">${r.paid}</td>
                                    <td class="px-2 py-2">${r.not_interest}</td>
                                    <td class="px-2 py-2">${r.already_active}</td>
                                    <td class="px-2 py-2">${r.complaint}</td>
                                    <td class="px-2 py-2">${r.refund}</td>
                                    <td class="px-2 py-2">${r.cancel_cnt}</td>
                                    <td class="px-2 py-2">${r.kosong}</td>
                                    <td class="px-2.5 py-2 font-extrabold text-sky-700 bg-sky-50">${r.total}</td>
                                    <td class="px-2.5 py-2 font-semibold">${esc(r.pct_remarks)}</td>
                                </tr>
                            `).join('') : `<tr><td colspan="16" class="px-4 py-8 text-center text-slate-500">${isAdm ? 'Belum ada data Rekap Remarks. Klik tombol "Sync Rekap Remarks" di atas untuk menarik dari Google Sheet.' : 'Belum ada data Rekap Remarks untuk akun Anda pada periode ini.'}</td></tr>`}
                            ${(rk.rows || []).length ? `
                                <tr class="bg-slate-100 font-extrabold text-slate-900">
                                    <td colspan="2" class="px-3 py-2.5 text-left sticky left-0 bg-slate-100">TOTAL ${rk.scope === 'all_staff' ? 'SEMUA STAFF' : 'PRIBADI'}</td>
                                    <td class="px-2 py-2.5">${rk.totals.nbp || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.cover || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.uncoverage || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.active || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.thinking || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.paid || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.not_interest || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.already_active || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.complaint || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.refund || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.cancel_cnt || 0}</td>
                                    <td class="px-2 py-2.5">${rk.totals.kosong || 0}</td>
                                    <td class="px-2.5 py-2.5 text-sky-900 bg-sky-100">${rk.totals.total || 0}</td>
                                    <td class="px-2.5 py-2.5">${(rk.totals.total || 0) > 0 ? (((rk.totals.total - (rk.totals.kosong || 0)) / rk.totals.total) * 100).toFixed(1).replace('.', ',') + '%' : '0,0%'}</td>
                                </tr>
                            ` : ''}
                        </tbody>
                    </table>
                </div>
            </div>
        `;
        bindFilterBar(() => renderCurrentPage());
        document.querySelectorAll('.rk-src-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.filters.rekapSource = btn.dataset.src || 'qiscus';
                state.filters.rekapMonth = 'all';
                renderCurrentPage();
            });
        });
        const rkSel = document.getElementById('rk-month-filter');
        if (rkSel) {
            rkSel.addEventListener('change', (e) => {
                state.filters.rekapMonth = e.target.value;
                renderCurrentPage();
            });
        }
        const rkBtn = document.getElementById('rk-sync-btn');
        if (rkBtn) {
            rkBtn.addEventListener('click', async () => {
                const origTxt = rkBtn.textContent;
                rkBtn.disabled = true;
                rkBtn.textContent = 'Menarik GSheet...';
                try {
                    const r = await api('api/rekap_remarks.php', { method: 'POST', body: JSON.stringify({ action: 'sync', source: rekapSource }) });
                    toast(r.message || 'Rekap Remarks berhasil disinkronkan.', 'success');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                } finally {
                    rkBtn.disabled = false;
                    rkBtn.textContent = origTxt;
                }
            });
        }
    }

    /* ==================== 5. SA & KOMISI ==================== */
    function mapSpreadsheetRow(raw) {
        const normKeys = {};
        Object.keys(raw || {}).forEach((k) => {
            normKeys[String(k).trim().toLowerCase().replace(/\s+/g, ' ')] = raw[k];
        });
        const pick = (...keys) => {
            for (const k of keys) {
                if (normKeys[k] !== undefined && normKeys[k] !== null && String(normKeys[k]).trim() !== '') {
                    return normKeys[k];
                }
            }
            return '';
        };
        return {
            order_id: String(pick('order_id', 'order id', 'prospect no', 'customer no', 'id pelanggan', 'no prospect')).trim(),
            agent_name: String(pick('agent_name', 'salesname', 'sales name', 'nama agent', 'nama sales', 'agent')).trim(),
            leader_name: String(pick('leader_name', 'sales leader', 'leader', 'team')).trim(),
            phone: normalizePhoneClient(pick('phone', 'phone_normalized', 'no hp', 'no. hp', 'hp', 'handphone', 'mobile', 'telp', 'phone number')),
            package_name: String(pick('package_name', 'paket', 'nama paket', 'package', 'service', 'product')).trim(),
            package_type: String(pick('package_type', 'tipe paket', 'type')).trim(),
            gross_amount: pick('gross_amount', 'amount', 'total amount', 'nominal'),
            net_amount: pick('net_amount', 'service price', 'net price', 'harga netto'),
            create_date: pick('create_date', 'created date', 'tgl create'),
            paid_date: pick('paid_date', 'payment date', 'tgl paid', 'paid date'),
            active_date: pick('active_date', 'active date', 'tgl active'),
            status: String(pick('status', 'status wo', 'status payment')).trim(),
        };
    }

    async function renderSaKomisi(root) {
        const isAdm = state.user.role === 'admin';
        const q = `period_month=${encodeURIComponent(state.filters.month)}&date_basis=${encodeURIComponent(state.filters.saBasis)}&hari_berjalan=${encodeURIComponent(state.filters.saHari)}`;
        const res = await api(`api/sa_komisi.php?${q}`);
        let d = res.data;
        if (!state.filters.saUserPickedMonth && Number(d.summary.total_sa || 0) === 0 && d.latest_available_month && d.latest_available_month !== d.period_month) {
            state.filters.month = d.latest_available_month;
            state.filters.saUserPickedMonth = true;
            const daysInTarget = new Date(Number(d.latest_available_month.slice(0, 4)), Number(d.latest_available_month.slice(5, 7)), 0).getDate();
            state.filters.saHari = daysInTarget;
            const q2 = `period_month=${encodeURIComponent(state.filters.month)}&date_basis=${encodeURIComponent(state.filters.saBasis)}&hari_berjalan=${encodeURIComponent(state.filters.saHari)}`;
            d = (await api(`api/sa_komisi.php?${q2}`)).data;
        }
        const cfg = d.config;
        const sum = d.summary;
        const availMonths = d.available_months || [];
        const locked = Number(cfg.is_locked) === 1;
        const myAgentRow = !isAdm && (d.agent_rows || []).length ? d.agent_rows[0] : null;
        updateHeaderBadge(d.last_sa_upload_wib);

        root.innerHTML = `
            <!-- Filter Basis Tanggal & Periode -->
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-wrap items-end justify-between gap-3">
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Periode Bulan</label>
                        <input id="sa-month" type="month" value="${esc(d.period_month)}" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Basis Tanggal Filter</label>
                        <select id="sa-basis" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="active_date" ${d.date_basis === 'active_date' ? 'selected' : ''}>Active Date (SA Resmi)</option>
                            <option value="paid_date" ${d.date_basis === 'paid_date' ? 'selected' : ''}>Paid Date</option>
                            <option value="create_date" ${d.date_basis === 'create_date' ? 'selected' : ''}>Create Date (SO)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Hari Berjalan (MTD)</label>
                        <input id="sa-hari" type="number" min="1" max="31" value="${d.hari_berjalan}" class="w-24 h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold">
                    </div>
                    <button id="sa-apply-btn" type="button" class="h-[40px] px-4 rounded-xl bg-sky-600 text-white text-xs font-bold">Hitung Ulang</button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-3 py-1.5 rounded-xl text-xs font-bold ${locked ? 'bg-rose-100 text-rose-800 border border-rose-200' : 'bg-emerald-100 text-emerald-800 border border-emerald-200'}">
                        ${locked ? 'Periode TERKUNCI (Tutup Buku)' : 'Periode Terbuka'}
                    </span>
                    ${isAdm ? `
                        ${d.portal_pool_available ? `<button id="sa-portal-sync-btn" type="button" class="h-[40px] px-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">Sync Portal 11 Leader</button>` : ''}
                        <button id="sa-lock-btn" type="button" class="h-[40px] px-4 rounded-xl ${locked ? 'bg-amber-500 text-slate-950' : 'bg-slate-900 text-white'} text-xs font-bold">
                            ${locked ? 'Buka Kunci Periode' : 'Kunci / Tutup Buku'}
                        </button>
                        <button id="sa-tg-btn" type="button" class="h-[40px] px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                            Preview &amp; Kirim Telegram
                        </button>
                    ` : ''}
                </div>
            </div>

            ${availMonths.length && Number(sum.total_sa || 0) === 0 ? `
                <div class="bg-sky-50 border border-sky-200 text-sky-900 rounded-2xl px-4 py-3 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span>Belum ada transaksi SA untuk periode <b>${esc(d.period_month)}</b>. Data tersedia pada bulan:</span>
                    <div class="flex flex-wrap gap-1.5">
                        ${availMonths.map((m) => `<button type="button" class="sa-quick-month px-3 py-1 rounded-lg bg-sky-600 hover:bg-sky-700 text-white font-bold" data-month="${esc(m)}">${esc(m)}</button>`).join('')}
                    </div>
                </div>
            ` : (availMonths.length > 1 ? `
                <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                    <span>Bulan tersedia:</span>
                    ${availMonths.map((m) => `<button type="button" class="sa-quick-month px-2.5 py-1 rounded-lg border transition ${m === d.period_month ? 'bg-slate-900 text-white border-slate-900' : 'bg-white hover:bg-sky-50 text-slate-700 border-slate-300'}" data-month="${esc(m)}">${esc(m)}</button>`).join('')}
                </div>
            ` : '')}

            <!-- 4 KPI SA & Komisi -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-sky-600 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-slate-500">${isAdm ? 'SA Tim' : 'SA Anda'} / Target (${d.target_persen_mtd}% MTD)</div>
                    <div class="text-2xl font-extrabold text-slate-900 mt-1 font-display">${sum.total_sa} / ${sum.total_target_all}</div>
                    <div class="text-xs font-bold mt-1 ${sum.persen >= d.target_persen_mtd ? 'text-emerald-600' : 'text-rose-600'}">Pencapaian ${sum.persen}% (Gap ${sum.gap_sa})</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-emerald-600 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-slate-500">Net Revenue FP (Exc PPN ${cfg.ppn_percent}%)</div>
                    <div class="text-xl font-extrabold text-slate-900 mt-1 font-display">${fmtRp(sum.total_rev_fp)}</div>
                    <div class="text-xs text-slate-500 mt-1">Gross: ${fmtRp(sum.total_gross)}</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-amber-500 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-slate-500">${isAdm ? 'Estimasi Komisi Staff' : 'Estimasi Komisi Anda'}</div>
                    <div class="text-xl font-extrabold text-amber-700 mt-1 font-display">${fmtRp(sum.total_komisi_agent)}</div>
                    <div class="text-xs text-slate-500 mt-1">Yearly: ${sum.total_yearly} subs${myAgentRow ? ` (FP: ${fmtRp(myAgentRow.insentif_fp)})` : ''}</div>
                </div>
                ${isAdm ? `
                    <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-indigo-600 shadow-sm">
                        <div class="text-[11px] font-bold uppercase text-slate-500">Insentif Leader (Tim)</div>
                        <div class="text-xl font-extrabold text-indigo-700 mt-1 font-display">${fmtRp(sum.leader_komisi ? sum.leader_komisi.insentif_leader : 0)}</div>
                        <div class="text-xs text-slate-500 mt-1">${esc(sum.leader_komisi ? sum.leader_komisi.tier_komisi : 'Tier 0 (0%)')}</div>
                    </div>
                ` : `
                    <div class="bg-white rounded-2xl border border-slate-200 p-4 border-l-4 border-l-indigo-600 shadow-sm">
                        <div class="text-[11px] font-bold uppercase text-slate-500">Bonus Yearly &amp; Tier Anda</div>
                        <div class="text-xl font-extrabold text-indigo-700 mt-1 font-display">${fmtRp(myAgentRow ? myAgentRow.insentif_yearly : 0)}</div>
                        <div class="text-xs text-slate-500 mt-1">${esc(myAgentRow ? myAgentRow.tier_komisi : 'Tier 0 (0%)')} &bull; Rp 200rb/subs Yearly</div>
                    </div>
                `}
            </div>

            ${isAdm ? `
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <!-- Konfigurasi Komisi Dinamis -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-900 font-display mb-3">Konfigurasi Rumus &amp; Target Periode ${esc(d.period_month)}</h3>
                    <form id="sa-cfg-form" class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">PPN (%)</label>
                            <input id="cfg-ppn" type="number" step="0.1" value="${cfg.ppn_percent}" ${locked ? 'disabled' : ''} class="w-full h-[40px] px-3 rounded-xl border border-slate-300 text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Default Target Reguler</label>
                            <input id="cfg-treg" type="number" value="${cfg.target_reguler}" ${locked ? 'disabled' : ''} class="w-full h-[40px] px-3 rounded-xl border border-slate-300 text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Default Target Yearly</label>
                            <input id="cfg-tyr" type="number" value="${cfg.target_tahunan}" ${locked ? 'disabled' : ''} class="w-full h-[40px] px-3 rounded-xl border border-slate-300 text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Mode Tier Komisi</label>
                            <select id="cfg-mode" ${locked ? 'disabled' : ''} class="w-full h-[40px] px-2 rounded-xl border border-slate-300 text-xs bg-white">
                                <option value="official_fp" ${cfg.tier_mode !== 'simple_target' ? 'selected' : ''}>Resmi index.php (25/30/35% + 200rb Yr)</option>
                                <option value="simple_target" ${cfg.tier_mode === 'simple_target' ? 'selected' : ''}>Simple Tier (T1% vs T2%)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tier 1 Rate (%)</label>
                            <input id="cfg-t1" type="number" step="0.5" value="${cfg.tier_1_rate}" ${locked ? 'disabled' : ''} class="w-full h-[40px] px-3 rounded-xl border border-slate-300 text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tier 2 Rate (%)</label>
                            <input id="cfg-t2" type="number" step="0.5" value="${cfg.tier_2_rate}" ${locked ? 'disabled' : ''} class="w-full h-[40px] px-3 rounded-xl border border-slate-300 text-xs">
                        </div>
                        <div class="col-span-2 sm:col-span-3 pt-1">
                            <button type="submit" ${locked ? 'disabled' : ''} class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white text-xs font-bold">Simpan Konfigurasi Komisi</button>
                        </div>
                    </form>
                </div>

                <!-- Upload Batch Excel/CSV via SheetJS (Chunk 200 baris, Upsert order_id — hemat RAM paket Student) -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-900 font-display mb-1">Upload Batch SA (.xlsx / .xls / .csv via SheetJS)</h3>
                    <p class="text-xs text-slate-500 mb-3">Diproses di browser lalu dikirim per 200 baris (Upsert <code>order_id</code> — aman dari duplikasi H-3 s/d H-0 &amp; hemat resource).</p>
                    <input id="sa-file-input" type="file" accept=".xlsx,.xls,.csv" ${locked ? 'disabled' : ''} class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-sky-50 file:text-sky-700 file:font-bold">
                    <div id="sa-preview-box" class="hidden mt-3 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-2">
                        <div id="sa-preview-summary" class="font-semibold text-slate-800"></div>
                        <div class="flex items-center gap-2">
                            <button id="sa-upload-go" type="button" class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold">Kirim Chunk ke Server</button>
                            <span id="sa-upload-progress" class="text-slate-600 font-semibold"></span>
                        </div>
                    </div>
                </div>
            </div>` : ''}

            <!-- Tabel Detail SA & Komisi Per Staff -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 font-bold text-sm text-slate-900 font-display">Detail Pencapaian, Shortfall &amp; Komisi Tim</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-center">
                        <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                            <tr>
                                <th class="px-3 py-3 text-left">Staff</th>
                                <th class="px-3 py-3">Level</th>
                                <th class="px-3 py-3">Target</th>
                                <th class="px-3 py-3">SA</th>
                                <th class="px-3 py-3">Paid</th>
                                <th class="px-3 py-3">SO</th>
                                <th class="px-3 py-3">Gap</th>
                                <th class="px-3 py-3">%</th>
                                <th class="px-3 py-3">Status MTD</th>
                                <th class="px-3 py-3">Paid/Hr</th>
                                <th class="px-3 py-3">SA/Hr</th>
                                <th class="px-3 py-3">Runrate</th>
                                <th class="px-3 py-3">M / 3M / Sem / Y</th>
                                <th class="px-3 py-3">Net Rev FP</th>
                                <th class="px-3 py-3">Tier</th>
                                <th class="px-3 py-3">Est. Komisi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            ${d.agent_rows.map((r) => `
                                <tr class="hover:bg-slate-50">
                                    <td class="px-3 py-2.5 text-left font-bold text-slate-900 whitespace-nowrap">${esc(r.name)}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">${esc(r.level)}</td>
                                    <td class="px-3 py-2.5 font-bold">${r.target_all}</td>
                                    <td class="px-3 py-2.5 font-extrabold text-sky-700 bg-sky-50">${r.sa}</td>
                                    <td class="px-3 py-2.5">${r.paid}</td>
                                    <td class="px-3 py-2.5">${r.so}</td>
                                    <td class="px-3 py-2.5 font-bold ${r.gap_sa < 0 ? 'text-rose-600' : 'text-emerald-600'}">${r.gap_sa}</td>
                                    <td class="px-3 py-2.5 font-bold">${r.persen}%</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap"><span class="px-2 py-0.5 rounded-md text-[10px] font-bold ${r.is_kurang_mtd ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'}">${esc(r.status_mtd)}</span></td>
                                    <td class="px-3 py-2.5 font-bold text-amber-700">${r.harus_paid_hr}</td>
                                    <td class="px-3 py-2.5 font-bold text-sky-700">${r.harus_sa_hr}</td>
                                    <td class="px-3 py-2.5">${r.runrate}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap font-mono">${r.p_m}/${r.p_3m}/${r.p_sem}/${r.p_yr}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">${fmtRp(r.rev_fp)}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">${esc(r.tier_komisi)}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap font-extrabold text-emerald-700">${fmtRp(r.est_komisi)}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>

            ${isAdm ? `
            <!-- Histori Upload Batch & Rollback -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 font-bold text-sm text-slate-900 font-display">Riwayat Upload Batch SA &amp; Rollback</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                            <tr>
                                <th class="px-4 py-3">Batch ID</th>
                                <th class="px-4 py-3">File</th>
                                <th class="px-4 py-3">Ditambah</th>
                                <th class="px-4 py-3">Diupdate</th>
                                <th class="px-4 py-3">Error</th>
                                <th class="px-4 py-3">Waktu WIB</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            ${d.batches.length ? d.batches.map((b) => `
                                <tr>
                                    <td class="px-4 py-2.5 font-mono text-[11px]">${esc(b.batch_id)}</td>
                                    <td class="px-4 py-2.5 font-semibold">${esc(b.file_name)}</td>
                                    <td class="px-4 py-2.5 text-emerald-700 font-bold">+${b.rows_added}</td>
                                    <td class="px-4 py-2.5 text-sky-700 font-bold">${b.rows_updated}</td>
                                    <td class="px-4 py-2.5 text-rose-600">${b.rows_error}</td>
                                    <td class="px-4 py-2.5 font-mono">${esc(b.uploaded_at)}</td>
                                    <td class="px-4 py-2.5 text-right">
                                        <button type="button" class="batch-rb-btn px-3 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold" data-bid="${esc(b.batch_id)}" ${locked ? 'disabled' : ''}>Rollback Batch</button>
                                    </td>
                                </tr>
                            `).join('') : `<tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Belum ada batch upload SA.</td></tr>`}
                        </tbody>
                    </table>
                </div>
            </div>` : ''}
        `;

        document.getElementById('sa-apply-btn').addEventListener('click', () => {
            state.filters.month = document.getElementById('sa-month').value;
            state.filters.saUserPickedMonth = true;
            state.filters.saBasis = document.getElementById('sa-basis').value;
            state.filters.saHari = Number(document.getElementById('sa-hari').value || 1);
            renderCurrentPage();
        });
        document.querySelectorAll('.sa-quick-month').forEach((b) => {
            b.addEventListener('click', () => {
                const m = b.dataset.month;
                state.filters.month = m;
                state.filters.saUserPickedMonth = true;
                const dInM = new Date(Number(m.slice(0, 4)), Number(m.slice(5, 7)), 0).getDate();
                const nowM = (BOOT.month_wib || '');
                state.filters.saHari = (m === nowM) ? Number((BOOT.today_wib || '').slice(8, 10) || 1) : dInM;
                renderCurrentPage();
            });
        });
        const portalSyncBtn = document.getElementById('sa-portal-sync-btn');
        if (portalSyncBtn) {
            portalSyncBtn.addEventListener('click', async () => {
                portalSyncBtn.disabled = true;
                portalSyncBtn.textContent = 'Menyinkronkan...';
                try {
                    const r = await api('api/sa_komisi.php', { method: 'POST', body: JSON.stringify({ action: 'sync_from_portal' }) });
                    toast(r.message || 'Sync SA dari Portal selesai!', 'success');
                    state.filters.saUserPickedMonth = false;
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                } finally {
                    portalSyncBtn.disabled = false;
                    portalSyncBtn.textContent = 'Sync Portal 11 Leader';
                }
            });
        }

        if (isAdm) {
            document.getElementById('sa-lock-btn').addEventListener('click', async () => {
                const targetLock = !locked;
                const ok = await askConfirm(
                    targetLock ? 'Kunci Periode (Tutup Buku)' : 'Buka Kunci Periode',
                    targetLock ? `Kunci periode ${d.period_month}? Upload & edit komisi pada bulan ini akan diblokir.` : `Buka kunci periode ${d.period_month}?`,
                    targetLock ? 'Kunci Sekarang' : 'Buka Kunci',
                    targetLock
                );
                if (!ok) return;
                try {
                    await api('api/sa_komisi.php', {
                        method: 'PUT',
                        body: JSON.stringify({ action: 'toggle_lock', period_month: d.period_month, is_locked: targetLock ? 1 : 0 }),
                    });
                    toast(targetLock ? 'Periode dikunci.' : 'Kunci periode dibuka.', 'success');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                }
            });

            document.getElementById('sa-cfg-form').addEventListener('submit', async (e) => {
                e.preventDefault();
                try {
                    await api('api/sa_komisi.php', {
                        method: 'PUT',
                        body: JSON.stringify({
                            action: 'save_config',
                            period_month: d.period_month,
                            ppn_percent: Number(document.getElementById('cfg-ppn').value),
                            target_reguler: Number(document.getElementById('cfg-treg').value),
                            target_tahunan: Number(document.getElementById('cfg-tyr').value),
                            tier_mode: document.getElementById('cfg-mode').value,
                            tier_1_rate: Number(document.getElementById('cfg-t1').value),
                            tier_2_rate: Number(document.getElementById('cfg-t2').value),
                        }),
                    });
                    toast('Konfigurasi komisi disimpan.', 'success');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                }
            });

            document.getElementById('sa-file-input').addEventListener('change', async (e) => {
                const file = e.target.files && e.target.files[0];
                if (!file) return;
                try {
                    const buf = await file.arrayBuffer();
                    const wb = XLSX.read(buf, { type: 'array', cellDates: false });
                    const ws = wb.Sheets[wb.SheetNames[0]];
                    const rawRows = XLSX.utils.sheet_to_json(ws, { defval: '' });
                    const mapped = rawRows.map(mapSpreadsheetRow);
                    const valid = mapped.filter((r) => r.order_id !== '');
                    const errCount = mapped.length - valid.length;
                    state.saPreviewRows = valid;
                    state.saPreviewFile = file.name;
                    document.getElementById('sa-preview-box').classList.remove('hidden');
                    document.getElementById('sa-preview-summary').textContent =
                        `File "${file.name}": ${valid.length} baris siap Upsert (by order_id), ${errCount} baris tanpa order_id dilewati.`;
                } catch (err) {
                    toast('Gagal membaca Excel via SheetJS: ' + err.message, 'error');
                }
            });

            const goBtn = document.getElementById('sa-upload-go');
            if (goBtn) {
                goBtn.addEventListener('click', async () => {
                    if (!state.saPreviewRows.length) return;
                    const prog = document.getElementById('sa-upload-progress');
                    const chunkSize = 200;
                    const batchId = 'BATCH-' + Date.now();
                    let totAdd = 0, totUpd = 0;
                    try {
                        for (let i = 0; i < state.saPreviewRows.length; i += chunkSize) {
                            const chunk = state.saPreviewRows.slice(i, i + chunkSize);
                            prog.textContent = `Mengirim ${Math.min(i + chunkSize, state.saPreviewRows.length)} / ${state.saPreviewRows.length}...`;
                            const rUp = await api('api/sa_upload_batch.php', {
                                method: 'POST',
                                body: JSON.stringify({
                                    batch_id: batchId,
                                    file_name: state.saPreviewFile,
                                    period_month: d.period_month,
                                    rows: chunk,
                                }),
                            });
                            totAdd += rUp.data.rows_added;
                            totUpd += rUp.data.rows_updated;
                        }
                        toast(`Upload selesai! +${totAdd} baru, ${totUpd} ter-update.`, 'success');
                        renderCurrentPage();
                    } catch (err) {
                        toast(err.message, 'error');
                    }
                });
            }

            document.querySelectorAll('.batch-rb-btn').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const bid = btn.dataset.bid;
                    const ok = await askConfirm('Rollback Batch SA', `Hapus seluruh baris transaksi milik batch ${bid}?`, 'Ya, Rollback', true);
                    if (!ok) return;
                    try {
                        await api('api/sa_upload_batch.php', { method: 'DELETE', body: JSON.stringify({ batch_id: bid }) });
                        toast(`Batch ${bid} berhasil di-rollback.`, 'info');
                        renderCurrentPage();
                    } catch (err) {
                        toast(err.message, 'error');
                    }
                });
            });

            document.getElementById('sa-tg-btn').addEventListener('click', async () => {
                try {
                    const pv = await api(`api/telegram_notify.php?period_month=${encodeURIComponent(d.period_month)}&date=${encodeURIComponent(BOOT.today_wib)}`);
                    document.getElementById('tg-preview-body').textContent = pv.data.preview_html.replace(/<[^>]+>/g, '');
                    document.getElementById('tg-config-status').textContent = pv.data.configured
                        ? `Target Chat ID: ${pv.data.chat_id_hint} (dari secrets.php)`
                        : 'Token / Chat ID belum diatur di secrets.php — isi Chat ID Override atau secrets.php.';
                    document.getElementById('tg-preview-modal').classList.remove('hidden');
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        }
    }

    /* ==================== 6. INFO PAKET ==================== */
    function renderUpdateBannerHtml() {
        const updates = REF.updates || [];
        if (!updates.length) return '';
        const toneCls = {
            sky: 'bg-sky-50 border-sky-200 text-sky-900',
            amber: 'bg-amber-50 border-amber-200 text-amber-900',
            emerald: 'bg-emerald-50 border-emerald-200 text-emerald-900',
        };
        const badgeCls = {
            sky: 'bg-sky-600 text-white',
            amber: 'bg-amber-500 text-slate-950',
            emerald: 'bg-emerald-600 text-white',
        };
        return `
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                ${updates.map((u) => `
                    <div class="rounded-2xl border p-3.5 shadow-sm ${toneCls[u.tone] || toneCls.sky}">
                        <span class="inline-block px-2 py-0.5 rounded-md text-[10px] font-extrabold tracking-wider ${badgeCls[u.tone] || badgeCls.sky}">${esc(u.tag)}</span>
                        <p class="text-xs font-semibold mt-1.5 leading-relaxed">${esc(u.text)}</p>
                    </div>
                `).join('')}
            </div>
        `;
    }

    function renderStreamGroupsHtml(matrix, cardTheme = 'emerald') {
        const groups = matrix.groups || [];
        if (!groups.length) return '';
        const isSky = cardTheme === 'sky';
        return `
            <div class="bg-white rounded-2xl border ${isSky ? 'border-sky-200' : 'border-emerald-200'} shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 ${isSky ? 'bg-sky-50/70' : 'bg-emerald-50/60'}">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 font-display">${esc(matrix.title)}</h3>
                        <p class="text-[11px] text-slate-600 mt-0.5">${esc(matrix.note || '')}</p>
                    </div>
                    <span class="px-3 py-1 rounded-full ${isSky ? 'bg-sky-600' : 'bg-emerald-600'} text-white text-[11px] font-extrabold">${esc(matrix.badge)}</span>
                </div>
                <div class="p-4 space-y-4">
                    ${groups.map((grp) => {
                        const isOrange = grp.theme === 'orange';
                        const headBg = isOrange ? 'bg-orange-600' : 'bg-emerald-700';
                        const hoverBg = isOrange ? 'hover:bg-orange-50/50' : 'hover:bg-emerald-50/50';
                        const borderClr = isOrange ? 'border-orange-200' : 'border-emerald-200';
                        return `
                        <div class="rounded-xl border ${borderClr} overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-xs text-left">
                                    <thead class="${headBg} text-white uppercase text-[11px]">
                                        <tr>
                                            <th class="px-4 py-3 min-w-[190px]">${esc(grp.name)}</th>
                                            ${grp.speeds.map((sp) => `<th class="px-4 py-3 text-right font-extrabold whitespace-nowrap">Up to ${esc(sp)}</th>`).join('')}
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 bg-white">
                                        ${grp.rows.map((rw) => `
                                            <tr class="${hoverBg}">
                                                <td class="px-4 py-3 font-bold text-slate-900 whitespace-nowrap">${esc(rw.label)}</td>
                                                ${rw.values.map((val) => `<td class="px-4 py-3 text-right font-extrabold text-slate-900 font-display whitespace-nowrap">${fmtRp(val)}</td>`).join('')}
                                            </tr>
                                        `).join('')}
                                    </tbody>
                                </table>
                            </div>
                        </div>`;
                    }).join('')}
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap gap-1.5">
                        ${(matrix.highlights || []).map((hl) => `<span class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-900 text-[10px] font-bold">&check; ${esc(hl)}</span>`).join('')}
                    </div>
                    <div class="text-[11px] font-semibold text-slate-600">Sistem Prabayar &bull; S&amp;K Berlaku</div>
                </div>
            </div>`;
    }

    async function renderPackages(root) {
        const isAdm = state.user.role === 'admin';
        const res = await api('api/packages.php');
        const rows = res.data.rows || [];
        const contact = REF.official_contact || { website: 'oxygenwifi.id' };
        const oxylite = REF.oxylite_nataru_2026 || { tiers: [], highlights: [] };
        const areaKhusus = REF.stream_area_khusus || { groups: [], highlights: [] };
        const stream = REF.stream_home_matrix || { groups: [], speeds: [], rows: [], highlights: [] };
        const promo = REF.promo_1212 || { tiers: [], addon: null };
        const capitol = REF.capitol_park_prices || { items: [] };

        root.innerHTML = `
            <div class="bg-gradient-to-r from-[#0B1324] via-[#132242] to-[#0E3A5F] text-white rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4 shadow-sm">
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-sky-300">Katalog Resmi Oxygen.id &bull; ${esc(contact.website || 'oxygenwifi.id')}</div>
                    <h3 class="text-lg lg:text-xl font-extrabold font-display mt-0.5">Daftar Harga Paket Resmi: OxyLite, Stream, Stream+ &amp; Area Khusus*</h3>
                    <p class="text-xs text-slate-300 mt-1">Acuan harga resmi terbaru (Update 1 Jan 2027) &mdash; khusus referensi tim di Menu 6 (tidak muncul di form Input Lead Data).</p>
                </div>
                <div class="px-4 py-2 rounded-xl bg-amber-400 text-slate-950 text-xs font-extrabold shadow">
                    Update Harga: 1 Jan 2027
                </div>
            </div>

            ${renderUpdateBannerHtml()}

            <!-- 1. PROMO NATARU 2026 — OXYLITE (KHUSUS AREA PULAU JAWA) -->
            ${(oxylite.tiers || []).length ? `
            <div class="bg-gradient-to-br from-[#0F1E3D] via-[#132B52] to-[#4A121C] text-white rounded-2xl p-5 shadow-md space-y-4 border border-amber-400/35">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-slate-950 text-[10px] font-extrabold uppercase tracking-wider">${esc(oxylite.badge)}</span>
                            <span class="text-[11px] font-semibold text-sky-200">${esc(oxylite.provider || '')}</span>
                        </div>
                        <h3 class="text-lg font-extrabold font-display mt-1.5">${esc(oxylite.title)}</h3>
                        <p class="text-xs text-amber-200">${esc(oxylite.subtitle)}</p>
                    </div>
                    <div class="px-4 py-2 rounded-xl bg-amber-400 text-slate-950 text-xs font-extrabold shadow">
                        Mulai Rp 116.550 / bln
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7 gap-3">
                    ${oxylite.tiers.map((it) => {
                        const isHot = it.tag === 'Paling Laris';
                        return `
                        <div class="rounded-2xl p-3.5 text-center flex flex-col justify-between border ${isHot ? 'bg-amber-400/20 border-amber-300 shadow-lg ring-1 ring-amber-300/60' : 'bg-white/10 border-white/20'}">
                            <div>
                                <div class="min-h-[18px] mb-1">
                                    ${it.tag ? `<span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-extrabold uppercase ${isHot ? 'bg-amber-400 text-slate-950' : 'bg-sky-400 text-slate-950'}">${esc(it.tag)}</span>` : ''}
                                </div>
                                <div class="text-xs font-bold text-amber-200">${esc(it.name)}</div>
                                <div class="text-lg font-extrabold font-display text-white mt-0.5">${esc(it.speed)}</div>
                            </div>
                            <div class="mt-2.5 px-2 py-1.5 rounded-xl bg-white text-slate-950 text-xs font-extrabold font-display shadow-sm whitespace-nowrap">${fmtRp(it.price)}<span class="block text-[9px] font-semibold text-slate-500">/ bulan (inc PPN)</span></div>
                        </div>`;
                    }).join('')}
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-white/15">
                    <div class="flex flex-wrap gap-1.5">
                        ${(oxylite.highlights || []).map((hl) => `<span class="px-2.5 py-1 rounded-lg bg-white/10 border border-white/15 text-slate-100 text-[10px] font-semibold">&check; ${esc(hl)}</span>`).join('')}
                    </div>
                </div>
                <p class="text-[11px] text-slate-300">${esc(oxylite.note || '')}</p>
            </div>` : ''}

            <!-- 2. INTERNET RUMAH — AREA KHUSUS* (STREAM 50-200 & STREAM+ 100-200) -->
            ${renderStreamGroupsHtml(areaKhusus, 'sky')}

            <!-- 3. INTERNET RUMAH — REGULER / HOME (STREAM & STREAM+ 100-200) -->
            ${renderStreamGroupsHtml(stream, 'emerald')}

            <!-- 4. PROMO DAHSYAT 12.12 ADVANCE PAYMENT (REFERENSI — SEBELUM PPN 11%) -->
            ${(promo.tiers || []).length ? `
            <div class="bg-[#0B1324] text-white rounded-2xl p-5 shadow-md space-y-4 border border-sky-500/20">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <span class="inline-block px-2.5 py-0.5 rounded-full bg-amber-400 text-slate-950 text-[10px] font-extrabold uppercase tracking-wider">Promo Mega 12.12 &bull; Kuota Terbatas</span>
                        <h3 class="text-lg font-extrabold font-display mt-1.5">${esc(promo.title)}</h3>
                        <p class="text-xs text-sky-300">${esc(promo.subtitle)}</p>
                    </div>
                    <div class="px-4 py-2 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 text-slate-950 text-xs font-extrabold shadow">
                        ${esc(promo.hero)}
                    </div>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    ${promo.tiers.map((t) => {
                        const isAmber = t.theme === 'amber';
                        return `
                        <div class="rounded-2xl border ${isAmber ? 'border-amber-400/50 bg-amber-500/10' : 'border-sky-400/40 bg-sky-500/10'} p-4 flex flex-col justify-between">
                            <div>
                                <div class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-extrabold ${isAmber ? 'bg-amber-400 text-slate-950' : 'bg-sky-400 text-slate-950'}">${esc(t.badge)}</div>
                                <h4 class="text-base font-extrabold font-display mt-2">${esc(t.name)}</h4>
                                <p class="text-xs text-slate-300 mb-3">${esc(t.desc)}</p>
                                <div class="space-y-2.5">
                                    ${t.items.map((it) => `
                                        <div class="rounded-xl bg-slate-950/60 border border-white/10 p-3 flex items-center justify-between gap-2">
                                            <div>
                                                <div class="text-sm font-bold text-white">
                                                    ${esc(it.name)}
                                                    ${it.tag ? `<span class="ml-1.5 px-2 py-0.5 rounded bg-amber-400 text-slate-950 text-[10px] font-extrabold">${esc(it.tag)}</span>` : ''}
                                                </div>
                                                <div class="text-[11px] text-sky-300">Setara ${fmtRp(it.per_month)} / bln*</div>
                                            </div>
                                            <div class="text-base font-extrabold font-display text-amber-300 whitespace-nowrap">${fmtRp(it.total)}</div>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                ${(t.perks || []).map((pk) => `<span class="px-2 py-0.5 rounded-md bg-white/10 text-slate-200 text-[10px] font-semibold">&check; ${esc(pk)}</span>`).join('')}
                            </div>
                        </div>`;
                    }).join('')}
                </div>
                ${promo.addon ? `
                <div class="rounded-xl bg-violet-500/15 border border-violet-400/30 px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <div class="text-xs font-extrabold text-violet-200">${esc(promo.addon.name)}</div>
                        <div class="text-[11px] text-slate-300">${esc(promo.addon.desc)}</div>
                    </div>
                    <div class="text-right">
                        <div class="text-sm font-extrabold text-amber-300">${esc(promo.addon.price_label)}</div>
                        <div class="text-[10px] text-slate-300">${esc(promo.addon.equivalent)}</div>
                    </div>
                </div>` : ''}
                <p class="text-[11px] text-slate-400">${esc(promo.footnote)}</p>
            </div>` : ''}

            <!-- 3. HARGA KHUSUS CAPITOL PARK RESIDENCE -->
            ${(capitol.items || []).length ? `
            <div class="bg-white rounded-2xl border border-amber-200 p-5 shadow-sm flex flex-wrap items-center justify-between gap-4">
                <div>
                    <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-extrabold uppercase">Close Area Khusus</span>
                    <h4 class="text-sm font-extrabold text-slate-900 font-display mt-1.5">${esc(capitol.title)}</h4>
                    <p class="text-xs text-slate-600 mt-0.5">${esc(capitol.note)}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    ${capitol.items.map((cp) => `
                        <div class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-center">
                            <div class="text-[11px] font-bold text-slate-500">${esc(cp.speed)}</div>
                            <div class="text-sm font-extrabold text-slate-900 font-display">${fmtRp(cp.price)}</div>
                        </div>
                    `).join('')}
                </div>
            </div>` : ''}

            <!-- 4. KATALOG EDITABLE DATABASE (OXYLITE & PAKET TAMBAHAN) -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-extrabold text-slate-900 font-display">Katalog Database Editable (OxyLite &amp; Tambahan &mdash; ${rows.length} Paket)</h3>
                    <span class="text-[11px] text-slate-500">Dikelola langsung di MySQL oleh Admin</span>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    ${rows.map((p) => `
                        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="px-2.5 py-1 rounded-full bg-sky-100 text-sky-800 text-[11px] font-bold">${esc(p.category)}</span>
                                    <span class="text-xs font-bold ${Number(p.is_active) ? 'text-emerald-600' : 'text-slate-400'}">${Number(p.is_active) ? 'Aktif' : 'Nonaktif'}</span>
                                </div>
                                <h4 class="text-lg font-extrabold text-slate-900 font-display mt-3">${esc(p.name)}</h4>
                                <div class="text-sm font-bold text-sky-600">${esc(p.speed)}</div>
                                <div class="text-2xl font-extrabold text-slate-900 mt-2 font-display">${fmtRp(p.price)}<span class="text-xs font-normal text-slate-500"> / bulan</span></div>
                                <p class="text-xs text-slate-600 mt-2">${esc(p.promo || '-')}</p>
                            </div>
                            ${isAdm ? `<div class="mt-4 pt-3 border-t border-slate-100 flex justify-end gap-2">
                                <button type="button" class="pkg-del-btn px-3 py-1.5 rounded-lg bg-rose-50 text-rose-700 text-xs font-bold" data-id="${p.id}">Hapus</button>
                            </div>` : ''}
                        </div>
                    `).join('')}
                </div>
            </div>

            ${isAdm ? `
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <h3 class="text-sm font-bold text-slate-900 font-display mb-3">Tambah Paket ke Database</h3>
                <form id="pkg-form" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
                    <input id="pkg-name" type="text" required placeholder="Nama Paket" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                    <input id="pkg-speed" type="text" required placeholder="Kecepatan (mis. Up to 100 Mbps)" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                    <input id="pkg-price" type="number" required placeholder="Harga (Rp)" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                    <select id="pkg-category" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs bg-white font-semibold">
                        <option value="OxyLite Nataru 2026">OxyLite Nataru 2026</option>
                        <option value="Stream Home (Inc PPN)">Stream Home (Inc PPN)</option>
                        <option value="Stream+ TV Kabel (Inc PPN)">Stream+ TV Kabel (Inc PPN)</option>
                        <option value="Area Khusus">Area Khusus</option>
                        <option value="Promo 12.12 (Exc PPN 11%)">Promo 12.12 (Exc PPN 11%)</option>
                        <option value="Close Area Khusus">Close Area Khusus</option>
                    </select>
                    <input id="pkg-promo" type="text" placeholder="Promo / Keterangan" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                    <button type="submit" class="h-[42px] rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold">Tambah Paket</button>
                </form>
            </div>` : ''}
        `;
        if (isAdm) {
            document.getElementById('pkg-form').addEventListener('submit', async (e) => {
                e.preventDefault();
                try {
                    await api('api/packages.php', {
                        method: 'POST',
                        body: JSON.stringify({
                            name: document.getElementById('pkg-name').value.trim(),
                            speed: document.getElementById('pkg-speed').value.trim(),
                            price: Number(document.getElementById('pkg-price').value),
                            category: document.getElementById('pkg-category').value,
                            promo: document.getElementById('pkg-promo').value.trim(),
                        }),
                    });
                    toast('Paket berhasil ditambahkan.', 'success');
                    renderCurrentPage();
                } catch (err) { toast(err.message, 'error'); }
            });
            document.querySelectorAll('.pkg-del-btn').forEach((b) => {
                b.addEventListener('click', async () => {
                    const ok = await askConfirm('Hapus Paket', 'Hapus paket ini dari katalog?', 'Hapus', true);
                    if (!ok) return;
                    try {
                        await api('api/packages.php', { method: 'DELETE', body: JSON.stringify({ id: Number(b.dataset.id) }) });
                        toast('Paket dihapus.', 'info');
                        renderCurrentPage();
                    } catch (err) { toast(err.message, 'error'); }
                });
            });
        }
    }

    /* ==================== 7. S&K AREA & PANDUAN CLOSE AREA ==================== */
    async function renderAreaTerms(root) {
        const isAdm = state.user.role === 'admin';
        const res = await api('api/area_terms.php');
        const targetRows = res.data.rows || [];
        const clusters = REF.clusters || [];
        const ap3Areas = REF.ap3_areas || [];
        const ap3Prices = REF.ap3_prices || [];
        const bmFees = REF.bm_fees || [];
        const itcBm = REF.itc_bm_emails || { cc: [], rows: [] };
        const capitol = REF.capitol_park_prices || { items: [] };

        const uniqueAreas = [...new Set(clusters.map((c) => c[0]))].sort();
        const uniqueParties = [...new Set(clusters.map((c) => c[2]).filter(Boolean))].sort();
        const uniquePakets = [...new Set(clusters.map((c) => c[3]).filter(Boolean))].sort();

        const caf = state.caFilters;
        const filteredClusters = clusters.filter((c) => {
            if (caf.area && c[0] !== caf.area) return false;
            if (caf.party && c[2] !== caf.party) return false;
            if (caf.paket && c[3] !== caf.paket) return false;
            if (caf.onlyNotes && !String(c[5] || '').trim()) return false;
            if (caf.search) {
                const hay = c.join(' ').toLowerCase();
                if (!hay.includes(caf.search.toLowerCase())) return false;
            }
            return true;
        });

        const tab = state.areaTab || 'clusters';
        const tabBtn = (id, label) => `
            <button type="button" data-area-tab="${id}" class="area-tab-btn px-3.5 py-2 rounded-xl text-xs font-extrabold transition ${tab === id ? 'bg-slate-900 text-white shadow-sm' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'}">
                ${label}
            </button>`;

        const paketBadge = (pk) => {
            const up = String(pk || '').toUpperCase();
            if (up.includes('TIDAK BISA')) return 'bg-rose-100 text-rose-800 border border-rose-200';
            if (up.includes('FTTX')) return 'bg-slate-200 text-slate-700';
            if (up.includes('OXYLITE')) return 'bg-amber-100 text-amber-900 border border-amber-200';
            if (up.includes('HOME')) return 'bg-emerald-100 text-emerald-800 border border-emerald-200';
            return 'bg-sky-100 text-sky-800 border border-sky-200';
        };

        let bodyHtml = '';
        if (tab === 'clusters') {
            bodyHtml = `
                <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-wrap items-end gap-3">
                    <div>
                        <label for="ca-area" class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Area</label>
                        <select id="ca-area" class="h-[40px] max-w-[200px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="">Semua Area (${uniqueAreas.length})</option>
                            ${uniqueAreas.map((a) => `<option value="${esc(a)}" ${caf.area === a ? 'selected' : ''}>${esc(a)}</option>`).join('')}
                        </select>
                    </div>
                    <div>
                        <label for="ca-party" class="block text-[11px] font-bold text-slate-500 uppercase mb-1">3 Party</label>
                        <select id="ca-party" class="h-[40px] max-w-[160px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="">Semua 3 Party</option>
                            ${uniqueParties.map((p) => `<option value="${esc(p)}" ${caf.party === p ? 'selected' : ''}>${esc(p)}</option>`).join('')}
                        </select>
                    </div>
                    <div>
                        <label for="ca-paket" class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Paket</label>
                        <select id="ca-paket" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="">Semua Paket</option>
                            ${uniquePakets.map((pk) => `<option value="${esc(pk)}" ${caf.paket === pk ? 'selected' : ''}>${esc(pk)}</option>`).join('')}
                        </select>
                    </div>
                    <div class="flex-1 min-w-[180px]">
                        <label for="ca-search" class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari Cluster / Catatan</label>
                        <input id="ca-search" type="text" value="${esc(caf.search)}" placeholder="contoh: M Town, CAELUS, Harco, Deposit, FTTX..." class="h-[40px] w-full px-3 rounded-xl border border-slate-300 text-xs">
                    </div>
                    <label class="h-[40px] px-3 rounded-xl bg-amber-50 border border-amber-200 inline-flex items-center gap-2 text-xs font-bold text-amber-900 cursor-pointer">
                        <input id="ca-only-notes" type="checkbox" ${caf.onlyNotes ? 'checked' : ''} class="w-4 h-4 rounded border-amber-400">
                        <span>Ada Catatan Saja</span>
                    </label>
                    <button id="ca-reset-btn" type="button" class="h-[40px] px-3.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">Reset</button>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <div class="font-bold text-sm text-slate-900 font-display">Panduan S&amp;K Close Area (${filteredClusters.length} dari ${clusters.length} cluster)</div>
                        <div class="text-[11px] text-slate-500">Duplikat identik sudah dirapikan otomatis</div>
                    </div>
                    <div class="overflow-x-auto max-h-[620px] overflow-y-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-slate-900 text-slate-100 uppercase text-[11px] sticky top-0 z-10">
                                <tr>
                                    <th class="px-3 py-3 w-12">No</th>
                                    <th class="px-3 py-3">Area</th>
                                    <th class="px-3 py-3 min-w-[210px]">Cluster / Tower</th>
                                    <th class="px-3 py-3">3 Party</th>
                                    <th class="px-3 py-3">Paket</th>
                                    <th class="px-3 py-3">Segment Paket</th>
                                    <th class="px-3 py-3 min-w-[240px]">Keterangan / Cara Input</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                ${filteredClusters.length ? filteredClusters.map((c, idx) => `
                                    <tr class="hover:bg-slate-50 ${String(c[5] || '').trim() ? 'bg-amber-50/35' : ''}">
                                        <td class="px-3 py-2.5 text-slate-400 font-mono">${idx + 1}</td>
                                        <td class="px-3 py-2.5 font-semibold text-slate-800">${esc(c[0])}</td>
                                        <td class="px-3 py-2.5 font-bold text-slate-900">${esc(c[1])}</td>
                                        <td class="px-3 py-2.5 font-mono text-[11px] text-slate-700">${esc(c[2] || '-')}</td>
                                        <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold whitespace-nowrap ${paketBadge(c[3])}">${esc(c[3] || '-')}</span></td>
                                        <td class="px-3 py-2.5 text-slate-700">${esc(c[4] || '-')}</td>
                                        <td class="px-3 py-2.5 ${String(c[5] || '').trim() ? 'font-semibold text-amber-900' : 'text-slate-400'}">${esc(c[5] || '-')}</td>
                                    </tr>
                                `).join('') : `<tr><td colspan="7" class="px-4 py-8 text-center text-slate-400 font-semibold">Tidak ada cluster sesuai filter.</td></tr>`}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        } else if (tab === 'ap3') {
            bodyHtml = `
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                        <div class="px-5 py-3.5 border-b border-slate-200 font-bold text-sm text-slate-900 font-display bg-sky-50">Update Close Area Berlangganan 3 Bulan (AP3 / AP6)</div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-xs text-left">
                                <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                                    <tr>
                                        <th class="px-3 py-2.5">Area</th>
                                        <th class="px-3 py-2.5">3 Party</th>
                                        <th class="px-3 py-2.5">Segment</th>
                                        <th class="px-3 py-2.5">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    ${ap3Areas.map((a) => `
                                        <tr class="hover:bg-slate-50">
                                            <td class="px-3 py-2.5 font-bold text-slate-900">${esc(a.area)}</td>
                                            <td class="px-3 py-2.5 font-mono text-[11px]">${esc(a.party)}</td>
                                            <td class="px-3 py-2.5 font-semibold text-sky-700">${esc(a.segment)}</td>
                                            <td class="px-3 py-2.5 text-slate-600">${esc(a.ket || '-')}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="space-y-5">
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="px-5 py-3.5 border-b border-slate-200 font-bold text-sm text-slate-900 font-display bg-amber-50">Harga Paket 3 Bulan (AP3) &mdash; Sinkronisasi Label Speed</div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-xs text-left">
                                    <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                                        <tr>
                                            <th class="px-3 py-2.5">Label Lama (Sheet)</th>
                                            <th class="px-3 py-2.5">Speed Flyer Terbaru</th>
                                            <th class="px-3 py-2.5 text-right">Harga AP3</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200">
                                        ${ap3Prices.map((p) => `
                                            <tr>
                                                <td class="px-3 py-2.5 font-semibold text-slate-700">${esc(p.label_lama)}</td>
                                                <td class="px-3 py-2.5 font-bold text-emerald-700">${esc(p.speed_flyer)}</td>
                                                <td class="px-3 py-2.5 text-right font-extrabold text-slate-900">${fmtRp(p.price)}</td>
                                            </tr>
                                        `).join('')}
                                    </tbody>
                                </table>
                            </div>
                            <div class="px-4 py-2.5 bg-amber-50/70 border-t border-amber-200 text-[11px] text-amber-900 font-medium">
                                Perhatikan: nominal Rp 801.900 / 945.000 / 1.215.000 / 1.458.000 pada tabel sheet lama sama dengan tarif <b>75 / 100 / 150 / 200 Mbps</b> pada flyer resmi terbaru (Menu 6). Selalu konfirmasi speed terbaru ke pelanggan.
                            </div>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                            <div class="px-5 py-3.5 border-b border-slate-200 font-bold text-sm text-slate-900 font-display">Ringkasan Biaya BM (Building Management) &amp; Capitol Park</div>
                            <div class="p-4 grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                                ${bmFees.map((b) => `
                                    <div class="rounded-xl border ${b.fee === 'Free' ? 'border-emerald-200 bg-emerald-50' : 'border-rose-200 bg-rose-50'} px-3 py-2">
                                        <div class="text-[11px] font-bold text-slate-700">${esc(b.property)}</div>
                                        <div class="text-sm font-extrabold ${b.fee === 'Free' ? 'text-emerald-700' : 'text-rose-700'}">${esc(b.fee)}</div>
                                    </div>
                                `).join('')}
                            </div>
                            <div class="px-4 pb-4 text-xs text-slate-600">
                                <b>Capitol Park Khusus:</b> ${(capitol.items || []).map((cp) => `${esc(cp.speed)} ${fmtRp(cp.price)}`).join(' &bull; ')} &mdash; ${esc(capitol.note || '')}
                            </div>
                        </div>
                    </div>
                </div>
            `;
        } else if (tab === 'bm_email') {
            bodyHtml = `
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-bold text-sm text-slate-900 font-display">Daftar Alamat Email BM All ITC (IBS)</div>
                            <div class="text-[11px] text-slate-500">Gunakan tombol Salin untuk langsung menempel ke email pengajuan izin instalasi.</div>
                        </div>
                        <button type="button" class="copy-email-btn px-3.5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold" data-copy="${esc((itcBm.cc || []).join(', '))}">Salin Semua CC</button>
                    </div>
                    <div class="px-5 py-3 bg-sky-50 border-b border-sky-200 text-xs">
                        <span class="font-bold text-sky-900">CC Wajib Tambahan:</span>
                        <span class="font-mono text-sky-800 ml-1">${(itcBm.cc || []).map((em) => esc(em)).join(', ')}</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                                <tr>
                                    <th class="px-4 py-3 w-12">No</th>
                                    <th class="px-4 py-3">Mall / ITC</th>
                                    <th class="px-4 py-3">Alamat Email BM</th>
                                    <th class="px-4 py-3 text-right">Salin</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                ${(itcBm.rows || []).map((row) => `
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-3 font-mono text-slate-400">${row.no}</td>
                                        <td class="px-4 py-3 font-bold text-slate-900">${esc(row.name)}</td>
                                        <td class="px-4 py-3 font-mono text-sky-800">${row.emails.map((em) => `<div>${esc(em)}</div>`).join('')}</td>
                                        <td class="px-4 py-3 text-right">
                                            <button type="button" class="copy-email-btn px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-sky-100 text-slate-800 font-bold" data-copy="${esc(row.emails.join(', '))}">Salin</button>
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        } else {
            bodyHtml = `
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200 font-bold text-sm text-slate-900 font-display">S&amp;K Area Target Coverage (${targetRows.length} Kota &mdash; Database MySQL)</div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                                <tr>
                                    <th class="px-4 py-3">Kota</th>
                                    <th class="px-4 py-3">Koordinat Pusat</th>
                                    <th class="px-4 py-3">Status</th>
                                    <th class="px-4 py-3">Dokumen Wajib</th>
                                    <th class="px-4 py-3">ETA Instalasi</th>
                                    <th class="px-4 py-3">Promo</th>
                                    ${isAdm ? '<th class="px-4 py-3 text-right">Aksi</th>' : ''}
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                ${targetRows.map((r) => `
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-3 font-bold text-slate-900">${esc(r.city)}</td>
                                        <td class="px-4 py-3 font-mono">${r.coords ? `<a class="text-sky-600 underline" target="_blank" rel="noopener" href="https://maps.google.com/?q=${encodeURIComponent(r.coords)}">${esc(r.coords)}</a>` : '-'}</td>
                                        <td class="px-4 py-3"><span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[11px]">${esc(r.status)}</span></td>
                                        <td class="px-4 py-3">${esc(r.docs || '-')}</td>
                                        <td class="px-4 py-3">${esc(r.eta || '-')}</td>
                                        <td class="px-4 py-3">${esc(r.promo || '-')}</td>
                                        ${isAdm ? `<td class="px-4 py-3 text-right"><button type="button" class="area-del-btn px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 font-bold" data-id="${r.id}">Hapus</button></td>` : ''}
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
                ${isAdm ? `
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-900 font-display mb-3">Tambah Area Target</h3>
                    <form id="area-form" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
                        <input id="area-city" type="text" required placeholder="Nama Kota" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                        <input id="area-coords" type="text" placeholder="Koordinat" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                        <input id="area-status" type="text" value="Open Coverage" required class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                        <input id="area-docs" type="text" placeholder="Dokumen Wajib" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                        <input id="area-eta" type="text" placeholder="ETA" class="h-[42px] px-3 rounded-xl border border-slate-300 text-xs">
                        <button type="submit" class="h-[42px] rounded-xl bg-sky-600 text-white text-xs font-bold">Simpan Area</button>
                    </form>
                </div>` : ''}
            `;
        }

        root.innerHTML = `
            ${renderUpdateBannerHtml()}
            <div class="flex flex-wrap gap-2">
                ${tabBtn('clusters', `Panduan Close Area (${clusters.length})`)}
                ${tabBtn('ap3', 'Update AP3 (3 Bln) & Biaya BM')}
                ${tabBtn('bm_email', `Email BM All ITC (${(itcBm.rows || []).length})`)}
                ${tabBtn('targets', `Kota Target Coverage (${targetRows.length})`)}
            </div>
            ${bodyHtml}
        `;

        document.querySelectorAll('.area-tab-btn').forEach((b) => {
            b.addEventListener('click', () => {
                state.areaTab = b.dataset.areaTab;
                renderCurrentPage();
            });
        });

        if (tab === 'clusters') {
            const syncCa = () => {
                state.caFilters.area = document.getElementById('ca-area').value;
                state.caFilters.party = document.getElementById('ca-party').value;
                state.caFilters.paket = document.getElementById('ca-paket').value;
                state.caFilters.search = document.getElementById('ca-search').value.trim();
                state.caFilters.onlyNotes = document.getElementById('ca-only-notes').checked;
                renderCurrentPage();
            };
            ['ca-area', 'ca-party', 'ca-paket', 'ca-only-notes'].forEach((id) => {
                document.getElementById(id).addEventListener('change', syncCa);
            });
            document.getElementById('ca-search').addEventListener('keydown', (e) => {
                if (e.key === 'Enter') syncCa();
            });
            document.getElementById('ca-reset-btn').addEventListener('click', () => {
                state.caFilters = { area: '', party: '', paket: '', search: '', onlyNotes: false };
                renderCurrentPage();
            });
        } else if (tab === 'bm_email') {
            document.querySelectorAll('.copy-email-btn').forEach((b) => {
                b.addEventListener('click', async () => {
                    const txt = b.dataset.copy || '';
                    try {
                        await navigator.clipboard.writeText(txt);
                        toast(`Disalin: ${txt}`, 'success');
                    } catch (_) {
                        toast('Gagal menyalin otomatis, silakan salin manual.', 'info');
                    }
                });
            });
        } else if (tab === 'targets' && isAdm) {
            document.getElementById('area-form').addEventListener('submit', async (e) => {
                e.preventDefault();
                try {
                    await api('api/area_terms.php', {
                        method: 'POST',
                        body: JSON.stringify({
                            city: document.getElementById('area-city').value.trim(),
                            coords: document.getElementById('area-coords').value.trim(),
                            status: document.getElementById('area-status').value.trim(),
                            docs: document.getElementById('area-docs').value.trim(),
                            eta: document.getElementById('area-eta').value.trim(),
                            promo: 'Harga OxyLite / Home',
                        }),
                    });
                    toast('S&K Area disimpan.', 'success');
                    renderCurrentPage();
                } catch (err) { toast(err.message, 'error'); }
            });
            document.querySelectorAll('.area-del-btn').forEach((b) => {
                b.addEventListener('click', async () => {
                    const ok = await askConfirm('Hapus Area', 'Hapus kota target ini?', 'Hapus', true);
                    if (!ok) return;
                    try {
                        await api('api/area_terms.php', { method: 'DELETE', body: JSON.stringify({ id: Number(b.dataset.id) }) });
                        toast('Area dihapus.', 'info');
                        renderCurrentPage();
                    } catch (err) { toast(err.message, 'error'); }
                });
            });
        }
    }

    /* ==================== 8. KELOLA AKUN (ADMIN ONLY) ==================== */
    function generateStrongPassword(len = 12) {
        const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const lower = 'abcdefghijkmnopqrstuvwxyz';
        const nums = '23456789';
        const all = upper + lower + nums;
        const buf = new Uint32Array(len);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(buf);
        } else {
            for (let i = 0; i < len; i++) buf[i] = Math.floor(Math.random() * 0xffffffff);
        }
        const chars = [
            upper[buf[0] % upper.length],
            lower[buf[1] % lower.length],
            nums[buf[2] % nums.length],
        ];
        for (let i = 3; i < len; i++) chars.push(all[buf[i] % all.length]);
        for (let i = chars.length - 1; i > 0; i--) {
            const j = buf[i] % (i + 1);
            const tmp = chars[i];
            chars[i] = chars[j];
            chars[j] = tmp;
        }
        return chars.join('');
    }

    function showCredentialsModal(username, fullName, role, password, modeLabel) {
        const txt = [
            `ALPHA WOLF SQUAD — Kredensial Login (${modeLabel})`,
            `URL      : ${window.location.origin}/`,
            `Nama     : ${fullName || username}`,
            `Role     : ${String(role || '').toUpperCase()}`,
            `Username : ${username}`,
            `Password : ${password}`,
            `Catatan  : Harap segera ganti password setelah login pertama.`,
        ].join('\n');
        document.getElementById('ucred-text').textContent = txt;
        document.getElementById('user-cred-modal').classList.remove('hidden');
    }

    function toggleStaffFieldsInUserModal() {
        const role = document.getElementById('um-role').value;
        document.getElementById('um-staff-fields').classList.toggle('hidden', role !== 'staff');
    }

    const TARGET_LEVEL_DEFAULTS = {
        'SENIOR': { reg: 50, yr: 5 },
        'ASSOCIATE': { reg: 46, yr: 4 },
        'TRAINEE': { reg: 39, yr: 3 },
        'PROBATION III': { reg: 38, yr: 2 },
        'PROBATION II': { reg: 33, yr: 2 },
        'PROBATION I': { reg: 28, yr: 2 },
    };

    function openUserModal(row = null) {
        const isEdit = !!row;
        const form = document.getElementById('user-manage-form');
        form.reset();
        document.getElementById('um-id').value = isEdit ? String(row.id) : '';
        document.getElementById('user-modal-title').textContent = isEdit ? `Edit Akun: ${row.username}` : 'Tambah Akun Baru (Admin / Staff)';
        document.getElementById('user-modal-sub').textContent = isEdit
            ? 'Ubah profil, role, status aktif, scope leader, atau target bulan ini. Untuk mengganti password gunakan tombol Reset PW.'
            : 'Buat akun Admin atau Staff/Agent baru dengan password BCrypt aman.';

        const uInput = document.getElementById('um-username');
        uInput.value = isEdit ? row.username : '';
        uInput.disabled = isEdit;
        uInput.classList.toggle('bg-slate-100', isEdit);

        document.getElementById('um-fullname').value = isEdit ? row.full_name : '';
        document.getElementById('um-role').value = isEdit ? row.role : 'staff';
        document.getElementById('um-initials').value = isEdit ? row.initials : '';
        document.getElementById('um-leader').value = isEdit ? (row.leader_scope || '') : 'Yovi Arian';
        document.getElementById('um-agent-key').value = isEdit ? (row.agent_key || '') : '';
        const gsIn = document.getElementById('um-gsheet-url');
        if (gsIn) gsIn.value = isEdit ? (row.gsheet_url || '') : '';
        const rawLvl = (isEdit && row.target_level) ? String(row.target_level).trim().toUpperCase().replace(/\s+/g, ' ') : 'SENIOR';
        const lvlKey = TARGET_LEVEL_DEFAULTS[rawLvl] ? rawLvl : 'SENIOR';
        document.getElementById('um-target-level').value = lvlKey;
        document.getElementById('um-target-reg').value = (isEdit && row.target_reguler !== null) ? row.target_reguler : TARGET_LEVEL_DEFAULTS[lvlKey].reg;
        document.getElementById('um-target-yr').value = (isEdit && row.target_yearly !== null) ? row.target_yearly : TARGET_LEVEL_DEFAULTS[lvlKey].yr;
        document.getElementById('um-active').checked = isEdit ? Number(row.is_active) === 1 : true;
        document.getElementById('um-must-change').checked = isEdit ? Number(row.must_change_password) === 1 : true;

        const pwBox = document.getElementById('um-password-box');
        const pw1 = document.getElementById('um-password');
        const pw2 = document.getElementById('um-password-confirm');
        pwBox.classList.toggle('hidden', isEdit);
        pw1.required = !isEdit;
        pw2.required = !isEdit;
        pw1.type = 'password';
        pw2.type = 'password';
        document.getElementById('um-pw-toggle').textContent = 'Lihat';
        document.getElementById('um-submit-btn').textContent = isEdit ? 'Simpan Perubahan' : 'Buat Akun Sekarang';
        toggleStaffFieldsInUserModal();
        document.getElementById('user-form-modal').classList.remove('hidden');
    }

    function openUserResetPwModal(row) {
        document.getElementById('user-pw-form').reset();
        document.getElementById('upw-id').value = String(row.id);
        document.getElementById('upw-username').value = row.username;
        document.getElementById('upw-sub').textContent = `${row.full_name} (${row.username}) — Role: ${row.role.toUpperCase()}`;
        document.getElementById('upw-new').type = 'password';
        document.getElementById('upw-confirm').type = 'password';
        document.getElementById('upw-toggle').textContent = 'Lihat';
        document.getElementById('upw-must-change').checked = true;
        document.getElementById('user-pw-modal').classList.remove('hidden');
    }

    async function renderUsers(root) {
        const uf = state.userFilters;
        const params = new URLSearchParams({ period_month: state.filters.month });
        if (uf.role) params.set('role', uf.role);
        if (uf.status) params.set('status', uf.status);
        if (uf.search) params.set('search', uf.search);
        const res = await api(`api/users.php?${params.toString()}`);
        const d = res.data;
        state.usersCache = d.rows || [];
        const s = d.summary || {};

        root.innerHTML = `
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                    <div class="text-[11px] font-bold text-slate-500 uppercase">Total Akun Roster</div>
                    <div class="text-2xl font-extrabold text-slate-900 font-display mt-1">${s.total || 0}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">${s.active || 0} aktif &bull; ${s.inactive || 0} nonaktif</div>
                </div>
                <div class="bg-amber-50 rounded-2xl border border-amber-200 p-4 shadow-sm">
                    <div class="text-[11px] font-bold text-amber-800 uppercase">Akun Admin</div>
                    <div class="text-2xl font-extrabold text-amber-900 font-display mt-1">${s.admins || 0}</div>
                    <div class="text-[11px] text-amber-700 mt-0.5">Akses penuh 8 menu</div>
                </div>
                <div class="bg-sky-50 rounded-2xl border border-sky-200 p-4 shadow-sm">
                    <div class="text-[11px] font-bold text-sky-800 uppercase">Akun Staff / Agent</div>
                    <div class="text-2xl font-extrabold text-sky-900 font-display mt-1">${s.staff || 0}</div>
                    <div class="text-[11px] text-sky-700 mt-0.5">Auto-absensi &amp; input lead data</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                    <div class="text-[11px] font-bold text-slate-500 uppercase">Wajib Ganti PW</div>
                    <div class="text-2xl font-extrabold text-amber-600 font-display mt-1">${s.must_change || 0}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Saat login berikutnya</div>
                </div>
                <div class="bg-rose-50 rounded-2xl border border-rose-200 p-4 shadow-sm">
                    <div class="text-[11px] font-bold text-rose-800 uppercase">Arsip / Resign</div>
                    <div class="text-2xl font-extrabold text-rose-900 font-display mt-1">${s.archived || 0}</div>
                    <div class="text-[11px] text-rose-700 mt-0.5">Data historis tersimpan</div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-wrap items-end justify-between gap-3">
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="uf-role" class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Role</label>
                        <select id="uf-role" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="" ${uf.role === '' ? 'selected' : ''}>Semua Role</option>
                            <option value="admin" ${uf.role === 'admin' ? 'selected' : ''}>Admin</option>
                            <option value="staff" ${uf.role === 'staff' ? 'selected' : ''}>Staff / Agent</option>
                        </select>
                    </div>
                    <div>
                        <label for="uf-status" class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Status</label>
                        <select id="uf-status" class="h-[40px] px-3 rounded-xl border border-slate-300 text-xs font-semibold bg-white">
                            <option value="" ${uf.status === '' ? 'selected' : ''}>Roster (Aktif &amp; Nonaktif)</option>
                            <option value="active" ${uf.status === 'active' ? 'selected' : ''}>Aktif Saja</option>
                            <option value="inactive" ${uf.status === 'inactive' ? 'selected' : ''}>Nonaktif Sementara</option>
                            <option value="archived" ${uf.status === 'archived' ? 'selected' : ''}>Arsip / Resign (${s.archived || 0})</option>
                        </select>
                    </div>
                    <div>
                        <label for="uf-search" class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari Akun</label>
                        <input id="uf-search" type="text" value="${esc(uf.search)}" placeholder="Nama / username / leader..." class="h-[40px] w-56 px-3 rounded-xl border border-slate-300 text-xs">
                    </div>
                    <button id="uf-apply-btn" type="button" class="h-[40px] px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold">Filter</button>
                </div>
                <button id="usr-add-btn" type="button" class="h-[40px] px-4 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-extrabold shadow-sm">+ Tambah Akun Baru</button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold text-sm text-slate-900 font-display">Daftar Akun Admin &amp; Staff/Agent (Periode Target: ${esc(d.period_month)})</div>
                    <div class="text-[11px] text-slate-500">Password di-hash BCrypt di MySQL &bull; Tidak pernah ditampilkan plaintext.</div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-900 text-slate-100 uppercase text-[11px]">
                            <tr>
                                <th class="px-4 py-3">Pengguna</th>
                                <th class="px-4 py-3">Username</th>
                                <th class="px-4 py-3">Role</th>
                                <th class="px-4 py-3">Agent Key / Scope Leader</th>
                                <th class="px-4 py-3">Target (${esc(d.period_month)})</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi Admin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            ${d.rows.length ? d.rows.map((r) => {
                                const isSelf = Number(d.current_uid) > 0 && Number(d.current_uid) === Number(r.id);
                                return `
                                <tr class="hover:bg-slate-50 ${Number(r.is_active) === 0 ? 'opacity-60 bg-slate-50/70' : ''}">
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-2.5">
                                            <div class="w-8 h-8 rounded-full ${r.role === 'admin' ? 'bg-amber-400 text-slate-950' : 'bg-sky-600 text-white'} font-bold text-[11px] flex items-center justify-center shrink-0">${esc(r.initials || 'AW')}</div>
                                            <div>
                                                <div class="font-bold text-slate-900">${esc(r.full_name)} ${isSelf ? '<span class="ml-1 px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 text-[10px]">Anda</span>' : ''}</div>
                                                <div class="text-[10px] text-slate-400">Dibuat: ${esc((r.created_at || '').slice(0, 10) || '-')}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-mono font-bold text-slate-800">
                                        <div>${esc(r.username)}</div>
                                        ${r.gsheet_url ? `<a href="${esc(r.gsheet_url)}" target="_blank" rel="noopener" class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-700 text-[9px] font-sans font-bold">GSheet &nearr;</a>` : ''}
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase ${r.role === 'admin' ? 'bg-amber-100 text-amber-800 border border-amber-200' : 'bg-sky-100 text-sky-800 border border-sky-200'}">${r.role === 'admin' ? 'ADMIN' : 'STAFF'}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-slate-800">${esc(r.leader_scope || '-')}</div>
                                        ${r.agent_key ? `<div class="text-[10px] font-mono text-slate-500">${esc(r.agent_key)}</div>` : ''}
                                    </td>
                                    <td class="px-4 py-3">
                                        ${r.role === 'staff' && r.target_all !== null
                                            ? `<span class="font-bold text-slate-800">${r.target_all}</span> <span class="text-[10px] text-slate-500">(${esc(r.target_level || '')}: ${r.target_reguler}+${r.target_yearly})</span>`
                                            : '<span class="text-slate-400">-</span>'}
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-col items-start gap-1">
                                            ${Number(r.is_archived) === 1
                                                ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">Arsip / Resign</span>
                                                   <span class="text-[10px] text-slate-500">${esc(r.resign_reason || '-')}</span>
                                                   ${r.archived_at ? `<span class="text-[9px] font-mono text-slate-400">${esc(r.archived_at.slice(0, 10))}</span>` : ''}`
                                                : `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${Number(r.is_active) === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'}">${Number(r.is_active) === 1 ? 'Aktif' : 'Nonaktif'}</span>
                                                   ${Number(r.must_change_password) === 1 ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Wajib Ganti PW</span>' : ''}`}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                                        ${Number(r.is_archived) === 1 ? `
                                            <button type="button" class="usr-restore-btn px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold" data-id="${r.id}">Pulihkan</button>
                                        ` : `
                                            <button type="button" class="usr-edit-btn px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-sky-100 text-slate-800 font-semibold" data-id="${r.id}">Edit</button>
                                            <button type="button" class="usr-pw-btn px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-800 font-bold" data-id="${r.id}">Reset PW</button>
                                            ${!isSelf ? `
                                                <button type="button" class="usr-toggle-btn px-2.5 py-1.5 rounded-lg ${Number(r.is_active) === 1 ? 'bg-slate-100 hover:bg-slate-200 text-slate-700' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700'} font-semibold" data-id="${r.id}" data-active="${r.is_active}">
                                                    ${Number(r.is_active) === 1 ? 'Nonaktifkan' : 'Aktifkan'}
                                                </button>
                                                <button type="button" class="usr-del-btn px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold" data-id="${r.id}">Hapus</button>
                                            ` : ''}
                                        `}
                                    </td>
                                </tr>`;
                            }).join('') : `<tr><td colspan="7" class="px-4 py-8 text-center text-slate-400 font-semibold">Tidak ada akun sesuai filter.</td></tr>`}
                        </tbody>
                    </table>
                </div>
            </div>
        `;

        document.getElementById('uf-apply-btn').addEventListener('click', () => {
            state.userFilters.role = document.getElementById('uf-role').value;
            state.userFilters.status = document.getElementById('uf-status').value;
            state.userFilters.search = document.getElementById('uf-search').value.trim();
            renderCurrentPage();
        });
        document.getElementById('uf-search').addEventListener('keydown', (e) => {
            if (e.key === 'Enter') document.getElementById('uf-apply-btn').click();
        });
        document.getElementById('usr-add-btn').addEventListener('click', () => openUserModal(null));
        document.querySelectorAll('.usr-edit-btn').forEach((b) => {
            b.addEventListener('click', () => {
                const row = state.usersCache.find((x) => Number(x.id) === Number(b.dataset.id));
                if (row) openUserModal(row);
            });
        });
        document.querySelectorAll('.usr-pw-btn').forEach((b) => {
            b.addEventListener('click', () => {
                const row = state.usersCache.find((x) => Number(x.id) === Number(b.dataset.id));
                if (row) openUserResetPwModal(row);
            });
        });
        document.querySelectorAll('.usr-toggle-btn').forEach((b) => {
            b.addEventListener('click', async () => {
                const row = state.usersCache.find((x) => Number(x.id) === Number(b.dataset.id));
                if (!row) return;
                const willEnable = Number(b.dataset.active) === 0;
                const ok = await askConfirm(
                    willEnable ? 'Aktifkan Akun' : 'Nonaktifkan Akun',
                    willEnable
                        ? `Aktifkan kembali akses login untuk ${row.full_name} (${row.username})?`
                        : `Nonaktifkan akses login ${row.full_name} (${row.username})? Histori lead & absensi tetap aman.`,
                    willEnable ? 'Aktifkan' : 'Nonaktifkan',
                    !willEnable
                );
                if (!ok) return;
                try {
                    await api('api/users.php', { method: 'PUT', body: JSON.stringify({ action: 'update', id: row.id, is_active: willEnable ? 1 : 0 }) });
                    toast(willEnable ? `Akun '${row.username}' diaktifkan.` : `Akun '${row.username}' dinonaktifkan sementara.`, willEnable ? 'success' : 'info');
                    renderCurrentPage();
                } catch (err) { toast(err.message, 'error'); }
            });
        });
        document.querySelectorAll('.usr-del-btn').forEach((b) => {
            b.addEventListener('click', () => {
                const row = state.usersCache.find((x) => Number(x.id) === Number(b.dataset.id));
                if (!row) return;
                document.getElementById('urs-id').value = String(row.id);
                document.getElementById('urs-sub').textContent = `${row.full_name} (${row.username}) — Role: ${row.role.toUpperCase()}`;
                document.getElementById('urs-reason').value = '';
                document.getElementById('user-resign-modal').classList.remove('hidden');
            });
        });
        document.querySelectorAll('.usr-restore-btn').forEach((b) => {
            b.addEventListener('click', async () => {
                const row = state.usersCache.find((x) => Number(x.id) === Number(b.dataset.id));
                if (!row) return;
                const ok = await askConfirm('Pulihkan Akun', `Pulihkan akun ${row.full_name} (${row.username}) kembali ke daftar aktif?`, 'Pulihkan');
                if (!ok) return;
                try {
                    await api('api/users.php', { method: 'PUT', body: JSON.stringify({ action: 'restore', id: row.id }) });
                    toast(`Akun '${row.username}' dipulihkan.`, 'success');
                    renderCurrentPage();
                } catch (err) { toast(err.message, 'error'); }
            });
        });
    }

    /* ==================== SYNC GSHEET & IMPORT EXCEL LEADS ==================== */
    let leadSyncStaffCache = [];
    let leadSyncDefaultUrl = '';
    let leadImportRowsCache = [];

    async function openLeadSyncModal() {
        leadImportRowsCache = [];
        const prevBox = document.getElementById('ls-file-preview');
        const fileIn = document.getElementById('ls-file');
        if (prevBox) prevBox.classList.add('hidden');
        if (fileIn) fileIn.value = '';
        try {
            const res = await api('api/leads_sync.php');
            leadSyncStaffCache = res.data.staff || [];
            leadSyncDefaultUrl = res.data.default_gsheet_ref || '';
            const agSel = document.getElementById('ls-agent');
            agSel.innerHTML = leadSyncStaffCache.map((s) => `<option value="${s.id}">${esc(s.full_name)} (${esc(s.username)})</option>`).join('');
            const syncUrlField = () => {
                const found = leadSyncStaffCache.find((x) => String(x.id) === String(agSel.value));
                document.getElementById('ls-url').value = (found && found.gsheet_url) ? found.gsheet_url : '';
            };
            agSel.onchange = syncUrlField;
            syncUrlField();
            const twoWay = Boolean(res.data.two_way_enabled);
            const isAdmin = state.user && state.user.role === 'admin';
            const syncAllBtn = document.getElementById('ls-sync-all-btn');
            const syncAllBox = document.getElementById('ls-sync-all-progress');
            const pushBtn = document.getElementById('ls-push-url-btn');
            const fixTypoBtn = document.getElementById('ls-fix-typo-btn');
            const twoWayBox = document.getElementById('ls-two-way-status');
            if (syncAllBox) { syncAllBox.classList.add('hidden'); syncAllBox.innerHTML = ''; }
            if (syncAllBtn) {
                const linkedCount = leadSyncStaffCache.filter((s) => s.gsheet_url).length;
                syncAllBtn.classList.toggle('hidden', !isAdmin || linkedCount === 0);
                syncAllBtn.textContent = `Sync Semua Staff Aktif (${linkedCount})`;
            }
            if (pushBtn) pushBtn.classList.toggle('hidden', !twoWay);
            if (fixTypoBtn) fixTypoBtn.classList.toggle('hidden', !isAdmin);
            if (twoWayBox) {
                twoWayBox.innerHTML = twoWay
                    ? '<span class="text-emerald-700 font-bold">Private Bridge &amp; Sync 2-Arah AKTIF:</span> Google Sheet boleh tetap <b>Dibatasi (Private)</b> &mdash; tarik &amp; push otomatis berjalan aman lewat secret token.'
                    : '<span class="text-amber-700 font-bold">Private Bridge Belum Aktif:</span> Pasang 1 Apps Script sesuai <code>GSHEET_TWO_WAY_SYNC_SETUP.md</code> agar kedua Google Sheet tetap <b>Dibatasi (Private)</b> namun tetap bisa sync otomatis 1 klik (tanpa buka publik).';
            }
            document.getElementById('lead-sync-modal').classList.remove('hidden');
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    /* ==================== GLOBAL EVENT BINDINGS ==================== */
    window.__awDemoSwitch = async function (username) {
        try {
            const res = await api('api/auth.php', {
                method: 'POST',
                body: JSON.stringify({ action: 'demo_switch', username }),
            });
            state.user = res.data.user;
            state.csrf = res.data.csrf_token;
            syncAuthChrome();
            setActivePage('overview');
            toast(`Demo switch ke ${state.user.full_name}`, 'info');
        } catch (err) {
            toast(err.message, 'error');
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        // Sinkron ulang token CSRF saat kembali dari bfcache atau tab background
        window.addEventListener('pageshow', (ev) => {
            if (ev.persisted) refreshCsrfToken().catch(() => {});
        });
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                refreshCsrfToken().catch(() => {});
            }
        });

        const loginForm = document.getElementById('login-form');
        if (loginForm) {
            loginForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const errBox = document.getElementById('login-error');
                const submitBtn = document.getElementById('login-submit-btn');
                const pwEl = document.getElementById('login-password');
                errBox.classList.add('hidden');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Memproses login...';
                }
                try {
                    // Selalu ambil CSRF terbaru agar tab lama / multi-tab / sesi baru tidak pernah gagal CSRF
                    await refreshCsrfToken().catch(() => {});
                    const res = await api('api/auth.php', {
                        method: 'POST',
                        body: JSON.stringify({
                            action: 'login',
                            username: document.getElementById('login-username').value.trim(),
                            password: pwEl.value,
                            csrf_token: state.csrf,
                            client_device: collectClientDeviceInfo(),
                        }),
                    });
                    pwEl.value = '';
                    state.user = res.data.user;
                    state.csrf = res.data.csrf_token;
                    if (!state.user.can_access_command_center && state.user.can_access_legacy_portal) {
                        window.location.href = 'legacy_portal.php';
                        return;
                    }
                    syncAuthChrome();
                    setActivePage('overview');
                    if (res.data.attendance_today) {
                        toast(`Absensi otomatis: ${res.data.attendance_today.status} (${res.data.attendance_today.schedule_label})`, 'success');
                    } else if (res.data.attendance_blocked_device) {
                        toast(res.data.attendance_block_reason || 'Login berhasil dari HP/Tablet. Absensi hanya berlaku melalui Laptop / PC.', 'warning');
                    }
                } catch (err) {
                    errBox.textContent = err.message;
                    errBox.classList.remove('hidden');
                } finally {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Masuk ke Command Center';
                    }
                }
            });
        }

        document.querySelectorAll('.nav-item').forEach((btn) => {
            btn.addEventListener('click', () => setActivePage(btn.dataset.page));
        });

        const mobBtn = document.getElementById('mobile-menu-btn');
        const bd = document.getElementById('sidebar-backdrop');
        if (mobBtn) {
            mobBtn.addEventListener('click', () => {
                document.getElementById('sidebar').classList.remove('-translate-x-full');
                bd.classList.remove('hidden');
            });
        }
        if (bd) bd.addEventListener('click', closeMobileSidebar);

        const logoutBtn = document.getElementById('logout-btn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', async () => {
                const ok = await askConfirm('Logout Sesi', 'Apakah Anda yakin ingin keluar dari Command Center?', 'Ya, Logout');
                if (!ok) return;
                try {
                    const r = await api('api/auth.php', { method: 'POST', body: JSON.stringify({ action: 'logout' }) });
                    state.csrf = r.data.csrf_token || state.csrf;
                    state.user = null;
                    const pwEl = document.getElementById('login-password');
                    if (pwEl) pwEl.value = '';
                    syncAuthChrome();
                } catch (err) {
                    window.location.href = 'index.php?logout=1';
                }
            });
        }

        const pwBtn = document.getElementById('open-pw-modal-btn');
        if (pwBtn) pwBtn.addEventListener('click', () => openPasswordModal(false));
        const pwCancel = document.getElementById('pw-cancel-btn');
        if (pwCancel) pwCancel.addEventListener('click', () => window.__closeModal('password-modal'));

        const pwForm = document.getElementById('password-form');
        if (pwForm) {
            pwForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                try {
                    const res = await api('api/auth.php', {
                        method: 'POST',
                        body: JSON.stringify({
                            action: 'change_password',
                            current_password: document.getElementById('pw-current').value,
                            new_password: document.getElementById('pw-new').value,
                            confirm_password: document.getElementById('pw-confirm').value,
                        }),
                    });
                    state.user = res.data.user;
                    window.__closeModal('password-modal');
                    pwForm.reset();
                    toast('Password berhasil diperbarui!', 'success');
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        }

        const leadEditForm = document.getElementById('lead-edit-form');
        if (leadEditForm) {
            leadEditForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                try {
                    await api('api/leads.php', {
                        method: 'PUT',
                        body: JSON.stringify({
                            id: Number(document.getElementById('edit-lead-id').value),
                            customer_name: document.getElementById('edit-lead-name').value.trim(),
                            phone: normalizePhoneClient(document.getElementById('edit-lead-phone').value),
                            coords: extractCoordsClient(document.getElementById('edit-lead-coords').value),
                            alamat_lengkap: document.getElementById('edit-lead-alamat').value.trim(),
                            remarks: document.getElementById('edit-lead-remarks').value,
                            sub_reason: document.getElementById('edit-lead-sub').value,
                            fu_datetime: document.getElementById('edit-lead-fu').value,
                            notes: document.getElementById('edit-lead-notes').value.trim(),
                            tms_status: document.getElementById('edit-lead-tms').value,
                        }),
                    });
                    window.__closeModal('lead-edit-modal');
                    toast('Lead Data diperbarui — silakan kroscek ulang status Input TMS.', 'success');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        }

        const attForm = document.getElementById('att-edit-form');
        if (attForm) {
            attForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                try {
                    await api('api/attendance.php', {
                        method: 'PUT',
                        body: JSON.stringify({
                            user_id: Number(document.getElementById('att-edit-uid').value),
                            work_date: document.getElementById('att-edit-date').value,
                            status: document.getElementById('att-edit-status').value,
                            notes: document.getElementById('att-edit-notes').value.trim(),
                        }),
                    });
                    window.__closeModal('att-edit-modal');
                    toast('Absensi diperbarui.', 'success');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        }

        const tgSendBtn = document.getElementById('tg-send-now-btn');
        if (tgSendBtn) {
            tgSendBtn.addEventListener('click', async () => {
                const ok = await askConfirm('Kirim ke Telegram', 'Kirim rekap harian sekarang ke grup Telegram NoticeTelesalesBOT?', 'Kirim Sekarang');
                if (!ok) return;
                try {
                    const ov = document.getElementById('tg-chat-override').value.trim();
                    const payload = { period_month: state.filters.month, date: BOOT.today_wib };
                    if (ov) payload.chat_id_override = ov;
                    await api('api/telegram_notify.php', { method: 'POST', body: JSON.stringify(payload) });
                    window.__closeModal('tg-preview-modal');
                    toast('Rekap berhasil dikirim ke Telegram!', 'success');
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        }

        // Bindings Modal Kelola Akun (Menu 8 Admin)
        const umRole = document.getElementById('um-role');
        if (umRole) umRole.addEventListener('change', toggleStaffFieldsInUserModal);
        const umLevel = document.getElementById('um-target-level');
        if (umLevel) {
            umLevel.addEventListener('change', () => {
                const def = TARGET_LEVEL_DEFAULTS[umLevel.value] || TARGET_LEVEL_DEFAULTS['SENIOR'];
                document.getElementById('um-target-reg').value = def.reg;
                document.getElementById('um-target-yr').value = def.yr;
            });
        }
        const umPwGen = document.getElementById('um-pw-gen');
        if (umPwGen) {
            umPwGen.addEventListener('click', () => {
                const pw = generateStrongPassword(12);
                const p1 = document.getElementById('um-password');
                const p2 = document.getElementById('um-password-confirm');
                p1.value = pw;
                p2.value = pw;
                p1.type = 'text';
                p2.type = 'text';
                document.getElementById('um-pw-toggle').textContent = 'Sembunyikan';
            });
        }
        const umPwToggle = document.getElementById('um-pw-toggle');
        if (umPwToggle) {
            umPwToggle.addEventListener('click', () => {
                const p1 = document.getElementById('um-password');
                const p2 = document.getElementById('um-password-confirm');
                const show = p1.type === 'password';
                p1.type = show ? 'text' : 'password';
                p2.type = show ? 'text' : 'password';
                umPwToggle.textContent = show ? 'Sembunyikan' : 'Lihat';
            });
        }
        const upwGen = document.getElementById('upw-gen');
        if (upwGen) {
            upwGen.addEventListener('click', () => {
                const pw = generateStrongPassword(12);
                const p1 = document.getElementById('upw-new');
                const p2 = document.getElementById('upw-confirm');
                p1.value = pw;
                p2.value = pw;
                p1.type = 'text';
                p2.type = 'text';
                document.getElementById('upw-toggle').textContent = 'Sembunyikan';
            });
        }
        const upwToggle = document.getElementById('upw-toggle');
        if (upwToggle) {
            upwToggle.addEventListener('click', () => {
                const p1 = document.getElementById('upw-new');
                const p2 = document.getElementById('upw-confirm');
                const show = p1.type === 'password';
                p1.type = show ? 'text' : 'password';
                p2.type = show ? 'text' : 'password';
                upwToggle.textContent = show ? 'Sembunyikan' : 'Lihat';
            });
        }
        const ucredCopy = document.getElementById('ucred-copy-btn');
        if (ucredCopy) {
            ucredCopy.addEventListener('click', async () => {
                const txt = document.getElementById('ucred-text').textContent || '';
                try {
                    await navigator.clipboard.writeText(txt);
                    toast('Kredensial disalin ke clipboard!', 'success');
                } catch (_) {
                    toast('Silakan blok teks lalu tekan Ctrl+C.', 'info');
                }
            });
        }

        const umForm = document.getElementById('user-manage-form');
        if (umForm) {
            umForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const id = Number(document.getElementById('um-id').value || 0);
                const role = document.getElementById('um-role').value;
                const payload = {
                    full_name: document.getElementById('um-fullname').value.trim(),
                    role,
                    initials: document.getElementById('um-initials').value.trim().toUpperCase(),
                    leader_scope: document.getElementById('um-leader').value.trim(),
                    agent_key: document.getElementById('um-agent-key').value.trim().toUpperCase(),
                    is_active: document.getElementById('um-active').checked ? 1 : 0,
                    must_change_password: document.getElementById('um-must-change').checked ? 1 : 0,
                    gsheet_url: document.getElementById('um-gsheet-url') ? document.getElementById('um-gsheet-url').value.trim() : '',
                    period_month: state.filters.month,
                };
                if (role === 'staff') {
                    payload.target_level = document.getElementById('um-target-level').value;
                    payload.target_reguler = Number(document.getElementById('um-target-reg').value || 0);
                    payload.target_yearly = Number(document.getElementById('um-target-yr').value || 0);
                }
                try {
                    if (id > 0) {
                        payload.action = 'update';
                        payload.id = id;
                        await api('api/users.php', { method: 'PUT', body: JSON.stringify(payload) });
                        window.__closeModal('user-form-modal');
                        toast('Akun berhasil diperbarui.', 'success');
                        renderCurrentPage();
                    } else {
                        const pw = document.getElementById('um-password').value;
                        payload.username = document.getElementById('um-username').value.trim().toLowerCase();
                        payload.password = pw;
                        payload.password_confirm = document.getElementById('um-password-confirm').value;
                        const r = await api('api/users.php', { method: 'POST', body: JSON.stringify(payload) });
                        window.__closeModal('user-form-modal');
                        toast(`Akun '${r.data.username}' berhasil dibuat!`, 'success');
                        showCredentialsModal(r.data.username, r.data.full_name, r.data.role, pw, 'Akun Baru');
                        renderCurrentPage();
                    }
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        }

        const upwForm = document.getElementById('user-pw-form');
        if (upwForm) {
            upwForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const id = Number(document.getElementById('upw-id').value || 0);
                const username = document.getElementById('upw-username').value;
                const newPw = document.getElementById('upw-new').value;
                try {
                    await api('api/users.php', {
                        method: 'PUT',
                        body: JSON.stringify({
                            action: 'reset_password',
                            id,
                            new_password: newPw,
                            confirm_password: document.getElementById('upw-confirm').value,
                            must_change_password: document.getElementById('upw-must-change').checked ? 1 : 0,
                        }),
                    });
                    const row = state.usersCache.find((x) => Number(x.id) === id);
                    window.__closeModal('user-pw-modal');
                    toast(`Password '${username}' berhasil direset.`, 'success');
                    showCredentialsModal(username, row ? row.full_name : username, row ? row.role : '', newPw, 'Reset Password');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        }

        const ursForm = document.getElementById('user-resign-form');
        if (ursForm) {
            ursForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const id = Number(document.getElementById('urs-id').value || 0);
                const reason = document.getElementById('urs-reason').value.trim() || 'Resign';
                try {
                    const r = await api('api/users.php', {
                        method: 'DELETE',
                        body: JSON.stringify({ id, mode: 'archive', reason }),
                    });
                    window.__closeModal('user-resign-modal');
                    toast(r.message || 'Akun dipindahkan ke Arsip / Resign.', 'info');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                }
            });
        }

        // Bindings Modal Sync GSheet / Import Excel Lead Data (Menu 3)
        const lsUseDef = document.getElementById('ls-use-default-btn');
        if (lsUseDef) {
            lsUseDef.addEventListener('click', () => {
                document.getElementById('ls-url').value = leadSyncDefaultUrl || 'https://docs.google.com/spreadsheets/d/1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM/edit?gid=1865401427#gid=1865401427';
            });
        }
        const lsSaveUrl = document.getElementById('ls-save-url-btn');
        if (lsSaveUrl) {
            lsSaveUrl.addEventListener('click', async () => {
                const agentId = Number(document.getElementById('ls-agent').value || 0);
                const gsheetUrl = document.getElementById('ls-url').value.trim();
                try {
                    const r = await api('api/leads_sync.php', { method: 'POST', body: JSON.stringify({ action: 'save_url', agent_id: agentId, gsheet_url: gsheetUrl }) });
                    const stRow = leadSyncStaffCache.find((x) => Number(x.id) === agentId);
                    if (stRow) stRow.gsheet_url = gsheetUrl;
                    toast(r.message || 'Link GSheet disimpan.', 'success');
                } catch (err) { toast(err.message, 'error'); }
            });
        }
        const lsSyncAll = document.getElementById('ls-sync-all-btn');
        if (lsSyncAll) {
            lsSyncAll.addEventListener('click', async () => {
                const targets = leadSyncStaffCache.filter((s) => s.gsheet_url);
                if (!targets.length) {
                    toast('Belum ada staff aktif yang memiliki link Google Sheet.', 'error');
                    return;
                }
                const box = document.getElementById('ls-sync-all-progress');
                const btnSingle = document.getElementById('ls-sync-url-btn');
                lsSyncAll.disabled = true;
                if (btnSingle) btnSingle.disabled = true;
                box.classList.remove('hidden');
                box.innerHTML = `<div class="font-bold text-sky-900">Memulai sync berurutan untuk ${targets.length} staff aktif...</div>`;
                let totAdd = 0, totUpd = 0, totUnch = 0, totSkip = 0, totErr = 0;
                for (let i = 0; i < targets.length; i++) {
                    const st = targets[i];
                    lsSyncAll.textContent = `Sync ${i + 1}/${targets.length}...`;
                    const line = document.createElement('div');
                    line.className = 'text-slate-600';
                    line.textContent = `[${i + 1}/${targets.length}] ${st.full_name}: menarik data...`;
                    box.appendChild(line);
                    box.scrollTop = box.scrollHeight;
                    try {
                        const r = await api('api/leads_sync.php', {
                            method: 'POST',
                            body: JSON.stringify({ action: 'sync_url', agent_id: Number(st.id), gsheet_url: st.gsheet_url }),
                        });
                        const d = r.data || {};
                        totAdd += Number(d.added || 0);
                        totUpd += Number(d.updated || 0);
                        totUnch += Number(d.unchanged || 0);
                        totSkip += Number(d.skipped || 0);
                        line.className = 'text-emerald-700';
                        line.textContent = `[${i + 1}/${targets.length}] ${st.full_name}: +${d.added || 0} baru, ${d.updated || 0} update, ${d.unchanged || 0} tetap, ${d.skipped || 0} dilewati`;
                    } catch (err) {
                        totErr++;
                        line.className = 'text-rose-700';
                        line.textContent = `[${i + 1}/${targets.length}] ${st.full_name}: GAGAL (${err.message})`;
                    }
                    box.scrollTop = box.scrollHeight;
                }
                const sumLine = document.createElement('div');
                sumLine.className = 'pt-1.5 mt-1 border-t border-slate-200 font-extrabold ' + (totErr ? 'text-amber-800' : 'text-emerald-800');
                sumLine.textContent = `SELESAI: +${totAdd} baru, ${totUpd} update, ${totUnch} tetap, ${totSkip} dilewati` + (totErr ? `, ${totErr} gagal` : '');
                box.appendChild(sumLine);
                box.scrollTop = box.scrollHeight;
                toast(`Sync semua staff selesai: +${totAdd} baru, ${totUpd} update, ${totUnch} tetap.`, totErr ? 'info' : 'success');
                lsSyncAll.disabled = false;
                lsSyncAll.textContent = `Sync Semua Staff Aktif (${targets.length})`;
                if (btnSingle) btnSingle.disabled = false;
                renderCurrentPage();
            });
        }
        const lsPushUrl = document.getElementById('ls-push-url-btn');
        if (lsPushUrl) {
            lsPushUrl.addEventListener('click', async () => {
                const agentId = Number(document.getElementById('ls-agent').value || 0);
                lsPushUrl.disabled = true;
                lsPushUrl.textContent = 'Mengirim ke GSheet...';
                try {
                    const r = await api('api/leads_sync.php', { method: 'POST', body: JSON.stringify({ action: 'push_url', agent_id: agentId }) });
                    toast(r.message || 'Push ke Google Sheet selesai!', 'success');
                } catch (err) {
                    toast(err.message, 'error');
                } finally {
                    lsPushUrl.disabled = false;
                    lsPushUrl.textContent = 'Push Sistem → GSheet';
                }
            });
        }
        const lsFixTypo = document.getElementById('ls-fix-typo-btn');
        if (lsFixTypo) {
            lsFixTypo.addEventListener('click', async () => {
                const ok = await askConfirm('Rapikan Typo Tahun', 'Perbaiki tanggal typo hasil audit (0206-07-28, 1026-10-28, 2027-07-27, 0202-*) menjadi tahun 2026 di database?', 'Rapikan Sekarang');
                if (!ok) return;
                lsFixTypo.disabled = true;
                try {
                    const r = await api('api/leads_sync.php', { method: 'POST', body: JSON.stringify({ action: 'fix_typo_dates' }) });
                    toast(r.message || 'Typo tanggal berhasil dirapikan.', 'success');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                } finally {
                    lsFixTypo.disabled = false;
                }
            });
        }
        const lsSyncUrl = document.getElementById('ls-sync-url-btn');
        if (lsSyncUrl) {
            lsSyncUrl.addEventListener('click', async () => {
                const agentId = Number(document.getElementById('ls-agent').value || 0);
                const gsheetUrl = document.getElementById('ls-url').value.trim();
                lsSyncUrl.disabled = true;
                lsSyncUrl.textContent = 'Menarik data...';
                try {
                    const r = await api('api/leads_sync.php', { method: 'POST', body: JSON.stringify({ action: 'sync_url', agent_id: agentId, gsheet_url: gsheetUrl }) });
                    toast(r.message || 'Sync GSheet selesai!', 'success');
                    window.__closeModal('lead-sync-modal');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                } finally {
                    lsSyncUrl.disabled = false;
                    lsSyncUrl.textContent = 'Tarik & Sync dari GSheet';
                }
            });
        }
        const lsFile = document.getElementById('ls-file');
        if (lsFile) {
            lsFile.addEventListener('change', async (e) => {
                const f = e.target.files && e.target.files[0];
                if (!f) return;
                if (typeof XLSX === 'undefined') {
                    toast('Library SheetJS belum termuat.', 'error');
                    return;
                }
                try {
                    const buf = await f.arrayBuffer();
                    const wb = XLSX.read(buf, { type: 'array' });
                    const ws = wb.Sheets[wb.SheetNames[0]];
                    const rows = XLSX.utils.sheet_to_json(ws, { defval: '', raw: false });
                    leadImportRowsCache = rows.filter((r) => Object.values(r).some((v) => String(v || '').trim() !== ''));
                    document.getElementById('ls-file-summary').textContent = `File "${f.name}" — ${leadImportRowsCache.length} baris siap di-import dari sheet "${wb.SheetNames[0]}".`;
                    document.getElementById('ls-import-progress').textContent = '';
                    document.getElementById('ls-file-preview').classList.remove('hidden');
                } catch (err) {
                    toast('Gagal membaca file Excel/CSV: ' + err.message, 'error');
                }
            });
        }
        const lsImportGo = document.getElementById('ls-import-go-btn');
        if (lsImportGo) {
            lsImportGo.addEventListener('click', async () => {
                if (!leadImportRowsCache.length) return;
                const agentId = Number(document.getElementById('ls-agent').value || 0);
                const prog = document.getElementById('ls-import-progress');
                const chunkSize = 200;
                let totAdd = 0, totUpd = 0, totSkip = 0;
                lsImportGo.disabled = true;
                try {
                    for (let i = 0; i < leadImportRowsCache.length; i += chunkSize) {
                        const chunk = leadImportRowsCache.slice(i, i + chunkSize);
                        prog.textContent = `Mengirim ${Math.min(i + chunkSize, leadImportRowsCache.length)} / ${leadImportRowsCache.length}...`;
                        const r = await api('api/leads_sync.php', {
                            method: 'POST',
                            body: JSON.stringify({ action: 'import_chunk', agent_id: agentId, rows: chunk }),
                        });
                        totAdd += r.data.added || 0;
                        totUpd += r.data.updated || 0;
                        totSkip += r.data.skipped || 0;
                    }
                    toast(`Import selesai! +${totAdd} baru, ${totUpd} update, ${totSkip} dilewati.`, 'success');
                    window.__closeModal('lead-sync-modal');
                    renderCurrentPage();
                } catch (err) {
                    toast(err.message, 'error');
                } finally {
                    lsImportGo.disabled = false;
                }
            });
        }

        syncAuthChrome();
        if (state.user) {
            setActivePage('overview');
        }
    });
})();
