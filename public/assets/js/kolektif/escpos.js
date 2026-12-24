/*
 * Penyusun struk ESC/POS printer thermal 58mm (32 karakter / 384 titik per baris, font A).
 *
 * Dipakai bersama oleh:
 *  - APK (mobile/kolektif): byte dikirim apa adanya ke printer Bluetooth (KolektifNative.print);
 *  - halaman admin "Desain Struk 58mm": byte yang sama digambar ke kanvas (KolektifEscPos.render)
 *    sebagai pratinjau — jadi pratinjau = hasil cetak.
 *
 * Desain (ctx.design) diatur admin di web (ReceiptDesignService) dan ikut tersimpan di HP saat
 * sinkron/login, sehingga struk offline juga memakai desain terbaru. Tanpa desain → bawaan.
 */
(function () {
    'use strict';

    var WIDTH = 32;
    var ESC = 0x1b, GS = 0x1d, LF = 0x0a;

    var DEFAULT_DESIGN = {
        logo_enabled: false, logo_raster: null,
        shop_name: 'SKYTAMA', shop_name_style: 'large', header_lines: '',
        title: 'KWITANSI PEMBAYARAN', title_style: 'inverted', separator: '-', total_style: 'large',
        footer_lines: 'Terima kasih.\nSimpan struk ini sebagai bukti\npembayaran yang sah.',
        footer_provisional: 'Kwitansi sementara: sah setelah setoran disahkan kantor.',
        labels: {
            date: 'Tanggal', customer: 'Pelanggan', method: 'Cara bayar', total: 'TOTAL', paid: 'DIBAYAR', cash: 'Tunai',
            change: 'Kembali', remaining: 'Sisa tagihan', officer_cashier: 'Kasir', officer_collector: 'Petugas', unpaid: 'TAGIHAN BELUM DIBAYAR',
        },
    };

    function design(ctx, company) {
        var d = Object.assign({}, DEFAULT_DESIGN, (ctx && ctx.design) || {});
        d.labels = Object.assign({}, DEFAULT_DESIGN.labels, ((ctx && ctx.design) || {}).labels || {});
        if (!(ctx && ctx.design)) {
            // Belum ada desain dari server: kop dari data perusahaan.
            d.shop_name = (company && company.name) || d.shop_name;
            d.header_lines = [company && company.address, company && (company.phone || company.whatsapp) ? 'Telp/WA ' + (company.phone || company.whatsapp) : null].filter(Boolean).join('\n');
        }
        return d;
    }

    /** Huruf non-ASCII diganti agar tidak tercetak acak pada code page bawaan printer. */
    function ascii(s) {
        return String(s == null ? '' : s)
            .replace(/[–—]/g, '-').replace(/[·•]/g, '-').replace(/[“”]/g, '"').replace(/[‘’]/g, "'")
            .normalize('NFD').replace(/[̀-ͯ]/g, '')
            .replace(/[^\x20-\x7E\n]/g, '?');
    }
    function rupiah(v) { return 'Rp' + Math.round(Number(v) || 0).toLocaleString('id-ID').replace(/,/g, '.'); }
    function pad2(n) { return String(n).padStart(2, '0'); }
    function dt(iso) { var d = new Date(iso); return pad2(d.getDate()) + '/' + pad2(d.getMonth() + 1) + '/' + d.getFullYear() + ' ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes()); }

    function wrap(text, width) {
        var out = [];
        ascii(text).split('\n').forEach(function (para) {
            var line = '';
            para.split(/\s+/).forEach(function (w) {
                while (w.length > width) { if (line) { out.push(line); line = ''; } out.push(w.slice(0, width)); w = w.slice(width); }
                if (!w) return;
                if ((line + (line ? ' ' : '') + w).length > width) { out.push(line); line = w; } else line += (line ? ' ' : '') + w;
            });
            out.push(line);
        });
        return out;
    }

    function b64ToBytes(b64) { var s = atob(b64), out = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) out[i] = s.charCodeAt(i); return out; }

    function Builder(d) { this.d = d; this.bytes = [ESC, 0x40, ESC, 0x74, 0x00]; } // reset + code page PC437
    Builder.prototype.raw = function (arr) { for (var i = 0; i < arr.length; i++) this.bytes.push(arr[i]); return this; };
    Builder.prototype.text = function (s) { var t = ascii(s); for (var i = 0; i < t.length; i++) this.bytes.push(t.charCodeAt(i)); return this; };
    Builder.prototype.line = function (s) { return this.text(s || '').raw([LF]); };
    Builder.prototype.align = function (a) { return this.raw([ESC, 0x61, a === 'center' ? 1 : a === 'right' ? 2 : 0]); };
    Builder.prototype.bold = function (on) { return this.raw([ESC, 0x45, on ? 1 : 0]); };
    /** size: 0 normal, 'tall' tinggi ganda (tetap 32 kolom), 'big' tinggi+lebar ganda (16 kolom). */
    Builder.prototype.size = function (s) { return this.raw([GS, 0x21, s === 'big' ? 0x11 : s === 'tall' ? 0x01 : 0x00]); };
    Builder.prototype.invert = function (on) { return this.raw([GS, 0x42, on ? 1 : 0]); };
    Builder.prototype.rule = function (ch) { return this.line(new Array(WIDTH + 1).join(ch || this.d.separator || '-')); };
    Builder.prototype.wrapped = function (s, width) { var self = this; wrap(s, width || WIDTH).forEach(function (l) { self.line(l); }); return this; };
    /** Baris "label ......... nilai" rata kiri-kanan. */
    Builder.prototype.pair = function (label, value, width) {
        width = width || WIDTH;
        label = ascii(label); value = ascii(value);
        if (label.length + value.length + 1 > width) return this.line(label).align('right').line(value).align('left');
        return this.line(label + new Array(width - label.length - value.length + 1).join(' ') + value);
    };
    /** Blok teks hitam (latar hitam, huruf putih) selebar kertas. */
    Builder.prototype.band = function (text) {
        var t = ascii(text).slice(0, WIDTH), left = Math.floor((WIDTH - t.length) / 2);
        return this.align('left').invert(true).bold(true)
            .line(new Array(left + 1).join(' ') + t + new Array(WIDTH - left - t.length + 1).join(' '))
            .bold(false).invert(false);
    };
    /** Gambar 1-bit (GS v 0), dipotong per 128 baris agar aman di printer murah. */
    Builder.prototype.image = function (r) {
        if (!r || !r.data) return this;
        var data = b64ToBytes(r.data), bpr = r.bytes_per_row, h = r.height;
        this.align('center');
        for (var y = 0; y < h; y += 128) {
            var rows = Math.min(128, h - y);
            this.raw([GS, 0x76, 0x30, 0x00, bpr & 0xff, (bpr >> 8) & 0xff, rows & 0xff, (rows >> 8) & 0xff]);
            this.raw(data.subarray(y * bpr, (y + rows) * bpr));
        }
        return this.raw([LF]).align('left');
    };
    /** QR (GS ( k), model 2. Printer yang tidak mendukung biasanya mengabaikannya. */
    Builder.prototype.qr = function (data) {
        var d = ascii(data), len = d.length + 3;
        this.raw([GS, 0x28, 0x6b, 4, 0, 0x31, 0x41, 0x32, 0x00]);
        this.raw([GS, 0x28, 0x6b, 3, 0, 0x31, 0x43, 0x06]);
        this.raw([GS, 0x28, 0x6b, 3, 0, 0x31, 0x45, 0x31]);
        this.raw([GS, 0x28, 0x6b, len & 0xff, (len >> 8) & 0xff, 0x31, 0x50, 0x30]).text(d);
        return this.raw([GS, 0x28, 0x6b, 3, 0, 0x31, 0x51, 0x30]);
    };
    Builder.prototype.feed = function (n) { for (var i = 0; i < (n || 3); i++) this.bytes.push(LF); return this; };
    Builder.prototype.build = function () { return new Uint8Array(this.bytes); };

    /** Kop: logo, nama usaha, baris kop, judul. */
    function header(b, title, sub) {
        var d = b.d;
        if (d.logo_enabled && d.logo_raster) b.image(d.logo_raster);
        b.align('center').bold(true);
        if (d.shop_name_style === 'large' && ascii(d.shop_name).length <= 16) b.size('big').line(d.shop_name).size(0);
        else b.size(d.shop_name_style === 'large' ? 'tall' : 0).wrapped(d.shop_name).size(0);
        b.bold(false);
        if (d.header_lines) b.wrapped(d.header_lines);
        b.align('left').feed(1);
        if (d.title_style === 'inverted') b.band(title || d.title);
        else b.align('center').bold(true).size(d.title_style === 'large' ? 'tall' : 0).line(title || d.title).size(0).bold(false).align('left');
        if (sub) b.align('center').line(sub).align('left');
        return b;
    }

    function totalLine(b, label, value) {
        var d = b.d;
        b.bold(true);
        if (d.total_style === 'large') b.size('tall');
        b.pair(label, value);
        return b.size(0).bold(false);
    }

    function footer(b, extra) {
        var d = b.d;
        b.rule().align('center');
        if (extra) b.wrapped(extra);
        if (d.footer_lines) b.wrapped(d.footer_lines);
        return b.align('left');
    }

    /**
     * Tagihan yang masih belum dibayar setelah transaksi ini (dihitung app.js saat simpan,
     * dari data unduhan terakhir). Transaksi lama tanpa data ini dicetak tanpa blok.
     */
    function unpaidBlock(b, rows) {
        if (!Array.isArray(rows)) return;
        b.rule();
        if (!rows.length) { b.align('center').wrapped('Tidak ada tagihan lain yang belum dibayar.').align('left'); return; }
        b.align('center').bold(true).line(b.d.labels.unpaid).bold(false).align('left');
        var total = 0;
        rows.forEach(function (r, i) {
            total += Number(r.amount) || 0;
            if (i >= 6) return;
            var per = r.period ? r.period.split('-').reverse().join('/') : '-';
            b.pair(' ' + per, rupiah(r.amount));
            b.wrapped('  ' + r.invoice + (r.due ? ' jt ' + r.due.split('-').reverse().join('/') : ''));
        });
        if (rows.length > 6) b.line(' +' + (rows.length - 6) + ' tagihan lain');
        b.bold(true).pair('Total belum bayar', rupiah(total)).bold(false);
        b.wrapped('Mohon dibayar paling lambat tanggal jatuh tempo.');
    }

    /**
     * Kwitansi kolektif. ctx: { item, company, methods, printer: {qr}, reprint, reprintNo, design }
     * item: transaksi lokal (payload, printInfo, result, recordedAt, status, printCount)
     */
    function receipt(ctx) {
        var d = design(ctx, ctx.company), L = d.labels;
        var it = ctx.item, p = it.payload || {}, info = it.printInfo || {}, res = it.result || {};
        var official = res.receipt_number || null;
        var b = header(new Builder(d), null, official ? null : '(SEMENTARA)');
        if (ctx.reprint) b.align('center').line('** CETAK ULANG ke-' + (ctx.reprintNo || (it.printCount || 0)) + ' **').align('left');
        b.feed(1);
        b.pair('No', p.client_receipt_code || '-');
        if (official) b.pair('No resmi', official);
        b.pair(L.date, dt(it.recordedAt));
        b.pair(L.customer, info.customerCode || '');
        b.bold(true).wrapped(it.customerName || '').bold(false);
        if (info.period) b.pair('Periode', info.period);
        (info.invoices || []).slice(0, 4).forEach(function (inv) { b.line(' ' + inv); });
        b.rule();
        totalLine(b, L.paid, rupiah(p.amount));
        b.pair(L.method, (ctx.methods || {})[p.payment_method] || p.payment_method || '');
        if (info.availableBefore != null) b.pair(L.remaining, rupiah(Math.max(0, Number(info.availableBefore) - Number(p.amount || 0))));
        if (p.reason) b.wrapped('Ket: ' + p.reason);
        unpaidBlock(b, info.unpaidAfter);
        if (p.promised_date) b.pair('Janji bayar', p.promised_date.split('-').reverse().join('/'));
        b.rule();
        b.pair(L.officer_collector, info.collector || '');
        footer(b, official ? null : d.footer_provisional);
        if (ctx.printer && ctx.printer.qr && p.client_receipt_code) b.feed(1).align('center').qr(p.client_receipt_code).align('left');
        return b.feed(4).build();
    }

    /** Kwitansi loket kasir (langsung sah). ctx: { receipt (respon API kasir), company, reprintNo, printer, design } */
    function cashierReceipt(ctx) {
        var d = design(ctx, ctx.company), L = d.labels;
        var r = ctx.receipt, c = r.customer || {};
        var b = header(new Builder(d), null, 'No. ' + r.receipt_number);
        if (ctx.reprintNo) b.align('center').line('** CETAK ULANG ke-' + ctx.reprintNo + ' **').align('left');
        b.feed(1);
        b.pair(L.date, dt(r.received_at));
        b.pair(L.customer, c.customer_code || '');
        b.bold(true).wrapped((c.name || '') + (c.alias ? ' (' + c.alias + ')' : '')).bold(false);
        if (c.village) b.wrapped(c.village);
        b.pair(L.method, 'Tunai');
        b.rule();
        (r.items || []).forEach(function (it) {
            b.wrapped('Internet ' + (it.period || ''));
            b.pair(' ' + it.invoice_number, rupiah(it.amount));
            if (!it.paid_off) b.line('  ' + L.remaining + ' ' + rupiah(it.outstanding_after));
        });
        if (Number(r.deposit_amount) > 0) b.pair('Titipan (deposit)', rupiah(r.deposit_amount));
        b.rule();
        totalLine(b, L.total, rupiah(Number(r.total_paid) + Number(r.deposit_amount || 0)));
        b.pair(L.cash, rupiah(r.cash_received));
        b.pair(L.change, rupiah(r.change_amount));
        b.feed(1).align('center').bold(true).line(r.cancelled_at ? '[ DIBATALKAN ]' : r.paid_off ? '[ LUNAS ]' : '[ BAYAR SEBAGIAN ]').bold(false).align('left');
        if (r.unpaid_after) {
            b.rule();
            if (Number(r.unpaid_after.count) > 0) b.bold(true).pair('Belum dibayar', rupiah(r.unpaid_after.total)).bold(false).line(' (' + r.unpaid_after.count + ' tagihan)');
            else b.align('center').line('Tidak ada tagihan lain.').align('left');
        }
        if (r.notes) b.wrapped('Ket: ' + r.notes);
        b.rule();
        b.pair(L.officer_cashier, r.cashier || '');
        footer(b, null);
        if (ctx.printer && ctx.printer.qr) b.feed(1).align('center').qr(r.receipt_number).align('left');
        return b.feed(4).build();
    }

    function testPage(company, des) {
        var d = design({ design: des }, company);
        var b = header(new Builder(d), 'TES CETAK', dt(new Date().toISOString()));
        b.feed(1).pair('Kiri', 'Kanan').line('12345678901234567890123456789012');
        footer(b, null);
        return b.feed(4).build();
    }

    /**
     * Pratinjau: gambar byte ESC/POS (subset yang dipakai di sini) ke kanvas 384 titik.
     * 12 titik per karakter × 32 = 384; tinggi baris 24 titik (ganda: 48).
     */
    function render(bytes, canvas) {
        var CW = 12, LH = 24, x0 = 0;
        var ops = [], y = 0, line = [], align = 0, bold = false, size = 0, inv = false;
        function flush() {
            var h = (size & 0x01 ? 2 : 1) * LH;
            ops.push({ type: 'text', y: y, h: h, align: align, chars: line.slice() });
            y += h; line = [];
        }
        for (var i = 0; i < bytes.length; i++) {
            var c = bytes[i];
            if (c === ESC) {
                var n = bytes[i + 1];
                if (n === 0x40) { align = 0; bold = false; size = 0; inv = false; i += 1; }
                else if (n === 0x74) { i += 2; }
                else if (n === 0x61) { align = bytes[i + 2]; i += 2; }
                else if (n === 0x45) { bold = !!bytes[i + 2]; i += 2; }
                else i += 1;
            } else if (c === GS) {
                var m = bytes[i + 1];
                if (m === 0x21) { size = bytes[i + 2]; i += 2; }
                else if (m === 0x42) { inv = !!bytes[i + 2]; i += 2; }
                else if (m === 0x76) {
                    var bpr = bytes[i + 4] | (bytes[i + 5] << 8), rows = bytes[i + 6] | (bytes[i + 7] << 8);
                    ops.push({ type: 'img', y: y, align: align, bpr: bpr, rows: rows, data: bytes.slice(i + 8, i + 8 + bpr * rows) });
                    y += rows; i += 7 + bpr * rows;
                } else if (m === 0x28) { var len = bytes[i + 3] | (bytes[i + 4] << 8); if (bytes[i + 6] === 0x51) ops.push({ type: 'qr', y: y }), y += 120; i += 4 + len; }
                else i += 2;
            } else if (c === LF) {
                flush();
            } else {
                line.push({ ch: String.fromCharCode(c), bold: bold, inv: inv, size: size });
            }
        }
        canvas.width = 384; canvas.height = Math.max(40, y + 8);
        var g = canvas.getContext('2d');
        g.fillStyle = '#fff'; g.fillRect(0, 0, canvas.width, canvas.height);
        ops.forEach(function (op) {
            if (op.type === 'img') {
                var w = op.bpr * 8, left = op.align === 1 ? (384 - w) / 2 : op.align === 2 ? 384 - w : 0;
                g.fillStyle = '#000';
                for (var r = 0; r < op.rows; r++) for (var bx = 0; bx < op.bpr; bx++) {
                    var v = op.data[r * op.bpr + bx];
                    for (var bit = 0; bit < 8; bit++) if (v & (0x80 >> bit)) g.fillRect(left + bx * 8 + bit, op.y + r, 1, 1);
                }
            } else if (op.type === 'qr') {
                g.strokeStyle = '#000'; g.strokeRect(132, op.y + 4, 112, 112);
                g.font = '12px monospace'; g.fillStyle = '#000'; g.textAlign = 'center'; g.fillText('QR', 188, op.y + 64); g.textAlign = 'left';
            } else {
                var widthUnits = op.chars.reduce(function (s, ch) { return s + (ch.size & 0x10 ? 2 : 1); }, 0);
                var px = op.align === 1 ? (384 - widthUnits * CW) / 2 : op.align === 2 ? 384 - widthUnits * CW : x0;
                op.chars.forEach(function (ch) {
                    var cw = CW * (ch.size & 0x10 ? 2 : 1), tall = ch.size & 0x01 ? 2 : 1;
                    if (ch.inv) { g.fillStyle = '#000'; g.fillRect(px, op.y, cw, op.h); }
                    g.save();
                    g.translate(px, op.y + op.h - 6 * tall);
                    g.scale(cw / CW, tall);
                    g.fillStyle = ch.inv ? '#fff' : '#000';
                    g.font = (ch.bold ? 'bold ' : '') + '19px "Courier New", monospace';
                    g.fillText(ch.ch, 0.5, 0);
                    g.restore();
                    px += cw;
                });
            }
        });
        return canvas;
    }

    window.KolektifEscPos = { receipt: receipt, cashierReceipt: cashierReceipt, testPage: testPage, render: render, WIDTH: WIDTH, DEFAULT_DESIGN: DEFAULT_DESIGN };
})();
