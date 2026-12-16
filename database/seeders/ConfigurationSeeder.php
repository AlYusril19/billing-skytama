<?php

namespace Database\Seeders;

use App\Models\Configuration;
use App\Services\Notification\NotificationSettings;
use Illuminate\Database\Seeder;

class ConfigurationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $configurations = [

            // Company
            [
                'key' => 'company_name',
                'value' => 'Skynet Media Utama',
                'type' => 'string',
                'group' => 'company',
                'description' => 'Nama perusahaan',
            ],

            [
                'key' => 'company_short_name',
                'value' => 'Skytama',
                'type' => 'string',
                'group' => 'company',
                'description' => 'Nama singkat perusahaan',
            ],

            [
                'key' => 'company_address',
                'value' => 'RT. 05, RW. 02, Desa Kalikatir, Kecamatan Gondang, Mojokerto - Jawa Timur 61372',
                'type' => 'string',
                'group' => 'company',
                'description' => 'Alamat perusahaan',
            ],

            [
                'key' => 'company_phone',
                'value' => '+62 857-9155-9252',
                'type' => 'string',
                'group' => 'company',
                'description' => 'Nomor telepon perusahaan',
            ],

            [
                'key' => 'company_email',
                'value' => 'skynetmediautama@gmail.com',
                'type' => 'string',
                'group' => 'company',
                'description' => 'Email perusahaan',
            ],

            [
                'key' => 'company_logo',
                'value' => 'https://skytama.com/storage/KP0qflJgi9mIB24uQYBcq1RReoFXtwMGQFMpEbmI.png',
                'type' => 'string',
                'group' => 'company',
                'description' => 'Logo perusahaan',
            ],

            // Billing
            [
                'key' => 'billing_mode',
                'value' => 'global',
                'type' => 'select',
                'group' => 'billing',
                'description' => 'Mode penagihan (global / per layanan)',
            ],

            [
                'key' => 'billing_day',
                'value' => '5',
                'type' => 'integer',
                'group' => 'billing',
                'description' => 'Tanggal penagihan global',
            ],

            [
                'key' => 'auto_generate_enabled',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'billing',
                'description' => 'Generate billing otomatis setiap bulan',
            ],

            [
                'key' => 'auto_generate_day',
                'value' => '1',
                'type' => 'integer',
                'group' => 'billing',
                'description' => 'Tanggal generate billing otomatis (1–28)',
            ],

            [
                'key' => 'invoice_prefix',
                'value' => 'INV',
                'type' => 'string',
                'group' => 'billing',
                'description' => 'Prefix nomor invoice',
            ],

            [
                'key' => 'service_prefix',
                'value' => 'SRV',
                'type' => 'string',
                'group' => 'service',
                'description' => 'Prefix nomor layanan',
            ],

            [
                'key' => 'suspend_after_days',
                'value' => '15',
                'type' => 'integer',
                'group' => 'billing',
                'description' => 'Suspend setelah lewat jatuh tempo',
            ],

            [
                'key' => 'due_after_days',
                'value' => '0',
                'type' => 'integer',
                'group' => 'billing',
                'description' => 'Jatuh tempo (hari setelah tanggal tagihan)',
            ],

            [
                'key' => 'prorate_enabled',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'billing',
                'description' => 'Prorata: tagih sesuai hari layanan saat aktivasi, suspend & restore',
            ],

            // Target penagihan (diatur di menu Target Penagihan)
            [
                'key' => 'collection_target_1',
                'value' => '95',
                'type' => 'integer',
                'group' => 'collection',
                'description' => 'Target penagihan 1 (%)',
            ],

            [
                'key' => 'collection_target_2',
                'value' => '100',
                'type' => 'integer',
                'group' => 'collection',
                'description' => 'Target penagihan 2 (%)',
            ],

            // General
            [
                'key' => 'timezone',
                'value' => 'Asia/Jakarta',
                'type' => 'string',
                'group' => 'general',
                'description' => 'Zona waktu aplikasi',
            ],

        ];

        // Notifikasi WhatsApp / Telegram (Phase 8)
        foreach (NotificationSettings::defaults() as $notification) {
            $configurations[] = $notification + ['group' => 'notification'];
        }

        foreach ($configurations as $configuration) {
            // firstOrCreate: seeding ulang tidak menimpa nilai yang sudah diatur user.
            Configuration::firstOrCreate(
                ['key' => $configuration['key']],
                $configuration
            );
        }
    }
}
