<?php

namespace App\Services\NotificationCenter\Sources;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu proses persetujuan yang SUDAH ADA di modul lain, dilihat dari Notification Center.
 *
 * Kelas ini hanya mendeskripsikan (judul, ringkasan, tautan, siapa yang berhak menindak,
 * status saat ini). Persetujuan tetap dijalankan di halaman/endpoint modul asalnya;
 * Notification Center tidak pernah mengubah status objek sumber.
 */
abstract class ApprovalSource
{
    /** Kunci unik sumber (dipakai di event & dedupe_key). */
    abstract public function key(): string;

    /** @return class-string<Model> */
    abstract public function model(): string;

    /** Modul (UserNotification::MODULES). */
    abstract public function module(): string;

    /** Permission yang berhak menindak (sama dengan middleware route approve modul asal). */
    abstract public function permission(): string;

    abstract public function title(Model $subject): string;

    abstract public function body(Model $subject): ?string;

    /** Nomor referensi untuk pencarian (invoice / kwitansi / nomor dokumen). */
    abstract public function reference(Model $subject): ?string;

    /** Halaman peninjauan di modul asal. */
    abstract public function reviewUrl(Model $subject): string;

    /** Status ternormalisasi: pending | approved | rejected | cancelled | resolved. */
    abstract public function status(Model $subject): string;

    public function priority(Model $subject): string
    {
        return 'normal';
    }

    /** User yang mengajukan (diberi kabar keputusan). Null = bukan user Billing (mis. pelanggan). */
    public function requesterId(Model $subject): ?int
    {
        return null;
    }

    /** Nama pengaju untuk kolom "pelaku" pada notifikasi approval. */
    public function requesterName(Model $subject): ?string
    {
        return null;
    }

    /** User yang tidak boleh menerima tugas approval ini (mis. pembuat setoran tidak boleh mengesahkan sendiri). */
    public function excludedApproverIds(Model $subject): array
    {
        return array_filter([$this->requesterId($subject)]);
    }

    /** Tautan untuk pengaju saat keputusan keluar (default: halaman peninjauan). */
    public function requesterUrl(Model $subject): ?string
    {
        return $this->reviewUrl($subject);
    }

    /** Judul kabar keputusan untuk pengaju. */
    public function decisionTitle(Model $subject, string $status): string
    {
        $label = [
            'approved' => 'disetujui',
            'rejected' => 'ditolak',
            'cancelled' => 'dibatalkan',
            'resolved' => 'selesai diperiksa',
        ][$status] ?? $status;

        return $this->title($subject).' — '.$label;
    }

    protected static function money(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}
