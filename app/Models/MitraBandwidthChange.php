<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Riwayat bandwidth & harga internet per Mbps mitra reseller (upgrade / downgrade per tanggal berlaku).
 * Dipakai MitraCashback untuk menghitung biaya internet bulanan secara prorata per hari.
 */
class MitraBandwidthChange extends Model
{
    protected $fillable = [
        'customer_service_id',
        'effective_date',
        'bandwidth_down',
        'bandwidth_up',
        'price_per_mbps',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'bandwidth_down' => 'integer',
        'bandwidth_up' => 'integer',
        'price_per_mbps' => 'decimal:2',
    ];

    public function customerService()
    {
        return $this->belongsTo(CustomerService::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
