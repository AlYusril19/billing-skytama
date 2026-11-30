<?php

namespace Landing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Landing\Http\Requests\AddonServiceRequest;
use Landing\Models\AddonService;
use Landing\Services\ContentService;

class AddonServiceController extends Controller
{
    public function __construct(private ContentService $content) {}

    public function index(): View
    {
        return view('landing::admin.services.index', [
            'services' => AddonService::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('landing::admin.services.form', [
            'service' => new AddonService(['is_active' => true, 'contact_target' => 'admin', 'sort_order' => (int) AddonService::max('sort_order') + 10]),
            'categories' => $this->categories(),
        ]);
    }

    public function store(AddonServiceRequest $request): RedirectResponse
    {
        $this->content->saveService(new AddonService, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.services.index')->with('success', 'Layanan tambahan ditambahkan.');
    }

    public function edit(AddonService $landingService): View
    {
        return view('landing::admin.services.form', ['service' => $landingService, 'categories' => $this->categories()]);
    }

    public function update(AddonServiceRequest $request, AddonService $landingService): RedirectResponse
    {
        $this->content->saveService($landingService, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.services.index')->with('success', 'Layanan tambahan diperbarui.');
    }

    public function destroy(AddonService $landingService): RedirectResponse
    {
        $this->content->delete($landingService);

        return redirect()->route('landing.admin.services.index')->with('success', 'Layanan tambahan dihapus.');
    }

    /** @return list<string> */
    private function categories(): array
    {
        return AddonService::query()->distinct()->pluck('category')->merge(AddonService::CATEGORY_SUGGESTIONS)->unique()->sort()->values()->all();
    }
}
