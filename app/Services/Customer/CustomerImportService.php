<?php

namespace App\Services\Customer;

use App\Http\Requests\StoreCustomerRequest;
use App\Models\Customer;
use App\Models\User;
use App\Rules\UniqueCustomerContact;
use App\Services\Audit\AuditLogger;
use DateTimeImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;

/**
 * Import customer dari Excel (.xlsx).
 *
 * Alur: unggah → pratinjau (semua baris divalidasi dengan aturan yang sama seperti form
 * tambah customer, termasuk NIK / No. HP / NPWP unik) → simpan. Penyimpanan bersifat
 * semua-atau-tidak-sama-sekali: bila ada satu baris error, tidak ada yang disimpan.
 * Hanya data customer; layanan tetap dibuat lewat form (kebijakan tagihan awal per pelanggan).
 */
class CustomerImportService
{
    public const MAX_ROWS = 1000;

    public const MAX_FILE_KB = 5120;

    /** Pratinjau disimpan sementara; tombol simpan harus ditekan dalam waktu ini. */
    public const PREVIEW_TTL_MINUTES = 30;

    /** Baris kosong berformat teks di template (NIK / HP / NPWP tidak diubah Excel jadi angka). */
    public const TEMPLATE_TEXT_ROWS = 1000;

    /** Kolom template: key => [judul, wajib, keterangan, contoh]. Urutan = urutan kolom Excel. */
    public const COLUMNS = [
        'name' => ['Nama', true, 'Nama lengkap pelanggan sesuai KTP.', 'Budi Santoso'],
        'alias' => ['Nama Alias', false, 'Nama yang dikenal di lapangan bila berbeda dari KTP (mis. nama saat daftar dulu).', 'Pak Budi toko'],
        'company' => ['Perusahaan', false, 'Nama perusahaan / instansi (bila ada).', 'CV Maju Jaya'],
        'pic' => ['PIC', false, 'Nama penanggung jawab (pelanggan perusahaan).', 'Siti'],
        'nik' => ['NIK', true, '16 digit angka, unik. Ketik sebagai teks (kolom sudah berformat teks).', '3507123456780001'],
        'npwp' => ['NPWP', false, 'Opsional, unik. Kosongkan atau isi "-" bila tidak ada.', '01.234.567.8-901.000'],
        'phone' => ['No. HP', true, 'Nomor WhatsApp aktif, unik (0857… dan +62857… dianggap sama).', '081234567890'],
        'email' => ['Email', false, 'Alamat email (bila ada).', 'budi@example.com'],
        'village' => ['Desa', false, 'Nama desa / kelurahan.', 'Kalikatir'],
        'address' => ['Alamat', true, 'Alamat lengkap pemasangan / tagihan.', 'Jl. Mawar No. 1 RT 02/RW 03'],
        'latitude' => ['Latitude', false, 'Angka desimal, -90 s/d 90 (pakai titik).', '-7.551234'],
        'longitude' => ['Longitude', false, 'Angka desimal, -180 s/d 180 (pakai titik).', '112.471234'],
        'google_maps_url' => ['Link Google Maps', true, 'URL lokasi dari Google Maps (https://…).', 'https://maps.google.com/?q=-7.551234,112.471234'],
        'installation_location' => ['Lokasi Pemasangan', false, 'Keterangan lokasi perangkat.', 'Rumah, lantai 2'],
        'installation_date' => ['Tanggal Pemasangan', false, 'Format 2026-11-01 atau 01/11/2026.', '2026-11-01'],
        'status' => ['Status', true, 'Prospek, Aktif, atau Nonaktif.', 'Aktif'],
        'notes' => ['Catatan', false, 'Catatan tambahan.', ''],
    ];

    /** Kolom yang di-template diberi format teks. */
    private const TEXT_COLUMNS = ['nik', 'npwp', 'phone'];

    public function __construct(
        private CustomerService $customers,
        private AuditLogger $audit,
    ) {}

    // ── Template ────────────────────────────────────────────────────────────

    /** Buat file template .xlsx sementara; kembalikan path-nya. */
    public function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';

