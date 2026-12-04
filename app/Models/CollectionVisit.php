<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Catatan hasil kunjungan penagihan. Tidak mengubah billing / layanan. */
class CollectionVisit extends Model
{
    use Auditable;

    public const AUDIT_MODULE = 'collection';

    protected $fillable = ['assignment_id', 'collector_user_id', 'status', 'visited_at', 'notes', 'reason', 'promised_date', 'receipt_number',
        'client_uuid', 'client_receipt_code', 'device_recorded_at', 'server_received_at', 'channel',
        'latitude', 'longitude', 'location_accuracy', 'location_at'];

    /** Status pilihan bila pelanggan TIDAK membayar (form laporan cepat). */
    public const NOT_PAID_STATUSES = [
        'not_home' => 'Pelanggan tidak berada di tempat',
        'unable' => 'Belum bisa membayar',
        'extension' => 'Meminta perpanjangan waktu',
        'admin_followup' => 'Perlu tindak lanjut admin',
        'visited' => 'Sudah dikunjungi (lainnya)',
    ];

    /** Status yang wajib disertai alasan. */
    public const REASON_REQUIRED = ['unable', 'extension', 'admin_followup', 'partial'];

    protected $casts = [
        'visited_at' => 'datetime',
        'promised_date' => 'date',
        'device_recorded_at' => 'datetime',
        'server_received_at' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'location_at' => 'datetime',
    ];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CollectionAssignment::class, 'assignment_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(CollectionReceipt::class, 'visit_id');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_user_id');
    }

    public function statusLabel(): string
    {
        return CollectionAssignment::VISIT_STATUSES[$this->status] ?? $this->status;
    }
}
