<?php

namespace App\Http\Controllers;

use App\Services\Customer\CustomerAliasImportService;
use DomainException;
use Illuminate\Http\Request;

/** Isi "Nama Alias" banyak pelanggan dari Excel: template berisi semua pelanggan → unggah → pratinjau → simpan. */
class CustomerAliasController extends Controller
{
    public function __construct(private CustomerAliasImportService $aliases) {}

    public function create(Request $request)
    {
        $preview = $request->filled('token') ? $this->aliases->find((string) $request->query('token'), $request->user()) : null;

        if ($request->filled('token') && ! $preview) {
            return redirect()->route('customers.alias')->with('error', 'Pratinjau sudah kedaluwarsa. Unggah ulang file.');
        }

        return view('customers.alias', ['preview' => $preview]);
    }

    public function template()
    {
        return response()->download($this->aliases->template(), 'nama-alias-pelanggan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function preview(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:'.CustomerAliasImportService::MAX_FILE_KB],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx) terlebih dahulu.',
            'file.mimes' => 'File harus berformat .xlsx (Excel).',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        try {
            $preview = $this->aliases->preview($request->file('file'), $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('customers.alias', ['token' => $preview['token']]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);

        try {
            $count = $this->aliases->commit($data['token'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route('customers.alias')->with('error', $e->getMessage());
        }

        return redirect()->route('customers.index')->with('success', "Nama alias {$count} pelanggan diperbarui.");
    }
}
