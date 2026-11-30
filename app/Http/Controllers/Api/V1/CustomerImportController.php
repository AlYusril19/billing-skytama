<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Customer\CustomerImportService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Import customer dari Excel (API v1).
 *
 * 1. GET  customers/import/template  → file .xlsx template
 * 2. POST customers/import/preview   → validasi semua baris, kembalikan token + error per baris
 * 3. POST customers/import           → simpan (hanya bila semua baris valid)
 */
class CustomerImportController extends Controller
{
    public function __construct(private CustomerImportService $imports) {}

    public function template()
    {
        return response()->download($this->imports->template(), 'template-import-customer.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function columns()
    {
        return response()->json(['data' => collect(CustomerImportService::COLUMNS)->map(
            fn ($c, $key) => ['key' => $key, 'label' => $c[0], 'required' => $c[1], 'description' => $c[2], 'example' => $c[3]]
        )->values()]);
    }

    public function preview(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:'.CustomerImportService::MAX_FILE_KB],
        ]);

        try {
            $preview = $this->imports->preview($request->file('file'), $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->present($preview)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);

        try {
            $result = $this->imports->commit($data['token'], $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "{$result['created']} customer berhasil diimpor.",
            'data' => [
                'created' => $result['created'],
                'customers' => $result['customers']->map(fn ($c) => [
                    'id' => $c->id, 'customer_code' => $c->customer_code, 'name' => $c->name,
                ])->values(),
            ],
        ], 201);
    }

    /** NIK / NPWP tidak dikembalikan utuh (sama seperti resource customer). */
    private function present(array $preview): array
    {
        return [
            'token' => $preview['token'],
            'file' => $preview['file'],
            'total' => $preview['total'],
            'valid' => $preview['valid'],
            'expires_in_minutes' => CustomerImportService::PREVIEW_TTL_MINUTES,
            'errors' => collect($preview['errors'])->map(fn ($messages, $row) => ['row' => $row, 'messages' => $messages])->values(),
            'rows' => collect($preview['rows'])->map(fn ($r, $row) => [
                'row' => $row,
                'name' => $r['name'] ?? null,
                'phone' => is_scalar($r['phone'] ?? null) ? (string) $r['phone'] : null,
                'village' => $r['village'] ?? null,
                'status' => $r['status'] ?? null,
                'valid' => ! isset($preview['errors'][$row]),
            ])->values(),
        ];
    }
}
