<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kantor tempat kasir boleh melayani pembayaran tunai (titik + radius meter). */
class CashierOffice extends Model
{
    protected $fillable = ['name', 'latitude', 'longitude', 'radius_m', 'is_active'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_m' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
