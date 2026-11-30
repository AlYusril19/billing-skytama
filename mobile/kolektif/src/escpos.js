/*
 * Penyusun kwitansi ESC/POS untuk printer thermal Bluetooth 58mm (32 karakter per baris, font A).
 * Hasil: Uint8Array yang dikirim apa adanya ke printer lewat Bluetooth SPP (KolektifNative.print).
 */
(function () {
    'use strict';

    var WIDTH = 32;
    var ESC = 0x1b, GS = 0x1d, LF = 0x0a;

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

    function Builder() { this.bytes = [ESC, 0x40]; } // ESC @ : reset printer
    Builder.prototype.raw = function (arr) { for (var i = 0; i < arr.length; i++) this.bytes.push(arr[i]); return this; };
    Builder.prototype.text = function (s) { var t = ascii(s); for (var i = 0; i < t.length; i++) this.bytes.push(t.charCodeAt(i)); return this; };
    Builder.prototype.line = function (s) { return this.text(s || '').raw([LF]); };
    Builder.prototype.align = function (a) { return this.raw([ESC, 0x61, a === 'center' ? 1 : a === 'right' ? 2 : 0]); };
    Builder.prototype.bold = function (on) { return this.raw([ESC, 0x45, on ? 1 : 0]); };
    Builder.prototype.size = function (dbl) { return this.raw([GS, 0x21, dbl ? 0x11 : 0x00]); };
    Builder.prototype.rule = function (ch) { return this.line(new Array(WIDTH + 1).join(ch || '-')); };
    Builder.prototype.wrapped = function (s) { var self = this; wrap(s, WIDTH).forEach(function (l) { self.line(l); }); return this; };
    /** Baris "label ......... nilai" rata kiri-kanan. */
    Builder.prototype.pair = function (label, value) {
        label = ascii(label); value = ascii(value);
        if (label.length + value.length + 1 > WIDTH) return this.line(label).align('right').line(value).align('left');
        return this.line(label + new Array(WIDTH - label.length - value.length + 1).join(' ') + value);
    };
    /** QR (GS ( k), model 2. Printer yang tidak mendukung biasanya mengabaikannya. */
    Builder.prototype.qr = function (data) {
        var d = ascii(data), len = d.length + 3;
        this.raw([GS, 0x28, 0x6b, 4, 0, 0x31, 0x41, 0x32, 0x00]);       // model 2
        this.raw([GS, 0x28, 0x6b, 3, 0, 0x31, 0x43, 0x06]);             // ukuran modul 6
        this.raw([GS, 0x28, 0x6b, 3, 0, 0x31, 0x45, 0x31]);             // koreksi error M
        this.raw([GS, 0x28, 0x6b, len & 0xff, (len >> 8) & 0xff, 0x31, 0x50, 0x30]).text(d);
        return this.raw([GS, 0x28, 0x6b, 3, 0, 0x31, 0x51, 0x30]);       // cetak
    };
    Builder.prototype.feed = function (n) { for (var i = 0; i < (n || 3); i++) this.bytes.push(LF); return this; };
    Builder.prototype.build = function () { return new Uint8Array(this.bytes); };

    function header(b, company) {
        b.align('center').bold(true).size(true).wrapped(company.name || 'SKYTAMA').size(false).bold(false);
        if (company.address) b.wrapped(company.address);
        if (company.phone || company.whatsapp) b.line('Telp ' + (company.phone || company.whatsapp));
        return b.align('left').rule('=');
    }

    /**
     * ctx: { item, company, methods, printer: {qr}, reprint }
     * item: transaksi lokal (payload, printInfo, result, recordedAt, status, printCount)
     */
    function receipt(ctx) {
        var it = ctx.item, p = it.payload || {}, info = it.printInfo || {}, res = it.result || {};
        var official = res.receipt_number || null;
        var b = header(new Builder(), ctx.company || {});
        b.align('center').bold(true).line('KWITANSI PEMBAYARAN').bold(false);
        if (!official) b.line('(SEMENTARA)');
        if (ctx.reprint) b.line('** CETAK ULANG ke-' + ((it.printCount || 0) + 1) + ' **');
        b.align('left').rule();
        b.pair('No', p.client_receipt_code || '-');
        if (official) b.pair('No resmi', official);
        b.pair('Tanggal', dt(it.recordedAt));
        b.pair('Pelanggan', info.customerCode || '');
        b.wrapped(it.customerName || '');
        if (info.period) b.pair('Periode', info.period);
        (info.invoices || []).slice(0, 4).forEach(function (inv) { b.line(' ' + inv); });
        b.rule();
        b.bold(true).pair('DIBAYAR', rupiah(p.amount)).bold(false);
        b.pair('Metode', (ctx.methods || {})[p.payment_method] || p.payment_method || '');
        if (info.availableBefore != null) b.pair('Sisa tagihan', rupiah(Math.max(0, Number(info.availableBefore) - Number(p.amount || 0))));
        if (p.reason) b.wrapped('Ket: ' + p.reason);
        if (p.promised_date) b.pair('Janji bayar', p.promised_date.split('-').reverse().join('/'));
        b.rule();
        b.pair('Petugas', info.collector || '');
        b.feed(1).align('center');
        b.wrapped('Kwitansi sah setelah setoran disahkan kantor.').wrapped('Simpan kwitansi ini sebagai bukti.');
        if (ctx.printer && ctx.printer.qr && p.client_receipt_code) b.feed(1).qr(p.client_receipt_code);
        b.feed(1).line('Terima kasih').align('left');
        return b.feed(4).build();
    }

    function testPage(company) {
        var b = header(new Builder(), company || {});
        b.align('center').bold(true).line('TES CETAK').bold(false).line(dt(new Date().toISOString())).align('left').rule();
        b.pair('Kiri', 'Kanan').line('12345678901234567890123456789012');
        return b.feed(4).build();
    }

    window.KolektifEscPos = { receipt: receipt, testPage: testPage, WIDTH: WIDTH };
})();
