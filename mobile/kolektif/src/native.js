/*
 * APK Skytama Kolektif — lapisan native di atas app offline (public/assets/js/kolektif/app.js).
 *
 * Menyediakan window.KolektifAdapter untuk app.js:
 *  - Login akun Gudang → token Bearer disimpan di Android Keystore (KolektifNative.setSecret),
 *    password tidak pernah disimpan.
 *  - Kunci enkripsi data lokal (AES-256-GCM, acak per HP) juga di Keystore; IndexedDB hanya
 *    menyimpan data terenkripsi (seal/open).
 *  - PIN 6 digit (PBKDF2) + sidik jari; terkunci otomatis setelah 2 menit di latar belakang;
 *    5x salah PIN → wajib login ulang (antrean tetap aman).
 *  - Tolak HP root / emulator pada build rilis.
 *  - Cetak kwitansi ke printer thermal Bluetooth 58mm (ESC/POS) tanpa app pihak ketiga.
 *  - Mode ditentukan server setelah login (GET /api/v1/mobile/profile):
 *      collector → app kolektif offline (app.js);  cashier → loket kasir online (cashier.js);
 *      null → tidak punya akses.  Mode terakhir disimpan agar kolektif tetap bisa dibuka offline.
 */
(function () {
    'use strict';

    var CONF = window.KOLEKTIF_CONFIG || {};
    var Cap = window.Capacitor;
    var Native = Cap && (Cap.Plugins.KolektifNative || (Cap.registerPlugin && Cap.registerPlugin('KolektifNative')));
    var gate = document.getElementById('ka-gate');

    var LOCK_AFTER_MS = 2 * 60 * 1000;
    var MAX_PIN_TRIES = 5;
    var PBKDF2_ROUNDS = 150000;

    var session = { token: null, user: null, server: null };
    var aesKey = null;
    var started = false;
    var currentMode = null;   // 'collector' | 'cashier'
    var hiddenAt = null;
    var readyResolve;
    var ready = new Promise(function (r) { readyResolve = r; });

    // ───────────── util ─────────────
    function h(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function b64(bytes) { var s = ''; bytes = new Uint8Array(bytes); for (var i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]); return btoa(s); }
    function unb64(str) { var s = atob(str), out = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) out[i] = s.charCodeAt(i); return out; }
    function trimSlash(u) { return String(u || '').trim().replace(/\/+$/, ''); }

    async function sget(key) { var r = await Native.getSecret({ key: key }); return r && r.value != null ? r.value : null; }
    function sset(key, value) { return Native.setSecret({ key: key, value: String(value) }); }
    function sdel(key) { return Native.removeSecret({ key: key }); }

    // ───────────── enkripsi data lokal ─────────────
    async function loadKey() {
        var raw = await sget('db_key');
        if (!raw) { raw = b64(crypto.getRandomValues(new Uint8Array(32))); await sset('db_key', raw); }
        aesKey = await crypto.subtle.importKey('raw', unb64(raw), 'AES-GCM', false, ['encrypt', 'decrypt']);
    }
    async function seal(obj) {
        if (obj === null || obj === undefined) return obj;
        var iv = crypto.getRandomValues(new Uint8Array(12));
        var ct = await crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, aesKey, new TextEncoder().encode(JSON.stringify(obj)));
        return { __enc: 1, iv: iv, ct: new Uint8Array(ct) };
    }
    async function open(rec) {
        if (!rec || !rec.__enc) return rec;
        var pt = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: rec.iv }, aesKey, rec.ct);
        return JSON.parse(new TextDecoder().decode(pt));
    }
    async function sealBytes(blob) {
        var iv = crypto.getRandomValues(new Uint8Array(12));
        var ct = await crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, aesKey, await blob.arrayBuffer());
        return { iv: iv, ct: new Uint8Array(ct) };
    }
    async function openBytes(enc, type) {
        var pt = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: enc.iv }, aesKey, enc.ct);
        return new Blob([pt], { type: type || 'image/jpeg' });
    }

    // ───────────── PIN ─────────────
    async function pinHash(pin, saltB64) {
        var base = await crypto.subtle.importKey('raw', new TextEncoder().encode(pin), 'PBKDF2', false, ['deriveBits']);
        var bits = await crypto.subtle.deriveBits({ name: 'PBKDF2', hash: 'SHA-256', salt: unb64(saltB64), iterations: PBKDF2_ROUNDS }, base, 256);
        return b64(bits);
    }
    function equalB64(a, b) { if (!a || !b || a.length !== b.length) return false; var r = 0; for (var i = 0; i < a.length; i++) r |= a.charCodeAt(i) ^ b.charCodeAt(i); return r === 0; }

    // ───────────── layar (gate) ─────────────
    function showGate(html) { gate.innerHTML = '<div class="ka-gate-box">' + html + '</div>'; gate.hidden = false; }
    function hideGate() { gate.hidden = true; gate.innerHTML = ''; }
    function gateError(msg) { var e = gate.querySelector('[data-err]'); if (e) { e.textContent = msg || ''; e.hidden = !msg; } }
    function brand(sub) {
        return '<div class="text-center mb-3"><div class="ka-gate-logo"><i class="bx bx-receipt"></i></div>'
            + '<h1 class="h5 mb-0">Skytama Kolektif</h1>' + (sub ? '<div class="small text-muted">' + h(sub) + '</div>' : '') + '</div>';
    }

    function screenInsecure(reason) {
        showGate(brand() + '<div class="alert alert-danger">HP ini tidak aman untuk aplikasi penagihan (' + h(reason) + '). Gunakan HP lain yang tidak di-root.</div>');
    }

    function screenLogin(message) {
        return new Promise(function (resolve) {
            showGate(brand('Masuk dengan akun Gudang')
                + (message ? '<div class="alert alert-warning small py-2">' + h(message) + '</div>' : '')
                + '<form id="g-login" novalidate>'
                + '<div class="alert alert-danger small py-2" data-err hidden></div>'
                + '<label class="form-label" for="g-server">Alamat server</label>'
                + '<input class="form-control mb-2" id="g-server" type="url" inputmode="url" autocomplete="off" value="' + h(session.server || CONF.defaultServer || '') + '"' + (CONF.lockServer ? ' readonly' : '') + '>'
                + '<label class="form-label" for="g-email">Email</label>'
                + '<input class="form-control mb-2" id="g-email" type="email" autocomplete="username" value="' + h(session.lastEmail || '') + '">'
                + '<label class="form-label" for="g-pass">Password</label>'
                + '<input class="form-control mb-3" id="g-pass" type="password" autocomplete="current-password">'
                + '<button class="btn btn-primary btn-lg w-100" id="g-submit">Masuk</button></form>');
            var form = document.getElementById('g-login');
            form.addEventListener('submit', async function (ev) {
                ev.preventDefault();
                gateError('');
                var server = trimSlash(document.getElementById('g-server').value);
                var email = document.getElementById('g-email').value.trim();
                var pass = document.getElementById('g-pass').value;
                if (!/^https?:\/\//i.test(server)) return gateError('Alamat server harus diawali https://');
                if (!CONF.allowHttp && !/^https:\/\//i.test(server)) return gateError('Demi keamanan, server wajib HTTPS.');
                if (!email || !pass) return gateError('Isi email dan password.');
                var btn = document.getElementById('g-submit');
                btn.disabled = true; btn.textContent = 'Memeriksa…';
                try {
                    var res = await fetch(server + '/api/v1/auth/login', {
                        method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
                        body: JSON.stringify({ email: email, password: pass }), credentials: 'omit',
                    });
                    var data = {};
                    try { data = await res.json(); } catch (e) { /* */ }
                    if (!res.ok || !data.data || !data.data.token) {
                        btn.disabled = false; btn.textContent = 'Masuk';
                        return gateError((data && data.message) || ('Login gagal (HTTP ' + res.status + ').'));
                    }
                    var user = { id: data.data.user.id, name: data.data.user.name };
                    var previous = session.user;
                    session.token = data.data.token; session.user = user; session.server = server; session.lastEmail = email;
                    await sset('token', session.token);
                    await sset('user', JSON.stringify(user));
                    await sset('server', server);
                    await sset('last_email', email);
                    // Ganti akun → PIN lama tidak berlaku untuk akun baru.
                    if (previous && previous.id !== user.id) { await sdel('pin_hash'); await sdel('pin_salt'); }
                    await sset('pin_tries', '0');
                    resolve({ switched: !!(previous && previous.id !== user.id) });
                } catch (e) {
                    btn.disabled = false; btn.textContent = 'Masuk';
                    gateError('Tidak bisa terhubung ke server. Periksa alamat & internet.');
                }
            });
        });
    }

    function pinPad(id) {
        return '<input class="form-control form-control-lg text-center ka-pin" id="' + id + '" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off">';
    }

    function screenSetPin() {
        return new Promise(function (resolve) {
            showGate(brand('Buat PIN 6 angka untuk membuka app')
                + '<form id="g-pin" novalidate><div class="alert alert-danger small py-2" data-err hidden></div>'
                + '<label class="form-label" for="g-pin1">PIN baru</label>' + pinPad('g-pin1')
                + '<label class="form-label mt-2" for="g-pin2">Ulangi PIN</label>' + pinPad('g-pin2')
                + '<button class="btn btn-primary btn-lg w-100 mt-3">Simpan PIN</button></form>');
            document.getElementById('g-pin1').focus();
            document.getElementById('g-pin').addEventListener('submit', async function (ev) {
                ev.preventDefault();
                var a = document.getElementById('g-pin1').value, b = document.getElementById('g-pin2').value;
                if (!/^\d{6}$/.test(a)) return gateError('PIN harus 6 angka.');
                if (/^(\d)\1{5}$/.test(a) || a === '123456' || a === '654321') return gateError('PIN terlalu mudah ditebak.');
                if (a !== b) return gateError('PIN tidak sama.');
                var salt = b64(crypto.getRandomValues(new Uint8Array(16)));
                await sset('pin_salt', salt);
                await sset('pin_hash', await pinHash(a, salt));
                await sset('pin_tries', '0');
                resolve();
            });
        });
    }

    function screenUnlock() {
        return new Promise(async function (resolve) {
            var bio = false;
            try { bio = (await Native.biometricAvailable()).available; } catch (e) { bio = false; }
            showGate(brand(session.user ? session.user.name : '')
                + '<form id="g-unlock" novalidate><div class="alert alert-danger small py-2" data-err hidden></div>'
                + '<label class="form-label" for="g-pin">Masukkan PIN</label>' + pinPad('g-pin')
                + '<button class="btn btn-primary btn-lg w-100 mt-3">Buka</button>'
                + (bio ? '<button type="button" class="btn btn-outline-primary btn-lg w-100 mt-2" id="g-bio"><i class="bx bx-fingerprint me-1"></i>Sidik jari</button>' : '')
                + '<button type="button" class="btn btn-link w-100 mt-2" id="g-forgot">Lupa PIN? Login ulang</button></form>');
            var tryBio = async function () {
                try { var r = await Native.biometricAuth({ reason: 'Buka Skytama Kolektif' }); if (r && r.ok) { await sset('pin_tries', '0'); resolve(); } }
                catch (e) { /* dibatalkan → pakai PIN */ }
            };
            if (bio) { document.getElementById('g-bio').addEventListener('click', tryBio); tryBio(); }
            else document.getElementById('g-pin').focus();
            document.getElementById('g-forgot').addEventListener('click', async function () {
                await forgetLogin();
                location.reload();
            });
            document.getElementById('g-unlock').addEventListener('submit', async function (ev) {
                ev.preventDefault();
                var pin = document.getElementById('g-pin').value;
                var ok = equalB64(await pinHash(pin, await sget('pin_salt')), await sget('pin_hash'));
                if (ok) { await sset('pin_tries', '0'); return resolve(); }
                var tries = Number(await sget('pin_tries') || 0) + 1;
                await sset('pin_tries', String(tries));
                if (tries >= MAX_PIN_TRIES) {
                    await forgetLogin();
                    alert('PIN salah ' + MAX_PIN_TRIES + ' kali. Silakan login ulang. Catatan yang belum terkirim tetap aman.');
                    return location.reload();
                }
                document.getElementById('g-pin').value = '';
                gateError('PIN salah. Sisa ' + (MAX_PIN_TRIES - tries) + ' percobaan.');
            });
        });
    }

    /** Hapus token & PIN (antrean & kunci enkripsi tetap, agar catatan belum terkirim bisa dikirim). */
    async function forgetLogin() {
        session.token = null;
        await sdel('token'); await sdel('pin_hash'); await sdel('pin_salt'); await sdel('pin_tries');
    }

    async function lockNow() {
        if (!(await sget('pin_hash'))) return;
        await screenUnlock();
        hideGate();
    }

    // ───────────── cetak ─────────────
    async function sendToPrinter(address, bytes) {
        await Native.print({ address: address, data: b64(bytes) });
    }

    // ───────────── API server (Bearer) ─────────────
    function NetError(msg) { this.name = 'NetError'; this.message = msg; }
    async function apiCall(method, path, body, timeoutMs) {
        var ctrl = new AbortController();
        var timer = setTimeout(function () { ctrl.abort(); }, timeoutMs || 20000);
        var res;
        try {
            res = await fetch(session.server + path, {
                method: method, credentials: 'omit', cache: 'no-store', signal: ctrl.signal,
                headers: Object.assign({ 'Accept': 'application/json', 'Authorization': 'Bearer ' + session.token }, body ? { 'Content-Type': 'application/json' } : {}),
                body: body ? JSON.stringify(body) : undefined,
            });
        } catch (e) {
            throw new NetError(e.name === 'AbortError' ? 'Koneksi terlalu lambat.' : 'Tidak ada koneksi ke server.');
        } finally { clearTimeout(timer); }
        var data = {};
        try { data = await res.json(); } catch (e) { /* */ }
        return { status: res.status, data: data };
    }
    function firstError(data) {
        if (data && data.errors) { var k = Object.keys(data.errors)[0]; if (k) return data.errors[k][0]; }
        return (data && data.message) || 'Terjadi kesalahan.';
    }
    async function apiOrThrow(method, path, body, timeoutMs) {
        var r = await apiCall(method, path, body, timeoutMs);
        if (r.status === 401) { window.KolektifAdapter.onAuthExpired(); throw new Error('Sesi login berakhir.'); }
        if (r.status >= 400) throw new Error(firstError(r.data));
        return r.data.data;
    }

    // ───────────── adapter untuk app.js ─────────────
    var urls = {};
    function setUrls() {
        var base = session.server + '/api/v1/collection/my/offline/';
        urls.snapshot = base + 'snapshot'; urls.sync = base + 'sync'; urls.items = base + 'items'; urls.heartbeat = base + 'heartbeat';
    }

    window.KolektifAdapter = {
        mode: 'native',
        ready: ready,
        get userId() { return session.user ? session.user.id : null; },
        urls: urls,
        credentials: 'omit',
        headers: function () { return session.token ? { 'Authorization': 'Bearer ' + session.token } : {}; },
        seal: seal, open: open, sealBytes: sealBytes, openBytes: openBytes,
        onAuthExpired: async function () {
            if (!gate.hidden) return;
            var r = await screenLogin('Sesi berakhir. Login lagi untuk mengirim catatan (data di HP aman).');
            if (r.switched) return location.reload();
            setUrls();
            hideGate();
            if (currentMode === 'collector' && window.KolektifApp) window.KolektifApp.sync();
        },
        logout: async function () {
            // Akhiri sesi bertugas & hentikan cek notifikasi sebelum token dihapus.
            try {
                var duty = await Native.dutyStatus();
                if (duty.active) await Native.stopDuty({ reason: 'logout' });
                await Native.flushLocations();
                await Native.disableNotifications();
            } catch (e) { /* tetap keluar */ }
            try {
                await fetch(session.server + '/api/v1/auth/logout', { method: 'POST', headers: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + session.token }, credentials: 'omit' });
            } catch (e) { /* offline: token tetap dihapus dari HP */ }
            await forgetLogin();
            await sdel('user');
            location.hash = '';
            location.reload();
        },
        // ── lokasi & bertugas (APK) ──
        /** Geotag sekali ambil. Tidak pernah melempar: {available:false} bila GPS/izin tidak ada. */
        getLocation: async function (timeoutMs) {
            try { return await Native.getLocation({ timeoutMs: timeoutMs || 10000 }); }
            catch (e) { return { available: false, reason: 'error' }; }
        },
        startDuty: function (intervalMinutes) {
            var id = (crypto.randomUUID && crypto.randomUUID()) || ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, function (c) {
                return (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16);
            });
            return Native.startDuty({ sessionUuid: id, intervalMinutes: intervalMinutes || 10 });
        },
        stopDuty: function (reason) { return Native.stopDuty({ reason: reason || 'manual' }); },
        dutyStatus: function () { return Native.dutyStatus(); },
        flushLocations: function () { return Native.flushLocations(); },
        api: apiCall,
        apiOrThrow: apiOrThrow,
        firstError: firstError,
        store: { get: sget, set: sset },
        get user() { return session.user; },
        lockNow: function () { return lockNow(); },
        /** Izin cetak dari server (aturan sama dengan web). local_prints: cetak offline sebelumnya. */
        authorizePrint: function (type, id, localPrints) {
            return apiOrThrow('POST', '/api/v1/receipts/print', { type: type, id: id, local_prints: localPrints || 0 });
        },
        requestReprint: function (type, id, reason) {
            return apiOrThrow('POST', '/api/v1/receipts/reprint-requests', { type: type, id: id, reason: reason });
        },
        printBytes: sendToPrinter,
        printers: async function () { return (await Native.printers()).devices || []; },
        print: function (ctx) { return sendToPrinter(ctx.printer.address, window.KolektifEscPos.receipt(ctx)); },
        testPrint: function (printer, company, design) { return sendToPrinter(printer.address, window.KolektifEscPos.testPage(company, design)); },
    };

    // ───────────── mode (kolektif / kasir) ─────────────
    /**
     * Tanya server mode akun ini. Offline: pakai mode terakhir milik user yang sama
     * (kolektif boleh offline; kasir akan menunggu online di cashier.js).
     */
    async function resolveMode() {
        for (;;) {
            var r = null;
            try { r = await apiCall('GET', '/api/v1/mobile/profile', null, 15000); } catch (e) { r = null; }
            if (r && r.status === 401) {
                await forgetLogin();
                var again = await screenLogin('Sesi berakhir. Silakan login lagi.');
                if (again.switched) return location.reload();
                if (!(await sget('pin_hash'))) await screenSetPin();
                continue;
            }
            if (r && r.status === 200 && r.data.data) {
                var p = r.data.data;
                await sset('profile', JSON.stringify({ userId: session.user.id, mode: p.mode, company: p.company, permissions: p.permissions, message: p.message, receipt_design: p.receipt_design }));
                return p;
            }
            var cached = await sget('profile');
            cached = cached ? JSON.parse(cached) : null;
            if (cached && cached.userId === session.user.id && cached.mode) return cached;
            await new Promise(function (resolve) {
                showGate(brand(session.user ? session.user.name : '') + '<div class="alert alert-warning">Butuh internet untuk menyiapkan aplikasi pertama kali.</div>'
                    + '<button class="btn btn-primary w-100" id="g-retry">Coba lagi</button>');
                document.getElementById('g-retry').addEventListener('click', resolve);
            });
        }
    }

    function screenNoAccess(message) {
        showGate(brand(session.user ? session.user.name : '') + '<div class="alert alert-danger">' + h(message || 'Akun ini tidak punya akses aplikasi.') + '</div>'
            + '<button class="btn btn-outline-danger w-100" id="g-out">Keluar</button>');
        document.getElementById('g-out').addEventListener('click', function () { window.KolektifAdapter.logout(); });
    }

    // ───────────── notifikasi dari server ─────────────
    /**
     * Notifikasi Pusat Notifikasi → HP. Saat app tertutup: WorkManager (±15 menit) menampilkan
     * notifikasi Android. Saat app dibuka: dicek tiap menit & saat kembali tampil, lalu
     * diteruskan ke app (event "kolektif:notifications") untuk ditampilkan & memicu sinkron.
     */
    async function startNotifications() {
        try { await Native.enableNotifications({ init: true }); } catch (e) { /* izin ditolak: tetap jalan tanpa notifikasi */ }
        var poll = async function () {
            if (document.visibilityState !== 'visible' || !gate.hidden) return;
            try {
                var r = await Native.pollNotifications({ showSystem: false });
                if (r.items && r.items.length) window.dispatchEvent(new CustomEvent('kolektif:notifications', { detail: r.items }));
            } catch (e) { /* offline */ }
        };
        poll();
        setInterval(poll, 60000);
        document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') setTimeout(poll, 1500); });
    }

    // ───────────── alur awal ─────────────
    async function boot() {
        if (!Native) { showGate(brand() + '<div class="alert alert-danger">Komponen native tidak tersedia.</div>'); return; }

        var sec = await Native.deviceSecurity();
        if ((sec.rooted || sec.emulator) && !sec.debuggable) {
            return screenInsecure(sec.rooted ? 'root terdeteksi' : 'emulator');
        }

        await loadKey();
        session.token = await sget('token');
        session.server = await sget('server');
        session.lastEmail = await sget('last_email');
        var u = await sget('user');
        session.user = u ? JSON.parse(u) : null;

        if (!session.token || !session.user) await screenLogin();
        if (!(await sget('pin_hash'))) await screenSetPin();
        else await screenUnlock();

        setUrls();
        var profile = await resolveMode();
        if (!profile || !profile.mode) return screenNoAccess(profile && profile.message);
        hideGate();
        started = true;
        currentMode = profile.mode;
        startNotifications();
        if (profile.mode === 'cashier') {
            // Loket kasir (online). app.js kolektif tidak dijalankan (ready tidak pernah selesai).
            window.KolektifCashier.start({ adapter: window.KolektifAdapter, profile: profile, server: session.server });
        } else {
            readyResolve();
        }
        if (sec.debuggable && (sec.rooted || sec.emulator)) {
            setTimeout(function () { console.warn('Build debug: pemeriksaan root/emulator dilewati.'); }, 0);
        }
    }

    // Kunci otomatis saat app lama di latar belakang.
    document.addEventListener('visibilitychange', function () {
        if (!started) return;
        if (document.visibilityState === 'hidden') hiddenAt = Date.now();
        else if (hiddenAt && Date.now() - hiddenAt > LOCK_AFTER_MS && gate.hidden) { hiddenAt = null; lockNow(); }
    });
    document.addEventListener('click', function (e) {
        var t = e.target.closest && e.target.closest('#ka-lock-now');
        if (t && started) lockNow();
    });

    boot().catch(function (e) {
        showGate(brand() + '<div class="alert alert-danger">Gagal memulai: ' + h(e && e.message ? e.message : e) + '</div>');
    });
})();
