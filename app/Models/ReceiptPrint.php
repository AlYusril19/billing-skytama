<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Catatan setiap kali kwitansi dibuka dalam mode cetak (asli / cetak ulang). */
class ReceiptPrint extends Model
{
    public const UPDATED_AT = null;

    public const KIND_ORIGINAL = 'original';

    public const KIND_REPRINT = 'reprint';

    /** Dasar izin cetak. */
    public const BASIS_FIRST = 'first';

    public const BASIS_OWN_LIMIT = 'own_limit';

    public const BASIS_ADMIN = 'admin';

    public const BASIS_APPROVED = 'approved';

    protected $fillable = ['printable_type', 'printable_id', 'user_id', 'kind', 'basis', 'reprint_request_id'];
}
