<?php

namespace App\Services\Billing;

use App\Services\Audit\AuditLogger;
use App\Services\Configuration\ConfigurationService;
use Carbon\Carbon;

/**
 * Masa berlaku tagihan manual, diatur superadmin / owner:
 * dibuka atau tidak, sampai tanggal berapa boleh mengajukan, dan tagihan bulan apa yang paling akhir boleh diubah.
 */
class ManualBillingWindow
{
    private const GROUP = 'manual_billing';

    private const TIMEZONE = 'Asia/Jakarta';

    public function __construct(private ConfigurationService $config, private AuditLogger $audit) {}

    /** @return array{enabled: bool, submit_until: ?string, max_month: ?string} */
    public function settings(): array
    {
        return [
            'enabled' => $this->config->get('manual_billing_enabled', '0') === '1',
            'submit_until' => $this->config->get('manual_billing_submit_until') ?: null,
            'max_month' => $this->config->get('manual_billing_max_month') ?: null,
        ];
    }

    /** @param  array{enabled: bool, submit_until: ?string, max_month: ?string}  $settings */
    public function save(array $settings): void
    {
        $before = $this->settings();

        $this->config->set('manual_billing_enabled', $settings['enabled'] ? '1' : '0', self::GROUP, 'boolean', 'Tagihan manual masa migrasi dibuka');
        $this->config->set('manual_billing_submit_until', (string) $settings['submit_until'], self::GROUP, 'string', 'Tanggal terakhir mengajukan tagihan manual');
        $this->config->set('manual_billing_max_month', (string) $settings['max_month'], self::GROUP, 'string', 'Bulan tagihan terakhir yang boleh diubah manual');

        if ($before != $this->settings()) {
            $this->audit->record('billing.manual_window_updated', 'billing', null, $before, $this->settings(), 'Batas waktu tagihan manual diubah');
        }
    }

    /** Alasan pengajuan sedang tidak bisa dibuat, atau null bila terbuka. */
    public function closedReason(): ?string
    {
        $s = $this->settings();

        return match (true) {
            ! $s['enabled'] || ! $s['submit_until'] || ! $s['max_month'] => 'Tagihan manual belum dibuka oleh superadmin / owner.',
            now(self::TIMEZONE)->toDateString() > $s['submit_until'] => 'Batas pengajuan tagihan manual sudah lewat ('.Carbon::parse($s['submit_until'])->translatedFormat('d F Y').').',
            default => null,
        };
    }

    /** Bulan terakhir (Y-m) yang boleh diubah: batas superadmin, tetapi tidak melewati bulan berjalan. */
    public function lastMonth(): ?string
    {
        $max = $this->settings()['max_month'];

        return $max === null ? null : min($max, now(self::TIMEZONE)->format('Y-m'));
    }
}
