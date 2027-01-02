/**
 * ALPHA WOLF SQUAD — Google Apps Script Private Bridge & Two-Way Sync (System <-> Google Sheet)
 * Memungkinkan Google Sheet tetap 100% DIBATASI / PRIVATE (tanpa "Siapa saja yang memiliki link"!),
 * namun tetap bisa dibaca & ditulis secara aman oleh https://laporantelesalesoxygen.my.id.
 *
 * Tempel file ini ke Google Sheet UTAMA (1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM):
 *   Ekstensi -> Apps Script -> Code.gs
 *
 * Script Properties wajib diisi (Setelan Project / Project Settings -> Script Properties):
 *   ALFA_API_URL           = https://laporantelesalesoxygen.my.id/api/gsheet_webhook.php
 *   ALFA_SYNC_SECRET       = <secret acak minimal 24 karakter, SAMA dengan GSHEET_WEBHOOK_SECRET di secrets.php>
 *   ALFA_ALLOWED_SHEET_IDS = (opsional) daftar ID spreadsheet tambahan dipisah koma
 *
 * Deploy sebagai Web App:
 *   Jalankan sebagai (Execute as) : Saya (Me)
 *   Yang memiliki akses           : Siapa saja (Anyone)
 *   (Google Sheet tetap Dibatasi/Private! Tanpa secret yang cocok, Web App menolak semua request.)
 *
 * Lalu salin URL /exec ke GSHEET_WEBHOOK_URL di /home/laporant/alfa_wolf_private/config/secrets.php
 *
 * Catatan anti-loop:
 *   Saat sistem PHP memanggil doPost() dan mengubah sel lewat script, Google Sheets
 *   TIDAK memicu installable onEdit trigger, sehingga tidak pernah terjadi infinite loop!
 */

const IGNORED_TAB_PREFIXES = ['REKAP', 'AUDIT', 'LAPORAN', 'DASHBOARD'];

// Daftar whitelist spreadsheet private yang boleh dibaca/tulis oleh aplikasi ALPHA WOLF SQUAD.
const DEFAULT_ALLOWED_SHEET_IDS = [
  '1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM', // Master Input Lead Qiscus + Rekap Remarks 1 Bulan
  '102cJ8iQZDEkAkbmfW6nPG8IWpYtPOPpLCjVMspLQd-Y', // DATA_RAPIH_WA_ADS_KANTOR
];

function getSyncConfig_() {
  const props = PropertiesService.getScriptProperties();
  const extraRaw = (props.getProperty('ALFA_ALLOWED_SHEET_IDS') || '').trim();
  const extras = extraRaw
    ? extraRaw.split(',').map((s) => s.trim()).filter((s) => /^[A-Za-z0-9_-]{20,}$/.test(s))
    : [];
  const activeId = SpreadsheetApp.getActiveSpreadsheet().getId();
  const allowedSet = {};
  allowedSet[activeId] = true;
  DEFAULT_ALLOWED_SHEET_IDS.forEach((id) => { allowedSet[id] = true; });
  extras.forEach((id) => { allowedSet[id] = true; });

  return {
    apiUrl: (props.getProperty('ALFA_API_URL') || '').trim(),
    secret: (props.getProperty('ALFA_SYNC_SECRET') || '').trim(),
    activeId: activeId,
    allowedIds: Object.keys(allowedSet),
  };
}

function timingSafeEq_(a, b) {
  a = String(a || '');
  b = String(b || '');
  if (a.length !== b.length) return false;
  let diff = 0;
  for (let i = 0; i < a.length; i++) {
    diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
  }
  return diff === 0;
}

