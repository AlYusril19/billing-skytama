<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Configuration;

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
                'description' => 'Mode penagihan',
            ],

            [
                'key' => 'billing_day',
                'value' => '5',
                'type' => 'integer',
                'group' => 'billing',
                'description' => 'Tanggal penagihan global',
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

            // General
            [
                'key' => 'timezone',
                'value' => 'Asia/Jakarta',
                'type' => 'string',
                'group' => 'general',
                'description' => 'Zona waktu aplikasi',
            ],

        ];

        foreach ($configurations as $configuration) {
            Configuration::updateOrCreate(
                [
                    'key' => $configuration['key'],
                ],
                $configuration
            );
        }
    }
}
