<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Services\Customer\CustomerImportService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

class CustomerImportTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private const HEADER = ['Nama *', 'NIK *', 'No. HP *', 'NPWP', 'Alamat *', 'Link Google Maps *', 'Status *', 'Tanggal Pemasangan', 'Desa'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $this->actingAs($this->makeUser());
    }

    /** File .xlsx uji: baris pertama judul, sisanya data. */
    private function xlsx(array $rows, ?array $header = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($header ?? self::HEADER));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, 'pelanggan.xlsx', null, null, true);
    }

    private function row(string $name, string $nik, string|int $phone, array $extra = []): array
    {
        return array_replace([$name, $nik, $phone, '', 'Jl. Mawar '.$name, 'https://maps.google.com/?q=-7.55,112.47', 'Aktif', '01/11/2026', 'Kalikatir'], $extra);
    }

    private function preview(UploadedFile $file): array
    {
        $response = $this->post(route('customers.import.preview'), ['file' => $file]);
        $response->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return app(CustomerImportService::class)->find($query['token'], auth()->user()) + ['location' => $response->headers->get('Location')];
    }

    public function test_template_download_has_required_columns_and_text_formatted_identity_cells(): void
    {
        $response = $this->get(route('customers.import.template'))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();

        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
                break;
            }
        }
        $reader->close();

        $this->assertSame(['Data Customer', 'Petunjuk'], array_keys($sheets));
        foreach (['Nama *', 'NIK *', 'No. HP *', 'Alamat *', 'Link Google Maps *', 'Status *'] as $header) {
            $this->assertContains($header, $sheets['Data Customer'][0]);
        }

        // Template kosong = tidak ada data (sel berformat teks berisi spasi diabaikan).
        $this->assertSame([], app(CustomerImportService::class)->read($path));
    }

    public function test_valid_file_is_previewed_then_saved_with_generated_codes_and_audit(): void
    {
        $preview = $this->preview($this->xlsx([
            $this->row('Andi', '3507000000000101', '081234560101', [3 => '01.234.567.8-901.000']),
            $this->row('Budi', '3507000000000102', 81234560102, [6 => 'prospek', 7 => '2026-11-02']), // HP angka: nol depan hilang
        ]));

        $this->assertTrue($preview['valid']);
        $this->assertSame(2, $preview['total']);
        $this->get($preview['location'])->assertOk()->assertSee('Simpan 2 Customer')->assertSee('Andi');
        $this->assertSame(0, Customer::count());

        $this->post(route('customers.import.store'), ['token' => $preview['token']])
            ->assertRedirect(route('customers.index'))
            ->assertSessionHas('success', '2 customer berhasil diimpor.');

        $andi = Customer::where('name', 'Andi')->sole();
        $budi = Customer::where('name', 'Budi')->sole();
        $this->assertStringStartsWith('CUS', $andi->customer_code);
        $this->assertSame('active', $andi->status);
        $this->assertSame('2026-11-01', $andi->installation_date->format('Y-m-d'));
        $this->assertSame('081234560102', $budi->phone);
        $this->assertSame('prospect', $budi->status);
        $this->assertSame(auth()->id(), $andi->created_by);
        $this->assertTrue(AuditLog::where('event', 'customer.imported')->exists());

        // Token sekali pakai.
        $this->post(route('customers.import.store'), ['token' => $preview['token']])
            ->assertRedirect(route('customers.import'))->assertSessionHas('error');
        $this->assertSame(2, Customer::count());
    }

    public function test_any_invalid_row_blocks_the_whole_import_with_row_numbers(): void
    {
        $this->makeCustomer(['nik' => '3507000000000201', 'phone' => '081299990000']);

        $preview = $this->preview($this->xlsx([
            $this->row('Valid', '3507000000000210', '081234560210'),
            $this->row('NIK dipakai', '3507000000000201', '081234560211'),
            $this->row('HP dipakai', '3507000000000212', '+62 812-9999-0000'),
            $this->row('Duplikat file', '3507000000000210', '081234560213'),
            $this->row('', '123', '081234560214', [6 => 'Langganan', 7 => '31/02/2026']),
        ]));

        $this->assertFalse($preview['valid']);
        $errors = $preview['errors'];
        $this->assertArrayNotHasKey(2, $errors);
        $this->assertContains('NIK sudah dipakai customer lain (termasuk arsip).', $errors[3]);
        $this->assertContains('No. HP sudah dipakai customer lain (termasuk arsip).', $errors[4]);
        $this->assertContains('NIK sama dengan baris 2.', $errors[5]);
        $this->assertContains('Nama customer wajib diisi.', $errors[6]);
        $this->assertContains('NIK harus 16 digit angka.', $errors[6]);
        $this->assertContains('Status harus Prospek, Aktif, atau Nonaktif.', $errors[6]);
        $this->assertStringContainsString('31/02/2026', implode(' ', $errors[6]));

        $this->get($preview['location'])->assertOk()->assertDontSee('Simpan 5 Customer')->assertSee('NIK sama dengan baris 2.');

        $this->post(route('customers.import.store'), ['token' => $preview['token']])->assertSessionHas('error');
        $this->assertSame(1, Customer::count());
    }

    public function test_numeric_nik_is_rejected_because_excel_loses_digits(): void
    {
        $preview = $this->preview($this->xlsx([$this->row('Angka', '', '081234560301', [1 => 3507000000000301])]));

        $this->assertStringContainsString('NIK terbaca sebagai angka', $preview['errors'][2][0]);
    }

    public function test_wrong_file_and_missing_columns_are_explained(): void
    {
        $this->post(route('customers.import.preview'), ['file' => UploadedFile::fake()->create('data.csv', 1, 'text/csv')])
            ->assertSessionHasErrors('file');

        $this->post(route('customers.import.preview'), ['file' => $this->xlsx([['Andi']], ['Nama'])])
            ->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'Kolom wajib tidak ditemukan: NIK, No. HP, Alamat, Link Google Maps, Status'));
    }

    public function test_preview_token_belongs_to_the_uploader(): void
    {
        $preview = $this->preview($this->xlsx([$this->row('Andi', '3507000000000401', '081234560401')]));

        $this->actingAs($this->makeUser());
        $this->get(route('customers.import', ['token' => $preview['token']]))->assertRedirect(route('customers.import'));
        $this->post(route('customers.import.store'), ['token' => $preview['token']])->assertSessionHas('error');
        $this->assertSame(0, Customer::count());
    }
}