        $options = new WriterOptions;
        $widths = [24, 20, 16, 20, 22, 16, 24, 16, 36, 12, 12, 40, 22, 18, 12, 30];
        foreach ($widths as $i => $width) {
            $options->setColumnWidth($width, $i + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);

        $header = (new Style)->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('696CFF');
        $text = (new Style)->setFormat('@');

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Data Customer');
        $writer->addRow(Row::fromValues(
            array_map(fn ($c) => $c[0].($c[1] ? ' *' : ''), array_values(self::COLUMNS)),
            $header
        ));

        // Sel kosong berformat teks: OpenSpout tidak menulis sel kosong, jadi diisi spasi
        // (diabaikan saat import). Baris yang tidak diisi tetap dianggap kosong.
        $blank = [];
        foreach (array_keys(self::COLUMNS) as $i => $key) {
            $blank[$i] = in_array($key, self::TEXT_COLUMNS, true) ? ' ' : '';
        }
        $styles = [];
        foreach (array_keys(self::COLUMNS) as $i => $key) {
            if (in_array($key, self::TEXT_COLUMNS, true)) {
                $styles[$i] = $text;
            }
        }
        for ($r = 0; $r < self::TEMPLATE_TEXT_ROWS; $r++) {
            $writer->addRow(Row::fromValuesWithStyles($blank, null, $styles));
        }

        // Lembar petunjuk.
        $guide = $writer->addNewSheetAndMakeItCurrent();
        $guide->setName('Petunjuk');
        $writer->addRow(Row::fromValues(['Petunjuk import customer'], (new Style)->setFontBold()->setFontSize(14)));
        foreach ([
            'Isi data mulai baris 2 pada lembar "Data Customer". Jangan ubah atau hapus baris judul.',
            'Kolom bertanda * wajib diisi. Satu baris = satu customer. Kode customer dibuat otomatis.',
            'NIK, No. HP, dan NPWP tidak boleh sama dengan customer lain (termasuk yang diarsipkan) maupun baris lain di file.',
            'Maksimal '.self::MAX_ROWS.' baris per file. Simpan sebagai .xlsx.',
            'Layanan / paket tidak ikut diimpor: tambahkan dari menu Customer setelah import.',
            'Bila menyalin dari file lain, gunakan Paste Values agar format teks kolom NIK / No. HP tidak hilang.',
        ] as $line) {
            $writer->addRow(Row::fromValues(['• '.$line]));
        }
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Kolom', 'Wajib', 'Keterangan', 'Contoh'], $header));
        foreach (self::COLUMNS as [$label, $required, $description, $example]) {
            $writer->addRow(Row::fromValues([$label, $required ? 'Ya' : '-', $description, $example]));
        }

        $writer->close();

        return $path;
    }

    // ── Pratinjau ───────────────────────────────────────────────────────────

    /**
     * Baca & validasi file, simpan hasilnya sementara.
     *
     * @return array{token: string, file: string, total: int, valid: bool, rows: array, errors: array}
     */
    public function preview(UploadedFile $file, ?User $user): array
    {
        $rows = $this->read($file->getRealPath());
        $errors = $this->validate($rows);

        $token = Str::random(40);
        Cache::put($this->cacheKey($token), [
            'owner' => $this->owner($user),
            'file' => $file->getClientOriginalName(),
            'rows' => $rows,
        ], now()->addMinutes(self::PREVIEW_TTL_MINUTES));

        return [
            'token' => $token,
            'file' => $file->getClientOriginalName(),
            'total' => count($rows),
            'valid' => $errors === [],
            'rows' => $rows,
            'errors' => $errors,
        ];
    }

    /**
     * Buka lagi pratinjau yang tersimpan (divalidasi ulang). Null bila tidak ada / milik user lain.
     *
     * @return array{token: string, file: string, total: int, valid: bool, rows: array, errors: array}|null
     */
    public function find(string $token, ?User $user): ?array
    {
        $preview = Cache::get($this->cacheKey($token));

        if (! $preview || $preview['owner'] !== $this->owner($user)) {
            return null;
        }

        $errors = $this->validate($preview['rows']);

        return [
            'token' => $token,
            'file' => $preview['file'],
            'total' => count($preview['rows']),
            'valid' => $errors === [],
            'rows' => $preview['rows'],
            'errors' => $errors,
        ];
    }

