/*
 * APK Skytama Kolektif — lapisan native di atas app offline (public/assets/js/kolektif/app.js).
 *
 * Menyediakan window.KolektifAdapter untuk app.js:
 *  - Login akun Gudang → token Bearer disimpan di Android Keystore (KolektifNative.setSecret),
 *    password tidak pernah disimpan.
 *  - Kunci enkripsi data lokal (AES-256-GCM, acak per HP) juga di Keystore; IndexedDB hanya
 *    menyimpan data terenkripsi (seal/open).
 *  - PIN 6 digit (PBKDF2) + sidik jari, papan angka di layar; terkunci otomatis setelah 2 menit di
 *    latar belakang; 5x salah PIN → wajib login ulang (antrean tetap aman). Token kedaluwarsa /
 *    dicabut TIDAK menghapus PIN (cukup login ulang); PIN baru hanya bila ganti akun / lupa PIN.
 *  - Login memakai nama token Gudang "mobile" (terpisah dari web "billing"), jadi login di web
 *    tidak mematikan sesi di HP.
 *  - Navigasi bawah (Beranda/Antrean/Printer/Akun atau Transaksi/Kas/Printer/Akun), lembar Akun
 *    (versi app, server, kunci, keluar), tombol Kembali Android (window.KolektifBack).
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
    var VERSION = CONF.version || '-';
    // Dikirim di setiap request: server menolak (426) APK di bawah versi minimum yang diatur admin.
    var VERSION_HEADER = { 'X-Kolektif-Version': VERSION };
    var updateInfo = null;    // diisi saat server menolak versi ini (426)
    var profileInfo = null;   // profil terakhir dari server (mode, izin)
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
    function showGate(html) {
        gate.innerHTML = '<div class="ka-gate-hero"></div><div class="ka-gate-box">' + html + '</div>'
            + '<div class="ka-gate-version">Skytama Kolektif v' + h(VERSION) + (CONF.release ? '' : ' · uji') + '</div>';
        gate.hidden = false;
        document.body.classList.add('ka-gated');
    }
    function hideGate() { gate.hidden = true; gate.innerHTML = ''; document.body.classList.remove('ka-gated'); }
    function gateError(msg) {
        var e = gate.querySelector('[data-err]');
        if (e) { e.textContent = msg || ''; e.hidden = !msg; }
        var box = gate.querySelector('.ka-gate-box');
        if (msg && box) { box.classList.remove('ka-shake'); void box.offsetWidth; box.classList.add('ka-shake'); }
    }
    function brand(sub) {
        return '<div class="text-center mb-3"><div class="ka-gate-logo"><img src="assets/img/pwa/kolektif-any-192.png" alt=""></div>'
            + '<h1 class="h5 mb-1">Skytama Kolektif</h1>' + (sub ? '<div class="small text-muted">' + h(sub) + '</div>' : '') + '</div>';
    }

    function screenInsecure(reason) {
        showGate(brand() + '<div class="alert alert-danger">HP ini tidak aman untuk aplikasi penagihan (' + h(reason) + '). Gunakan HP lain yang tidak di-root.</div>');
    }

    function screenLogin(message) {
        return new Promise(function (resolve) {
            var serverValue = session.server || CONF.defaultServer || '';
            var showServer = !CONF.lockServer && !serverValue;
            showGate(brand('Masuk dengan akun Gudang')
                + (message ? '<div class="alert alert-warning small py-2">' + h(message) + '</div>' : '')
                + '<form id="g-login" novalidate autocomplete="on">'
                + '<div class="alert alert-danger small py-2" data-err hidden></div>'
                + '<label class="form-label" for="g-email">Email</label>'
                + '<div class="input-group input-group-merge mb-3"><span class="input-group-text"><i class="bx bx-envelope"></i></span>'
                + '<input class="form-control" id="g-email" type="email" inputmode="email" autocomplete="username" placeholder="nama@skytama.com" value="' + h(session.lastEmail || '') + '"></div>'
                + '<label class="form-label" for="g-pass">Password</label>'
                + '<div class="input-group input-group-merge mb-3"><span class="input-group-text"><i class="bx bx-lock-alt"></i></span>'
                + '<input class="form-control" id="g-pass" type="password" autocomplete="current-password" placeholder="••••••••">'
                + '<button type="button" class="input-group-text" id="g-eye" aria-label="Tampilkan password"><i class="bx bx-show"></i></button></div>'
                + '<div id="g-server-wrap"' + (showServer ? '' : ' hidden') + '><label class="form-label" for="g-server">Alamat server</label>'
                + '<input class="form-control mb-3" id="g-server" type="url" inputmode="url" autocomplete="off" placeholder="https://billing.contoh.id" value="' + h(serverValue) + '"' + (CONF.lockServer ? ' readonly' : '') + '></div>'
                + '<button class="btn btn-primary btn-lg w-100" id="g-submit">Masuk</button>'
                + (CONF.lockServer || showServer ? '' : '<button type="button" class="btn btn-link btn-sm w-100 mt-2" id="g-server-toggle"><i class="bx bx-server me-1"></i>Server: ' + h(serverValue.replace(/^https?:\/\//, '')) + '</button>')
                + '</form>');
            var eye = document.getElementById('g-eye');
            eye.addEventListener('click', function () {
                var p = document.getElementById('g-pass'), show = p.type === 'password';
                p.type = show ? 'text' : 'password';
                eye.innerHTML = '<i class="bx ' + (show ? 'bx-hide' : 'bx-show') + '"></i>';
            });
            var toggle = document.getElementById('g-server-toggle');
            if (toggle) toggle.addEventListener('click', function () { document.getElementById('g-server-wrap').hidden = false; toggle.hidden = true; });
            (session.lastEmail ? document.getElementById('g-pass') : document.getElementById('g-email')).focus();
            var form = document.getElementById('g-login');
            form.addEventListener('submit', async function (ev) {
                ev.preventDefault();
                gateError('');
                var server = trimSlash(document.getElementById('g-server').value);
                var email = document.getElementById('g-email').value.trim();
                var pass = document.getElementById('g-pass').value;
                if (!/^https?:\/\//i.test(server)) { document.getElementById('g-server-wrap').hidden = false; return gateError('Alamat server harus diawali https://'); }
                if (!CONF.allowHttp && !/^https:\/\//i.test(server)) return gateError('Demi keamanan, server wajib HTTPS.');
                if (!email || !pass) return gateError('Isi email dan password.');
                var btn = document.getElementById('g-submit');
                btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Memeriksa…';
                try {
                    var res = await fetch(server + '/api/v1/auth/login', {
                        method: 'POST', headers: Object.assign({ 'Accept': 'application/json', 'Content-Type': 'application/json' }, VERSION_HEADER),
                        // "mobile": token HP terpisah dari login web Billing.
                        body: JSON.stringify({ email: email, password: pass, application: 'mobile' }), credentials: 'omit',
                    });
                    var data = {};
                    try { data = await res.json(); } catch (e) { /* */ }
                    if (res.status === 426) { session.server = server; return screenUpdate(data); }
                    if (!res.ok || !data.data || !data.data.token) {
                        btn.disabled = false; btn.textContent = 'Masuk';
                        return gateError((data && data.message) || ('Login gagal (HTTP ' + res.status + ').'));
                    }
                    var user = { id: data.data.user.id, name: data.data.user.name };
                    var previous = session.user;
                    var switched = !!(previous && previous.id !== user.id);
                    session.token = data.data.token; session.user = user; session.server = server; session.lastEmail = email;
                    await sset('token', session.token);
                    await sset('user', JSON.stringify(user));
                    await sset('server', server);
                    await sset('last_email', email);
                    // Ganti akun → PIN lama tidak berlaku untuk akun baru. Akun sama → PIN tetap.
                    if (switched) { await sdel('pin_hash'); await sdel('pin_salt'); await sdel('profile'); }
                    await sset('pin_tries', '0');
                    resolve({ switched: switched });
                } catch (e) {
                    btn.disabled = false; btn.textContent = 'Masuk';
                    gateError('Tidak bisa terhubung ke server. Periksa internet' + (showServer ? ' & alamat server.' : '.'));
                }
            });
        });
    }

    /**
     * Papan angka PIN 6 digit di layar (tanpa keyboard sistem). opts: { title, sub, bio: fn|null,
     * extra: html tombol tambahan }. onComplete(pin) dipanggil saat 6 digit terisi; kembalikan
     * false/pesan untuk mengosongkan & menampilkan kesalahan.
     */
    function pinScreen(opts, onComplete) {
        var pin = '';
        showGate(brand(opts.sub || '')
            + '<div class="text-center fw-semibold mb-2" id="g-pin-title">' + h(opts.title) + '</div>'
            + '<div class="ka-pin-dots" aria-live="polite" aria-label="PIN">' + '<span></span>'.repeat(6) + '</div>'
            + '<div class="alert alert-danger small py-2 text-center" data-err hidden></div>'
            + '<div class="ka-keypad" role="group" aria-label="Papan angka PIN">'
            + ['1', '2', '3', '4', '5', '6', '7', '8', '9'].map(function (k) { return '<button type="button" data-k="' + k + '">' + k + '</button>'; }).join('')
            + (opts.bio ? '<button type="button" data-k="bio" aria-label="Sidik jari"><i class="bx bx-fingerprint"></i></button>' : '<span></span>')
            + '<button type="button" data-k="0">0</button>'
            + '<button type="button" data-k="del" aria-label="Hapus"><i class="bx bx-left-arrow-alt"></i></button>'
            + '</div>' + (opts.extra || ''));
        var dots = gate.querySelectorAll('.ka-pin-dots span');
        var busy = false;
        var paint = function () { dots.forEach(function (d, i) { d.classList.toggle('on', i < pin.length); }); };
        var press = async function (k) {
            if (busy) return;
            if (k === 'bio') { if (opts.bio) opts.bio(); return; }
            if (k === 'del') { pin = pin.slice(0, -1); paint(); return; }
            if (pin.length >= 6) return;
            pin += k; paint();
            if (pin.length === 6) {
                busy = true;
                var res = await onComplete(pin);
                busy = false;
                if (res !== true) { pin = ''; paint(); if (typeof res === 'string') gateError(res); }
            }
        };
        gate.querySelectorAll('.ka-keypad [data-k]').forEach(function (b) {
            b.addEventListener('click', function () { press(b.dataset.k); });
        });
        // Keyboard fisik / emulator juga bisa.
        gate.onkeydown = function (e) { if (/^\d$/.test(e.key)) press(e.key); else if (e.key === 'Backspace') press('del'); };
        gate.tabIndex = -1; gate.focus();
        return { setTitle: function (t) { document.getElementById('g-pin-title').textContent = t; pin = ''; paint(); gateError(''); } };
    }

    function screenSetPin() {
        return new Promise(function (resolve) {
            var first = null;
            var ui = pinScreen({ title: 'Buat PIN 6 angka', sub: 'PIN dipakai untuk membuka app di HP ini' }, async function (pin) {
                if (first === null) {
                    if (/^(\d)\1{5}$/.test(pin) || '0123456789'.indexOf(pin) >= 0 || '9876543210'.indexOf(pin) >= 0) return 'PIN terlalu mudah ditebak. Coba angka lain.';
                    first = pin;
                    ui.setTitle('Ulangi PIN');
                    return false;
                }
                if (pin !== first) { first = null; ui.setTitle('Buat PIN 6 angka'); return 'PIN tidak sama. Ulangi dari awal.'; }
                var salt = b64(crypto.getRandomValues(new Uint8Array(16)));
                await sset('pin_salt', salt);
                await sset('pin_hash', await pinHash(pin, salt));
                await sset('pin_tries', '0');
                resolve();
                return true;
            });
        });
    }

    function screenUnlock() {
        return new Promise(async function (resolve) {
            var bio = false;
            try { bio = (await Native.biometricAvailable()).available; } catch (e) { bio = false; }
            var done = false;
            var finish = async function () { if (done) return; done = true; await sset('pin_tries', '0'); resolve(); };
            var tryBio = async function () {
                try { var r = await Native.biometricAuth({ reason: 'Buka Skytama Kolektif' }); if (r && r.ok) finish(); }
                catch (e) { /* dibatalkan → pakai PIN */ }
            };
            pinScreen({
                title: 'Masukkan PIN', sub: session.user ? 'Halo, ' + session.user.name : '',
                bio: bio ? tryBio : null,
                extra: '<button type="button" class="btn btn-link btn-sm w-100 mt-2" id="g-forgot">Lupa PIN? Login ulang</button>',
            }, async function (pin) {
                var ok = equalB64(await pinHash(pin, await sget('pin_salt')), await sget('pin_hash'));
                if (ok) { finish(); return true; }
                var tries = Number(await sget('pin_tries') || 0) + 1;
                await sset('pin_tries', String(tries));
                if (tries >= MAX_PIN_TRIES) {
                    await forgetLogin();
                    alert('PIN salah ' + MAX_PIN_TRIES + ' kali. Silakan login ulang. Catatan yang belum terkirim tetap aman.');
                    location.reload();
                    return true;
                }
                return 'PIN salah. Sisa ' + (MAX_PIN_TRIES - tries) + ' percobaan.';
            });
            document.getElementById('g-forgot').addEventListener('click', async function () {
                if (!confirm('Lupa PIN? Anda perlu login ulang dengan password Gudang, lalu membuat PIN baru. Catatan yang belum terkirim tetap aman.')) return;
                await forgetLogin();
                location.reload();
            });
            if (bio) tryBio();
        });
    }

    /** Token ditolak server (kedaluwarsa / dicabut): hanya token yang dihapus, PIN tetap. */
    async function expireToken() {
        session.token = null;
        await sdel('token');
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
                headers: Object.assign({ 'Accept': 'application/json', 'Authorization': 'Bearer ' + session.token }, VERSION_HEADER, body ? { 'Content-Type': 'application/json' } : {}),
                body: body ? JSON.stringify(body) : undefined,
            });
        } catch (e) {
            throw new NetError(e.name === 'AbortError' ? 'Koneksi terlalu lambat.' : 'Tidak ada koneksi ke server.');
        } finally { clearTimeout(timer); }
        var data = {};
        try { data = await res.json(); } catch (e) { /* */ }
        if (res.status === 426) screenUpdate(data);
        return { status: res.status, data: data };
    }

    // ───────────── versi tidak didukung (426) ─────────────
    function newerThan(a, b) {
        var x = String(a || '').split('.').map(Number), y = String(b || '').split('.').map(Number);
        for (var i = 0; i < 3; i++) { if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) > (y[i] || 0); }
        return false;
    }
    /** Link unduhan hanya dibuka bila berada di server yang sama (bukan link sembarang). */
    function safeDownloadUrl(url) {
        return url && session.server && String(url).indexOf(session.server + '/') === 0 ? url : null;
    }
    async function openDownload(url) {
        try { await Native.openUrl({ url: url }); }
        catch (e) { alert('Tidak bisa membuka link. Buka manual di browser:\n' + url); }
    }
    /**
     * Server menolak versi APK ini: layar penuh "Perbarui aplikasi". Data di HP (antrean, PIN) tidak
     * disentuh; setelah APK baru dipasang di atasnya, antrean langsung terkirim.
     */
    function screenUpdate(info) {
        info = info || {};
        if (updateInfo && !gate.hidden && document.getElementById('g-update')) return;
        updateInfo = info;
        closeAccount();
        var url = safeDownloadUrl(info.download_url);
        showGate(brand('Pembaruan wajib')
            + '<div class="text-center mb-3" id="g-update"><span class="ka-update-icon"><i class="bx bx-cloud-download"></i></span></div>'
            + '<h2 class="h5 text-center mb-2">Perbarui aplikasi</h2>'
            + '<p class="small text-center text-muted mb-3">Versi ini sudah tidak bisa terhubung ke server. Pasang versi terbaru untuk melanjutkan.</p>'
            + '<div class="ka-update-versions mb-3"><div><span>Versi Anda</span><strong>' + h(VERSION) + '</strong></div>'
            + '<div><span>Versi minimal</span><strong>' + h(info.min_version || '-') + '</strong></div>'
            + (info.latest_version ? '<div><span>Terbaru</span><strong class="text-success">' + h(info.latest_version) + '</strong></div>' : '') + '</div>'
            + '<div class="alert alert-success small py-2"><i class="bx bx-shield-quarter me-1"></i>Catatan yang belum terkirim tetap aman dan otomatis terkirim setelah diperbarui. Jangan hapus aplikasi lama — pasang versi baru di atasnya.</div>'
            + (url
                ? '<button type="button" class="btn btn-primary btn-lg w-100 mb-2" id="g-download"><i class="bx bx-download me-1"></i>Unduh versi terbaru</button>'
                + '<div class="small text-muted text-center mb-2">Setelah terunduh, buka file APK lalu pilih <strong>Perbarui / Instal</strong>.</div>'
                : '<div class="alert alert-warning small py-2">Minta file APK terbaru ke admin.</div>')
            + '<button type="button" class="btn btn-outline-secondary w-100" id="g-update-retry">Sudah diperbarui? Coba lagi</button>');
        if (url) document.getElementById('g-download').addEventListener('click', function () { openDownload(url); });
        document.getElementById('g-update-retry').addEventListener('click', function () { location.reload(); });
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
        headers: function () { return Object.assign(session.token ? { 'Authorization': 'Bearer ' + session.token } : {}, VERSION_HEADER); },
        onUpdateRequired: function (info) { screenUpdate(info); },
        seal: seal, open: open, sealBytes: sealBytes, openBytes: openBytes,
        onAuthExpired: async function () {
            if (!gate.hidden) return;
            await expireToken();
            var r = await screenLogin('Sesi login berakhir. Login lagi untuk melanjutkan (data di HP aman, PIN tidak berubah).');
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
                await fetch(session.server + '/api/v1/auth/logout', { method: 'POST', headers: Object.assign({ 'Accept': 'application/json', 'Authorization': 'Bearer ' + session.token }, VERSION_HEADER), credentials: 'omit' });
            } catch (e) { /* offline: token tetap dihapus dari HP */ }
            await forgetLogin();
            await sdel('user');
            location.hash = '';
            location.reload();
        },
        // ── lokasi & bertugas (APK) ──
        /** Geotag sekali ambil. Tidak pernah melempar: {available:false} bila GPS/izin tidak ada. */
        permissionStatus: permissionStatus,
        requestPermission: askPermission,
        openSettings: openSettings,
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
                // Token kedaluwarsa / dicabut: login ulang saja, PIN tetap (akun sama).
                await expireToken();
                var again = await screenLogin('Sesi login berakhir. Login lagi untuk melanjutkan (PIN tidak berubah).');
                if (again.switched) return location.reload();
                setUrls();
                continue;
            }
            if (r && r.status === 200 && r.data.data) {
                var p = r.data.data;
                profileInfo = p;
                await sset('profile', JSON.stringify({ userId: session.user.id, mode: p.mode, company: p.company, permissions: p.permissions, message: p.message, receipt_design: p.receipt_design, app: p.app }));
                return p;
            }
            var cached = await sget('profile');
            cached = cached ? JSON.parse(cached) : null;
            if (cached && cached.userId === session.user.id && cached.mode) { profileInfo = cached; return cached; }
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

    // ───────────── izin HP (lokasi, GPS, notifikasi, Bluetooth) ─────────────
    async function permissionStatus() {
        try { return await Native.permissionStatus(); } catch (e) { return null; }
    }
    function openSettings(target) {
        return Native.openSettings({ target: target || 'app' }).catch(function () { /* */ });
    }
    /**
     * Minta izin. Bila Android tidak lagi menampilkan dialog (pernah ditolak / "Jangan tanya lagi"),
     * buka Pengaturan aplikasi agar petugas bisa mengizinkan sendiri.
     */
    async function askPermission(alias) {
        var st = null;
        try { st = await Native.requestPermission({ alias: alias }); } catch (e) { /* */ }
        if (!st || st[alias] !== 'granted') {
            await openSettings(alias === 'notifications' ? 'notifications' : 'app');
            return { opened: true, status: st };
        }
        return { opened: false, status: st };
    }
    function permissionItems(profile, st) {
        var needLoc = profile.mode === 'cashier' ? !!profile.cashier_location_required : true;
        var locRequired = profile.mode === 'cashier' && !!profile.cashier_location_required;
        var items = [];
        if (needLoc) {
            items.push({ key: 'location', icon: 'bx-map-pin', title: 'Izin lokasi', ok: st.location === 'granted', required: locRequired,
                desc: locRequired ? 'Wajib: kasir hanya bisa melayani di area kantor.' : 'Bukti lokasi kunjungan & setoran, serta lokasi saat bertugas.',
                btn: 'Izinkan', hint: 'Pilih "Izinkan" / "Saat aplikasi digunakan". Bila yang terbuka Pengaturan: Izin → Lokasi → Izinkan.' });
            items.push({ key: 'gps', icon: 'bx-current-location', title: 'Lokasi / GPS HP', ok: !!st.locationEnabled, required: locRequired,
                desc: 'Lokasi HP harus menyala agar posisi terbaca.', btn: 'Nyalakan', hint: 'Nyalakan "Gunakan lokasi", lalu kembali ke aplikasi.' });
        }
        items.push({ key: 'notifications', icon: 'bx-bell', title: 'Notifikasi', ok: st.notifications === 'granted', required: false,
            desc: 'Pemberitahuan dari kantor (persetujuan, pengumuman).', btn: 'Izinkan', hint: 'Aktifkan "Tampilkan notifikasi".' });
        items.push({ key: 'bluetooth', icon: 'bx-bluetooth', title: 'Bluetooth (printer)', ok: st.bluetooth === 'granted', required: false,
            desc: 'Untuk mencetak kwitansi ke printer thermal 58mm.', btn: 'Izinkan', hint: 'Izin → Perangkat sekitar → Izinkan.' });
        return items;
    }
    /** Layar izin: tampil saat izin wajib belum lengkap, atau sekali di awal untuk izin yang disarankan. */
    async function screenPermissions(profile) {
        var st = await permissionStatus();
        if (!st) return;
        var items = permissionItems(profile, st);
        var missingRequired = items.some(function (i) { return i.required && !i.ok; });
        var missingAny = items.some(function (i) { return !i.ok; });
        if (!missingRequired && (!missingAny || (await sget('perm_intro')) === '1')) return;

        return new Promise(function (resolve) {
            var note = '';
            async function render() {
                st = (await permissionStatus()) || st;
                items = permissionItems(profile, st);
                missingRequired = items.some(function (i) { return i.required && !i.ok; });
                showGate(brand('Izin yang dibutuhkan')
                    + '<p class="small text-muted text-center mb-3">Ketuk tombol di tiap baris. Izin hanya dipakai untuk pekerjaan penagihan.</p>'
                    + '<div class="ka-perm-list">' + items.map(function (i) {
                        return '<div class="ka-perm' + (i.ok ? ' ok' : '') + '"><i class="bx ' + i.icon + '"></i><div class="flex-grow-1">'
                            + '<div class="fw-semibold">' + h(i.title) + (i.required ? ' <span class="badge bg-label-danger">Wajib</span>' : '') + '</div>'
                            + '<div class="small text-muted">' + h(i.desc) + '</div></div>'
                            + (i.ok ? '<span class="text-success fw-semibold small"><i class="bx bx-check-circle"></i> Aktif</span>'
                                    : '<button type="button" class="btn btn-sm btn-primary" data-perm="' + i.key + '">' + h(i.btn) + '</button>')
                            + '</div>';
                    }).join('') + '</div>'
                    + '<div class="small text-warning mt-2" id="g-perm-note"' + (note ? '' : ' hidden') + '>' + h(note) + '</div>'
                    + '<button class="btn btn-primary btn-lg w-100 mt-3" id="g-perm-go"' + (missingRequired ? ' disabled' : '') + '>'
                    + (missingRequired ? 'Lengkapi izin wajib dulu' : 'Lanjut') + '</button>'
                    + (missingRequired ? '<button class="btn btn-link w-100 mt-1" id="g-perm-out">Keluar akun</button>' : ''));
                gate.querySelectorAll('[data-perm]').forEach(function (b) {
                    b.addEventListener('click', async function () {
                        var key = b.dataset.perm, item = items.filter(function (i) { return i.key === key; })[0];
                        b.disabled = true;
                        if (key === 'gps') { note = item.hint; await openSettings('location'); }
                        else {
                            var r = await askPermission(key);
                            note = r.opened ? item.hint : '';
                        }
                        render();
                    });
                });
                document.getElementById('g-perm-go').addEventListener('click', async function () {
                    await sset('perm_intro', '1');
                    document.removeEventListener('visibilitychange', onBack);
                    resolve();
                });
                var out = document.getElementById('g-perm-out');
                if (out) out.addEventListener('click', function () { window.KolektifAdapter.logout(); });
            }
            // Kembali dari Pengaturan HP → baca ulang status.
            function onBack() { if (document.visibilityState === 'visible') setTimeout(render, 400); }
            document.addEventListener('visibilitychange', onBack);
            render();
        });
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

    // ───────────── navigasi bawah & lembar Akun ─────────────
    var NAV = {
        collector: [['#/', 'bx-home-alt', 'Beranda'], ['#/antrean', 'bx-transfer-alt', 'Antrean'], ['#/printer', 'bx-printer', 'Printer'], ['account', 'bx-user-circle', 'Akun']],
        cashier: [['#/', 'bx-store-alt', 'Transaksi'], ['#/kas', 'bx-wallet', 'Kas'], ['#/printer', 'bx-printer', 'Printer'], ['account', 'bx-user-circle', 'Akun']],
    };

    function setupShell(profile) {
        document.body.classList.add('ka-native', 'ka-mode-' + profile.mode);
        var nav = document.createElement('nav');
        nav.className = 'ka-bottom-nav';
        nav.setAttribute('aria-label', 'Navigasi utama');
        nav.innerHTML = NAV[profile.mode].map(function (it) {
            return '<a href="' + (it[0] === 'account' ? '#' : it[0]) + '" data-nav="' + it[0] + '"><i class="bx ' + it[1] + '"></i><span>' + it[2] + '</span></a>';
        }).join('');
        document.body.appendChild(nav);
        nav.querySelector('[data-nav="account"]').addEventListener('click', function (e) { e.preventDefault(); openAccount(); });
        var mark = function () {
            var hash = location.hash || '#/';
            nav.querySelectorAll('[data-nav]').forEach(function (a) {
                var k = a.dataset.nav;
                a.classList.toggle('active', k !== 'account' && (k === '#/' ? (hash === '#/' || hash === '#' || hash === '' || /^#\/(t|c|r)\//.test(hash)) : hash.indexOf(k) === 0));
            });
        };
        window.addEventListener('hashchange', mark);
        mark();
        // Sapaan di header.
        var who = document.createElement('div');
        who.className = 'ka-who';
        who.textContent = (session.user ? session.user.name.split(' ')[0] : '') + ' · ' + (profile.mode === 'cashier' ? 'Kasir' : 'Kolektif');
        var brandEl = document.querySelector('.ka-brand');
        if (brandEl) brandEl.after(who);
    }

    async function openAccount() {
        var sheet = document.getElementById('ka-account');
        if (!sheet) {
            sheet = document.createElement('div');
            sheet.id = 'ka-account';
            sheet.className = 'ka-sheet';
            sheet.setAttribute('role', 'dialog');
            sheet.setAttribute('aria-modal', 'true');
            sheet.setAttribute('aria-label', 'Akun');
            document.body.appendChild(sheet);
            sheet.addEventListener('click', function (e) { if (e.target === sheet) closeAccount(); });
        }
        var name = session.user ? session.user.name : '-';
        var initials = name.split(/\s+/).map(function (w) { return w[0]; }).join('').slice(0, 2).toUpperCase();
        var duty = null, notif = null;
        try { duty = currentMode === 'collector' ? await Native.dutyStatus() : null; } catch (e) { /* */ }
        try { notif = await Native.notificationStatus(); } catch (e) { /* */ }
        var host = String(session.server || '').replace(/^https?:\/\//, '');
        var appInfo = (profileInfo && profileInfo.app) || {};
        var newUrl = appInfo.latest_version && newerThan(appInfo.latest_version, VERSION) ? safeDownloadUrl(appInfo.download_url) : null;
        sheet.innerHTML = '<div class="ka-sheet-panel">'
            + '<div class="ka-sheet-grip"></div>'
            + '<div class="d-flex align-items-center gap-3 mb-3"><div class="ka-avatar">' + h(initials) + '</div>'
            + '<div><div class="fw-semibold fs-6">' + h(name) + '</div><span class="badge bg-label-primary">' + (currentMode === 'cashier' ? 'Kasir' : 'Petugas Kolektif') + '</span></div></div>'
            + '<div class="list-group list-group-flush ka-info">'
            + '<div class="list-group-item d-flex justify-content-between"><span><i class="bx bx-info-circle me-2"></i>Versi aplikasi</span><strong>' + h(VERSION) + (CONF.release ? '' : ' (uji)') + '</strong></div>'
            + '<div class="list-group-item d-flex justify-content-between"><span><i class="bx bx-server me-2"></i>Server</span><span class="text-truncate ms-3 text-muted" style="max-width:55%">' + h(host) + '</span></div>'
            + '<div class="list-group-item d-flex justify-content-between"><span><i class="bx bx-bell me-2"></i>Notifikasi</span>' + (notif && notif.granted ? '<span class="text-success">Aktif</span>' : '<span class="text-danger">Belum diizinkan</span>') + '</div>'
            + (duty ? '<div class="list-group-item d-flex justify-content-between"><span><i class="bx bx-current-location me-2"></i>Bertugas</span>' + (duty.active ? '<span class="text-success">Ya, lokasi dibagikan</span>' : '<span class="text-muted">Tidak</span>') + '</div>' : '')
            + '</div>'
            + (newUrl ? '<div class="alert alert-info d-flex align-items-center gap-2 mt-3 mb-0 py-2"><i class="bx bx-gift fs-4"></i><div class="flex-grow-1 small"><strong>Versi ' + h(appInfo.latest_version) + ' tersedia</strong>' + (appInfo.release_notes ? '<div>' + h(appInfo.release_notes) + '</div>' : '') + '</div>'
                + '<button type="button" class="btn btn-sm btn-primary" id="ka-acc-update">Unduh</button></div>' : '')
            + '<div class="small text-muted my-3"><i class="bx bx-bulb me-1"></i>HP Xiaomi/Redmi/POCO: aktifkan <strong>Autostart</strong> dan baterai <strong>Tanpa batasan</strong> untuk app ini agar notifikasi & lokasi bertugas tetap jalan.</div>'
            + '<button type="button" class="btn btn-outline-secondary w-100 mb-2" id="ka-acc-perm"><i class="bx bx-shield-quarter me-1"></i>Izin aplikasi (lokasi, notifikasi, Bluetooth)</button>'
            + '<button type="button" class="btn btn-outline-primary w-100 mb-2" id="ka-acc-lock"><i class="bx bx-lock-alt me-1"></i>Kunci app sekarang</button>'
            + '<button type="button" class="btn btn-outline-danger w-100 mb-2" id="ka-acc-out"><i class="bx bx-log-out me-1"></i>Keluar dari akun</button>'
            + '<button type="button" class="btn btn-link w-100" id="ka-acc-close">Tutup</button>'
            + '</div>';
        sheet.hidden = false;
        requestAnimationFrame(function () { sheet.classList.add('open'); });
        document.getElementById('ka-acc-close').addEventListener('click', closeAccount);
        if (newUrl) document.getElementById('ka-acc-update').addEventListener('click', function () { openDownload(newUrl); });
        document.getElementById('ka-acc-lock').addEventListener('click', function () { closeAccount(); lockNow(); });
        document.getElementById('ka-acc-perm').addEventListener('click', function () { closeAccount(); openSettings('app'); });
        document.getElementById('ka-acc-out').addEventListener('click', function () { closeAccount(); location.hash = '#/keluar'; });
    }

    function closeAccount() {
        var sheet = document.getElementById('ka-account');
        if (!sheet || sheet.hidden) return false;
        sheet.classList.remove('open');
        setTimeout(function () { sheet.hidden = true; }, 200);
        return true;
    }

    /**
     * Tombol Kembali Android (dipanggil MainActivity): 'handled' = sudah ditangani di app,
     * 'minimize' = minimalkan app, 'history' = halaman sebelumnya.
     */
    window.KolektifBack = function () {
        if (closeAccount()) return 'handled';
        var menu = document.getElementById('ka-menu');
        if (menu && !menu.hidden) { menu.hidden = true; return 'handled'; }
        if (!gate.hidden) return 'minimize';
        var hash = location.hash || '#/';
        if (hash === '#/' || hash === '#' || hash === '') return 'minimize';
        return 'history';
    };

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

        var justLoggedIn = false;
        if (!session.token || !session.user) { await screenLogin(); justLoggedIn = true; }
        if (!(await sget('pin_hash'))) await screenSetPin();
        else if (!justLoggedIn) await screenUnlock(); // baru login dengan password → tidak perlu PIN lagi

        setUrls();
        var profile = await resolveMode();
        if (updateInfo) return; // versi ini ditolak server: layar "Perbarui aplikasi" tetap tampil
        if (!profile || !profile.mode) return screenNoAccess(profile && profile.message);
        await screenPermissions(profile);
        hideGate();
        started = true;
        currentMode = profile.mode;
        setupShell(profile);
        if (profile.app && profile.app.latest_version && newerThan(profile.app.latest_version, VERSION) && safeDownloadUrl(profile.app.download_url)) {
            var dot = document.querySelector('.ka-bottom-nav [data-nav="account"]');
            if (dot) dot.classList.add('ka-has-update');
        }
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
