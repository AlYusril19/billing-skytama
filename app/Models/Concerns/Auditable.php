<?php

namespace App\Models\Concerns;

use App\Services\Audit\AuditLogger;

/**
 * Catat otomatis created / updated / deleted / restored ke audit trail.
 *
 * Model menentukan modul lewat konstanta AUDIT_MODULE (default: nama tabel).
 * Perubahan lewat query massal (Model::query()->update()) tidak memicu event
 * Eloquent; aksi seperti itu dicatat eksplisit di service.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            static::$event(fn ($model) => $model->writeAudit($event));
        }

        if (method_exists(static::class, 'restored')) {
            static::restored(fn ($model) => $model->writeAudit('restored'));
        }
    }

    protected function writeAudit(string $event): void
    {
        $module = defined(static::class.'::AUDIT_MODULE') ? static::AUDIT_MODULE : $this->getTable();

        app(AuditLogger::class)->modelEvent($event, $this, $module);
    }
}
