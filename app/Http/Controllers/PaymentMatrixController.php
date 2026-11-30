<?php

namespace App\Http\Controllers;

use App\Models\CustomerService;
use App\Models\User;
use App\Services\Billing\PaymentMatrixExport;
use App\Services\Billing\PaymentMatrixService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Rekap Bayar Tahunan: tabel pelanggan × bulan untuk dicetak / diperiksa admin & kolektif.
 */
class PaymentMatrixController extends Controller
{
    public function __construct(private PaymentMatrixService $matrix) {}

    public function index(Request $request)
    {
        [$year, $filters, $collector] = $this->input($request);

        return view('billings.payment-matrix', [
            'matrix' => $this->matrix->build($year, $filters, $collector),
            'options' => $this->matrix->options(),
            'filters' => $filters,
            'year' => $year,
            'scoped' => $collector !== null,
        ]);
    }

    public function export(Request $request, PaymentMatrixExport $export)
    {
        [$year, $filters, $collector] = $this->input($request);
        $matrix = $this->matrix->build($year, $filters, $collector);

        $name = 'rekap-bayar-'.$year.($filters['village'] ? '-'.str($filters['village'])->slug() : '').'.xlsx';

        return response()->download($export->write($matrix, $filters), $name)->deleteFileAfterSend();
    }

    /** @return array{0: int, 1: array, 2: ?User} */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'village' => ['nullable', 'string', 'max:100'],
            'package_id' => ['nullable', 'integer'],
            'service_status' => ['nullable', Rule::in(CustomerService::STATUSES)],
            'status' => ['nullable', Rule::in(array_keys(PaymentMatrixService::STATUS_FILTERS))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $filters = [
            'village' => $data['village'] ?? null,
            'package_id' => $data['package_id'] ?? null,
            'service_status' => $data['service_status'] ?? null,
            'status' => $data['status'] ?? null,
            'search' => $data['search'] ?? null,
        ];

        $user = $request->user();

        return [
            (int) ($data['year'] ?? now()->year),
            $filters,
            PaymentMatrixService::scopedToCollector($user) ? $user : null,
        ];
    }
}