function jsonOut_(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function openAllowedSpreadsheet_(requestedId, cfg) {
  const targetId = String(requestedId || '').trim() || cfg.activeId;
  if (cfg.allowedIds.indexOf(targetId) < 0) {
    throw new Error('Spreadsheet ID tidak masuk whitelist ALPHA WOLF SQUAD.');
  }
  if (targetId === cfg.activeId) {
    return SpreadsheetApp.getActiveSpreadsheet();
  }
  return SpreadsheetApp.openById(targetId);
}

function rowsToCsv_(values) {
  const lines = [];
  for (let i = 0; i < values.length; i++) {
    const row = values[i];
    const cells = [];
    for (let j = 0; j < row.length; j++) {
      const s = row[j] === null || row[j] === undefined ? '' : String(row[j]);
      if (s.indexOf('"') >= 0 || s.indexOf(',') >= 0 || s.indexOf('\n') >= 0 || s.indexOf('\r') >= 0) {
        cells.push('"' + s.replace(/"/g, '""') + '"');
      } else {
        cells.push(s);
      }
    }
    lines.push(cells.join(','));
  }
  return lines.join('\r\n');
}

function normPhone_(raw) {
  let d = String(raw || '').replace(/\D+/g, '');
  if (!d) return '';
  if (d.indexOf('0062') === 0) d = '62' + d.slice(4);
  else if (d.indexOf('0') === 0) d = '62' + d.slice(1);
  else if (d.indexOf('8') === 0) d = '62' + d;
  return /^628\d{7,12}$/.test(d) ? d : '';
}

function normDateStr_(val) {
  if (val instanceof Date && !isNaN(val.getTime())) {
    const y = val.getFullYear();
    const m = String(val.getMonth() + 1).padStart(2, '0');
    const d = String(val.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }
  const s = String(val || '').trim();
  const m1 = s.match(/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/);
  if (m1) return `${m1[1]}-${m1[2].padStart(2, '0')}-${m1[3].padStart(2, '0')}`;
  const m2 = s.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/);
  if (m2) return `${m2[3]}-${m2[2].padStart(2, '0')}-${m2[1].padStart(2, '0')}`;
  return s;
}

function findSheetByGid_(ss, gid) {
  const target = String(gid || '').replace(/\D+/g, '');
  const sheets = ss.getSheets();
  if (!target) return sheets.length > 0 ? sheets[0] : null;
  for (let i = 0; i < sheets.length; i++) {
    if (String(sheets[i].getSheetId()) === target) return sheets[i];
  }
  return null;
}

function getHeaderMap_(sheet) {
  const lastCol = Math.max(sheet.getLastColumn(), 9);
  const hdr = sheet.getRange(1, 1, 1, lastCol).getValues()[0];
  const map = {};
  for (let i = 0; i < hdr.length; i++) {
    const key = String(hdr[i] || '').trim().toUpperCase().replace(/[^A-Z0-9]+/g, ' ');
    if (key) map[key] = i;
  }
  return {
    width: lastCol,
    no: map['NO'] !== undefined ? map['NO'] : 0,
    tanggal: map['TANGGAL'] !== undefined ? map['TANGGAL'] : -1,
    nama: map['NAMA'] !== undefined ? map['NAMA'] : -1,
    hp: map['NO HP'] !== undefined ? map['NO HP'] : -1,
    alamat: map['ALAMAT'] !== undefined ? map['ALAMAT'] : -1,
    tikor: map['TIKOR'] !== undefined ? map['TIKOR'] : -1,
    remarks: map['REMARKS'] !== undefined ? map['REMARKS'] : -1,
    notes: map['NOTES'] !== undefined ? map['NOTES'] : -1,
    tms: map['INPUT TMS'] !== undefined ? map['INPUT TMS'] : -1,
  };
}

function isIgnoredTab_(name) {
  const up = String(name || '').trim().toUpperCase();
  return IGNORED_TAB_PREFIXES.some((p) => up.indexOf(p) === 0);
}

/**
 * Inbound dari System PHP -> Private Google Sheet Bridge (Read & Write)
 */
function doPost(e) {
  try {
    const cfg = getSyncConfig_();
    if (!cfg.secret || cfg.secret.length < 16) {
      return jsonOut_({ ok: false, message: 'ALFA_SYNC_SECRET belum diatur di Script Properties.' });
    }
    const body = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    if (!timingSafeEq_(cfg.secret, body.secret || '')) {
      return jsonOut_({ ok: false, message: 'Secret tidak valid.' });
    }

    const action = String(body.action || '').toLowerCase();
    if (action === 'ping') {
      return jsonOut_({
        ok: true,
        data: { private_read: true, allowed_sheets: cfg.allowedIds.length },
        message: 'Private Bridge ALPHA WOLF SQUAD aktif.',
      });
    }

    const ss = openAllowedSpreadsheet_(body.spreadsheet_id, cfg);
    const sheet = findSheetByGid_(ss, body.gid);
    if (!sheet) {
      return jsonOut_({ ok: false, message: 'Tab dengan gid=' + body.gid + ' tidak ditemukan pada spreadsheet tersebut.' });
    }

    // Baca CSV langsung dari Google Sheet PRIVATE (Dibatasi) tanpa membuka akses publik!
    if (action === 'read_csv') {
      const displayVals = sheet.getDataRange().getDisplayValues();
      const csv = rowsToCsv_(displayVals);
      return jsonOut_({
        ok: true,
        data: {
          csv: csv,
          sheet_name: sheet.getName(),
          spreadsheet_id: ss.getId(),
          gid: String(sheet.getSheetId()),
          rows: displayVals.length,
        },
        message: 'Tab ' + sheet.getName() + ' terbaca aman via Private Bridge.',
      });
    }

    const cols = getHeaderMap_(sheet);
    if (cols.tanggal < 0 || cols.hp < 0) {
      return jsonOut_({ ok: false, message: 'Kolom TANGGAL atau NO HP tidak ditemukan di tab ' + sheet.getName() });
    }

    const lock = LockService.getScriptLock();
    lock.waitLock(25000);
    try {
      if (action === 'upsert') {
        const res = upsertRowsInSheet_(sheet, cols, [body.row || {}], body.prev_lead_date, body.prev_phone);
        return jsonOut_({ ok: true, data: res, message: 'Baris tersinkron ke tab ' + sheet.getName() });
      }
      if (action === 'upsert_bulk') {
        const res = upsertRowsInSheet_(sheet, cols, body.rows || []);
        return jsonOut_({ ok: true, data: res, message: 'Bulk sync selesai pada tab ' + sheet.getName() });
      }
      if (action === 'delete') {
        const res = deleteRowInSheet_(sheet, cols, body.row || {});
        return jsonOut_({ ok: true, data: res, message: 'Baris dihapus dari tab ' + sheet.getName() });
      }
      return jsonOut_({ ok: false, message: 'Action tidak dikenali: ' + action });
    } finally {
      lock.releaseLock();
    }
  } catch (err) {
    return jsonOut_({ ok: false, message: String(err) });
  }
}

function upsertRowsInSheet_(sheet, cols, incomingRows, prevDate, prevPhone) {
  const lastRow = sheet.getLastRow();
  const data = lastRow >= 2 ? sheet.getRange(2, 1, lastRow - 1, cols.width).getValues() : [];
  const indexMap = {};
  let maxNo = 0;

  for (let i = 0; i < data.length; i++) {
    const noVal = Number(data[i][cols.no]);
    if (!isNaN(noVal) && noVal > maxNo) maxNo = noVal;
    const dStr = normDateStr_(data[i][cols.tanggal]);
    const pStr = normPhone_(data[i][cols.hp]);
    if (dStr && pStr) indexMap[dStr + '|' + pStr] = i;
  }

  let inserted = 0;
  let updated = 0;
  let unchanged = 0;
  const appends = [];
  let dirtyExisting = false;

  for (let j = 0; j < incomingRows.length; j++) {
    const r = incomingRows[j] || {};
    const dStr = normDateStr_(r.lead_date);
    const pStr = normPhone_(r.phone_normalized);
    if (!dStr || !pStr) continue;

    let idx = indexMap[dStr + '|' + pStr];
    if (idx === undefined && incomingRows.length === 1 && prevDate && prevPhone) {
      const pk = normDateStr_(prevDate) + '|' + normPhone_(prevPhone);
      if (indexMap[pk] !== undefined) idx = indexMap[pk];
    }

    const namaVal = r.customer_name === 'Tanpa Nama' ? '' : String(r.customer_name || '');
    const almVal = r.alamat_lengkap === '-' ? '' : String(r.alamat_lengkap || '');
    const tikorVal = String(r.coords || '');
    const remVal = String(r.remarks || '');
    const notesVal = String(r.notes || '');
    const tmsVal = String(r.tms_status || '');

    if (idx !== undefined) {
      const rowArr = data[idx];
      const same = (
        normDateStr_(rowArr[cols.tanggal]) === dStr &&
        normPhone_(rowArr[cols.hp]) === pStr &&
        (cols.nama < 0 || String(rowArr[cols.nama] || '') === namaVal) &&
        (cols.alamat < 0 || String(rowArr[cols.alamat] || '') === almVal) &&
        (cols.tikor < 0 || String(rowArr[cols.tikor] || '') === tikorVal) &&
        (cols.remarks < 0 || String(rowArr[cols.remarks] || '') === remVal) &&
        (cols.notes < 0 || String(rowArr[cols.notes] || '') === notesVal) &&
        (cols.tms < 0 || String(rowArr[cols.tms] || '') === tmsVal)
      );
      if (same) { unchanged++; continue; }

      rowArr[cols.tanggal] = dStr;
      rowArr[cols.hp] = pStr;
      if (cols.nama >= 0) rowArr[cols.nama] = namaVal;
      if (cols.alamat >= 0) rowArr[cols.alamat] = almVal;
      if (cols.tikor >= 0) rowArr[cols.tikor] = tikorVal;
      if (cols.remarks >= 0) rowArr[cols.remarks] = remVal;
      if (cols.notes >= 0) rowArr[cols.notes] = notesVal;
      if (cols.tms >= 0) rowArr[cols.tms] = tmsVal;
      dirtyExisting = true;
      updated++;
    } else {
      maxNo++;
      const newRow = new Array(cols.width).fill('');
      newRow[cols.no] = maxNo;
      newRow[cols.tanggal] = dStr;
      newRow[cols.hp] = pStr;
      if (cols.nama >= 0) newRow[cols.nama] = namaVal;
      if (cols.alamat >= 0) newRow[cols.alamat] = almVal;
      if (cols.tikor >= 0) newRow[cols.tikor] = tikorVal;
      if (cols.remarks >= 0) newRow[cols.remarks] = remVal;
      if (cols.notes >= 0) newRow[cols.notes] = notesVal;
      if (cols.tms >= 0) newRow[cols.tms] = tmsVal;
      appends.push(newRow);
      inserted++;
    }
  }

  if (dirtyExisting && data.length > 0) {
    sheet.getRange(2, 1, data.length, cols.width).setValues(data);
  }
  if (appends.length > 0) {
    const startRow = Math.max(sheet.getLastRow() + 1, 2);
    sheet.getRange(startRow, 1, appends.length, cols.width).setValues(appends);
  }
  return { inserted, updated, unchanged };
}

function deleteRowInSheet_(sheet, cols, r) {
  const dStr = normDateStr_(r.lead_date);
  const pStr = normPhone_(r.phone_normalized);
  if (!dStr || !pStr || sheet.getLastRow() < 2) return { deleted: 0 };
  const data = sheet.getRange(2, 1, sheet.getLastRow() - 1, cols.width).getValues();
  for (let i = data.length - 1; i >= 0; i--) {
    if (normDateStr_(data[i][cols.tanggal]) === dStr && normPhone_(data[i][cols.hp]) === pStr) {
      sheet.deleteRow(i + 2);
      return { deleted: 1 };
    }
  }
  return { deleted: 0 };
}

/**
 * Outbound dari Google Sheet -> System PHP (Installable Trigger: onEdit)
 */
function onEditHandler(e) {
  if (!e || !e.range) return;
  const sheet = e.range.getSheet();
  if (isIgnoredTab_(sheet.getName())) return;
  const rowNum = e.range.getRow();
  if (rowNum < 2) return;
  const cols = getHeaderMap_(sheet);
  if (cols.tanggal < 0 || cols.hp < 0) return;

  const vals = sheet.getRange(rowNum, 1, 1, cols.width).getValues()[0];
  const phone = normPhone_(vals[cols.hp]);
  if (!phone) return;

  const payloadRow = {
    'TANGGAL': normDateStr_(vals[cols.tanggal]),
    'NAMA': cols.nama >= 0 ? String(vals[cols.nama] || '') : '',
    'NO HP': phone,
    'ALAMAT': cols.alamat >= 0 ? String(vals[cols.alamat] || '') : '',
    'TIKOR': cols.tikor >= 0 ? String(vals[cols.tikor] || '') : '',
    'REMARKS': cols.remarks >= 0 ? String(vals[cols.remarks] || '') : '',
    'NOTES': cols.notes >= 0 ? String(vals[cols.notes] || '') : '',
    'INPUT TMS': cols.tms >= 0 ? String(vals[cols.tms] || '') : '',
  };
  sendToServer_('upsert_rows', sheet.getSheetId(), [payloadRow]);
}

function sendToServer_(action, gid, rows) {
  const cfg = getSyncConfig_();
  if (!cfg.apiUrl || !cfg.secret) {
    throw new Error('ALFA_API_URL / ALFA_SYNC_SECRET belum diatur di Script Properties.');
  }
  const resp = UrlFetchApp.fetch(cfg.apiUrl, {
    method: 'post',
    contentType: 'application/json',
    payload: JSON.stringify({
      secret: cfg.secret,
      action: action,
      gid: String(gid || ''),
      rows: rows || [],
    }),
    muteHttpExceptions: true,
  });
  return JSON.parse(resp.getContentText() || '{}');
}

function onOpen() {
  SpreadsheetApp.getUi()
    .createMenu('ALPHA WOLF SYNC')
    .addItem('1. Test Koneksi ke Server', 'menuPingServer')
    .addItem('2. Kirim Baris Aktif ke Server', 'menuPushActiveRow')
    .addItem('3. Kirim Seluruh Tab Ini ke Server', 'menuPushActiveSheet')
    .addItem('4. Perbaiki Typo Tahun (0206/1026/2027-07-27 -> 2026)', 'menuFixTypoYears')
    .addItem('5. Cek Akses Sheet Private WA Ads', 'menuCheckExtraSheets')
    .addToUi();
}

function menuPingServer() {
  const res = sendToServer_('ping', '', []);
  SpreadsheetApp.getUi().alert(res.ok ? 'TERHUBUNG: ' + res.message : 'GAGAL: ' + res.message);
}

function menuCheckExtraSheets() {
  const cfg = getSyncConfig_();
  const report = [];
  for (let i = 0; i < cfg.allowedIds.length; i++) {
    const id = cfg.allowedIds[i];
    try {
      const ss = id === cfg.activeId ? SpreadsheetApp.getActiveSpreadsheet() : SpreadsheetApp.openById(id);
      report.push('OK: ' + ss.getName() + ' (' + ss.getSheets().length + ' tab)');
    } catch (err) {
      report.push('GAGAL (' + id + '): ' + err);
    }
  }
  SpreadsheetApp.getUi().alert(report.join('\n'));
}

function menuPushActiveRow() {
  const sheet = SpreadsheetApp.getActiveSheet();
  const rowNum = sheet.getActiveCell().getRow();
  if (rowNum < 2 || isIgnoredTab_(sheet.getName())) return;
  const cols = getHeaderMap_(sheet);
  const vals = sheet.getRange(rowNum, 1, 1, cols.width).getValues()[0];
  const rowObj = {
    'TANGGAL': normDateStr_(vals[cols.tanggal]),
    'NAMA': cols.nama >= 0 ? String(vals[cols.nama] || '') : '',
    'NO HP': normPhone_(vals[cols.hp]),
    'ALAMAT': cols.alamat >= 0 ? String(vals[cols.alamat] || '') : '',
    'TIKOR': cols.tikor >= 0 ? String(vals[cols.tikor] || '') : '',
    'REMARKS': cols.remarks >= 0 ? String(vals[cols.remarks] || '') : '',
    'NOTES': cols.notes >= 0 ? String(vals[cols.notes] || '') : '',
    'INPUT TMS': cols.tms >= 0 ? String(vals[cols.tms] || '') : '',
  };
  const res = sendToServer_('upsert_rows', sheet.getSheetId(), [rowObj]);
  SpreadsheetApp.getUi().alert(res.message || JSON.stringify(res));
}

function menuPushActiveSheet() {
  const sheet = SpreadsheetApp.getActiveSheet();
  if (isIgnoredTab_(sheet.getName()) || sheet.getLastRow() < 2) {
    SpreadsheetApp.getUi().alert('Tab ini tidak memiliki data lead staff.');
    return;
  }
  const cols = getHeaderMap_(sheet);
  const vals = sheet.getRange(2, 1, sheet.getLastRow() - 1, cols.width).getValues();
  const batch = [];
  for (let i = 0; i < vals.length; i++) {
    const ph = normPhone_(vals[i][cols.hp]);
    if (!ph) continue;
    batch.push({
      'TANGGAL': normDateStr_(vals[i][cols.tanggal]),
      'NAMA': cols.nama >= 0 ? String(vals[i][cols.nama] || '') : '',
      'NO HP': ph,
      'ALAMAT': cols.alamat >= 0 ? String(vals[i][cols.alamat] || '') : '',
      'TIKOR': cols.tikor >= 0 ? String(vals[i][cols.tikor] || '') : '',
      'REMARKS': cols.remarks >= 0 ? String(vals[i][cols.remarks] || '') : '',
      'NOTES': cols.notes >= 0 ? String(vals[i][cols.notes] || '') : '',
      'INPUT TMS': cols.tms >= 0 ? String(vals[i][cols.tms] || '') : '',
    });
  }
  let totA = 0, totU = 0, totUn = 0;
  for (let k = 0; k < batch.length; k += 200) {
    const res = sendToServer_('upsert_rows', sheet.getSheetId(), batch.slice(k, k + 200));
    if (res && res.data) {
      totA += Number(res.data.inserted || res.data.added || 0);
      totU += Number(res.data.updated || 0);
      totUn += Number(res.data.unchanged || 0);
    }
  }
  SpreadsheetApp.getUi().alert(`Tab ${sheet.getName()} terkirim: +${totA} baru, ${totU} update, ${totUn} tetap.`);
}

function menuFixTypoYears() {
  const ui = SpreadsheetApp.getUi();
  const fixes = {
    '0206-07-28': '2026-07-28',
    '1026-10-28': '2026-10-28',
    '2027-07-27': '2026-07-27',
  };
  const sheets = SpreadsheetApp.getActiveSpreadsheet().getSheets();
  let count = 0;
  for (let s = 0; s < sheets.length; s++) {
    const sh = sheets[s];
    if (isIgnoredTab_(sh.getName()) || sh.getLastRow() < 2) continue;
    const cols = getHeaderMap_(sh);
    if (cols.tanggal < 0) continue;
    const rng = sh.getRange(2, cols.tanggal + 1, sh.getLastRow() - 1, 1);
    const vals = rng.getValues();
    let changed = false;
    for (let i = 0; i < vals.length; i++) {
      const ds = normDateStr_(vals[i][0]);
      if (fixes[ds]) {
        vals[i][0] = fixes[ds];
        changed = true;
        count++;
      } else if (/^0202-\d{2}-\d{2}$/.test(ds)) {
        vals[i][0] = '2026-' + ds.slice(5);
        changed = true;
        count++;
      }
    }
    if (changed) rng.setValues(vals);
  }
  ui.alert(`Selesai! ${count} sel typo tanggal berhasil diperbaiki ke tahun 2026.`);
}
