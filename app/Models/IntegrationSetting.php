<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu field koneksi ke sistem lain yang diisi dari web (menimpa .env).
 * Nilai rahasia disimpan terenkripsi (Crypt / APP_KEY) oleh IntegrationSettingsService;
 * jangan membaca `value` langsung untuk ditampilkan.
 */
class IntegrationSetting extends Model
{
    protected $fillable = ['service', 'key', 'value', 'is_secret', 'updated_by'];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return ['is_secret' => 'boolean'];
    }
}
