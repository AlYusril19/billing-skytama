<?php

namespace Tests\Feature;

use App\Http\Resources\CustomerResource;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Notification\BillingNotifier;
use App\Support\Permissions;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Feature\Finance\FinanceTestCase;

/**
 * Nama alias: nama yang dikenal di lapangan, berbeda dari nama KTP.
 */
class CustomerAliasTest extends FinanceTestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Siti Aisyah', 'alias' => 'Ica', 'phone' => '081234567890', 'nik' => '3507000000000001',
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47', 'address' => 'Jl. Mawar 1',
            'status' => 'active', 'village' => 'Kalikatir',
        ], $overrides);
    }

    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'al').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, 'alias.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_alias_is_saved_from_form_and_dropped_when_same_as_ktp_name(): void
    {
        $this->post(route('customers.store'), $this->payload())->assertSessionHasNoErrors();
        $customer = Customer::sole();
        $this->assertSame('Ica', $customer->alias);
        $this->assertSame('Siti Aisyah (Ica)', $customer->displayName());
        $this->assertSame('Ica', $customer->fieldName());

        $this->put(route('customers.update', $customer), $this->payload(['alias' => ' siti aisyah ']))->assertSessionHasNoErrors();
        $this->assertNull($customer->fresh()->alias);
        $this->assertSame('Siti Aisyah', $customer->fresh()->displayName());

        $this->get(route('customers.create'))->assertOk()->assertSee('Nama Alias');
    }

    public function test_alias_is_searchable_and_shown_in_lists(): void
    {
        $this->travelTo('2026-11-10');
        $service = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Siti Aisyah', 'alias' => 'Ica']));
        $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Budi Santoso']));
        app(BillingService::class)->generate($this->period(2026, 11));

        $this->get(route('customers.index', ['search' => 'ica']))->assertOk()
            ->assertSee('Siti Aisyah')->assertSee('(Ica)')->assertDontSee('Budi Santoso');
        $this->get(route('billings.index', ['search' => 'Ica']))->assertOk()
            ->assertSee('Siti Aisyah')->assertDontSee('Budi Santoso');
        $this->get(route('billings.receivables', ['search' => 'Ica']))->assertOk()
            ->assertSee('Siti Aisyah')->assertDontSee('Budi Santoso');

        // Rekap bayar: alias sebagai nama utama, KTP kecil.
        $this->get(route('billings.payment-matrix', ['search' => 'Ica']))->assertOk()
            ->assertSee('KTP: Siti Aisyah')->assertDontSee('Budi Santoso');

        // Invoice: nama KTP + alias.
        $billing = Billing::where('customer_service_id', $service->id)->sole();
        $this->get(route('billings.show', $billing))->assertOk()->assertSee('(Ica)');
    }

    public function test_notification_placeholder_and_api_expose_alias(): void
    {
        $this->travelTo('2026-11-10');
        $service = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Siti Aisyah', 'alias' => 'Ica']));
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::sole();

        $notifier = app(BillingNotifier::class);
        $this->assertSame('Halo Ica / Siti Aisyah', $notifier->render('Halo {alias} / {nama}', $notifier->billingVars($billing)));

        $this->assertSame('Ica', (new CustomerResource($service->customer))->resolve(request())['alias']);
    }

    public function test_aliases_are_filled_from_excel_with_preview(): void
    {
        $ica = $this->makeCustomer(['name' => 'Siti Aisyah']);
        $lin = $this->makeCustomer(['name' => 'Lina Marlina', 'alias' => 'B. Lin']);
        $dah = $this->makeCustomer(['name' => 'Endah', 'alias' => 'B. Dah']);

        // Template berisi semua pelanggan.
        $template = $this->get(route('customers.alias.template'))->assertOk();
        $reader = new Reader;
        $reader->open($template->getFile()->getPathname());
        $codes = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $codes[] = $row->toArray()[0];
            }
            break;
        }
        $reader->close();
        $this->assertSame('Kode Pelanggan', $codes[0]);
        $this->assertEqualsCanonicalizing([$ica->customer_code, $lin->customer_code, $dah->customer_code], array_slice($codes, 1));

        $file = $this->xlsx([
            ['Kode Pelanggan', 'NIK', 'Nama (KTP)', 'Desa', 'Nama Alias'],
            [$ica->customer_code, '', 'Siti Aisyah', '', 'Ica'],      // baru
            [$lin->customer_code, '', 'Lina Marlina', '', 'B. Lin sekolahan'], // diubah
            [$dah->customer_code, '', 'Endah', '', ''],                // kosong = tidak diubah
        ]);
        $redirect = $this->post(route('customers.alias.preview'), ['file' => $file])->assertRedirect();
        $token = str($redirect->headers->get('Location'))->after('token=')->toString();

        $this->get(route('customers.alias', ['token' => $token]))->assertOk()
            ->assertSee('Simpan 2 Perubahan')->assertSee('B. Lin sekolahan');
        $this->assertNull($ica->fresh()->alias, 'pratinjau belum menyimpan');

        $this->post(route('customers.alias.store'), ['token' => $token])->assertRedirect(route('customers.index'));
        $this->assertSame('Ica', $ica->fresh()->alias);
        $this->assertSame('B. Lin sekolahan', $lin->fresh()->alias);
        $this->assertSame('B. Dah', $dah->fresh()->alias);
        $this->assertSame(2, AuditLog::where('event', 'updated')->where('auditable_type', Customer::class)->count());

        // "-" menghapus; kode tidak dikenal = error, tidak ada yang disimpan.
        $file = $this->xlsx([['Kode Pelanggan', 'Nama Alias'], [$dah->customer_code, '-'], ['XX999', 'Siapa']]);
        $redirect = $this->post(route('customers.alias.preview'), ['file' => $file])->assertRedirect();
        $token = str($redirect->headers->get('Location'))->after('token=')->toString();
        $this->get(route('customers.alias', ['token' => $token]))->assertOk()
            ->assertSee('XX999 tidak ditemukan')->assertDontSee('Simpan 1 Perubahan');
        $this->post(route('customers.alias.store'), ['token' => $token])->assertRedirect(route('customers.alias'));
        $this->assertSame('B. Dah', $dah->fresh()->alias);
    }

    public function test_alias_import_requires_update_permission(): void
    {
        $collector = User::factory()->withBillingRole(Permissions::COLLECTOR)->create();
        $this->actingAs($collector)->get(route('customers.alias'))->assertForbidden();
    }
}
