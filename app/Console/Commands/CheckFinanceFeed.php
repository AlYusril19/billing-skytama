<?php

namespace App\Console\Commands;

use App\Services\Finance\FinanceFeed;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/** Periksa data API finance sebelum / saat dipakai web finance. Hanya membaca, tidak mengubah apa pun. */
class CheckFinanceFeed extends Command
{
    protected $signature = 'finance:cek {--dari= : Tanggal mulai (YYYY-MM-DD), bawaan awal bulan ini} {--sampai= : Tanggal akhir, bawaan hari ini}';

    protected $description = 'Periksa uang masuk & keluar yang akan ditarik web finance (hanya baca)';

    public function handle(FinanceFeed $feed): int
    {
        $today = now(FinanceFeed::TIMEZONE);
        $range = ['dari' => $this->option('dari') ?: $today->copy()->startOfMonth()->toDateString(), 'sampai' => $this->option('sampai') ?: $today->toDateString()];
        if (validator($range, ['dari' => 'date_format:Y-m-d', 'sampai' => 'date_format:Y-m-d|after_or_equal:dari'])->fails()) {
            $this->error('Tanggal harus berformat YYYY-MM-DD dan --sampai tidak boleh sebelum --dari.');

            return self::INVALID;
        }

        $in = $this->all($feed, FinanceFeed::INCOMING, $range);
        $out = $this->all($feed, FinanceFeed::OUTGOING, $range);
        $summary = $feed->summary($range['dari'], $range['sampai']);
        $valid = $in->where('status', 'dikonfirmasi');
        $paid = $out->where('status', 'dibayar');
        $rupiah = fn (int $v) => 'Rp '.number_format($v, 0, ',', '.');

        $this->line("Periode {$range['dari']} s.d. {$range['sampai']}");
        $this->line('Uang masuk : '.$rupiah($valid->sum('jumlah')).' ('.$valid->count().' baris), dibatalkan '.$in->where('status', 'dibatalkan')->count());
        $this->line('Tunai belum diterima admin (belum dihitung): '.$rupiah($summary['tunai_belum_diterima']['jumlah']).' ('.$summary['tunai_belum_diterima']['banyak'].' baris)');
        $this->line('Uang keluar: '.$rupiah($paid->sum('jumlah')).' ('.$paid->count().' baris), dibatalkan '.$out->where('status', 'dibatalkan')->count());

        $errors = 0;
        $all = $in->concat($out);
        foreach ($all->duplicates('id') as $id) {
            $this->error("Id terkirim lebih dari sekali: {$id}");
            $errors++;
        }
        if ($valid->sum('jumlah') !== $summary['uang_masuk']['jumlah'] || $paid->sum('jumlah') !== $summary['uang_keluar']['jumlah']) {
            $this->error('Total ringkasan berbeda dengan jumlah baris.');
            $errors++;
        }

        $flags = $all->flatMap(fn ($r) => array_map(fn ($c) => ['alasan' => $c, 'id' => $r['id']], $r['perlu_dicek']))->groupBy('alasan');
        foreach ($flags as $reason => $rows) {
            $this->warn("{$reason}: {$rows->count()} baris (".$rows->take(10)->pluck('id')->implode(', ').($rows->count() > 10 ? ', ...' : '').')');
        }

        // Mirip ganda: pelanggan, tanggal, metode, dan nominal sama. Bisa saja memang dua pembayaran.
        $similar = $valid->groupBy(fn ($r) => implode('|', [$r['pelanggan']['id'], $r['tanggal_bayar'], $r['metode'], $r['jumlah']]))
            ->filter(fn (Collection $g) => $g->count() > 1 && ($g->first()['kelompok'] === null || $g->pluck('kelompok')->unique()->count() > 1));
        foreach ($similar as $rows) {
            $this->warn('Mirip ganda, cek manual: '.$rows->pluck('id')->implode(', ').' '.$rupiah($rows->first()['jumlah']));
        }

        if (config('app.timezone') !== FinanceFeed::TIMEZONE) {
            $this->warn('APP_TIMEZONE = '.config('app.timezone').': transaksi kasir, setoran tunai kolektor, dan Duitku tetap dikirim dengan tanggal WIB. Tetapi sebelum pukul 07.00 WIB, form pembayaran manual masih mengisi tanggal kemarin. Jangan langsung diganti; jam yang sudah tersimpan akan bergeser.');
        }

        if ($errors > 0) {
            return self::FAILURE;
        }
        $this->info($flags->isEmpty() && $similar->isEmpty() ? 'Tidak ada masalah.' : 'Tidak ada data terkirim ganda; periksa peringatan di atas.');

        return self::SUCCESS;
    }

    /** Semua halaman, lewat jalur yang sama dengan API. */
    private function all(FinanceFeed $feed, array $sources, array $range): Collection
    {
        $rows = collect();
        $cursor = null;
        do {
            $page = $feed->page($sources, $range + ['per_halaman' => 500, 'kursor' => $cursor]);
            $rows = $rows->concat($page['data']);
            $cursor = $page['kursor_berikut'];
        } while ($cursor !== null);

        return $rows;
    }
}