    /**
     * Simpan hasil pratinjau. Divalidasi ulang (data bisa berubah sejak pratinjau).
     *
     * @return array{created: int, customers: Collection<int, Customer>}
     *
     * @throws DomainException
     */
    public function commit(string $token, ?User $user): array
    {
        $preview = Cache::pull($this->cacheKey($token));

        if (! $preview || $preview['owner'] !== $this->owner($user)) {
            throw new DomainException('Pratinjau import tidak ditemukan atau sudah kedaluwarsa. Unggah ulang file.');
        }

        $rows = $preview['rows'];

        if ($rows === []) {
            throw new DomainException('File tidak berisi data customer.');
        }

        $created = DB::transaction(function () use ($rows) {
            // Validasi ulang di dalam transaksi; satu error = batal semua.
            if (($errors = $this->validate($rows)) !== []) {
                $first = reset($errors);
                throw new DomainException(sprintf(
                    'Import dibatalkan: %d baris tidak valid (mis. baris %d: %s). Perbaiki file lalu unggah ulang.',
                    count($errors), key($errors), $first[0]
                ));
            }

            return collect($rows)->map(fn (array $row) => $this->customers->create($this->toAttributes($row)));
        });

        $this->audit->record('customer.imported', Customer::AUDIT_MODULE, null, null, null,
            sprintf('Import %d customer dari %s', $created->count(), $preview['file']),
            ['file' => mb_substr((string) $preview['file'], 0, 150), 'count' => $created->count(),
                'codes' => $created->pluck('customer_code')->take(50)->all()]);

        return ['created' => $created->count(), 'customers' => $created];
    }

    // ── Baca file ───────────────────────────────────────────────────────────

