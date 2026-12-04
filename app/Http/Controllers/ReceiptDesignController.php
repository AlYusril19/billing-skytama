<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalog\PublicCatalogService;
use App\Services\Receipts\ReceiptDesignService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Konfigurasi → Desain Struk 58mm. Satu desain untuk semua struk thermal: APK (kolektif & kasir)
 * dan struk 58mm web. Pratinjau di halaman memakai penyusun ESC/POS yang sama dengan APK.
 */
class ReceiptDesignController extends Controller
{
    public function __construct(private ReceiptDesignService $designs) {}

    public function edit(): View
    {
        return view('configurations.receipt-design', [
            'design' => $this->designs->get(),
            'company' => app(PublicCatalogService::class)->company(),
            'separators' => ReceiptDesignService::SEPARATORS,
            'labelDefaults' => ReceiptDesignService::LABEL_KEYS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(ReceiptDesignService::rules(), [
            'logo.image' => 'Logo harus berupa gambar (PNG/JPG).',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
            'shop_name.required' => 'Nama usaha wajib diisi.',
            'title.required' => 'Judul struk wajib diisi.',
        ]);
        $data['logo_enabled'] = $request->boolean('logo_enabled');
        $data['logo_dither'] = $request->boolean('logo_dither');

        $this->designs->save($data, $request->file('logo'), $request->boolean('remove_logo'), $request->user());

        return redirect()->route('configurations.receipt')
            ->with('success', 'Desain struk disimpan. APK memakai desain baru setelah sinkron / dibuka ulang saat online.');
    }
}
