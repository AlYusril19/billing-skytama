/*
 * APK Skytama — mode KASIR (loket, WAJIB ONLINE).
 *
 * Dipakai bila akun punya izin `cashier.operate` (kasir, admin, superadmin, operator, …) dan bukan
 * petugas kolektif aktif. Pembayaran tunai LANGSUNG SAH di server (CashierService, sama dengan
 * loket web) — karena itu tidak ada mode offline: tanpa koneksi, transaksi dikunci.
 *
 * Pengaman:
 *  - client_uuid per transaksi: tekan "Bayar" ulang setelah sinyal putus mengembalikan
 *    kwitansi yang sama, tidak membayar dua kali.
 *  - Transaksi yang statusnya belum pasti (sinyal putus saat Bayar) disimpan di penyimpanan aman HP
 *    SEBELUM dikirim, bertahan walau app ditutup / HP restart. Selama belum diselesaikan, form
 *    dikunci & transaksi baru diblokir. Penyelesaian: cek status ke server (GET payments/{uuid}) →
 *    sudah tersimpan = tampilkan kwitansi; belum = kirim ulang (UUID sama) atau batalkan.
 *  - Cetak kwitansi minta izin server dulu (maks. 3x cetak ulang di hari transaksi, selebihnya
 *    persetujuan admin) — sama dengan web.
 *  - Tidak ada data pelanggan/transaksi yang disimpan di HP.
 */
