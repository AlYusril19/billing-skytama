<?php

namespace App\Services\Billing;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Rekap bayar tahunan ke .xlsx, format sama dengan rekap manual admin:
 * No | Desa | Nama | Jan … Des | Paket | Nominal | Sisa (nominal dalam ribuan).
 */
class PaymentMatrixExport
{
    private const MONTHS = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** Warna latar per status sel (sama dengan halaman web). */
    private const FILL = [
        'paid' => null,
        'deposit' => 'E7F0FF',
        'compensated' => 'F1E8FF',
        'partial' => 'FFF2D6',
        'unpaid' => null,
        'overdue' => 'FFE5E0',
        'none' => 'F2F2F2',
        'cancelled' => 'F2F2F2',
    ];

    public function write(array $matrix, array $filters): string
    {
        $months = $matrix['months'];
        $path = tempnam(sys_get_temp_dir(), 'pm').'.xlsx';

        $options = new Options;
        foreach (array_merge([5, 16, 26], array_fill(0, count($months), 9), [11, 10, 10, 28]) as $i => $width) {
            $options->setColumnWidth($width, $i + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Rekap '.$matrix['year']);

        $border = new Border(
            new BorderPart(Border::TOP, 'BFBFBF', Border::WIDTH_THIN), new BorderPart(Border::BOTTOM, 'BFBFBF', Border::WIDTH_THIN),
            new BorderPart(Border::LEFT, 'BFBFBF', Border::WIDTH_THIN), new BorderPart(Border::RIGHT, 'BFBFBF', Border::WIDTH_THIN),
        );
        $base = fn () => (new Style)->setBorder($border)->setCellVerticalAlignment('center');
        $center = fn (?string $fill = null, ?string $font = null) => tap($base()->setCellAlignment(CellAlignment::CENTER), function (Style $s) use ($fill, $font) {
            if ($fill) {
                $s->setBackgroundColor($fill);
            }
            if ($font) {
                $s->setFontColor($font);
            }
        });

        $title = (new Style)->setFontBold()->setFontSize(13);
        $writer->addRow(Row::fromValues(['Rekap Bayar Tahunan '.$matrix['year'].($filters['village'] ? ' – Desa '.$filters['village'] : '')], $title));
        $writer->addRow(Row::fromValues([($matrix['basis'] === PaymentMatrixService::BASIS_PAYMENT ? 'Menurut pembayaran: angka = uang yang diterima di bulan itu (termasuk untuk tagihan bulan lain), "lunas" = tagihannya dibayar di bulan lain. ' : 'Menurut invoice: angka = uang yang membayar tagihan bulan itu. ').'Nominal dalam ribuan rupiah. Kosong = belum lunas, "lunas" = dibayar dari deposit (bayar di muka / kelebihan bulan lalu), "komp" = ada kompensasi, "sisa" = dibayar sebagian. Dibuat '.now()->format('d-m-Y H:i').'.']));

        $head = $center('FFF200')->setFontBold();
        $headBlue = $center('00FFFF')->setFontBold();
        $writer->addRow(new Row(array_merge(
            [Cell::fromValue('NO', $head), Cell::fromValue('ALAMAT', $head), Cell::fromValue('NAMA', $head)],
            array_map(fn ($m) => Cell::fromValue(self::MONTHS[$m], $head), $months),
            [Cell::fromValue('Paket', $headBlue), Cell::fromValue('Nominal', $headBlue), Cell::fromValue('Sisa', $headBlue), Cell::fromValue('Nama KTP', $head)],
        )));

        $no = 0;
        foreach ($matrix['rows'] as $row) {
            $no++;
            $cells = [
                Cell::fromValue($no, $center()),
                Cell::fromValue($row['village'], $center()),
                Cell::fromValue($row['customer']?->fieldName(), $base()),
            ];
            foreach ($months as $m) {
                $c = $row['cells'][$m];
                [$value, $fill, $font] = $matrix['basis'] === PaymentMatrixService::BASIS_PAYMENT ? $this->paymentCell($c) : $this->cell($c);
                $cells[] = Cell::fromValue($value, $center($fill, $font));
            }
            $cells[] = Cell::fromValue($row['package'], $center('E0FFFF')->setFontBold());
            $cells[] = Cell::fromValue($this->number($row['monthly_price']), $center('E0FFFF')->setFontBold());
            $cells[] = Cell::fromValue($row['outstanding'] > 0 ? $this->number($row['outstanding']) : 0, $center('E0FFFF', $row['outstanding'] > 0 ? 'C00000' : null));
            $cells[] = Cell::fromValue($row['customer']?->name, $base());
            $writer->addRow(new Row($cells));
        }

        $foot = $center('F2F2F2')->setFontBold();
        $writer->addRow(new Row(array_merge(
            [Cell::fromValue('', $foot), Cell::fromValue('', $foot), Cell::fromValue('Diterima', $foot)],
            array_map(fn ($m) => Cell::fromValue($this->number($matrix['totals'][$m]['received']), $foot), $months),
            [Cell::fromValue('', $foot), Cell::fromValue('', $foot), Cell::fromValue('', $foot), Cell::fromValue('', $foot)],
        )));
        $writer->addRow(new Row(array_merge(
            [Cell::fromValue('', $foot), Cell::fromValue('', $foot), Cell::fromValue('Belum lunas (pelanggan)', $foot)],
            array_map(fn ($m) => Cell::fromValue($matrix['totals'][$m]['unpaid_count'], $foot), $months),
            [Cell::fromValue('', $foot), Cell::fromValue('', $foot), Cell::fromValue($this->number($matrix['rows']->sum('outstanding')), $foot), Cell::fromValue('', $foot)],
        )));

        $writer->close();

        return $path;
    }

    /** @return array{0: int|float|string, 1: ?string, 2: ?string} [nilai, latar, warna huruf] */
    private function cell(array $c): array
    {
        $comp = ($c['comp'] ?? 0) > 0;
        $suffix = $comp ? ' (komp)' : '';

        return match ($c['state']) {
            'paid' => [$comp || ($c['deposit'] ?? 0) > 0
                ? PaymentMatrixService::thousands($c['cash']).(($c['deposit'] ?? 0) > 0 ? ' +dep' : '').$suffix
                : $this->number($c['cash']), $comp ? 'F1E8FF' : null, '2B7A0B'],
            'deposit' => ['lunas'.$suffix, self::FILL['deposit'], '2357C5'],
            'compensated' => ['komp', self::FILL['compensated'], '7A3FD1'],
            'partial' => [PaymentMatrixService::thousands($c['cash'] + $c['deposit']).' (sisa '.PaymentMatrixService::thousands($c['outstanding']).')'.$suffix, self::FILL['partial'], 'B56B00'],
            'unpaid' => [$comp ? 'komp' : '', $c['overdue'] ? self::FILL['overdue'] : null, '7A3FD1'],
            'cancelled' => ['batal', self::FILL['cancelled'], '999999'],
            default => ['', self::FILL['none'], null],
        };
    }

    /** Menurut pembayaran: angka = uang diterima bulan itu; status tagihan bulan itu hanya lewat warna / teks. */
    private function paymentCell(array $c): array
    {
        if ($c['received'] == 0) {
            return match ($c['state']) {
                'paid' => ['lunas', self::FILL['deposit'], '2357C5'],
                'partial' => ['sisa '.PaymentMatrixService::thousands($c['outstanding']), self::FILL['partial'], 'B56B00'],
                default => $this->cell($c),
            };
        }
        $fill = match ($c['state']) {
            'partial' => self::FILL['partial'],
            'unpaid' => $c['overdue'] ? self::FILL['overdue'] : null,
            default => null,
        };

        return [$c['state'] === 'partial'
            ? PaymentMatrixService::thousands($c['received']).' (sisa '.PaymentMatrixService::thousands($c['outstanding']).')'
            : $this->number($c['received']), $fill, '2B7A0B'];
    }

    /** Angka ribuan sebagai angka (bisa dijumlah di Excel). */
    private function number(float $amount): int|float
    {
        $value = round($amount / 1000, 1);

        return fmod($value, 1.0) === 0.0 ? (int) $value : $value;
    }
}
