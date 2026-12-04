<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Titik lokasi berkala petugas selama bertugas (dihapus otomatis setelah masa simpan). */
class CollectionLocation extends Model
{
    public $timestamps = false;

    protected $fillable = ['client_uuid', 'user_id', 'duty_session_id', 'latitude', 'longitude', 'accuracy', 'recorded_at', 'received_at'];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'recorded_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CollectionDutySession::class, 'duty_session_id');
    }
}
