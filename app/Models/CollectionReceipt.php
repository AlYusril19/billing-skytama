<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Setoran yang diterima petugas dari pelanggan. Belum menjadi pembayaran
 * sampai disahkan (approved); saat itu Payment dibuat lewat PaymentService.
 */
class CollectionReceipt extends Model
{
    use Auditable;

    public const AUDIT_MODULE = 'collection';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** Sudah disahkan, lalu pembayarannya dibatalkan karena salah catat. */
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu pengesahan',
        self::STATUS_APPROVED => 'Disahkan',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    public const STATUS_COLORS = [
        self::STATUS_PENDING => 'warning',
        self::STATUS_APPROVED => 'success',
        self::STATUS_REJECTED => 'danger',
        self::STATUS_CANCELLED => 'secondary',
    ];

    /** Metode yang bisa dicatat petugas. */
    public const METHODS = ['cash' => 'Tunai', 'transfer' => 'Transfer Bank', 'qris' => 'QRIS'];

    protected $fillable = [
        'assignment_id', 'visit_id', 'billing_id', 'collector_user_id', 'amount', 'received_at', 'device_recorded_at', 'payment_method',
        'reference_number', 'sender_bank', 'sender_bank_name', 'sender_account_number', 'sender_account_name', 'destination_account_id', 'notes', 'proof_path', 'status', 'reviewed_by', 'reviewed_at', 'review_note', 'payment_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'received_at' => 'date',
        'device_recorded_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    /** Rekening perusahaan penerima transfer (null bila bukan transfer / data lama). */
    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'destination_account_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CollectionAssignment::class, 'assignment_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(CollectionVisit::class, 'visit_id');
    }

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
