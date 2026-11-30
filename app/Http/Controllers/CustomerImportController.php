<?php

namespace App\Http\Controllers;

use App\Services\Customer\CustomerImportService;
use DomainException;
use Illuminate\Http\Request;

/** Import customer dari Excel: template → unggah & pratinjau → simpan (semua atau tidak sama sekali). */
class CustomerImportController extends Controller
{
    public function __construct(private CustomerImportService $imports) {}

    public function create(Request $request)
    {
        $preview = $request->filled('token')
            ? $this->imports->find((string) $request->query('token'), $request->user())
            : null;

        if ($request->filled('token') && ! $preview) {
            return redirect()->route('customers.import')
                ->with('error', 'Pratinjau import sudah kedaluwarsa. Unggah ulang file.');
        }

        return view('customers.import', [
            'preview' => $preview,
            'columns' => CustomerImportService::COLUMNS,
        ]);
    }

    public function template()
    {
        return response()->download($this->imports->template(), 'template-import-customer.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function preview(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:'.CustomerImportService::MAX_FILE_KB],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx) terlebih dahulu.',
            'file.mimes' => 'File harus berformat .xlsx (Excel). Gunakan template import customer.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        try {
            $preview = $this->imports->preview($request->file('file'), $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('customers.import', ['token' => $preview['token']]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);

        try {
            $result = $this->imports->commit($data['token'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route('customers.import')->with('error', $e->getMessage());
        }

        return redirect()->route('customers.index')
            ->with('success', "{$result['created']} customer berhasil diimpor.");
    }
}
