<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** PIC penagihan sebuah desa. Aktif = ended_at kosong; diganti dengan menutup baris lama. */
class CollectionVillagePic extends Model
{
    use Auditable;

    public const AUDIT_MODULE = 'collection';

    protected $fillable = ['village_key', 'village_name', 'collector_user_id', 'started_at', 'ended_at', 'notes', 'assigned_by', 'ended_by'];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_user_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** Kunci pencocokan desa: spasi dirapikan dan huruf kecil. */
    public static function keyFor(?string $village): ?string
    {
        $key = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $village)));

        return $key === '' ? null : $key;
    }
}
