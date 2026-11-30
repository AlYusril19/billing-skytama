<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catatan satu pesan notifikasi (antrian + riwayat kirim).
 */
class NotificationLog extends Model
{
    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNEL_TELEGRAM = 'telegram';

    public const CHANNELS = [
        self::CHANNEL_WHATSAPP => 'WhatsApp',
        self::CHANNEL_TELEGRAM => 'Telegram',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu',
        self::STATUS_SENDING => 'Mengirim',
        self::STATUS_SENT => 'Terkirim',
        self::STATUS_FAILED => 'Gagal',
    ];

    public const TYPES = [
        'invoice_issued' => 'Tagihan baru',
        'due_reminder' => 'Pengingat jatuh tempo',
        'overdue_reminder' => 'Lewat jatuh tempo',
        'manual_reminder' => 'Pengingat manual',
        'payment_received' => 'Bukti pembayaran',
        'admin_payment' => 'Admin: pembayaran masuk',
        'admin_generate' => 'Admin: generate billing',
        'admin_network' => 'Admin: jaringan / router',
        'test' => 'Pesan uji',
    ];

    /** Batas percobaan kirim otomatis sebelum dianggap gagal permanen. */
    public const MAX_ATTEMPTS = 3;

    protected $fillable = [
        'channel',
        'type',
        'recipient',
        'recipient_name',
        'message',
        'status',
        'attempts',
        'last_error',
        'driver',
        'provider_message_id',
        'sent_at',
        'dedupe_key',
        'customer_id',
        'billing_id',
        'payment_id',
        'created_by',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function billing()
    {
        return $this->belongsTo(Billing::class)->withTrashed();
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function channelLabel(): string
    {
        return self::CHANNELS[$this->channel] ?? $this->channel;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Dapat dikirim ulang manual (belum terkirim & tidak sedang diproses). */
    public function canResend(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_FAILED], true);
    }
}