    /**
     * @return array<int, array<string, mixed>> nomor baris Excel => nilai per kolom
     *
     * @throws DomainException
     */
    public function read(string $path): array
    {
        $options = new ReaderOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);

        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new DomainException('File tidak dapat dibaca. Pastikan formatnya .xlsx (Excel).');
        }

        try {
            $columns = null;
            $rows = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $row->toArray();

                    if ($columns === null) {
                        $columns = $this->mapHeader($values);

                        continue;
                    }

                    $data = [];
                    foreach ($columns as $index => $key) {
                        $data[$key] = $this->clean($values[$index] ?? null);
                    }

                    if (array_filter($data, fn ($v) => $v !== null) === []) {
                        continue; // baris kosong
                    }

                    if (count($rows) >= self::MAX_ROWS) {
                        throw new DomainException('Maksimal '.self::MAX_ROWS.' baris per file. Pecah file menjadi beberapa bagian.');
                    }

                    $rows[(int) $line] = $data;
                }

                break; // hanya lembar pertama
            }
        } finally {
            $reader->close();
        }

        if ($columns === null) {
            throw new DomainException('File kosong. Gunakan template import customer.');
        }

        return $rows;
    }

    /** Cocokkan judul kolom (tidak peka huruf besar, tanda * diabaikan). */
    private function mapHeader(array $values): array
    {
        $lookup = [];
        foreach (self::COLUMNS as $key => [$label]) {
            $lookup[$this->normalizeHeader($label)] = $key;
            $lookup[$this->normalizeHeader($key)] = $key;
        }

        $columns = [];
        foreach ($values as $index => $value) {
            $key = $lookup[$this->normalizeHeader((string) $value)] ?? null;
            if ($key !== null && ! in_array($key, $columns, true)) {
                $columns[$index] = $key;
            }
        }

        $missing = array_diff(
            array_keys(array_filter(self::COLUMNS, fn ($c) => $c[1])),
            $columns
        );

        if ($missing !== []) {
            throw new DomainException('Kolom wajib tidak ditemukan: '
                .implode(', ', array_map(fn ($k) => self::COLUMNS[$k][0], $missing))
                .'. Gunakan template import customer.');
        }

        return $columns;
    }

    private function normalizeHeader(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($value));
    }

    private function clean(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value;
        }

        if (is_string($value)) {
            $value = trim(preg_replace('/\s+/u', ' ', $value));

            return $value === '' ? null : $value;
        }

        return $value; // int / float / bool / null
    }

    // ── Validasi ────────────────────────────────────────────────────────────

    /**
     * @return array<int, list<string>> nomor baris => pesan error
     */
    public function validate(array $rows): array
    {
        $request = new StoreCustomerRequest;
        // Aturan unik dicek di memori (sekali query) agar ribuan baris tetap cepat.
        $rules = array_map(fn ($list) => array_values(array_filter($list,
            fn ($rule) => ! $rule instanceof Unique && ! $rule instanceof UniqueCustomerContact)), $request->rules());
        $attributes = array_map(fn ($c) => $c[0], self::COLUMNS);

        $existing = Customer::withTrashed()->get(['nik', 'phone', 'npwp']);
        $taken = [
            'nik' => $existing->pluck('nik')->filter()->flip()->all(),
            'phone' => $existing->map(fn ($c) => UniqueCustomerContact::key('phone', $c->phone))->filter()->flip()->all(),
            'npwp' => $existing->map(fn ($c) => UniqueCustomerContact::key('npwp', $c->npwp))->filter()->flip()->all(),
        ];
        $seen = ['nik' => [], 'phone' => [], 'npwp' => []];
        $labels = ['nik' => 'NIK', 'phone' => 'No. HP', 'npwp' => 'NPWP'];

        $errors = [];
        foreach ($rows as $line => $row) {
            [$data, $messages] = $this->normalizeRow($row);

            $validator = Validator::make($data, $rules, $request->messages() + [
                'status.in' => 'Status harus Prospek, Aktif, atau Nonaktif.',
            ], $attributes);
            foreach ($validator->errors()->all() as $message) {
                $messages[] = $message;
            }

            foreach ($seen as $field => $_) {
                $key = $field === 'nik' ? $data['nik'] : UniqueCustomerContact::key($field, $data[$field]);
                if ($key === null || $key === '') {
                    continue;
                }
                if (isset($taken[$field][$key])) {
                    $messages[] = "{$labels[$field]} sudah dipakai customer lain (termasuk arsip).";
                } elseif (isset($seen[$field][$key])) {
                    $messages[] = "{$labels[$field]} sama dengan baris {$seen[$field][$key]}.";
                } else {
                    $seen[$field][$key] = $line;
                }
            }

            if ($messages !== []) {
                $errors[$line] = array_values(array_unique($messages));
            }
        }

        return $errors;
    }

    /**
     * Ubah nilai mentah Excel ke bentuk form.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function normalizeRow(array $row): array
    {
        $messages = [];
        $data = array_fill_keys(array_keys(self::COLUMNS), null);

        foreach ($row as $key => $value) {
            $data[$key] = $value instanceof DateTimeInterface ? $value : (is_bool($value) ? null : $value);
        }

        // NIK berupa angka di Excel sudah kehilangan digit (presisi 15 digit) → tolak.
        if (is_int($data['nik']) || is_float($data['nik'])) {
            $messages[] = 'NIK terbaca sebagai angka sehingga digitnya bisa berubah. Ketik NIK sebagai teks (format sel Teks).';
            $data['nik'] = null;
        } elseif ($data['nik'] !== null) {
            $data['nik'] = preg_replace('/[\s.\-]/', '', (string) $data['nik']);
        }

        // No. HP angka: nol depan hilang di Excel (85712… → 085712…).
        if (is_int($data['phone']) || is_float($data['phone'])) {
            $digits = number_format((float) $data['phone'], 0, '', '');
            $data['phone'] = str_starts_with($digits, '8') ? '0'.$digits : $digits;
        }

        if (is_int($data['npwp']) || is_float($data['npwp'])) {
            $data['npwp'] = number_format((float) $data['npwp'], 0, '', '');
        }
        if (is_string($data['npwp']) && trim($data['npwp'], ' -.') === '') {
            $data['npwp'] = null;
        }

        foreach (['latitude', 'longitude'] as $field) {
            if (is_string($data[$field])) {
                $data[$field] = str_replace(',', '.', $data[$field]);
            }
        }

        $data['installation_date'] = $this->date($data['installation_date'], $messages);
        $data['status'] = $this->status($data['status']);

        foreach (['name', 'alias', 'company', 'pic', 'email', 'village', 'address', 'google_maps_url', 'installation_location', 'notes', 'phone'] as $field) {
            if ($data[$field] !== null && ! is_string($data[$field])) {
                $data[$field] = is_float($data[$field]) ? rtrim(rtrim(number_format($data[$field], 8, '.', ''), '0'), '.') : (string) $data[$field];
            }
        }

        return [$data, $messages];
    }

    private function date(mixed $value, array &$messages): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $value = trim((string) $value);
        // Format ketat: tanggal harus sama persis bila ditulis ulang (menolak 31/02/2026).
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        $messages[] = "Tanggal Pemasangan \"{$value}\" tidak dikenali. Gunakan format 2026-11-01 atau 01/11/2026.";

        return null;
    }

    private function status(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = mb_strtolower(trim((string) $value));

        foreach (Customer::STATUSES as $key => $label) {
            if ($value === $key || $value === mb_strtolower($label)) {
                return $key;
            }
        }

        return $value; // ditolak oleh aturan in:
    }

    /** Data siap simpan (sama dengan form tambah customer). */
    private function toAttributes(array $row): array
    {
        [$data] = $this->normalizeRow($row);

        return array_intersect_key($data, self::COLUMNS);
    }

    /** Pemilik pratinjau: user login, atau integrasi API key (tanpa user). */
    private function owner(?User $user): string
    {
        return $user ? 'user:'.$user->getKey() : 'api-key';
    }

    private function cacheKey(string $token): string
    {
        return 'customer-import:'.$token;
    }
}
