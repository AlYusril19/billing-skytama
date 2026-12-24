/*
 * Skytama Billing — PWA petugas kolektif (offline-first).
 *
 * Penyimpanan lokal (IndexedDB lewat Dexie, database "skytama-kolektif"):
 *   meta   : currentUserId, snap:<userId> (unduhan terakhir tanpa daftar tugas), sync:<userId>, deviceId
 *   tasks  : penugasan aktif per user (pelanggan, billing, outstanding snapshot, setoran & kunjungan server)
 *   queue  : transaksi lokal (UUID + waktu perangkat) dengan status sync:
 *            pending → sending → synced | conflict | failed
 *   photos : foto bukti (Blob terkompresi), dihapus setelah server mengonfirmasi.
 * Web (PWA): autentikasi cookie session + CSRF, tidak ada token disimpan.
 * APK (Capacitor, mobile/kolektif): window.KolektifAdapter dari native.js — token Bearer di
 *   Android Keystore, data lokal dienkripsi AES-GCM (seal/open), cetak kwitansi Bluetooth.
 *
 * Aturan: catatan lokal TIDAK pernah melunasi billing. Setoran dikirim ke server sebagai
 * setoran pending → disahkan admin/operator → Payment (mekanisme existing).
 */
(function () {
    'use strict';

    // Versi dari build APK (config.js); web PWA memakai versi tetap.
    var APP_VERSION = (window.KOLEKTIF_CONFIG && window.KOLEKTIF_CONFIG.version) || '1.1.0';
    var root = document.getElementById('kolektif-app');
    if (!root || !window.Dexie) return;
    var CFG = root.dataset;
    var csrf = CFG.csrf;
    var main = document.getElementById('ka-main');

    /**
     * Adapter platform. Web: session + CSRF, tanpa enkripsi (data di IndexedDB browser).
     * APK: disediakan native.js sebelum app.js dimuat (lihat mobile/kolektif/src/native.js).
     */
    var A = window.KolektifAdapter || {
        mode: 'web',
        urls: { session: CFG.urlSession, snapshot: CFG.urlSnapshot, sync: CFG.urlSync, items: CFG.urlItems, heartbeat: CFG.urlHeartbeat, login: CFG.urlLogin },
        headers: function () { return { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }; },
        credentials: 'same-origin',
    };
    var NATIVE = A.mode === 'native';
    var identity = function (v) { return v; };
    var seal = A.seal || identity;            // objek → (terenkripsi) untuk disimpan
    var unseal = A.open || identity;          // kebalikan seal; data lama tak terenkripsi dikembalikan apa adanya

    var db = new Dexie('skytama-kolektif');
    db.version(1).stores({
        meta: 'key',
        tasks: '[userId+id], userId',
        queue: 'uuid, userId, [userId+status], assignmentId, createdAt',
        photos: 'uuid',
    });

    var OPEN_STATUSES = ['pending', 'sending', 'failed'];
    var STATUS_LABEL = {
        pending: 'Menunggu Sinkronisasi', sending: 'Mengirim…', synced: 'Terkirim',
        conflict: 'Perlu diperiksa', failed: 'Gagal',
    };
    var STATUS_BADGE = { pending: 'warning', sending: 'info', synced: 'success', conflict: 'danger', failed: 'danger' };
    var RECEIPT_STATUS = { pending: 'Menunggu pengesahan', approved: 'Disahkan', rejected: 'Ditolak', cancelled: 'Dibatalkan' };
    var RECEIPT_BADGE = { pending: 'warning', approved: 'success', rejected: 'danger', cancelled: 'secondary' };

    var state = {
        userId: Number(A.userId || CFG.userId) || null,
        snap: null,           // unduhan terakhir (tanpa tasks)
        tasks: [],            // [{...task}]
        queue: [],            // transaksi lokal user ini
        syncMeta: {},         // {lastSuccessAt, lastAttemptAt, lastError}
        online: navigator.onLine,
        syncing: false,
        needLogin: false,
        blocked: null,        // pesan 403 (bukan petugas aktif / izin dicabut)
        storageError: null,
        filter: { q: '', village: '', showPaid: false },
        formDirty: false,     // form laporan sedang diisi → sync latar tidak boleh menggambar ulang halaman
        // Keamanan penyimpanan (lihat checkStorage): mode Penyamaran / penyimpanan sementara tidak boleh
        // dipakai mencatat offline karena data hilang saat tab ditutup.
        storage: { checked: false, standalone: false, persisted: false, safe: false, quotaMb: null },
    };

    // ───────────────────────── util ─────────────────────────

    function h(v) {
        return String(v === null || v === undefined ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function rupiah(v) { return 'Rp' + Math.round(Number(v) || 0).toLocaleString('id-ID'); }
    function round2(v) { return Math.round((Number(v) || 0) * 100) / 100; }
    function pad(n) { return String(n).padStart(2, '0'); }
    function localDate(d) { d = d || new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    /** ISO-8601 dengan offset zona waktu HP (mis. 2026-11-29T01:40:00+07:00), bukan UTC "Z":
     *  server menilai tanggal pencatatan menurut tanggal di HP petugas. */
    function isoLocal(d) {
        var off = -d.getTimezoneOffset(), sign = off >= 0 ? '+' : '-', a = Math.abs(off);
        return localDate(d) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds())
            + sign + pad(Math.floor(a / 60)) + ':' + pad(a % 60);
    }
    function fmtDateTime(iso) {
        if (!iso) return '-';
        var d = new Date(iso);
        if (isNaN(d)) return iso;
        return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear() + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }
    function fmtDate(s) { if (!s) return '-'; var p = String(s).slice(0, 10).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : s; }
    function ago(iso) {
        if (!iso) return 'belum pernah';
        var s = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
        if (s < 60) return 'baru saja';
        if (s < 3600) return Math.floor(s / 60) + ' menit lalu';
        if (s < 86400) return Math.floor(s / 3600) + ' jam lalu';
        return Math.floor(s / 86400) + ' hari lalu';
    }
    function uuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        var b = crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
        var x = Array.prototype.map.call(b, function (n) { return n.toString(16).padStart(2, '0'); }).join('');
        return x.slice(0, 8) + '-' + x.slice(8, 12) + '-' + x.slice(12, 16) + '-' + x.slice(16, 20) + '-' + x.slice(20);
    }
    function isQuota(e) {
        var n = e && (e.name || '') + ' ' + ((e.inner && e.inner.name) || '');
        return /QuotaExceeded/i.test(n || '');
    }
    function storageMessage(e) {
        return isQuota(e)
            ? 'Penyimpanan HP penuh. Hapus foto/berkas lain di HP lalu coba simpan lagi (atau simpan tanpa foto).'
            : 'Gagal menyimpan di HP: ' + ((e && e.message) || e);
    }

    /**
     * Notifikasi singkat yang hilang sendiri. Lama tampil mengikuti panjang teks
     * (4–10 detik) agar sempat dibaca; ketuk untuk menutup. Pesan diantre, tidak saling menimpa.
     * type: success | info | warning | danger
     */
    var toastQueue = [], toastTimer = null, toastShowing = false;
    function toast(msg, type) {
        if (!msg) return;
        var last = toastQueue[toastQueue.length - 1];
        if (last && last.msg === msg) return;
        toastQueue.push({ msg: msg, type: type || 'info' });
        if (!toastShowing) nextToast();
    }
    function nextToast() {
        var t = document.getElementById('ka-toast');
        var it = toastQueue.shift();
        if (!it) { toastShowing = false; t.hidden = true; return; }
        toastShowing = true;
        t.className = 'ka-toast ka-toast-' + it.type;
        t.textContent = it.msg;
        t.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(hideToast, Math.max(4000, Math.min(10000, 2500 + it.msg.length * 60)));
    }
    function hideToast() {
        clearTimeout(toastTimer);
        document.getElementById('ka-toast').hidden = true;
        setTimeout(nextToast, 250);
    }
    // Pesan keadaan (sesi habis, akses ditolak, dll.) hanya muncul saat keadaannya berubah.
    var notified = {};
    function notify(key, msg, type) {
        if (notified[key] === msg) return;
        notified[key] = msg;
        if (msg) toast(msg, type);
    }

    // ───────────────────────── penyimpanan lokal ─────────────────────────

    async function getMeta(key, def) { var r = await db.meta.get(key); return r ? await unseal(r.value) : def; }
    async function setMeta(key, value) { return db.meta.put({ key: key, value: await seal(value) }); }

    // Antrean: kolom indeks/status tetap terbaca (untuk pencarian), isi transaksi di `secret` (terenkripsi di APK).
    var QUEUE_SECRET = ['payload', 'customerName', 'result', 'lastError', 'printInfo'];
    async function toRow(item) {
        var row = {}, secret = {};
        Object.keys(item).forEach(function (k) { if (QUEUE_SECRET.indexOf(k) >= 0) secret[k] = item[k]; else row[k] = item[k]; });
        row.resolved = !!(item.result && item.result.resolved_at);
        row.secret = await seal(secret);
        return row;
    }
    async function fromRow(row) {
        var item = Object.assign({}, row);
        delete item.secret;
        if (row.secret) Object.assign(item, await unseal(row.secret));
        return item;
    }
    async function putItem(item) { await db.queue.put(await toRow(item)); }

    async function loadLocal() {
        if (!state.userId) return;
        state.snap = await getMeta('snap:' + state.userId, null);
        state.syncMeta = await getMeta('sync:' + state.userId, {}) || {};
        var taskRows = await db.tasks.where('userId').equals(state.userId).toArray();
        state.tasks = (await Promise.all(taskRows.map(function (r) { return unseal(r.data); })))
            .sort(function (a, b) { return (a._order || 0) - (b._order || 0); });
        var rows = await db.queue.where('userId').equals(state.userId).toArray();
        state.queue = await Promise.all(rows.map(fromRow));
        state.queue.sort(function (a, b) { return a.createdAt < b.createdAt ? 1 : -1; });
    }

    /**
     * Ganti akun di perangkat ini: data tugas akun lama dihapus. Antrean akun lama yang
     * belum terkirim TETAP disimpan (tersembunyi) sampai pemiliknya login lagi.
     */
    async function switchUser(newUserId) {
        var old = await getMeta('currentUserId', null);
        if (old && Number(old) !== Number(newUserId)) {
            await db.transaction('rw', db.tasks, db.meta, async function () {
                await db.tasks.where('userId').equals(Number(old)).delete();
                await db.meta.delete('snap:' + old);
            });
        }
        await setMeta('currentUserId', Number(newUserId));
        state.userId = Number(newUserId);
    }

    async function updateQueue(uuidKey, changes) {
        var it = state.queue.find(function (q) { return q.uuid === uuidKey; });
        if (!it) { var row = await db.queue.get(uuidKey); if (!row) return; it = await fromRow(row); }
        Object.assign(it, changes);
        await putItem(it);
    }

    async function saveSyncMeta(changes) {
        Object.assign(state.syncMeta, changes);
        await setMeta('sync:' + state.userId, state.syncMeta);
    }

    // Bersihkan riwayat tersinkron yang sudah lama (data lokal tetap kecil).
    async function pruneHistory() {
        var limit = new Date(Date.now() - 14 * 86400000).toISOString();
        await db.queue.where('userId').equals(state.userId)
            .filter(function (q) { return (q.status === 'synced' || (q.status === 'conflict' && q.resolved)) && (q.syncedAt || q.createdAt) < limit; })
            .delete();
    }

    // ───────────────────────── perhitungan lokal ─────────────────────────

    /** Transaksi lokal yang belum tercermin di unduhan terakhir (mengurangi sisa yang bisa ditagih). */
    function localUnreflected(q) {
        if (OPEN_STATUSES.indexOf(q.status) >= 0) return true;
        return q.status === 'synced' && state.snap && q.syncedAt > state.snap.downloadedAt;
    }
    function localPaidFor(taskId) {
        return round2(state.queue.filter(function (q) { return q.assignmentId === taskId && q.outcome === 'paid' && localUnreflected(q); })
            .reduce(function (s, q) { return s + Number(q.payload.amount || 0); }, 0));
    }
    function availableLocal(t) { return Math.max(0, round2(t.available - localPaidFor(t.id))); }
    function counts() {
        var c = { pending: 0, failed: 0, conflict: 0, synced: 0 };
        state.queue.forEach(function (q) {
            if (q.status === 'pending' || q.status === 'sending') c.pending++;
            else if (q.status === 'failed') c.failed++;
            else if (q.status === 'conflict' && !(q.result && q.result.resolved_at)) c.conflict++;
            else if (q.status === 'synced') c.synced++;
        });
        return c;
    }
    function lastLocal(taskId) {
        return state.queue.filter(function (q) { return q.assignmentId === taskId; });
    }

    // ───────────────────────── jaringan ─────────────────────────

    function NetError(msg) { this.message = msg; this.name = 'NetError'; }

    async function api(method, url, body, opts) {
        opts = opts || {};
        var ctrl = new AbortController();
        var timer = setTimeout(function () { ctrl.abort(); }, opts.timeout || 20000);
        var headers = Object.assign({ 'Accept': 'application/json' }, A.headers());
        var payload = body;
        if (body && !(body instanceof FormData)) { headers['Content-Type'] = 'application/json'; payload = JSON.stringify(body); }
        var res;
        try {
            res = await fetch(url, { method: method, headers: headers, body: payload, credentials: A.credentials || 'omit', signal: ctrl.signal, redirect: 'manual', cache: 'no-store' });
        } catch (e) {
            // Sebagian WebView (emulator, beberapa HP) tetap melapor navigator.onLine = true saat tanpa jaringan.
            state.netDown = true;
            throw new NetError(e.name === 'AbortError' ? 'Koneksi terlalu lambat (waktu habis).' : 'Tidak ada koneksi ke server.');
        } finally { clearTimeout(timer); }
        if (res.type === 'opaqueredirect') return { status: 401, data: { message: 'Sesi login berakhir.' } };
        var data = null;
        try { data = await res.json(); } catch (e) { data = null; }
        if (res.status === 200 && data === null) return { status: 502, data: { message: 'Respon server tidak dikenali.' } };
        state.netDown = false;
        // APK di bawah versi minimum (426): antrean tetap pending, layar "Perbarui aplikasi" dari native.js.
        if (res.status === 426 && A.onUpdateRequired) A.onUpdateRequired(data || {});
        return { status: res.status, data: data || {} };
    }

    function firstError(data) {
        if (data && data.errors) { var k = Object.keys(data.errors)[0]; if (k) return data.errors[k][0]; }
        return (data && data.message) || 'Terjadi kesalahan.';
    }

    async function refreshCsrf() {
        if (NATIVE) return false; // APK memakai token: 401 → login ulang di native.js
        var r = await api('GET', A.urls.session);
        if (r.status === 200 && r.data.data) {
            csrf = r.data.data.csrf_token;
            if (Number(r.data.data.user.id) !== state.userId) {
                await switchUser(r.data.data.user.id);
                await loadLocal();
            }
            return true;
        }
        if (r.status === 401) state.needLogin = true;
        return false;
    }

    // ───────────────────────── sync engine ─────────────────────────

    function backoffMs(attempts) { return Math.min(10 * 60000, 5000 * Math.pow(2, Math.max(0, attempts - 1))); }

    /**
     * Kirim antrean satu per satu (urut waktu dicatat). Setiap item idempotent (client_uuid):
     * bila koneksi putus setelah server menerima, kiriman ulang mendapat hasil yang sama.
     * Lokal hanya ditandai tersinkron setelah server membalas.
     */
    async function syncNow(reason, force) {
        if (state.syncing) return;
        state.online = navigator.onLine;
        if (!state.online) { renderChrome(); return; }
        state.syncing = true;
        renderChrome();
        var hadError = false;
        try {
            await saveSyncMeta({ lastAttemptAt: new Date().toISOString() });
            if (state.needLogin) { await refreshCsrf(); }
            if (state.needLogin) { hadError = true; return; }

            var now = Date.now();
            var items = state.queue.filter(function (q) {
                return q.status === 'pending' && (force || !q.nextAttemptAt || q.nextAttemptAt <= now);
            }).sort(function (a, b) { return a.createdAt < b.createdAt ? -1 : 1; });

            var tally = { synced: 0, conflict: 0, failed: 0 };
            for (var i = 0; i < items.length; i++) {
                var outcome = await sendOne(items[i]);
                if (outcome === 'stop') { hadError = true; break; }
                tally[outcome]++;
                renderChrome();
            }
            if (tally.synced) toast(tally.synced + ' catatan terkirim.', 'success');
            if (tally.conflict) toast(tally.conflict + ' catatan perlu diperiksa admin.', 'warning');
            if (tally.failed) toast(tally.failed + ' catatan gagal. Buka Antrean.', 'danger');
            if (hadError && manualReason(reason)) {
                var err = state.queue.find(function (q) { return q.status === 'pending' && q.lastError; });
                if (err && !state.needLogin && !state.blocked) toast('Belum terkirim: ' + err.lastError + ' Dicoba lagi otomatis.', 'danger');
            }

            await refreshConflicts();
            if (!state.needLogin) await downloadSnapshot();

            // Server terjangkau lagi → kirim juga antrean yang masih menunggu jeda coba-ulang (backoff),
            // agar tidak menunggu sampai menit berikutnya setelah koneksi pulih.
            if (!hadError && !state.netDown && !state.needLogin && !state.blocked) {
                var tried = items.map(function (x) { return x.uuid; });
                var rest = state.queue.filter(function (q) { return q.status === 'pending' && tried.indexOf(q.uuid) < 0; })
                    .sort(function (a, b) { return a.createdAt < b.createdAt ? -1 : 1; });
                var sent2 = 0;
                for (var j = 0; j < rest.length; j++) {
                    var out2 = await sendOne(rest[j]);
                    if (out2 === 'stop') { hadError = true; break; }
                    tally[out2]++;
                    if (out2 === 'synced') sent2++;
                }
                if (sent2) toast(sent2 + ' catatan terkirim.', 'success');
            }
            if (state.needLogin || state.blocked) hadError = true;

            var c = counts();
            if (!hadError && c.pending === 0) {
                await saveSyncMeta({ lastSuccessAt: new Date().toISOString(), lastError: null });
                if (manualReason(reason) && !tally.synced && !tally.conflict && !tally.failed) toast('Data sudah terbaru.', 'success');
            }
            await heartbeat();
        } catch (e) {
            hadError = true;
            await saveSyncMeta({ lastError: e.message || String(e) });
            if (manualReason(reason)) toast('Sinkronisasi gagal. Dicoba lagi otomatis.', 'danger');
        } finally {
            state.syncing = false;
            await loadLocal();
            if (state.formDirty && /^#\/t\//.test(location.hash)) renderChrome();
            else render();
        }
    }

    function manualReason(reason) { return reason === 'manual' || reason === 'retry' || reason === 'logout'; }

    async function sendOne(item) {
        await updateQueue(item.uuid, { status: 'sending', lastTriedAt: new Date().toISOString() });
        var fd = new FormData();
        fd.append('client_uuid', item.uuid);
        fd.append('assignment_id', item.assignmentId);
        fd.append('recorded_at', isoLocal(new Date(item.recordedAt))); // juga memperbaiki antrean lama berformat UTC
        fd.append('app_version', APP_VERSION);
        Object.keys(item.payload).forEach(function (k) {
            var v = item.payload[k];
            if (v !== null && v !== undefined && v !== '') fd.append(k, v);
        });
        if (item.hasPhoto) {
            var photo = await db.photos.get(item.uuid);
            var blob = photo ? (photo.blob || (A.openBytes ? await A.openBytes(photo.enc, photo.type) : null)) : null;
            if (blob) fd.append('proof', blob, 'bukti-' + item.uuid.slice(0, 8) + '.jpg');
        }

        var r;
        try {
            r = await api('POST', A.urls.sync, fd, { timeout: 60000 });
            if (r.status === 419 && await refreshCsrf()) r = await api('POST', A.urls.sync, fd, { timeout: 60000 });
        } catch (e) {
            await retryLater(item, e.message);
            return 'stop';
        }

        if (r.status === 200 || r.status === 201) {
            var res = r.data.data || {};
            await updateQueue(item.uuid, {
                status: res.status === 'accepted' ? 'synced' : 'conflict',
                result: res, syncedAt: new Date().toISOString(), lastError: null, nextAttemptAt: null,
            });
            // Foto hanya dihapus setelah server mengonfirmasi.
            if (item.hasPhoto) await db.photos.delete(item.uuid);
            return res.status === 'accepted' ? 'synced' : 'conflict';
        }
        if (r.status === 422) {
            await updateQueue(item.uuid, { status: 'failed', lastError: firstError(r.data) });
            return 'failed';
        }
        if (r.status === 401 || r.status === 419) {
            state.needLogin = true;
            await retryLater(item, 'Sesi login berakhir. Login ulang untuk mengirim.', true);
            if (A.onAuthExpired) A.onAuthExpired();
            return 'stop';
        }
        if (r.status === 403) {
            state.blocked = firstError(r.data);
            await retryLater(item, state.blocked, true);
            return 'stop';
        }
        await retryLater(item, firstError(r.data) + ' (HTTP ' + r.status + ')');
        return 'stop';
    }

    async function retryLater(item, msg, noBackoff) {
        var attempts = (item.attempts || 0) + 1;
        await updateQueue(item.uuid, {
            status: 'pending', attempts: attempts, lastError: msg,
            nextAttemptAt: noBackoff ? null : Date.now() + backoffMs(attempts),
        });
    }

    /** Hasil pemeriksaan konflik oleh admin (ditampilkan ke petugas). */
    async function refreshConflicts() {
        var open = state.queue.filter(function (q) { return q.status === 'conflict' && !(q.result && q.result.resolved_at); });
        if (!open.length) return;
        var r = await api('POST', A.urls.items, { uuids: open.slice(0, 200).map(function (q) { return q.uuid; }) });
        if (r.status !== 200) return;
        var map = r.data.data || {};
        for (var i = 0; i < open.length; i++) {
            var res = map[open[i].uuid];
            if (res && res.status !== 'unknown') await updateQueue(open[i].uuid, { result: res });
        }
    }

    async function downloadSnapshot() {
        var r;
        try { r = await api('GET', A.urls.snapshot, null, { timeout: 45000 }); } catch (e) { return false; }
        if (r.status === 401 || r.status === 419) { state.needLogin = true; if (A.onAuthExpired) A.onAuthExpired(); return false; }
        if (r.status === 403) { state.blocked = firstError(r.data); return false; }
        if (r.status !== 200 || !r.data.data) return false;
        state.blocked = null;
        var snap = r.data.data;
        var uid = Number(snap.user.id);
        var tasks = snap.tasks || [];
        delete snap.tasks;
        snap.downloadedAt = new Date().toISOString();
        try {
            // Enkripsi di luar transaksi IndexedDB (WebCrypto async akan menutup transaksi).
            var sealedTasks = await Promise.all(tasks.map(async function (t, i) { t._order = i; return { userId: uid, id: t.id, data: await seal(t) }; }));
            var sealedSnap = await seal(snap);
            await switchUser(uid);
            await db.transaction('rw', db.tasks, db.meta, async function () {
                await db.tasks.where('userId').equals(uid).delete();
                await db.tasks.bulkPut(sealedTasks);
                await db.meta.put({ key: 'snap:' + uid, value: sealedSnap });
            });
            state.storageError = null;
        } catch (e) {
            // Transaksi dibatalkan utuh: data lama tetap dipakai.
            state.storageError = storageMessage(e);
            return false;
        }
        return true;
    }

    async function heartbeat() {
        var c = counts();
        try {
            await api('POST', A.urls.heartbeat, {
                pending_count: c.pending, failed_count: c.failed,
                last_success_at: state.syncMeta.lastSuccessAt || null, app_version: APP_VERSION,
                display_mode: NATIVE ? 'app' : (state.storage.standalone ? 'standalone' : 'browser'),
                storage_persisted: !!state.storage.persisted,
            });
        } catch (e) { /* tidak penting */ }
    }

    // ───────────────────────── keamanan penyimpanan ─────────────────────────

    /**
     * Penyimpanan dianggap AMAN (data bertahan walau tab/browser ditutup) hanya bila ada bukti positif:
     *  - app dibuka sebagai aplikasi terpasang (display-mode standalone) — mode Penyamaran tidak bisa
     *    memasang / membuka app terpasang, atau
     *  - browser memberi izin penyimpanan permanen (navigator.storage.persisted() = true) — tidak
     *    pernah diberikan di mode Penyamaran.
     * Tidak menebak "incognito" dari kuota: tanpa bukti aman, app diperlakukan tidak aman.
     */
    async function checkStorage() {
        var st = state.storage;
        if (NATIVE) { st.standalone = true; st.persisted = true; st.safe = true; st.checked = true; return; }
        st.standalone = !!((window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone);
        try {
            if (navigator.storage && navigator.storage.persisted) {
                st.persisted = await navigator.storage.persisted();
                if (!st.persisted && navigator.storage.persist) st.persisted = await navigator.storage.persist();
            }
        } catch (e) { st.persisted = false; }
        try {
            if (navigator.storage && navigator.storage.estimate) {
                var est = await navigator.storage.estimate();
                st.quotaMb = est.quota ? Math.round(est.quota / 1048576) : null;
            }
        } catch (e) { /* */ }
        st.safe = st.standalone || st.persisted;
        st.checked = true;
    }

    function unsafeStorageMessage() {
        return 'Mode ini tidak menyimpan data permanen (mis. Penyamaran). Pasang app: menu Chrome ⋮ → Instal aplikasi.';
    }

    function openCount() {
        return state.queue.filter(function (q) { return OPEN_STATUSES.indexOf(q.status) >= 0; }).length;
    }

    // ───────────────────────── batas offline & kwitansi ─────────────────────────

    /** Pesan bila sudah terlalu lama tidak sinkron (uang tidak boleh ditahan lama). */
    function offlineOverdue() {
        var max = state.snap && Number(state.snap.offline_max_hours);
        if (!max) return null;
        var last = state.syncMeta.lastSuccessAt || (state.snap && state.snap.downloadedAt);
        if (!last) return null;
        var hours = (Date.now() - new Date(last).getTime()) / 3600000;
        return hours > max ? 'Sudah lebih dari ' + max + ' jam tidak sinkron. Sinkronkan dulu sebelum mencatat lagi.' : null;
    }

    /** Nomor kwitansi lapangan (dicetak offline): KS<user>-<yymmdd>-<4 acak>, dicatat juga di server. */
    function receiptCode(d) {
        var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', r = crypto.getRandomValues(new Uint8Array(4)), x = '';
        for (var i = 0; i < 4; i++) x += chars[r[i] % chars.length];
        return 'KS' + state.userId + '-' + String(d.getFullYear()).slice(2) + pad(d.getMonth() + 1) + pad(d.getDate()) + '-' + x;
    }

    /**
     * Tagihan yang masih belum dibayar setelah pembayaran ini, untuk kwitansi cetak.
     * Sama dengan server: pembayaran dialokasikan ke tagihan terlama dulu, termasuk
     * pembayaran lokal sebelumnya yang belum tercermin di unduhan terakhir.
     */
    function unpaidAfter(t, amount) {
        var left = localPaidFor(t.id) + Number(amount || 0);
        var rows = [];
        (t.billings || []).filter(function (b) { return Number(b.available) > 0; }).forEach(function (b) {
            var open = Number(b.available), take = Math.min(open, left);
            left = round2(left - take);
            open = round2(open - take);
            if (open > 0) rows.push({ invoice: b.invoice_number, period: b.period_start ? b.period_start.slice(0, 7) : '', due: b.due_date || '', amount: open });
        });
        return rows;
    }

    /**
     * Cetak kwitansi kolektif (APK).
     * - Cetak pertama: selalu boleh, juga saat offline (kwitansi SEMENTARA, nomor lapangan KS…).
     * - Cetak ulang: hanya setelah catatan tersinkron & online. Izin diberikan server dengan aturan
     *   yang sama dengan web (ReceiptPrintGuard: maks. 3x di hari transaksi, selebihnya persetujuan admin).
     */
    async function printItem(q, auto) {
        if (!A.print) return;
        var cfg = await getMeta('printer', {}) || {};
        if (!cfg.address) {
            // Cetak otomatis tidak boleh mengganggu alur simpan: cukup beri tahu.
            toast('Belum ada printer. Atur di menu Printer.', 'warning');
            if (!auto) location.hash = '#/printer';
            return;
        }
        var reprintNo = null;
        if ((q.printCount || 0) > 0) {
            var visitId = q.result && q.result.visit_id;
            if (q.status !== 'synced' || !visitId) { toast('Cetak ulang bisa setelah catatan terkirim ke server.', 'warning'); return; }
            if (!A.authorizePrint) return;
            var auth;
            try { auth = await A.authorizePrint('kolektif', visitId, q.printCount); }
            catch (e) { toast('Cetak ulang butuh internet. ' + (e && e.message ? e.message : ''), 'warning'); return; }
            if (!auth.allowed) { await askReprintApproval(auth, 'kolektif', visitId); return; }
            reprintNo = auth.reprint_no;
        }
        try {
            await A.print({
                printer: cfg, item: q, company: (state.snap && state.snap.company) || {}, design: state.snap && state.snap.receipt_design,
                methods: state.snap ? state.snap.options.methods : {}, reprint: reprintNo != null, reprintNo: reprintNo,
            });
            await updateQueue(q.uuid, { printCount: (q.printCount || 0) + 1 });
            toast((reprintNo ? 'Cetak ulang ke-' + reprintNo : 'Kwitansi') + ' terkirim ke printer.', 'success');
        } catch (e) {
            toast('Gagal mencetak: ' + (e && e.message ? e.message : e), 'danger');
        }
    }

    /** Batas cetak ulang habis → tawarkan minta persetujuan admin (sekali per permintaan). */
    async function askReprintApproval(auth, type, id) {
        var req = auth.request;
        if (req && req.status === 'pending') { toast('Permintaan cetak ulang masih menunggu persetujuan admin.', 'info'); return; }
        if (!confirm((auth.message || 'Cetak ulang perlu persetujuan admin.') + ' Kirim permintaan ke admin?')) return;
        var reason = prompt('Alasan cetak ulang (mis. printer macet, kertas habis):', '');
        if (!reason || reason.trim().length < 5) { toast('Alasan minimal 5 huruf.', 'warning'); return; }
        try { await A.requestReprint(type, id, reason.trim()); toast('Permintaan dikirim. Cetak lagi setelah admin menyetujui.', 'success'); }
        catch (e) { toast('Gagal mengirim permintaan: ' + (e && e.message ? e.message : e), 'danger'); }
    }

    async function renderPrinter() {
        var cfg = await getMeta('printer', {}) || {};
        main.innerHTML = '<div class="d-flex align-items-center gap-2 mb-2"><a href="#/" class="btn btn-sm btn-icon btn-outline-secondary" aria-label="Kembali"><i class="bx bx-arrow-back"></i></a><h1 class="h5 mb-0">Printer</h1></div>'
            + '<div class="card"><div class="card-body">'
            + '<p class="small text-muted mb-2">Printer thermal Bluetooth 58mm. Pasangkan (pair) dulu di Pengaturan Bluetooth HP.</p>'
            + '<div class="list-group mb-3" id="ka-printers"><div class="list-group-item small text-muted">Mencari printer…</div></div>'
            + '<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="ka-autoprint"' + (cfg.autoPrint !== false ? ' checked' : '') + '><label class="form-check-label" for="ka-autoprint">Cetak otomatis setelah simpan setoran</label></div>'
            + '<div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" id="ka-qr"' + (cfg.qr ? ' checked' : '') + '><label class="form-check-label" for="ka-qr">Cetak QR nomor kwitansi</label></div>'
            + '<button type="button" class="btn btn-outline-primary w-100" id="ka-testprint"><i class="bx bx-printer me-1"></i>Tes cetak</button>'
            + '</div></div>';
        renderChrome();
        var save = async function (changes) { Object.assign(cfg, changes); await setMeta('printer', cfg); };
        document.getElementById('ka-autoprint').addEventListener('change', function (e) { save({ autoPrint: e.target.checked }); });
        document.getElementById('ka-qr').addEventListener('change', function (e) { save({ qr: e.target.checked }); });
        document.getElementById('ka-testprint').addEventListener('click', async function () {
            if (!cfg.address) return toast('Pilih printer dulu.', 'warning');
            try { await A.testPrint(cfg, (state.snap && state.snap.company) || {}, state.snap && state.snap.receipt_design); toast('Tes cetak terkirim.', 'success'); }
            catch (e) { toast('Gagal mencetak: ' + (e && e.message ? e.message : e), 'danger'); }
        });
        var list = document.getElementById('ka-printers');
        try {
            var printers = await A.printers();
            if (!printers.length) { list.innerHTML = '<div class="list-group-item small text-muted">Belum ada perangkat Bluetooth yang dipasangkan.</div>'; return; }
            list.innerHTML = printers.map(function (p) {
                return '<label class="list-group-item d-flex gap-2 align-items-center"><input class="form-check-input m-0" type="radio" name="printer" value="' + h(p.address) + '"' + (p.address === cfg.address ? ' checked' : '') + '>'
                    + '<span>' + h(p.name || 'Tanpa nama') + '<small class="d-block text-muted">' + h(p.address) + '</small></span></label>';
            }).join('');
            list.querySelectorAll('input[name=printer]').forEach(function (r) {
                r.addEventListener('change', function () {
                    var p = printers.find(function (x) { return x.address === r.value; });
                    save({ address: p.address, name: p.name });
                    toast('Printer dipilih: ' + (p.name || p.address), 'success');
                });
            });
        } catch (e) {
            list.innerHTML = '<div class="list-group-item small text-danger">' + h(e && e.message ? e.message : e) + '</div>';
        }
    }

    // ───────────────────────── foto ─────────────────────────

    /** Kompres foto (maks 1600px, JPEG) agar hemat penyimpanan HP & kuota. */
    async function compressImage(file) {
        try {
            var bmp = await createImageBitmap(file);
            var scale = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
            var c = document.createElement('canvas');
            c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
            c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
            var blob = await new Promise(function (res) { c.toBlob(res, 'image/jpeg', 0.75); });
            if (blob) return blob;
        } catch (e) { /* fallback: file asli */ }
        return file;
    }

    // ───────────────────────── tampilan ─────────────────────────

    function renderChrome() {
        state.online = navigator.onLine && !state.netDown;
        var net = document.getElementById('ka-net');
        if (state.syncing) { net.className = 'badge rounded-pill bg-info'; net.innerHTML = '<i class="bx bx-sync bx-spin" aria-hidden="true"></i> Sinkron…'; }
        else if (state.needLogin) { net.className = 'badge rounded-pill bg-warning'; net.innerHTML = NATIVE ? 'Login ulang' : '<a href="' + h(CFG.urlLogin) + '" class="text-white">Login ulang</a>'; }
        else if (state.online) { net.className = 'badge rounded-pill bg-success'; net.textContent = 'Online'; }
        else { net.className = 'badge rounded-pill bg-dark'; net.textContent = 'Offline'; }
        document.querySelectorAll('[data-online-only]').forEach(function (el) { el.classList.toggle('disabled', !state.online); });

        notify('storageError', state.storageError, 'danger');
        notify('needLogin', state.needLogin ? 'Sesi login berakhir. Data di HP aman — ketuk "Login ulang" untuk mengirim.' : null, 'warning');
        notify('blocked', state.blocked, 'warning');

        var btn = document.getElementById('ka-sync-btn');
        if (btn) {
            // Tetap bisa ditekan saat koneksi baru saja gagal (netDown) untuk mencoba lagi.
            btn.disabled = state.syncing || !navigator.onLine;
            btn.innerHTML = state.syncing ? '<span class="spinner-border spinner-border-sm me-1"></span>Menyinkronkan…'
                : (state.online ? '<i class="bx bx-sync me-1"></i>Sinkronkan' : (navigator.onLine ? '<i class="bx bx-wifi-off me-1"></i>Offline — coba lagi' : '<i class="bx bx-wifi-off me-1"></i>Offline — terkirim otomatis'));
        }
        var c = counts();
        ['pending', 'failed', 'conflict', 'synced'].forEach(function (k) {
            var el = document.querySelector('[data-count="' + k + '"]');
            if (el) el.textContent = c[k];
        });
    }

    function syncCard() {
        var c = counts();
        var snapAt = state.snap && state.snap.downloadedAt;
        var stale = snapAt && (Date.now() - new Date(snapAt).getTime()) > 24 * 3600000;
        return '<div class="card mb-3"><div class="card-body p-3">'
            + '<div class="row g-2 mb-2 text-center">'
            + stat('pending', c.pending, 'Menunggu', 'warning') + stat('failed', c.failed, 'Gagal', 'danger')
            + stat('conflict', c.conflict, 'Diperiksa', 'danger') + stat('synced', c.synced, 'Terkirim', 'success')
            + '</div>'
            + '<div class="d-flex justify-content-between small text-muted mb-2"><span>Sinkron terakhir: ' + h(ago(state.syncMeta.lastSuccessAt)) + '</span>'
            + '<a href="#/antrean">Antrean</a></div>'
            + (stale ? '<div class="small text-danger mb-2">Data tugas sudah ' + h(ago(snapAt)) + '. Sinkronkan saat ada internet.</div>' : '')
            + (state.storage.checked && !state.storage.safe ? '<div class="small text-danger mb-2"><i class="bx bx-error"></i> Mode tidak aman — pasang app.</div>' : '')
            + '<button type="button" class="btn btn-primary w-100" id="ka-sync-btn"></button>'
            + '</div></div>';
    }
    function stat(key, n, label, color) {
        return '<div class="col-3"><div class="ka-stat"><strong class="text-' + color + '" data-count="' + key + '">' + n + '</strong><small>' + label + '</small></div></div>';
    }

    function progressCard() {
        var s = state.snap && state.snap.summary;
        if (!s) return '';
        var local = round2(state.queue.filter(function (q) { return q.outcome === 'paid' && localUnreflected(q); })
            .reduce(function (a, q) { return a + Number(q.payload.amount || 0); }, 0));
        var resp = Number(s.responsibility) || 0;
        var collected = Number(s.collected) || 0, pending = Number(s.pending) || 0;
        var pctFinal = resp > 0 ? Math.min(100, collected / resp * 100) : 0;
        var pctTemp = resp > 0 ? Math.min(100, (collected + pending + local) / resp * 100) : 0;
        var unconfirmed = round2(pending + local);
        return '<div class="card mb-3"><div class="card-body p-3">'
            + '<div class="d-flex justify-content-between mb-1"><h2 class="h6 mb-0">Pencapaian ' + h(state.snap.period ? state.snap.period.code : '') + '</h2>'
            + '<strong class="text-success">' + pctFinal.toFixed(1) + '%</strong></div>'
            + '<div class="progress mb-2" style="height:10px" role="progressbar" aria-label="Pencapaian" aria-valuenow="' + pctFinal.toFixed(0) + '" aria-valuemin="0" aria-valuemax="100">'
            + '<div class="progress-bar bg-success" style="width:' + pctFinal + '%"></div>'
            + '<div class="progress-bar bg-warning" style="width:' + Math.max(0, pctTemp - pctFinal) + '%"></div></div>'
            + '<div class="small">Disahkan <strong>' + rupiah(collected) + '</strong> dari ' + rupiah(resp) + '</div>'
            + (unconfirmed > 0 ? '<div class="small text-warning">Belum disahkan ' + rupiah(unconfirmed) + '</div>' : '')
            + '</div></div>';
    }

    function renderHome() {
        if (!state.snap) {
            main.innerHTML = syncCard() + '<div class="alert alert-info">'
                + (state.online ? 'Mengunduh data tugas…' : 'Sambungkan internet sekali untuk mengunduh tugas.')
                + '</div>';
            renderChrome();
            return;
        }
        var villages = {};
        state.tasks.forEach(function (t) { villages[t.village || 'Tanpa desa'] = (villages[t.village || 'Tanpa desa'] || 0) + 1; });
        var q = state.filter.q.toLowerCase();
        var list = state.tasks.filter(function (t) {
            if (state.filter.village && (t.village || 'Tanpa desa') !== state.filter.village) return false;
            // Cari di nama KTP, nama alias (nama di lapangan), dan kode.
            if (q && [t.customer && t.customer.name, t.customer && t.customer.alias, t.customer && t.customer.customer_code].join(' ').toLowerCase().indexOf(q) < 0) return false;
            if (!state.filter.showPaid && availableLocal(t) <= 0 && !lastLocal(t.id).some(function (x) { return OPEN_STATUSES.indexOf(x.status) >= 0; })) return false;
            return true;
        });

        var html = syncCard() + (A.startDuty ? '<div id="ka-duty"></div>' : '') + progressCard()
            + '<div class="card mb-3"><div class="card-body p-3">'
            + '<div class="row g-2">'
            + '<div class="col-7"><input type="search" class="form-control" id="ka-q" placeholder="Cari nama / alias / kode" value="' + h(state.filter.q) + '" aria-label="Cari pelanggan"></div>'
            + '<div class="col-5"><select class="form-select" id="ka-village" aria-label="Filter desa"><option value="">Semua desa</option>'
            + Object.keys(villages).sort().map(function (v) { return '<option value="' + h(v) + '"' + (v === state.filter.village ? ' selected' : '') + '>' + h(v) + ' (' + villages[v] + ')</option>'; }).join('')
            + '</select></div></div>'
            + '<div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" id="ka-showpaid"' + (state.filter.showPaid ? ' checked' : '') + '><label class="form-check-label small" for="ka-showpaid">Tampilkan yang sudah lunas</label></div>'
            + '</div></div>'
            + '<h2 class="h6">Tugas (' + list.length + ')</h2><div class="list-group mb-3">';
        if (!list.length) html += '<div class="list-group-item text-muted small">Tidak ada tugas.</div>';
        list.forEach(function (t) {
            var avail = availableLocal(t);
            var local = lastLocal(t.id).filter(function (x) { return OPEN_STATUSES.indexOf(x.status) >= 0; }).length;
            html += '<a class="list-group-item ka-task" href="#/t/' + t.id + '"><div class="d-flex justify-content-between gap-2"><div>'
                + '<div class="fw-semibold">' + h(t.customer ? (t.customer.alias || t.customer.name) : '-') + '</div>'
                + (t.customer && t.customer.alias ? '<small class="d-block text-muted">KTP: ' + h(t.customer.name) + '</small>' : '')
                + '<small class="text-muted">' + h(t.customer ? t.customer.customer_code : '') + ' · ' + h(t.village || 'Tanpa desa') + '</small>'
                + '<div class="mt-1"><span class="badge bg-label-info ka-chip">' + h(t.visit_status_label) + '</span>'
                + (local ? ' <span class="badge bg-warning ka-chip">Menunggu Sinkronisasi</span>' : '') + '</div>'
                + '</div><div class="text-end"><div class="ka-amount">' + rupiah(avail) + '</div></div></div></a>';
        });
        html += '</div>';
        main.innerHTML = html;
        renderChrome();

        document.getElementById('ka-q').addEventListener('input', function (e) { state.filter.q = e.target.value; debounceRender(); });
        document.getElementById('ka-village').addEventListener('change', function (e) { state.filter.village = e.target.value; render(); });
        document.getElementById('ka-showpaid').addEventListener('change', function (e) { state.filter.showPaid = e.target.checked; render(); });
        document.getElementById('ka-sync-btn').addEventListener('click', function () { syncNow('manual', true); });
        renderDuty();
    }

    // ───────────── bertugas (lokasi dibagikan, APK) ─────────────

    /**
     * Kartu "Bertugas": petugas sendiri yang memulai & mengakhiri. Selama bertugas, HP mengirim lokasi
     * tiap N menit (layanan latar depan, notifikasi "Lokasi dibagikan" selalu tampil). Di luar itu
     * tidak ada pelacakan.
     */
    async function renderDuty() {
        var box = document.getElementById('ka-duty');
        if (!box || !A.dutyStatus) return;
        var st;
        try { st = await A.dutyStatus(); } catch (e) { return; }
        if (!document.getElementById('ka-duty')) return;
        var interval = (state.snap && state.snap.location_interval_minutes) || 10;
        box.innerHTML = '<div class="card mb-3 ' + (st.active ? 'border border-success' : '') + '"><div class="card-body p-3 d-flex align-items-center gap-3">'
            + '<i class="bx ' + (st.active ? 'bx-current-location text-success' : 'bx-map-pin text-muted') + '" style="font-size:2rem"></i>'
            + '<div class="flex-grow-1 small">' + (st.active
                ? '<strong class="text-success">Bertugas</strong> sejak ' + fmtDateTime(st.startedAt).slice(11) + '<br>Lokasi dibagikan tiap ' + interval + ' menit' + (st.pendingPoints ? ' · ' + st.pendingPoints + ' titik menunggu kirim' : '')
                : '<strong>Tidak bertugas</strong><br>Lokasi tidak dibagikan.') + '</div>'
            + '<button type="button" class="btn btn-sm ' + (st.active ? 'btn-outline-danger' : 'btn-success') + '" id="ka-duty-btn">' + (st.active ? 'Selesai' : 'Mulai bertugas') + '</button>'
            + '</div></div>';
        document.getElementById('ka-duty-btn').addEventListener('click', async function () {
            if (st.active) {
                if (!confirm('Selesai bertugas? Lokasi berhenti dibagikan.')) return;
                await A.stopDuty('manual');
                toast('Selesai bertugas. Lokasi tidak dibagikan lagi.', 'info');
            } else {
                if (!confirm('Mulai bertugas?\n\nSelama bertugas, lokasi HP dikirim ke kantor tiap ' + interval + ' menit sampai Anda menekan Selesai. Notifikasi "Lokasi dibagikan" tampil selama itu.')) return;
                try { await A.startDuty(interval); toast('Bertugas dimulai. Lokasi dibagikan.', 'success'); }
                catch (e) { toast((e && e.message) || 'Gagal memulai bertugas.', 'danger'); }
            }
            renderDuty();
        });
    }

    /** Geotag saat mencatat: APK (GPS native) atau browser. Tidak pernah menghalangi penyimpanan. */
    async function captureLocation() {
        try {
            if (A.getLocation) {
                var r = await A.getLocation(10000);
                return r && r.available ? { latitude: r.latitude, longitude: r.longitude, location_accuracy: r.accuracy, location_at: r.time } : null;
            }
            if (!navigator.geolocation) return null;
            return await new Promise(function (resolve) {
                navigator.geolocation.getCurrentPosition(function (p) {
                    resolve({ latitude: p.coords.latitude, longitude: p.coords.longitude, location_accuracy: Math.round(p.coords.accuracy), location_at: new Date(p.timestamp).toISOString() });
                }, function () { resolve(null); }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 120000 });
            });
        } catch (e) { return null; }
    }
    var renderTimer;
    function debounceRender() {
        clearTimeout(renderTimer);
        renderTimer = setTimeout(function () {
            render();
            var el = document.getElementById('ka-q');
            if (el) { el.focus(); el.setSelectionRange(el.value.length, el.value.length); }
        }, 250);
    }

    function queueRow(q, showCustomer) {
        var r = q.result || {};
        var what = q.outcome === 'paid'
            ? 'Setoran ' + rupiah(q.payload.amount) + ' · ' + h((state.snap && state.snap.options.methods[q.payload.payment_method]) || q.payload.payment_method)
            : 'Kunjungan: ' + h((state.snap && state.snap.options.not_paid_statuses[q.payload.status]) || q.payload.status);
        var html = '<div class="list-group-item small"><div class="d-flex justify-content-between gap-2"><div>'
            + (showCustomer ? '<div class="fw-semibold">' + h(q.customerName) + '</div>' : '')
            + '<div>' + what + (q.hasPhoto ? ' <i class="bx bx-camera" title="Ada foto bukti"></i>' : '') + '</div>'
            + '<div class="text-muted">' + fmtDateTime(q.recordedAt) + '</div>'
            + (q.payload.reason ? '<div>Alasan: ' + h(q.payload.reason) + '</div>' : '')
            + (q.payload.promised_date ? '<div>Janji bayar: ' + fmtDate(q.payload.promised_date) + '</div>' : '')
            + (q.payload.client_receipt_code ? '<div>Kwitansi lapangan <strong>' + h(q.payload.client_receipt_code) + '</strong></div>' : '')
            + (r.receipt_number ? '<div>Kwitansi resmi <strong>' + h(r.receipt_number) + '</strong></div>' : '')
            + (q.status === 'conflict' ? '<div class="text-danger">' + h(r.conflict_label || '') + '</div>'
                + (r.resolved_at ? '<div class="text-success">' + h(r.resolution_label || '') + (r.resolution_note ? ': ' + h(r.resolution_note) : '') + '</div>' : '') : '')
            + (q.lastError && q.status !== 'synced' && q.status !== 'conflict' ? '<div class="text-danger">' + h(q.lastError) + '</div>' : '')
            + '</div><div class="text-end"><span class="badge bg-' + (q.status === 'conflict' && r.resolved_at ? 'secondary' : STATUS_BADGE[q.status]) + '">' + (q.status === 'conflict' && r.resolved_at ? 'Sudah diperiksa' : STATUS_LABEL[q.status]) + '</span>';
        if (q.outcome === 'paid' && A.print && q.status !== 'conflict') {
            html += '<div class="mt-1"><button type="button" class="btn btn-sm btn-outline-secondary py-0" data-print="' + q.uuid + '"><i class="bx bx-printer"></i> Cetak</button></div>';
        }
        if (q.status === 'failed') {
            html += '<div class="mt-1 d-flex flex-column gap-1"><button type="button" class="btn btn-xs btn-sm btn-outline-primary py-0" data-retry="' + q.uuid + '">Coba lagi</button>'
                + '<button type="button" class="btn btn-sm btn-outline-danger py-0" data-discard="' + q.uuid + '">Hapus</button></div>';
        } else if (q.status === 'pending') {
            html += '<div class="mt-1"><button type="button" class="btn btn-sm btn-link text-danger p-0" data-discard="' + q.uuid + '">Batalkan</button></div>';
        }
        return html + '</div></div></div>';
    }

    function bindQueueActions() {
        main.querySelectorAll('[data-print]').forEach(function (b) {
            b.addEventListener('click', function () {
                var q = state.queue.find(function (x) { return x.uuid === b.dataset.print; });
                if (q) printItem(q);
            });
        });
        main.querySelectorAll('[data-retry]').forEach(function (b) {
            b.addEventListener('click', async function () {
                await updateQueue(b.dataset.retry, { status: 'pending', nextAttemptAt: null, lastError: null });
                render();
                syncNow('retry', true);
            });
        });
        main.querySelectorAll('[data-discard]').forEach(function (b) {
            b.addEventListener('click', async function () {
                var q = state.queue.find(function (x) { return x.uuid === b.dataset.discard; });
                if (!q || q.status === 'sending') return;
                if (!confirm('Hapus catatan ini dari HP?' + (q.outcome === 'paid' ? ' (setoran ' + rupiah(q.payload.amount) + ')' : '') + ' Catatan belum terkirim ke server.')) return;
                await db.transaction('rw', db.queue, db.photos, async function () {
                    await db.queue.delete(q.uuid);
                    await db.photos.delete(q.uuid);
                });
                await loadLocal();
                render();
                toast('Catatan dihapus.', 'info');
            });
        });
    }

    function renderQueue() {
        var html = '<div class="d-flex align-items-center gap-2 mb-2"><a href="#/" class="btn btn-sm btn-icon btn-outline-secondary" aria-label="Kembali"><i class="bx bx-arrow-back"></i></a><h1 class="h5 mb-0">Antrean</h1></div>'
            + syncCard() + '<div class="list-group mb-3">';
        if (!state.queue.length) html += '<div class="list-group-item small text-muted">Belum ada catatan.</div>';
        state.queue.forEach(function (q) { html += queueRow(q, true); });
        html += '</div>';
        main.innerHTML = html;
        renderChrome();
        document.getElementById('ka-sync-btn').addEventListener('click', function () { syncNow('manual', true); });
        bindQueueActions();
    }

    function renderTask(id) {
        var t = state.tasks.find(function (x) { return x.id === id; });
        if (!t) {
            var local = state.queue.filter(function (q) { return q.assignmentId === id; });
            main.innerHTML = '<div class="alert alert-warning">Pelanggan ini sudah tidak ada di tugas Anda.</div>'
                + (local.length ? '<div class="list-group mb-3">' + local.map(function (q) { return queueRow(q, true); }).join('') + '</div>' : '')
                + '<a href="#/" class="btn btn-outline-secondary">Kembali</a>';
            bindQueueActions();
            renderChrome();
            return;
        }
        var c = t.customer || {};
        var avail = availableLocal(t);
        var perms = state.snap.permissions || {};
        var canPay = perms.receive_payment && avail > 0;
        var canVisit = perms.visit;
        var opts = state.snap.options;
        var localItems = lastLocal(t.id);

        var html = '<div class="d-flex align-items-center gap-2 mb-2"><a href="#/" class="btn btn-sm btn-icon btn-outline-secondary" aria-label="Kembali"><i class="bx bx-arrow-back"></i></a>'
            + '<div><h1 class="h5 mb-0">' + h(c.alias || c.name) + '</h1>' + (c.alias ? '<small class="d-block text-muted">KTP: ' + h(c.name) + '</small>' : '') + '<small class="text-muted">' + h(c.customer_code) + ' · ' + h(t.village || 'Tanpa desa') + ' · ' + h(t.billing_period ? t.billing_period.code : '') + '</small></div></div>'
            + '<div class="card mb-3"><div class="card-body p-3">'
            + '<div class="d-flex justify-content-between align-items-center"><span class="text-muted small">Sisa tagihan</span><strong class="fs-4">' + rupiah(avail) + '</strong></div><hr class="my-2">'
            + '<div class="small">' + (c.address ? '<div><i class="bx bx-map me-1"></i>' + h(c.address) + '</div>' : '')
            + '<div class="d-flex flex-wrap gap-2 mt-2">'
            + (c.phone ? '<a href="tel:' + h(c.phone) + '" class="btn btn-sm btn-outline-primary"><i class="bx bx-phone me-1"></i>Telepon</a>' : '')
            + (c.google_maps_url ? '<a href="' + h(c.google_maps_url) + '" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bx bx-navigation me-1"></i>Maps</a>' : '')
            + '</div></div></div></div>';

        html += '<h2 class="h6">Tagihan</h2><div class="list-group mb-3">';
        (t.billings || []).forEach(function (b) {
            html += '<div class="list-group-item small"><div class="d-flex justify-content-between"><div><div class="fw-semibold">' + h(b.invoice_number) + '</div>'
                + '<span class="text-muted">' + fmtDate(b.period_start) + ' – ' + fmtDate(b.period_end) + ' · jatuh tempo ' + fmtDate(b.due_date) + '</span>'
                + (b.status !== 'unpaid' ? ' <span class="badge bg-label-secondary">' + (b.status === 'paid' ? 'Lunas' : 'Batal') + '</span>' : '') + '</div>'
                + '<div class="text-end text-nowrap ps-2"><div class="fw-bold">' + rupiah(b.outstanding) + '</div><span class="text-muted">dari ' + rupiah(b.total_amount) + '</span></div></div></div>';
        });
        html += '</div>';

        if (localItems.length) {
            html += '<h2 class="h6">Catatan HP</h2><div class="list-group mb-3">' + localItems.map(function (q) { return queueRow(q, false); }).join('') + '</div>';
        }

        if (canPay || canVisit) html += reportForm(t, avail, canPay, canVisit, opts);
        else html += '<div class="alert alert-secondary small">Tidak ada yang perlu dilaporkan.</div>';

        var histCount = (t.receipts || []).length + (t.visits || []).length;
        html += '<details class="mb-3"><summary class="h6 mb-2">Riwayat (' + histCount + ')</summary><ul class="list-group">';
        if (!histCount) html += '<li class="list-group-item small text-muted">Belum ada riwayat.</li>';
        (t.receipts || []).forEach(function (r) {
            html += '<li class="list-group-item small d-flex justify-content-between"><span>' + fmtDate(r.received_at) + ' · ' + h(opts.methods[r.payment_method] || r.payment_method)
                + (r.receipt_number ? '<span class="d-block text-muted">' + h(r.receipt_number) + '</span>' : '') + (r.review_note ? '<span class="d-block text-muted">' + h(r.review_note) + '</span>' : '') + '</span>'
                + '<span class="text-end">' + rupiah(r.amount) + '<span class="d-block badge bg-label-' + RECEIPT_BADGE[r.status] + '">' + RECEIPT_STATUS[r.status] + '</span></span></li>';
        });
        (t.visits || []).forEach(function (v) {
            html += '<li class="list-group-item small"><strong>' + h(v.status_label) + '</strong> · ' + fmtDateTime(v.visited_at) + (v.channel === 'offline' ? ' <i class="bx bx-mobile-alt" title="Dari app offline"></i>' : '')
                + (v.promised_date ? '<span class="d-block">Janji bayar: ' + fmtDate(v.promised_date) + '</span>' : '')
                + (v.reason ? '<span class="d-block text-muted">Alasan: ' + h(v.reason) + '</span>' : '') + '</li>';
        });
        html += '</ul></details>';

        main.innerHTML = html;
        renderChrome();
        bindQueueActions();
        bindForm(t, avail, canPay, canVisit);
    }

    function reportForm(t, avail, canPay, canVisit, opts) {
        var today = localDate();
        var methods = Object.keys(opts.methods).map(function (k, i) {
            return '<div class="form-check"><input class="form-check-input" type="radio" name="payment_method" id="m-' + k + '" value="' + k + '"' + (i === 0 ? ' checked' : '') + '><label class="form-check-label" for="m-' + k + '">' + h(opts.methods[k]) + '</label></div>';
        }).join('');
        var statuses = Object.keys(opts.not_paid_statuses).map(function (k) {
            return '<label class="list-group-item d-flex gap-2 align-items-center py-2"><input class="form-check-input flex-shrink-0 m-0" type="radio" name="status" value="' + k + '" data-needs-reason="' + (opts.reason_required.indexOf(k) >= 0 ? 1 : 0) + '"><span>' + h(opts.not_paid_statuses[k]) + '</span></label>';
        }).join('');
        var banks = Object.keys(opts.banks).map(function (k) { return '<option value="' + h(k) + '">' + h(opts.banks[k]) + '</option>'; }).join('');

        return '<form class="card mb-3" id="ka-form" novalidate><div class="card-header pb-2"><h2 class="h6 mb-0">Laporan penagihan</h2></div><div class="card-body">'
            + '<fieldset class="mb-3"><legend class="form-label">Apakah pelanggan membayar?</legend><div class="btn-group w-100" role="group">'
            + '<input type="radio" class="btn-check" name="outcome" id="o-paid" value="paid"' + (canPay ? ' checked' : ' disabled') + '><label class="btn btn-outline-success py-2" for="o-paid"><i class="bx bx-money me-1"></i>Bayar</label>'
            + '<input type="radio" class="btn-check" name="outcome" id="o-np" value="not_paid"' + (!canPay ? ' checked' : '') + (canVisit ? '' : ' disabled') + '><label class="btn btn-outline-danger py-2" for="o-np"><i class="bx bx-x-circle me-1"></i>Tidak bayar</label>'
            + '</div>' + (avail <= 0 ? '<div class="form-text">Sudah tersetor semua.</div>' : '') + '</fieldset>'

            + '<div data-section="paid">'
            + '<div class="mb-3"><label for="f-amount" class="form-label">Nominal diterima *</label><div class="input-group"><span class="input-group-text">Rp</span>'
            + '<input type="number" id="f-amount" name="amount" class="form-control form-control-lg" value="' + Math.floor(avail) + '" min="1" max="' + Math.floor(avail) + '" step="1" inputmode="numeric"></div>'
            + '<div class="small fw-semibold text-success mt-2" data-when="full"><i class="bx bx-check-circle me-1"></i>Lunas.</div>'
            + '<div class="small fw-semibold text-warning mt-2" data-when="partial" hidden><i class="bx bx-error-circle me-1"></i>Kurang <span data-shortfall></span>.</div></div>'
            + '<div class="mb-3" data-when="partial" hidden><label for="f-preason" class="form-label">Alasan kurang bayar *</label>'
            + '<textarea id="f-preason" name="reason" rows="2" class="form-control" maxlength="500" placeholder="mis. sisanya dibayar tanggal 10"></textarea>'
            + '<label for="f-ppromise" class="form-label mt-2">Janji pelunasan (opsional)</label><input type="date" id="f-ppromise" name="promised_date" class="form-control" min="' + today + '"></div>'
            + '<div class="row g-2 mb-3"><div class="col-sm-6"><label for="f-received" class="form-label">Tanggal terima</label><input type="date" id="f-received" name="received_at" class="form-control" value="' + today + '" max="' + today + '"></div>'
            + '<div class="col-sm-6"><span class="form-label d-block">Metode</span><div class="d-flex flex-wrap gap-3 pt-1">' + methods + '</div></div></div>'
            + '<div data-when="transfer" hidden class="border rounded p-2 mb-3"><label for="f-bank" class="form-label">Bank asal *</label><select id="f-bank" name="sender_bank" class="form-select"><option value="">Pilih bank</option>' + banks + '</select>'
            + '<div data-when="bank-other" hidden><label for="f-bankname" class="form-label mt-2">Nama bank *</label><input id="f-bankname" name="sender_bank_name" class="form-control" maxlength="100"></div>'
            + '<label for="f-accno" class="form-label mt-2">No. rekening pengirim (opsional)</label><input id="f-accno" name="sender_account_number" class="form-control" maxlength="50" inputmode="numeric">'
            + '<label for="f-accname" class="form-label mt-2">Nama pemilik rekening (opsional)</label><input id="f-accname" name="sender_account_name" class="form-control" maxlength="150"></div>'
            + '<div class="mb-3"><label for="f-photo" class="form-label">Foto bukti (opsional)</label><input type="file" id="f-photo" accept="image/*" capture="environment" class="form-control"><img id="f-photo-preview" class="ka-photo-preview" alt="Pratinjau foto bukti" hidden></div>'
            + '</div>'

            + '<div data-section="not_paid" hidden><fieldset class="mb-3"><legend class="form-label">Keterangan</legend><div class="list-group">' + statuses + '</div></fieldset>'
            + '<div class="mb-3" data-reason-wrap hidden><label for="f-nreason" class="form-label">Alasan *</label><textarea id="f-nreason" name="reason" rows="2" class="form-control" maxlength="500" placeholder="mis. menunggu gajian"></textarea></div>'
            + '<div class="mb-3"><label for="f-npromise" class="form-label">Janji bayar (opsional)</label><input type="date" id="f-npromise" name="promised_date" class="form-control" min="' + today + '"></div></div>'

            + '<div class="mb-3"><label for="f-notes" class="form-label">Catatan (opsional)</label><textarea id="f-notes" name="notes" rows="2" class="form-control" maxlength="1000"></textarea></div>'
            + '<div class="ka-sticky-actions"><button class="btn btn-primary btn-lg w-100" id="ka-save"><i class="bx bx-save me-1"></i>Simpan</button></div>'
            + '</div></form>';
    }

    function bindForm(t, avail, canPay, canVisit) {
        var form = document.getElementById('ka-form');
        if (!form) return;
        var amount = form.querySelector('#f-amount');
        var photoBlob = null;
        var enable = function (root, on) { root.querySelectorAll('input, textarea, select').forEach(function (el) { el.disabled = !on; }); };
        var outcome = function () { var r = form.querySelector('input[name="outcome"]:checked'); return r ? r.value : null; };

        function refresh() {
            var o = outcome();
            form.querySelectorAll('[data-section]').forEach(function (sec) { var on = sec.dataset.section === o; sec.hidden = !on; enable(sec, on); });
            if (o === 'paid') {
                var v = parseFloat(amount.value) || 0;
                var partial = v > 0 && v < avail;
                form.querySelectorAll('[data-section="paid"] [data-when="full"]').forEach(function (el) { el.hidden = partial; });
                form.querySelectorAll('[data-section="paid"] [data-when="partial"]').forEach(function (el) { el.hidden = !partial; enable(el, partial); });
                form.querySelector('[data-shortfall]').textContent = rupiah(avail - v);
                var m = form.querySelector('input[name="payment_method"]:checked');
                var tr = form.querySelector('[data-when="transfer"]');
                var isTr = m && m.value === 'transfer';
                tr.hidden = !isTr; enable(tr, isTr);
                var other = form.querySelector('[data-when="bank-other"]');
                var isOther = isTr && form.querySelector('#f-bank').value === state.snap.options.bank_other;
                other.hidden = !isOther; enable(other, isOther);
            } else if (o === 'not_paid') {
                var checked = form.querySelector('input[name="status"]:checked');
                var wrap = form.querySelector('[data-reason-wrap]');
                var needs = !!checked && checked.dataset.needsReason === '1';
                wrap.hidden = !needs; enable(wrap, needs);
            }
        }
        state.formDirty = false;
        form.addEventListener('input', function () { state.formDirty = true; });
        form.addEventListener('change', function () { state.formDirty = true; });
        form.addEventListener('change', refresh);
        if (amount) amount.addEventListener('input', refresh);
        refresh();

        var photo = form.querySelector('#f-photo');
        if (photo) photo.addEventListener('change', async function () {
            var f = photo.files && photo.files[0];
            var prev = form.querySelector('#f-photo-preview');
            photoBlob = null; prev.hidden = true;
            if (!f) return;
            photoBlob = await compressImage(f);
            if (photoBlob.size > 4 * 1024 * 1024) { photoBlob = null; photo.value = ''; showErr('Foto terlalu besar (maks. 4 MB setelah dikompres).'); return; }
            prev.src = URL.createObjectURL(photoBlob); prev.hidden = false;
        });

        function showErr(msg) { if (msg) toast(msg, 'danger'); }

        form.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            showErr('');
            var o = outcome();
            var fd = new FormData(form);
            var get = function (k) { var v = fd.get(k); return v === null ? '' : String(v).trim(); };
            var payload = { outcome: o, notes: get('notes') || null };
            if (o === 'paid') {
                var amt = round2(get('amount'));
                if (!(amt >= 1)) return showErr('Nominal yang diterima wajib diisi.');
                if (amt > avail) return showErr('Nominal melebihi sisa tagihan (' + rupiah(avail) + ').');
                var partial = amt < avail;
                if (partial && !get('reason')) return showErr('Pembayaran kurang ' + rupiah(avail - amt) + '. Isi alasannya.');
                var rec = get('received_at') || localDate();
                if (rec > localDate()) return showErr('Tanggal terima tidak boleh di masa depan.');
                var method = get('payment_method');
                if (method === 'transfer' && !get('sender_bank')) return showErr('Bank asal wajib diisi untuk pembayaran transfer bank.');
                if (method === 'transfer' && get('sender_bank') === state.snap.options.bank_other && !get('sender_bank_name')) return showErr('Tulis nama bank asal.');
                Object.assign(payload, {
                    amount: amt, received_at: rec, payment_method: method,
                    reason: partial ? get('reason') : null, promised_date: partial ? (get('promised_date') || null) : null,
                    sender_bank: method === 'transfer' ? get('sender_bank') : null,
                    sender_bank_name: method === 'transfer' ? (get('sender_bank_name') || null) : null,
                    sender_account_number: method === 'transfer' ? (get('sender_account_number') || null) : null,
                    sender_account_name: method === 'transfer' ? (get('sender_account_name') || null) : null,
                });
            } else if (o === 'not_paid') {
                var st = get('status');
                if (!st) return showErr('Pilih alasan pelanggan tidak membayar.');
                var needs = state.snap.options.reason_required.indexOf(st) >= 0;
                if (needs && !get('reason')) return showErr('Alasan wajib diisi untuk pilihan ini.');
                Object.assign(payload, { status: st, reason: get('reason') || null, promised_date: get('promised_date') || null });
            } else {
                return showErr('Pilih apakah pelanggan membayar atau tidak.');
            }
            if (payload.promised_date && payload.promised_date < localDate()) return showErr('Tanggal janji bayar tidak boleh lewat.');
            if (!state.storage.safe && !navigator.onLine) {
                return showErr('Tidak bisa simpan offline di mode ini. ' + unsafeStorageMessage());
            }
            var overdue = offlineOverdue();
            if (overdue) return showErr(overdue);

            var saveBtn = form.querySelector('#ka-save');
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengambil lokasi…';
            var loc = await captureLocation();
            saveBtn.innerHTML = '<i class="bx bx-save me-1"></i>Simpan';
            if (loc) Object.assign(payload, { latitude: loc.latitude, longitude: loc.longitude, location_accuracy: loc.location_accuracy, location_at: loc.location_at });
            var now = new Date();
            if (o === 'paid' && NATIVE) payload.client_receipt_code = receiptCode(now);
            var item = {
                uuid: uuid(), userId: state.userId, assignmentId: t.id, customerName: t.customer ? t.customer.name + (t.customer.alias ? ' (' + t.customer.alias + ')' : '') : '',
                outcome: o, payload: payload, hasPhoto: !!(o === 'paid' && photoBlob),
                recordedAt: now.toISOString(), createdAt: now.toISOString(),
                status: 'pending', attempts: 0, printCount: 0,
                // Untuk kwitansi cetak (tidak dikirim ke server).
                printInfo: o === 'paid' ? {
                    customerCode: t.customer ? t.customer.customer_code : '', period: t.billing_period ? t.billing_period.code : '',
                    invoices: (t.billings || []).filter(function (b) { return b.status === 'unpaid'; }).map(function (b) { return b.invoice_number; }),
                    availableBefore: avail, collector: state.snap.user ? state.snap.user.name : '',
                    unpaidAfter: unpaidAfter(t, payload.amount),
                } : null,
            };
            var btn = form.querySelector('#ka-save');
            btn.disabled = true;
            try {
                var row = await toRow(item);
                var photoRow = null;
                if (item.hasPhoto) {
                    photoRow = A.sealBytes
                        ? { uuid: item.uuid, enc: await A.sealBytes(photoBlob), type: photoBlob.type, size: photoBlob.size }
                        : { uuid: item.uuid, blob: photoBlob, type: photoBlob.type, size: photoBlob.size };
                }
                await db.transaction('rw', db.queue, db.photos, async function () {
                    await db.queue.add(row);
                    if (photoRow) await db.photos.put(photoRow);
                });
            } catch (e) {
                btn.disabled = false;
                return showErr(storageMessage(e)); // form tetap terisi, tidak ada yang hilang
            }
            state.queue.unshift(item);
            state.formDirty = false;
            toast((o === 'paid' ? 'Setoran ' + rupiah(payload.amount) : 'Kunjungan') + ' tersimpan. Menunggu Sinkronisasi.', 'success');
            if (o === 'paid' && A.print && (await getMeta('printer', {}) || {}).autoPrint !== false) printItem(item, true);
            if (!state.storage.safe) toast('Jangan tutup halaman sampai terkirim.', 'warning');
            location.hash = '#/t/' + t.id;
            render();
            window.scrollTo(0, 0);
            if (navigator.onLine) syncNow('saved');
        });
    }

    function renderLogout() {
        var c = counts();
        var waiting = c.pending + c.failed;
        main.innerHTML = '<div class="card"><div class="card-body">'
            + '<h1 class="h5">Keluar dari akun</h1>'
            + (waiting ? '<p class="small text-danger">' + waiting + ' catatan belum terkirim. Sinkronkan dulu.</p>'
                + '<button type="button" class="btn btn-primary w-100 mb-3" id="ka-sync-btn"></button>'
                + '<div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="ka-force"><label class="form-check-label small" for="ka-force">Tetap keluar (catatan tetap tersimpan di HP ini)</label></div>'
                : '<p class="small">Data tugas di HP ini akan dihapus.</p>')
            + '<button type="button" class="btn btn-danger w-100" id="ka-do-logout"' + (waiting ? ' disabled' : '') + '>Keluar</button>'
            + '<a href="#/" class="btn btn-outline-secondary w-100 mt-2">Batal</a>'
            + '</div></div>';
        renderChrome();
        var force = document.getElementById('ka-force');
        var go = document.getElementById('ka-do-logout');
        if (force) force.addEventListener('change', function () { go.disabled = !force.checked; });
        var sb = document.getElementById('ka-sync-btn');
        if (sb) sb.addEventListener('click', function () { syncNow('logout', true); });
        go.addEventListener('click', doLogout);
    }

    async function doLogout() {
        var uid = state.userId;
        // Data tugas (berisi data pelanggan) dihapus; antrean yang belum terkirim tetap disimpan.
        await db.transaction('rw', db.tasks, db.meta, async function () {
            await db.tasks.where('userId').equals(uid).delete();
            await db.meta.delete('snap:' + uid);
            await db.meta.delete('currentUserId');
        });
        if (A.logout) { await A.logout(); return; }
        if (navigator.serviceWorker && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage({ type: 'clear-shell' });
        if (window.caches) { try { await caches.delete('kolektif-shell'); } catch (e) { /* */ } }
        if (navigator.onLine) {
            try {
                var fd = new FormData(); fd.append('_token', csrf);
                await fetch(CFG.urlLogout, { method: 'POST', body: fd, credentials: 'same-origin', redirect: 'manual' });
            } catch (e) { await setMeta('logoutPending', true); }
        } else {
            await setMeta('logoutPending', true);
        }
        location.href = CFG.urlLogin;
    }

    function render() {
        var hash = location.hash || '#/';
        var m;
        if ((m = hash.match(/^#\/t\/(\d+)/))) renderTask(Number(m[1]));
        else if (hash === '#/antrean') renderQueue();
        else if (hash === '#/keluar') renderLogout();
        else if (hash === '#/printer' && A.print) renderPrinter();
        else renderHome();
    }

    // ───────────────────────── start ─────────────────────────

    async function start() {
        if (NATIVE) state.userId = Number(A.userId) || state.userId; // APK: user dari login native
        if (NATIVE) { /* APK: aset sudah di dalam aplikasi, tanpa service worker */ }
        else if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register(CFG.sw, { scope: CFG.scope }).catch(function (e) {
                state.storageError = 'Mode offline tidak aktif' + (!window.isSecureContext ? ' (butuh HTTPS).' : '. Muat ulang saat online.');
                renderChrome();
            });
        } else {
            // Chrome mematikan service worker di alamat HTTP (bukan localhost) → penyebabnya alamat, bukan browser.
            state.storageError = !window.isSecureContext
                ? 'Alamat ini belum HTTPS, jadi app tidak bisa dipasang & dipakai offline. Hubungi admin.'
                : 'Browser tidak mendukung mode offline. Pakai Chrome terbaru.';
        }
        await checkStorage();
        if (!state.storage.safe) notify('unsafe', unsafeStorageMessage(), 'warning');
        // Mode tidak aman + masih ada transaksi belum terkirim → browser menanyakan sebelum tab ditutup.
        window.addEventListener('beforeunload', function (e) {
            if (!state.storage.safe && openCount() > 0) { e.preventDefault(); e.returnValue = ''; return ''; }
        });
        if (window.matchMedia) {
            var mq = window.matchMedia('(display-mode: standalone)');
            if (mq.addEventListener) mq.addEventListener('change', async function () { await checkStorage(); render(); });
        }

        try {
            await db.open();
        } catch (e) {
            main.innerHTML = '<div class="alert alert-danger">Penyimpanan HP tidak bisa dibuka: ' + h(e.message) + '</div>';
            return;
        }

        // Logout tertunda (dilakukan saat offline) → selesaikan di server sekarang.
        if (!NATIVE && navigator.onLine && await getMeta('logoutPending', false)) {
            await db.meta.delete('logoutPending');
            var fd = new FormData(); fd.append('_token', csrf);
            try { await fetch(CFG.urlLogout, { method: 'POST', body: fd, credentials: 'same-origin', redirect: 'manual' }); } catch (e) { /* */ }
            location.href = CFG.urlLogin;
            return;
        }

        var current = await getMeta('currentUserId', null);
        // Shell berasal dari server untuk user yang sedang login; bila berbeda → ganti akun.
        if (state.userId && current && Number(current) !== state.userId) await switchUser(state.userId);
        else if (!state.userId && current) state.userId = Number(current);
        else if (state.userId && !current) await setMeta('currentUserId', state.userId);

        // Pengiriman yang terputus saat app ditutup → kirim ulang (idempotent di server).
        await db.queue.where('userId').equals(state.userId).filter(function (q) { return q.status === 'sending'; }).modify({ status: 'pending' }); // status tidak terenkripsi
        await pruneHistory();
        await loadLocal();
        render();

        window.addEventListener('hashchange', function () { state.formDirty = false; render(); window.scrollTo(0, 0); });
        window.addEventListener('online', function () { renderChrome(); syncNow('online', true); });
        window.addEventListener('offline', renderChrome);
        document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible' && navigator.onLine) syncNow('visible'); });
        setInterval(function () {
            if (!navigator.onLine || state.syncing) return;
            var due = state.queue.some(function (q) { return q.status === 'pending' && (!q.nextAttemptAt || q.nextAttemptAt <= Date.now()); });
            var stale = !state.snap || (Date.now() - new Date(state.snap.downloadedAt).getTime()) > 15 * 60000;
            if (due || stale || state.netDown) syncNow('interval'); // netDown: cek berkala apakah koneksi sudah pulih
        }, 30000);

        document.getElementById('ka-toast').addEventListener('click', hideToast);
        window.addEventListener('kolektif:notifications', function (ev) {
            var items = ev.detail || [];
            items.forEach(function (n) { toast(n.title, n.priority === 'high' ? 'warning' : 'info'); });
            if (items.some(function (n) { return /^collection\./.test(n.type || ''); }) && navigator.onLine) syncNow('notification', true);
        });
        // Menu ⋮ (web PWA). APK memakai navigasi bawah; elemen menu bisa tidak ada.
        var menuBtn = document.getElementById('ka-menu-btn');
        var menu = document.getElementById('ka-menu');
        if (menuBtn && menu) {
            menuBtn.addEventListener('click', function () { menu.hidden = !menu.hidden; menuBtn.setAttribute('aria-expanded', String(!menu.hidden)); });
            menu.addEventListener('click', function () { menu.hidden = true; menuBtn.setAttribute('aria-expanded', 'false'); });
        }
        var logoutBtn = document.getElementById('ka-logout');
        if (logoutBtn) logoutBtn.addEventListener('click', function () { location.hash = '#/keluar'; });
        var printerLink = document.getElementById('ka-printer-link');
        if (printerLink) printerLink.hidden = !A.print;

        if (navigator.onLine) syncNow('open', true);
    }

    // Untuk uji otomatis / dukungan: status ringkas tanpa data pribadi.
    window.KolektifApp = {
        version: APP_VERSION,
        db: db,
        state: function () { return { userId: state.userId, online: state.online, syncing: state.syncing, needLogin: state.needLogin, counts: counts(), tasks: state.tasks.length, snapshotAt: state.snap && state.snap.downloadedAt, lastSuccessAt: state.syncMeta.lastSuccessAt, storage: Object.assign({}, state.storage) }; },
        sync: function () { return syncNow('debug', true); },
    };

    // APK menunda start sampai login & buka kunci (PIN/sidik jari) selesai.
    if (A.ready) A.ready.then(start); else start();
})();
