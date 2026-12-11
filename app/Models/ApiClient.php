<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Klien API Billing per project (mis. web teknisi, web finance): API key sendiri
 * (hanya hash yang disimpan), daftar permission, whitelist IP opsional.
 */
class ApiClient extends Model
{
    protected $fillable = [
        'code', 'name', 'description', 'key_prefix', 'key_hash', 'permissions', 'allowed_ips',
        'is_active', 'last_used_at', 'last_used_ip', 'key_rotated_at', 'created_by', 'updated_by',
    ];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'allowed_ips' => 'array',
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
            'key_rotated_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return list<string> */
    public function permissionList(): array
    {
        return array_values($this->permissions ?? []);
    }

    /** @return list<string> */
    public function ipList(): array
    {
        return array_values(array_filter($this->allowed_ips ?? []));
    }

    /** Whitelist kosong = semua IP boleh. Mendukung IP tunggal & CIDR (IPv4/IPv6). */
    public function allowsIp(?string $ip): bool
    {
        $list = $this->ipList();

        return $list === [] || ($ip !== null && IpUtils::checkIp($ip, $list));
    }

    /** Label untuk audit / log: "Web Teknisi (web-teknisi)". */
    public function label(): string
    {
        return $this->name.' ('.$this->code.')';
    }
}
