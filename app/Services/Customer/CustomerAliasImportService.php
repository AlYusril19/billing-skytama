<?php

namespace App\Services\Customer;

use App\Models\Customer;
use App\Models\User;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;

/**
 * Isi / perbarui "Nama Alias" banyak pelanggan sekaligus dari Excel.
 *
 * Template sudah berisi semua pelanggan (kode, NIK, nama KTP, desa, alias saat ini);
 * admin cukup mengisi kolom Nama Alias. Hanya kolom alias yang diubah.
 * - Sel alias kosong  → tidak diubah (mencegah alias terhapus tidak sengaja).
 * - Isi "-"           → alias dihapus.
 * - Alias sama dengan nama KTP → disimpan kosong (tidak perlu alias).
 */
class CustomerAliasImportService
{
    public const MAX_ROWS = 5000;

    public const MAX_FILE_KB = 5120;

    public const PREVIEW_TTL_MINUTES = 30;

    private const HEADERS = [
        'customer_code' => ['Kode Pelanggan', 'kode', 'kodepelanggan', 'customercode'],
        'alias' => ['Nama Alias', 'alias', 'namaalias'],
    ];

    public function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'alias').'.xlsx';
        $options = new WriterOptions;
        foreach ([16, 20, 30, 18, 30] as $i => $width) {
            $options->setColumnWidth($width, $i + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Nama Alias');

        $head = (new Style)->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('696CFF');
        $fill = (new Style)->setFontBold()->setBackgroundColor('FFF2CC');
        $writer->addRow(Row::fromValues(['Kode Pelanggan', 'NIK', 'Nama (KTP)', 'Desa', 'Nama Alias'], $head));

        Customer::query()->orderBy('village')->orderBy('name')
            ->select(['customer_code', 'nik', 'name', 'village', 'alias'])
            ->chunk(500, function ($customers) use ($writer, $fill) {
                foreach ($customers as $c) {
                    $writer->addRow(Row::fromValuesWithStyles(
                        [$c->customer_code, (string) $c->nik, $c->name, $c->village, $c->alias],
                        columnStyles: [4 => $fill],
                    ));
                }
            });

        $info = $writer->addNewSheetAndMakeItCurrent();
        $info->setName('Petunjuk');
        foreach ([
            'Isi kolom "Nama Alias" (kuning) dengan nama yang dikenal di lapangan, mis. nama saat daftar dulu.',
            'Kolom lain hanya untuk membantu mencari; yang dicocokkan adalah Kode Pelanggan.',
            'Kosongkan bila tidak perlu diubah. Isi tanda - (strip) untuk menghapus alias.',
            'Boleh lebih dari satu nama, mis. "Ferdi / P. Sulis". Maksimal 150 karakter.',
            'Unggah kembali di menu Customer → Isi Nama Alias; akan muncul pratinjau sebelum disimpan.',
        ] as $line) {
            $writer->addRow(Row::fromValues(['• '.$line]));
        }
        $writer->close();

        return $path;
    }

    /**
     * @return array{token: string, file: string, changes: list<array>, errors: array<int, string>, unchanged: int}
     */
    public function preview(UploadedFile $file, ?User $user): array
    {
        $rows = $this->read($file->getRealPath());
        [$changes, $errors, $unchanged] = $this->analyze($rows);

        $token = Str::random(40);
        Cache::put($this->cacheKey($token), [
            'owner' => $this->owner($user),
            'file' => $file->getClientOriginalName(),
            'rows' => $rows,
        ], now()->addMinutes(self::PREVIEW_TTL_MINUTES));

        return ['token' => $token, 'file' => $file->getClientOriginalName()] + compact('changes', 'errors', 'unchanged');
    }

    /** Pratinjau tersimpan, dihitung ulang terhadap data terbaru. Null bila kedaluwarsa / milik user lain. */
    public function find(string $token, ?User $user): ?array
    {
        $preview = Cache::get($this->cacheKey($token));
        if (! $preview || $preview['owner'] !== $this->owner($user)) {
            return null;
        }

        [$changes, $errors, $unchanged] = $this->analyze($preview['rows']);

        return ['token' => $token, 'file' => $preview['file']] + compact('changes', 'errors', 'unchanged');
    }

    /** @return int jumlah pelanggan yang aliasnya diubah */
    public function commit(string $token, ?User $user): int
    {
        $preview = $this->find($token, $user);
        if (! $preview) {
            throw new DomainException('Pratinjau sudah kedaluwarsa. Unggah ulang file.');
        }
        if ($preview['errors'] !== []) {
            throw new DomainException('Masih ada baris bermasalah. Perbaiki file lalu unggah ulang.');
        }

        DB::transaction(function () use ($preview) {
            foreach ($preview['changes'] as $change) {
                // Lewat model: perubahan tercatat di riwayat aktivitas (audit) per pelanggan.
                Customer::whereKey($change['id'])->first()?->update(['alias' => $change['new']]);
            }
        });

        Cache::forget($this->cacheKey($token));

        return count($preview['changes']);
    }

    /** @return array{0: list<array>, 1: array<int, string>, 2: int} */
    private function analyze(array $rows): array
    {
        $customers = Customer::query()->whereIn('customer_code', array_filter(array_column($rows, 'customer_code')))
            ->get(['id', 'customer_code', 'name', 'alias', 'village'])->keyBy(fn ($c) => mb_strtolower($c->customer_code));

        $changes = [];
        $errors = [];
        $seen = [];
        $unchanged = 0;

        foreach ($rows as $line => $row) {
            $code = trim((string) ($row['customer_code'] ?? ''));
            $alias = trim(preg_replace('/\s+/u', ' ', (string) ($row['alias'] ?? '')));

            if ($alias === '') {
                continue; // tidak diubah
            }
            if ($code === '') {
                $errors[$line] = 'Kode pelanggan kosong.';

                continue;
            }
            $customer = $customers[mb_strtolower($code)] ?? null;
            if (! $customer) {
                $errors[$line] = "Kode {$code} tidak ditemukan (atau pelanggan diarsipkan).";

                continue;
            }
            if (isset($seen[$customer->id])) {
                $errors[$line] = "Kode {$code} muncul lebih dari sekali (baris {$seen[$customer->id]}).";

                continue;
            }
            $seen[$customer->id] = $line;

            if (mb_strlen($alias) > 150) {
                $errors[$line] = 'Nama alias maksimal 150 karakter.';

                continue;
            }

            $new = $alias === '-' || mb_strtolower($alias) === mb_strtolower((string) $customer->name) ? null : $alias;
            if ($new === ($customer->alias ?: null)) {
                $unchanged++;

                continue;
            }

            $changes[] = [
                'line' => $line,
                'id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'name' => $customer->name,
                'village' => $customer->village,
                'old' => $customer->alias,
                'new' => $new,
            ];
        }

        return [$changes, $errors, $unchanged];
    }

    /** @return array<int, array{customer_code: mixed, alias: mixed}> nomor baris Excel => data */
    private function read(string $path): array
    {
        $reader = new Reader;
        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new DomainException('File tidak dapat dibaca. Pastikan formatnya .xlsx (Excel).');
        }

        $rows = [];
        $columns = null;
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $row->toArray();
                    if ($columns === null) {
                        $columns = $this->mapHeader($values);

                        continue;
                    }
                    $data = [];
                    foreach ($columns as $key => $index) {
                        $value = $values[$index] ?? null;
                        $data[$key] = is_float($value) || is_int($value) ? (string) $value : $value;
                    }
                    if (trim((string) ($data['customer_code'] ?? '')) === '' && trim((string) ($data['alias'] ?? '')) === '') {
                        continue;
                    }
                    if (count($rows) >= self::MAX_ROWS) {
                        throw new DomainException('Maksimal '.self::MAX_ROWS.' baris per file.');
                    }
                    $rows[(int) $line] = $data;
                }

                break; // hanya lembar pertama
            }
        } finally {
            $reader->close();
        }

        if ($columns === null) {
            throw new DomainException('File kosong. Gunakan template dari tombol "Unduh template".');
        }

        return $rows;
    }

    /** @return array<string, int> key => indeks kolom */
    private function mapHeader(array $values): array
    {
        $columns = [];
        foreach ($values as $index => $value) {
            $normalized = preg_replace('/[^a-z0-9]+/', '', mb_strtolower((string) $value));
            foreach (self::HEADERS as $key => $names) {
                $accepted = array_map(fn ($n) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($n)), $names);
                if (! isset($columns[$key]) && in_array($normalized, $accepted, true)) {
                    $columns[$key] = $index;
                }
            }
        }

        if (count($columns) < count(self::HEADERS)) {
            throw new DomainException('Kolom "Kode Pelanggan" dan "Nama Alias" wajib ada. Gunakan template dari tombol "Unduh template".');
        }

        return $columns;
    }

    private function owner(?User $user): string
    {
        return $user ? 'user:'.$user->getKey() : 'guest';
    }

    private function cacheKey(string $token): string
    {
        return 'customer-alias-import:'.$token;
    }
}