(function () {
    'use strict';

    var A, profile, main, net;
    var state = { online: true, customer: null, bills: [], selected: {}, pending: null, busy: false, lastReceipt: null };
    // Kunci lokasi kantor (profil: cashier_location_required). allowed=null = belum dicek.
    var geo = { required: false, allowed: null, checking: false, result: null };

    // ───────────── util ─────────────
    function h(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function rupiah(v) { return 'Rp' + Math.round(Number(v) || 0).toLocaleString('id-ID'); }
    function pad(n) { return String(n).padStart(2, '0'); }
    function fmtDT(iso) { var d = new Date(iso); return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear() + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
    function fmtDate(s) { if (!s) return '-'; var p = String(s).slice(0, 10).split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
    function uuid() {
        if (crypto.randomUUID) return crypto.randomUUID();
        var b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
        var x = Array.prototype.map.call(b, function (n) { return n.toString(16).padStart(2, '0'); }).join('');
        return x.slice(0, 8) + '-' + x.slice(8, 12) + '-' + x.slice(12, 16) + '-' + x.slice(16, 20) + '-' + x.slice(20);
    }

    var toastTimer, toastQueue = [], toastOn = false;
    function toast(msg, type) {
        toastQueue.push({ msg: msg, type: type || 'info' });
        if (!toastOn) nextToast();
    }
    function nextToast() {
        var t = document.getElementById('ka-toast'), it = toastQueue.shift();
        if (!it) { toastOn = false; t.hidden = true; return; }
        toastOn = true; t.className = 'ka-toast ka-toast-' + it.type; t.textContent = it.msg; t.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { t.hidden = true; setTimeout(nextToast, 250); }, Math.max(4000, Math.min(10000, 2500 + it.msg.length * 60)));
    }

    // ───────────── koneksi (wajib online) ─────────────
    function setOnline(on) {
        state.online = on;
        net.className = 'badge rounded-pill ' + (on ? 'bg-success' : 'bg-dark');
        net.textContent = on ? 'Online' : 'Offline';
        var lock = document.getElementById('kc-offline');
        if (lock) lock.hidden = on;
        document.querySelectorAll('[data-needs-online]').forEach(function (el) { el.disabled = !on || state.busy; });
    }
    async function call(method, path, body, timeout) {
        try {
            var r = await A.api(method, path, body, timeout);
            setOnline(true);
            if (r.status === 401) { A.onAuthExpired(); throw new Error('Sesi login berakhir. Login lagi.'); }
            return r;
        } catch (e) {
            if (e && e.name === 'NetError') setOnline(false);
            throw e;
        }
    }
    async function probe() {
        try { await call('GET', '/api/v1/mobile/profile', null, 10000); } catch (e) { /* tetap offline */ }
    }

    // ───────────── kunci lokasi kantor ─────────────
    /** Baca GPS sekali. null bila izin/GPS tidak ada. */
    async function readLocation() {
        if (!A.getLocation) return null;
        var l = await A.getLocation(15000);
        if (!l || !l.available) return null;
        return { latitude: l.latitude, longitude: l.longitude, accuracy: l.accuracy, mocked: !!l.mocked };
    }
    /** Tombol perbaikan di layar kunci lokasi: izinkan lokasi / nyalakan GPS (null = sembunyikan). */
    function geoFix(kind) {
        var b = document.getElementById('kc-geo-fix');
        if (!b) return;
        b.hidden = !kind;
        b.dataset.fix = kind || '';
        b.innerHTML = kind === 'gps' ? '<i class="bx bx-current-location me-1"></i>Nyalakan lokasi HP' : '<i class="bx bx-map-pin me-1"></i>Izinkan akses lokasi';
    }
    function geoLock(show, title, text, kind) {
        var lock = document.getElementById('kc-geo');
        if (!lock) return;
        lock.hidden = !show;
        if (!show || kind === 'checking') geoFix(null);
        if (!show) return;
        lock.querySelector('.bx').className = 'bx ' + (kind === 'checking' ? 'bx-loader-alt bx-spin' : 'bx-map-pin');
        document.getElementById('kc-geo-title').textContent = title;
        document.getElementById('kc-geo-text').textContent = text;
        document.getElementById('kc-geo-retry').hidden = kind === 'checking';
    }
    /** Cek ke server apakah HP ada di area kantor; kunci layar bila tidak. */
    async function geoCheck(silent) {
        if (!geo.required || geo.checking) return geo.allowed !== false;
        geo.checking = true;
        if (!silent || geo.allowed !== true) geoLock(true, 'Memeriksa lokasi…', 'Kasir hanya bisa melayani di area kantor.', 'checking');
        try {
            var loc = await readLocation();
            if (!loc) {
                geo.allowed = false;
                var ps = A.permissionStatus ? await A.permissionStatus() : null;
                if (ps && ps.location !== 'granted') {
                    geoLock(true, 'Izin lokasi belum diberikan', 'Ketuk "Izinkan akses lokasi". Bila yang terbuka Pengaturan: Izin → Lokasi → Izinkan, lalu kembali ke aplikasi.');
                    geoFix('permission');
                } else if (ps && !ps.locationEnabled) {
                    geoLock(true, 'Lokasi HP mati', 'Ketuk "Nyalakan lokasi HP", aktifkan "Gunakan lokasi", lalu kembali ke aplikasi.');
                    geoFix('gps');
                } else {
                    geoLock(true, 'Lokasi belum terbaca', 'Sinyal GPS belum didapat. Dekati jendela/pintu sebentar, lalu Cek ulang.');
                }
                return false;
            }
            var r = await call('POST', '/api/v1/cashier/location', loc, 15000);
            var d = (r.data && r.data.data) || {};
            if (r.status !== 200) { if (geo.allowed !== true) geoLock(true, 'Gagal memeriksa lokasi', A.firstError(r.data)); return geo.allowed === true; }
            geo.result = d;
            geo.allowed = !!d.allowed;
            if (d.allowed) geoLock(false);
            else geoLock(true, d.reason === 'low_accuracy' ? 'Sinyal GPS lemah' : 'Di luar area kantor', d.message || 'Lokasi ditolak.');
            return geo.allowed;
        } catch (e) {
            // Offline: layar "wajib online" yang tampil; cek lagi saat tersambung.
            if (geo.allowed !== true) geoLock(false);
            return false;
        } finally {
            geo.checking = false;
        }
    }

    // ───────────── transaksi belum pasti (bertahan walau app ditutup) ─────────────
    async function loadPending() { try { var v = await A.store.get('cashier_pending'); return v ? JSON.parse(v) : null; } catch (e) { return null; } }
    async function savePending(p) { await A.store.set('cashier_pending', JSON.stringify(p)); }
    async function clearPending() { state.pending = null; try { await A.store.set('cashier_pending', ''); } catch (e) { /* */ } }

    function pendingCard(p) {
        return '<div class="alert alert-warning d-flex gap-2 align-items-start">'
            + '<i class="bx bx-error-circle fs-4"></i><div class="flex-grow-1"><strong>Ada pembayaran belum pasti</strong>'
            + '<div class="small">' + h(p.customerName) + ' · ' + rupiah(p.body.cash_received) + ' · ' + fmtDT(p.at) + '</div>'
            + '<div class="small">Selesaikan dulu sebelum transaksi baru.</div></div>'
            + '<a href="#/pending" class="btn btn-sm btn-warning">Selesaikan</a></div>';
    }

    async function renderPending() {
        var p = await loadPending();
        if (!p) { location.hash = '#/'; return; }
        main.innerHTML = '<h1 class="h5 mb-3">Pembayaran belum pasti</h1>'
            + '<div class="card mb-3"><div class="card-body small">'
            + '<div class="d-flex justify-content-between"><span>Pelanggan</span><strong>' + h(p.customerName) + '</strong></div>'
            + '<div class="d-flex justify-content-between"><span>Uang diterima</span><strong>' + rupiah(p.body.cash_received) + '</strong></div>'
            + '<div class="d-flex justify-content-between"><span>Waktu</span><span>' + fmtDT(p.at) + '</span></div></div></div>'
            + '<div id="kc-pend" class="text-center text-muted py-3"><div class="spinner-border spinner-border-sm me-1"></div>Memeriksa ke server…</div>';
        var box = document.getElementById('kc-pend');
        var r;
        try { r = await call('GET', '/api/v1/cashier/payments/' + p.uuid, null, 20000); }
        catch (e) {
            box.innerHTML = '<div class="alert alert-secondary">Butuh internet untuk memeriksa status. Data transaksi tetap tersimpan di HP.</div><button class="btn btn-primary w-100" id="kc-pend-retry">Periksa lagi</button>';
            document.getElementById('kc-pend-retry').addEventListener('click', renderPending);
            return;
        }
        if (r.status === 200) {
            await clearPending();
            state.lastReceipt = r.data.data;
            toast('Pembayaran ternyata sudah tersimpan. Tidak perlu dibayar lagi.', 'success');
            location.hash = '#/r/' + r.data.data.id;
            return;
        }
        box.className = '';
        box.innerHTML = '<div class="alert alert-info small">Pembayaran <strong>belum tersimpan</strong> di server.</div>'
            + '<button class="btn btn-success btn-lg w-100 mb-2" id="kc-pend-send" data-needs-online><i class="bx bx-send me-1"></i>Kirim sekarang (uang sudah diterima)</button>'
            + '<button class="btn btn-outline-danger w-100" id="kc-pend-cancel">Batalkan (uang dikembalikan ke pelanggan)</button>';
        document.getElementById('kc-pend-send').addEventListener('click', function () { state.pending = p; send(); });
        document.getElementById('kc-pend-cancel').addEventListener('click', async function () {
            if (!confirm('Batalkan transaksi ini? Pastikan uang ' + rupiah(p.body.cash_received) + ' sudah dikembalikan ke pelanggan.')) return;
            await clearPending();
            toast('Transaksi dibatalkan.', 'info');
            location.hash = '#/';
        });
        setOnline(state.online);
    }

    // ───────────── printer ─────────────
    async function printerCfg() { var v = await A.store.get('cashier_printer'); return v ? JSON.parse(v) : {}; }
    async function savePrinterCfg(cfg) { await A.store.set('cashier_printer', JSON.stringify(cfg)); }

    async function printReceipt(receipt, auto) {
        var cfg = await printerCfg();
        if (!cfg.address) { toast('Belum ada printer. Atur di menu Printer.', 'warning'); if (!auto) location.hash = '#/printer'; return; }
        var auth;
        try { auth = await A.authorizePrint('kasir', receipt.id, 0); }
        catch (e) { toast('Gagal minta izin cetak: ' + e.message, 'danger'); return; }
        if (!auth.allowed) { await askApproval(auth, receipt.id); return; }
        try {
            await A.printBytes(cfg.address, window.KolektifEscPos.cashierReceipt({
                receipt: receipt, company: profile.company || {}, printer: cfg, design: profile.receipt_design,
                reprintNo: auth.kind === 'reprint' ? auth.reprint_no : null,
            }));
            toast(auth.kind === 'reprint' ? 'Cetak ulang ke-' + auth.reprint_no + ' terkirim ke printer.' : 'Kwitansi terkirim ke printer.', 'success');
        } catch (e) {
            toast('Gagal mencetak: ' + (e && e.message ? e.message : e), 'danger');
        }
    }
    async function askApproval(auth, id) {
        var req = auth.request;
        if (req && req.status === 'pending') { toast('Permintaan cetak ulang masih menunggu persetujuan admin.', 'info'); return; }
        if (!confirm((auth.message || 'Cetak ulang perlu persetujuan admin.') + ' Kirim permintaan ke admin?')) return;
        var reason = prompt('Alasan cetak ulang (mis. printer macet, kertas habis):', '');
        if (!reason || reason.trim().length < 5) { toast('Alasan minimal 5 huruf.', 'warning'); return; }
        try { await A.requestReprint('kasir', id, reason.trim()); toast('Permintaan dikirim. Cetak lagi setelah admin menyetujui.', 'success'); }
        catch (e) { toast('Gagal mengirim permintaan: ' + e.message, 'danger'); }
    }

    // ───────────── layar: cari pelanggan ─────────────
    var searchTimer;
    async function renderHome() {
        state.customer = null; state.pending = null;
        var pend = await loadPending();
        main.innerHTML = (pend ? pendingCard(pend) : '') + '<div class="card mb-3"><div class="card-body p-3">'
            + '<div class="d-flex justify-content-between align-items-center"><h1 class="h6 mb-0">Kas hari ini</h1><a href="#/kas" class="small">Rincian</a></div>'
            + '<div class="row g-2 mt-1 text-center" id="kc-today"><div class="col-12 small text-muted">Memuat…</div></div></div></div>'
            + '<div class="card"><div class="card-body p-3">'
            + '<label class="form-label" for="kc-q">Cari pelanggan</label>'
            + '<input type="search" class="form-control form-control-lg" id="kc-q" placeholder="Nama / alias / kode / No. HP / desa" autocomplete="off" data-needs-online>'
            + '<div class="list-group mt-2" id="kc-results"></div></div></div>';
        var q = document.getElementById('kc-q');
        q.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { search(q.value.trim()); }, 400);
        });
        setOnline(state.online);
        q.focus();
        loadToday();
    }

    async function loadToday() {
        var box = document.getElementById('kc-today');
        try {
            var r = await call('GET', '/api/v1/cashier/report');
            if (r.status !== 200) throw new Error(A.firstError(r.data));
            var s = r.data.data.summary;
            if (!box) return;
            box.innerHTML = '<div class="col-4"><div class="ka-stat"><strong>' + s.count + '</strong><small>Transaksi</small></div></div>'
                + '<div class="col-8"><div class="ka-stat"><strong class="text-success">' + rupiah(s.cash_kept) + '</strong><small>Uang masuk (bayar + deposit)</small></div></div>';
        } catch (e) {
            if (box) box.innerHTML = '<div class="col-12 small text-muted">Tidak bisa memuat ringkasan.</div>';
        }
    }

    async function search(term) {
        var list = document.getElementById('kc-results');
        if (!list) return;
        if (term.length < 2) { list.innerHTML = ''; return; }
        list.innerHTML = '<div class="list-group-item small text-muted">Mencari…</div>';
        try {
            var r = await call('GET', '/api/v1/cashier/customers?q=' + encodeURIComponent(term));
            if (r.status !== 200) throw new Error(A.firstError(r.data));
            var rows = r.data.data || [];
            if (document.getElementById('kc-q').value.trim() !== term) return; // sudah diketik ulang
            list.innerHTML = rows.length ? rows.map(function (c) {
                return '<a class="list-group-item list-group-item-action" href="#/c/' + c.id + '"><div class="d-flex justify-content-between gap-2"><div>'
                    + '<div class="fw-semibold">' + h(c.name) + (c.alias ? ' <span class="text-muted">(' + h(c.alias) + ')</span>' : '') + '</div>'
                    + '<small class="text-muted">' + h(c.code) + ' · ' + h(c.village || '-') + '</small></div>'
                    + '<div class="text-end">' + (c.outstanding > 0 ? '<div class="ka-amount">' + rupiah(c.outstanding) + '</div><small class="text-muted">' + c.bills + ' tagihan</small>' : '<span class="badge bg-label-success">Lunas</span>') + '</div></div></a>';
            }).join('') : '<div class="list-group-item small text-muted">Tidak ditemukan.</div>';
        } catch (e) {
            list.innerHTML = '<div class="list-group-item small text-danger">' + h(e.message) + '</div>';
        }
    }

    // ───────────── layar: pembayaran pelanggan ─────────────
    async function renderCustomer(id) {
        main.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border text-primary"></div></div>';
        try {
            var r = await call('GET', '/api/v1/cashier/customers/' + id);
            if (r.status !== 200) throw new Error(A.firstError(r.data));
            state.customer = r.data.data.customer;
            state.bills = r.data.data.billings;
        } catch (e) {
            main.innerHTML = '<div class="alert alert-danger">' + h(e.message) + '</div><a href="#/" class="btn btn-outline-secondary">Kembali</a>';
            return;
        }
        state.selected = {};
        state.bills.forEach(function (b) { state.selected[b.id] = true; });
        var pend = await loadPending();
        if (pend) { location.hash = '#/pending'; return; } // selesaikan dulu (pelanggan mana pun)
        state.pending = null;
        drawCustomer();
    }

    function selectedTotal() {
        return Math.round(state.bills.filter(function (b) { return state.selected[b.id]; }).reduce(function (s, b) { return s + b.outstanding; }, 0) * 100) / 100;
    }

    function drawCustomer() {
        var c = state.customer;
        var allSelected = state.bills.length > 0 && state.bills.every(function (b) { return state.selected[b.id]; });
        main.innerHTML = '<div class="d-flex align-items-center gap-2 mb-2"><a href="#/" class="btn btn-sm btn-icon btn-outline-secondary" aria-label="Kembali"><i class="bx bx-arrow-back"></i></a>'
            + '<div><h1 class="h5 mb-0">' + h(c.name) + (c.alias ? ' <small class="text-muted">(' + h(c.alias) + ')</small>' : '') + '</h1><small class="text-muted">' + h(c.customer_code) + ' · ' + h(c.village || '-') + '</small></div></div>'
            + '<h2 class="h6">Tagihan belum lunas</h2><div class="list-group mb-3">'
            + (state.bills.length ? state.bills.map(function (b) {
                return '<label class="list-group-item d-flex gap-2 align-items-center"><input class="form-check-input m-0 flex-shrink-0" type="checkbox" data-bill="' + b.id + '"' + (state.selected[b.id] ? ' checked' : '') + '>'
                    + '<span class="flex-grow-1"><span class="fw-semibold d-block">' + h(b.period || b.invoice_number) + '</span><small class="text-muted">' + h(b.invoice_number) + ' · jt ' + fmtDate(b.due_date) + (b.overdue ? ' <span class="text-danger">(lewat)</span>' : '') + '</small></span>'
                    + '<span class="ka-amount">' + rupiah(b.outstanding) + '</span></label>';
            }).join('') : '<div class="list-group-item small text-muted">Tidak ada tagihan. Pelanggan bisa menitip deposit.</div>')
            + '</div>'
            + '<div class="card mb-3"><div class="card-body">'
            + '<div class="d-flex justify-content-between mb-2"><span>Total dipilih</span><strong class="fs-5" id="kc-total">' + rupiah(selectedTotal()) + '</strong></div>'
            + '<label class="form-label" for="kc-cash">Uang diterima</label>'
            + '<div class="input-group input-group-lg"><span class="input-group-text">Rp</span><input type="number" inputmode="numeric" min="1" step="1" class="form-control" id="kc-cash" value="' + (selectedTotal() || '') + '"></div>'
            + '<div class="d-flex flex-wrap gap-2 mt-2" id="kc-quick">'
            + ['pas', 50000, 100000, 200000].map(function (v) { return '<button type="button" class="btn btn-sm btn-outline-secondary" data-quick="' + v + '">' + (v === 'pas' ? 'Uang pas' : rupiah(v)) + '</button>'; }).join('')
            + '</div>'
            + '<div class="mt-3 small" id="kc-info"></div>'
            + '<div class="form-check form-switch mt-2" id="kc-deposit-wrap"' + (allSelected ? '' : ' hidden') + '><input class="form-check-input" type="checkbox" id="kc-deposit"><label class="form-check-label" for="kc-deposit">Titip kelebihan sebagai deposit</label></div>'
            + '<label class="form-label mt-3" for="kc-notes">Catatan (opsional)</label><input class="form-control" id="kc-notes" maxlength="255">'
            + '</div></div>'
            + '<div class="ka-sticky-actions"><button class="btn btn-success btn-lg w-100" id="kc-pay" data-needs-online></button></div>';

        main.querySelectorAll('[data-bill]').forEach(function (el) {
            el.addEventListener('change', function () {
                state.selected[el.dataset.bill] = el.checked; state.pending = null;
                var cash = document.getElementById('kc-cash');
                var notes = document.getElementById('kc-notes').value;
                drawCustomer();
                document.getElementById('kc-notes').value = notes;
                if (cash) document.getElementById('kc-cash').value = selectedTotal() || '';
                refresh();
            });
        });
        main.querySelectorAll('[data-quick]').forEach(function (el) {
            el.addEventListener('click', function () {
                document.getElementById('kc-cash').value = el.dataset.quick === 'pas' ? selectedTotal() : el.dataset.quick;
                state.pending = null; refresh();
            });
        });
        document.getElementById('kc-cash').addEventListener('input', function () { state.pending = null; refresh(); });
        document.getElementById('kc-deposit').addEventListener('change', function () { state.pending = null; refresh(); });
        document.getElementById('kc-pay').addEventListener('click', pay);
        refresh();
    }

    function refresh() {
        var total = selectedTotal();
        var cash = Number(document.getElementById('kc-cash').value) || 0;
        var deposit = document.getElementById('kc-deposit').checked;
        var info = document.getElementById('kc-info');
        var btn = document.getElementById('kc-pay');
        var msg = '';
        if (cash <= 0) msg = '<span class="text-muted">Isi uang yang diterima.</span>';
        else if (cash < total) msg = '<span class="text-warning fw-semibold">Bayar sebagian: kurang ' + rupiah(total - cash) + '. Tagihan terlama dilunasi dulu.</span>';
        else if (cash > total) msg = deposit ? '<span class="text-info fw-semibold">Deposit ' + rupiah(cash - total) + '</span>' : '<span class="text-success fw-semibold">Kembalian ' + rupiah(cash - total) + '</span>';
        else msg = '<span class="text-success fw-semibold">Uang pas.</span>';
        info.innerHTML = msg;
        document.getElementById('kc-total').textContent = rupiah(total);
        var pays = Math.min(cash, total) + (deposit ? Math.max(0, cash - total) : 0);
        btn.innerHTML = state.pending ? '<i class="bx bx-revision me-1"></i>Kirim ulang (aman, tidak dobel)' : '<i class="bx bx-check-circle me-1"></i>Bayar ' + rupiah(pays);
        btn.disabled = (!state.pending && (cash <= 0 || (total <= 0 && !deposit))) || !state.online || state.busy;
        // Transaksi belum pasti: isian dikunci agar tidak berubah (UUID tetap milik isian yang sama).
        main.querySelectorAll('#kc-cash, #kc-notes, #kc-deposit, [data-bill], [data-quick]').forEach(function (el) { el.disabled = !!state.pending; });
    }

    async function pay() {
        if (!state.online) return toast('Kasir wajib online.', 'danger');
        if (state.pending) return send();
        if (await loadPending()) { toast('Selesaikan dulu pembayaran yang belum pasti.', 'warning'); location.hash = '#/pending'; return; }
        if (geo.required && !(await geoCheck(true))) return;
        var total = selectedTotal();
        var cash = Number(document.getElementById('kc-cash').value) || 0;
        var deposit = document.getElementById('kc-deposit').checked;
        var body = {
            customer_id: state.customer.id,
            billing_ids: state.bills.filter(function (b) { return state.selected[b.id]; }).map(function (b) { return b.id; }),
            cash_received: cash, to_deposit: deposit,
            notes: document.getElementById('kc-notes').value.trim() || null,
        };
        // Satu UUID per transaksi; dipakai ulang saat "Kirim ulang" agar tidak membayar dua kali.
        if (!state.pending) {
            var lines = 'Pelanggan: ' + state.customer.name + '\nTagihan: ' + rupiah(Math.min(cash, total)) + (deposit && cash > total ? '\nDeposit: ' + rupiah(cash - total) : '')
                + '\nUang diterima: ' + rupiah(cash) + (!deposit && cash > total ? '\nKembalian: ' + rupiah(cash - total) : '');
            if (!confirm('Simpan pembayaran? Langsung sah & tidak bisa dibatalkan dari HP.\n\n' + lines)) return;
            state.pending = { uuid: uuid(), body: body, customerName: state.customer.name, at: new Date().toISOString() };
            // Disimpan SEBELUM dikirim: bila app tertutup saat mengirim, status bisa dicek nanti.
            await savePending(state.pending);
        }
        return send();
    }

    async function send() {
        state.busy = true;
        if (document.getElementById('kc-pay')) refresh();
        var r, loc = null;
        if (geo.required) {
            loc = await readLocation();
            if (!loc) {
                state.busy = false;
                if (document.getElementById('kc-pay')) refresh();
                geo.allowed = false;
                geoLock(true, 'Lokasi tidak terbaca', 'Nyalakan Lokasi/GPS lalu Cek ulang. Transaksi belum dikirim — tekan "Kirim ulang" setelahnya.');
                return;
            }
        }
        try {
            r = await call('POST', '/api/v1/cashier/payments', Object.assign({ client_uuid: state.pending.uuid }, state.pending.body, loc || {}), 30000);
        } catch (e) {
            state.busy = false;
            if (document.getElementById('kc-pay')) refresh();
            return toast('Koneksi putus — status belum pasti. Tekan "Kirim ulang" (aman, tidak dobel).', 'danger');
        }
        state.busy = false;
        if (r.status === 200 || r.status === 201) {
            await clearPending();
            state.lastReceipt = r.data.data;
            toast(r.data.data.duplicate ? 'Transaksi sudah tersimpan sebelumnya — tidak dibayar dua kali.' : 'Pembayaran tersimpan.', 'success');
            location.hash = '#/r/' + r.data.data.id;
            var cfg = await printerCfg();
            if (cfg.autoPrint !== false && !r.data.data.duplicate) printReceipt(r.data.data, true);
            return;
        }
        if (r.status >= 500 || r.status === 429 || r.status === 426) {
            if (document.getElementById('kc-pay')) refresh();
            return toast('Server sibuk — status belum pasti. Tekan "Kirim ulang" (aman, tidak dobel).', 'danger');
        }
        // Ditolak server (data berubah / tidak valid / di luar kantor): tidak tersimpan → transaksi baru perlu UUID baru.
        await clearPending();
        if (r.status === 422 && r.data && r.data.errors && r.data.errors.location) {
            geo.allowed = false;
            geoLock(true, 'Di luar area kantor', r.data.errors.location[0] + ' Pembayaran TIDAK tersimpan.');
        }
        if (document.getElementById('kc-pay')) refresh();
        toast(A.firstError(r.data), 'danger');
        if (!document.getElementById('kc-pay')) location.hash = '#/';
    }

    // ───────────── layar: kwitansi ─────────────
    async function renderReceipt(id) {
        // Data dari hasil bayar hanya dipakai sekali; dibuka lagi → ambil ulang (bisa saja sudah dibatalkan).
        var rc = state.lastReceipt && state.lastReceipt.id === id ? state.lastReceipt : null;
        state.lastReceipt = null;
        if (!rc) {
            main.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border text-primary"></div></div>';
            try {
                var r = await call('GET', '/api/v1/cashier/receipts/' + id);
                if (r.status !== 200) throw new Error(A.firstError(r.data));
                rc = r.data.data;
            } catch (e) {
                main.innerHTML = '<div class="alert alert-danger">' + h(e.message) + '</div><a href="#/" class="btn btn-outline-secondary">Kembali</a>';
                return;
            }
        }
        var c = rc.customer || {};
        main.innerHTML = '<div class="card mb-3"><div class="card-body">'
            + '<div class="text-center mb-2">' + (rc.cancelled_at
                ? '<i class="bx bx-x-circle text-danger" style="font-size:3rem"></i><h1 class="h5 mb-0">Pembayaran dibatalkan</h1><div class="small text-danger">Tidak dihitung di kas. Dibatalkan ' + fmtDT(rc.cancelled_at) + '</div>'
                : '<i class="bx bx-check-circle text-success" style="font-size:3rem"></i><h1 class="h5 mb-0">Pembayaran sah</h1>') + '<div class="text-muted small">' + h(rc.receipt_number) + ' · ' + fmtDT(rc.received_at) + '</div></div>'
            + '<div class="fw-semibold">' + h(c.name) + '</div><div class="small text-muted mb-2">' + h(c.customer_code) + '</div>'
            + '<ul class="list-group mb-2">' + (rc.items || []).map(function (it) {
                return '<li class="list-group-item small d-flex justify-content-between"><span>' + h(it.period || it.invoice_number) + '<span class="d-block text-muted">' + h(it.invoice_number) + (rc.cancelled_at ? '' : it.paid_off ? ' · LUNAS' : ' · sisa ' + rupiah(it.outstanding_after)) + '</span></span><strong>' + rupiah(it.amount) + '</strong></li>';
            }).join('') + '</ul>'
            + '<div class="d-flex justify-content-between"><span>Total bayar</span><strong>' + rupiah(rc.total_paid) + '</strong></div>'
            + (rc.deposit_amount > 0 ? '<div class="d-flex justify-content-between"><span>Deposit</span><strong>' + rupiah(rc.deposit_amount) + '</strong></div>' : '')
            + '<div class="d-flex justify-content-between"><span>Tunai</span><span>' + rupiah(rc.cash_received) + '</span></div>'
            + '<div class="d-flex justify-content-between"><span>Kembalian</span><strong class="text-success">' + rupiah(rc.change_amount) + '</strong></div>'
            + (rc.unpaid_after && rc.unpaid_after.count > 0 ? '<div class="small text-warning mt-2">Masih ada ' + rc.unpaid_after.count + ' tagihan belum dibayar (' + rupiah(rc.unpaid_after.total) + ').</div>' : '')
            + '</div></div>'
            + '<button class="btn btn-outline-primary btn-lg w-100 mb-2" id="kc-print" data-needs-online><i class="bx bx-printer me-1"></i>Cetak kwitansi</button>'
            + '<a href="#/" class="btn btn-primary btn-lg w-100">Transaksi baru</a>';
        document.getElementById('kc-print').addEventListener('click', async function () {
            // Status terbaru dulu, supaya kwitansi yang baru dibatalkan tidak tercetak [ LUNAS ].
            var btn = this, fresh;
            btn.disabled = true;
            try {
                var r = await call('GET', '/api/v1/cashier/receipts/' + id);
                if (r.status !== 200) throw new Error(A.firstError(r.data));
                fresh = r.data.data;
            } catch (e) { toast('Gagal memeriksa kwitansi: ' + e.message, 'danger'); }
            btn.disabled = !state.online;
            if (!fresh) return;
            await printReceipt(fresh, false);
            if (!!fresh.cancelled_at !== !!rc.cancelled_at && location.hash === '#/r/' + id) renderReceipt(id);
        });
        setOnline(state.online);
    }

    // ───────────── layar: kas hari ini ─────────────
    async function renderReport() {
        main.innerHTML = '<div class="d-flex align-items-center gap-2 mb-2"><a href="#/" class="btn btn-sm btn-icon btn-outline-secondary" aria-label="Kembali"><i class="bx bx-arrow-back"></i></a><h1 class="h5 mb-0">Kas hari ini</h1></div><div id="kc-rep" class="text-muted small">Memuat…</div>';
        try {
            var r = await call('GET', '/api/v1/cashier/report');
            if (r.status !== 200) throw new Error(A.firstError(r.data));
            var d = r.data.data, s = d.summary;
            document.getElementById('kc-rep').outerHTML = '<div class="card mb-3"><div class="card-body small">'
                + '<div class="d-flex justify-content-between"><span>Transaksi</span><strong>' + s.count + '</strong></div>'
                + '<div class="d-flex justify-content-between"><span>Pembayaran tagihan</span><strong>' + rupiah(s.total_paid) + '</strong></div>'
                + '<div class="d-flex justify-content-between"><span>Deposit</span><strong>' + rupiah(s.deposit) + '</strong></div>'
                + '<div class="d-flex justify-content-between fs-6 mt-1"><span>Uang di laci</span><strong class="text-success">' + rupiah(s.cash_kept) + '</strong></div>'
                + (d.full ? '<div class="text-muted mt-1">Semua kasir</div>' : '') + '</div></div>'
                + '<div class="list-group mb-3">' + (d.receipts.length ? d.receipts.map(function (x) {
                    return '<a class="list-group-item list-group-item-action small d-flex justify-content-between" href="#/r/' + x.id + '"><span><strong>' + h(x.receipt_number) + '</strong><span class="d-block text-muted">' + h(x.customer ? x.customer.name : '') + ' · ' + fmtDT(x.received_at).slice(11) + (d.full ? ' · ' + h(x.cashier) : '') + '</span>' + (x.cancelled_at ? '<span class="badge bg-label-danger">Dibatalkan</span>' : '') + '</span><strong' + (x.cancelled_at ? ' class="text-muted text-decoration-line-through"' : '') + '>' + rupiah(x.total_paid + x.deposit_amount) + '</strong></a>';
                }).join('') : '<div class="list-group-item small text-muted">Belum ada transaksi hari ini.</div>') + '</div>';
        } catch (e) {
            var el = document.getElementById('kc-rep');
            if (el) el.innerHTML = '<div class="alert alert-danger">' + h(e.message) + '</div>';
        }
    }

    // ───────────── layar: printer ─────────────
    async function renderPrinter() {
        var cfg = await printerCfg();
        main.innerHTML = '<div class="d-flex align-items-center gap-2 mb-2"><a href="#/" class="btn btn-sm btn-icon btn-outline-secondary" aria-label="Kembali"><i class="bx bx-arrow-back"></i></a><h1 class="h5 mb-0">Printer</h1></div>'
            + '<div class="card"><div class="card-body"><p class="small text-muted mb-2">Printer thermal Bluetooth 58mm. Pasangkan (pair) dulu di Pengaturan Bluetooth HP.</p>'
            + '<div class="list-group mb-3" id="kc-printers"><div class="list-group-item small text-muted">Mencari printer…</div></div>'
            + '<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="kc-auto"' + (cfg.autoPrint !== false ? ' checked' : '') + '><label class="form-check-label" for="kc-auto">Cetak otomatis setelah bayar</label></div>'
            + '<div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" id="kc-qr"' + (cfg.qr ? ' checked' : '') + '><label class="form-check-label" for="kc-qr">Cetak QR nomor kwitansi</label></div>'
            + '<button class="btn btn-outline-primary w-100" id="kc-test"><i class="bx bx-printer me-1"></i>Tes cetak</button></div></div>';
        document.getElementById('kc-auto').addEventListener('change', function (e) { cfg.autoPrint = e.target.checked; savePrinterCfg(cfg); });
        document.getElementById('kc-qr').addEventListener('change', function (e) { cfg.qr = e.target.checked; savePrinterCfg(cfg); });
        document.getElementById('kc-test').addEventListener('click', async function () {
            if (!cfg.address) return toast('Pilih printer dulu.', 'warning');
            try { await A.printBytes(cfg.address, window.KolektifEscPos.testPage(profile.company || {}, profile.receipt_design)); toast('Tes cetak terkirim.', 'success'); }
            catch (e) { toast('Gagal mencetak: ' + (e && e.message ? e.message : e), 'danger'); }
        });
        var list = document.getElementById('kc-printers');
        try {
            var printers = await A.printers();
            list.innerHTML = printers.length ? printers.map(function (p) {
                return '<label class="list-group-item d-flex gap-2 align-items-center"><input class="form-check-input m-0" type="radio" name="kc-printer" value="' + h(p.address) + '"' + (p.address === cfg.address ? ' checked' : '') + '><span>' + h(p.name || 'Tanpa nama') + '<small class="d-block text-muted">' + h(p.address) + '</small></span></label>';
            }).join('') : '<div class="list-group-item small text-muted">Belum ada perangkat Bluetooth yang dipasangkan.</div>';
            list.querySelectorAll('input[name=kc-printer]').forEach(function (r) {
                r.addEventListener('change', function () {
                    var p = printers.find(function (x) { return x.address === r.value; });
                    cfg.address = p.address; cfg.name = p.name; savePrinterCfg(cfg);
                    toast('Printer dipilih: ' + (p.name || p.address), 'success');
                });
            });
        } catch (e) {
            list.innerHTML = '<div class="list-group-item small text-danger">' + h(e && e.message ? e.message : e) + '</div>';
        }
    }

    async function renderLogout() {
        var pend = await loadPending();
        if (pend) { main.innerHTML = pendingCard(pend) + '<a href="#/" class="btn btn-outline-secondary w-100">Kembali</a>'; return; }
        main.innerHTML = '<div class="card"><div class="card-body"><h1 class="h5">Keluar dari akun</h1><p class="small">Mode kasir tidak menyimpan transaksi di HP.</p>'
            + '<button class="btn btn-danger w-100" id="kc-out">Keluar</button><a href="#/" class="btn btn-outline-secondary w-100 mt-2">Batal</a></div></div>';
        document.getElementById('kc-out').addEventListener('click', function () { A.logout(); });
    }

    function route() {
        var hash = location.hash || '#/', m;
        if ((m = hash.match(/^#\/c\/(\d+)/))) renderCustomer(Number(m[1]));
        else if ((m = hash.match(/^#\/r\/(\d+)/))) renderReceipt(Number(m[1]));
        else if (hash === '#/kas') renderReport();
        else if (hash === '#/printer') renderPrinter();
        else if (hash === '#/keluar') renderLogout();
        else if (hash === '#/pending') renderPending();
        else renderHome();
        // Di luar kantor: layar transaksi tetap terkunci (kas, kwitansi, printer & keluar tetap bisa dibuka).
        var gl = document.getElementById('kc-geo');
        if (gl && geo.required && geo.allowed === false) gl.hidden = /^#\/(kas|r\/|printer|keluar)/.test(hash);
        window.scrollTo(0, 0);
    }

    function start(ctx) {
        A = ctx.adapter; profile = ctx.profile;
        main = document.getElementById('ka-main');
        net = document.getElementById('ka-net');

        // Header & menu khusus kasir.
        document.querySelector('.ka-brand').innerHTML = '<i class="bx bx-store" aria-hidden="true"></i> Kasir';
        document.querySelector('#ka-menu .list-group').innerHTML =
            '<a class="list-group-item list-group-item-action" href="#/"><i class="bx bx-search me-2"></i>Transaksi baru</a>'
            + '<a class="list-group-item list-group-item-action" href="#/kas"><i class="bx bx-wallet me-2"></i>Kas hari ini</a>'
            + '<a class="list-group-item list-group-item-action" href="#/printer"><i class="bx bx-printer me-2"></i>Printer</a>'
            + '<button type="button" class="list-group-item list-group-item-action" id="ka-lock-now"><i class="bx bx-lock-alt me-2"></i>Kunci app</button>'
            + '<a class="list-group-item list-group-item-action text-danger" href="#/keluar"><i class="bx bx-log-out me-2"></i>Keluar</a>';
        var menuBtn = document.getElementById('ka-menu-btn'), menu = document.getElementById('ka-menu');
        menuBtn.addEventListener('click', function () { menu.hidden = !menu.hidden; });
        menu.addEventListener('click', function () { menu.hidden = true; });
        document.getElementById('ka-toast').addEventListener('click', function () { document.getElementById('ka-toast').hidden = true; setTimeout(nextToast, 250); });

        // Layar kunci saat offline: kasir tidak boleh bertransaksi tanpa koneksi.
        var lock = document.createElement('div');
        lock.id = 'kc-offline'; lock.className = 'ka-offline-lock'; lock.hidden = true;
        lock.innerHTML = '<div><i class="bx bx-wifi-off"></i><h2 class="h5 mt-2">Kasir wajib online</h2><p class="small mb-3">Pembayaran langsung sah, jadi harus tersambung ke server. Periksa internet.</p><button class="btn btn-light" id="kc-retry">Coba sambung lagi</button></div>';
        document.body.appendChild(lock);
        document.getElementById('kc-retry').addEventListener('click', probe);

        // Layar kunci lokasi: kasir hanya boleh melayani di area kantor (diatur admin di web).
        geo.required = !!profile.cashier_location_required;
        var gl = document.createElement('div');
        gl.id = 'kc-geo'; gl.className = 'ka-offline-lock ka-geo-lock'; gl.hidden = true;
        gl.innerHTML = '<div><i class="bx bx-map-pin"></i><h2 class="h5 mt-2" id="kc-geo-title"></h2><p class="small mb-3" id="kc-geo-text"></p>'
            + '<button class="btn btn-warning d-block w-100 mb-2" id="kc-geo-fix" hidden></button>'
            + '<button class="btn btn-light" id="kc-geo-retry"><i class="bx bx-refresh me-1"></i>Cek ulang</button>'
            + '<div class="mt-3 small"><a class="text-white me-3" href="#/kas">Kas hari ini</a><a class="text-white" href="#/keluar">Keluar akun</a></div></div>';
        document.body.appendChild(gl);
        document.getElementById('kc-geo-retry').addEventListener('click', function () { geoCheck(false); });
        document.getElementById('kc-geo-fix').addEventListener('click', async function () {
            var kind = this.dataset.fix;
            if (kind === 'gps') { if (A.openSettings) await A.openSettings('location'); return; } // dicek ulang saat kembali ke app
            if (A.requestPermission) {
                var r = await A.requestPermission('location');
                if (!r.opened) geoCheck(false); // diizinkan lewat dialog → langsung cek
            }
        });
        gl.addEventListener('click', function (e) { if (e.target.closest('a[href]')) gl.hidden = true; });
        if (geo.required) {
            geoCheck(false);
            // Cek ulang saat app dibuka lagi & berkala (pindah tempat = terkunci lagi).
            document.addEventListener('visibilitychange', function () { if (!document.hidden) geoCheck(true); });
            setInterval(function () { if (!document.hidden && state.online) geoCheck(true); }, 180000);
        }

        window.addEventListener('online', probe);
        window.addEventListener('offline', function () { setOnline(false); });
        setInterval(function () { if (!state.online) probe(); }, 15000);
        // Notifikasi dari kantor (mis. persetujuan cetak ulang) saat app dibuka.
        window.addEventListener('kolektif:notifications', function (ev) {
            (ev.detail || []).forEach(function (n) { toast(n.title, n.priority === 'high' ? 'warning' : 'info'); });
        });
        window.addEventListener('hashchange', route);
        setOnline(navigator.onLine);
        route();
        probe();
    }

    window.KolektifCashier = { start: start, state: function () { return { online: state.online, pending: !!state.pending, customer: state.customer && state.customer.id }; } };
})();
