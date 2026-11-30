<?php

namespace Landing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Landing\Http\Requests\BannerRequest;
use Landing\Models\Banner;
use Landing\Services\ContentService;

class BannerController extends Controller
{
    public function __construct(private ContentService $content) {}

    public function index(): View
    {
        return view('landing::admin.banners.index', [
            'banners' => Banner::orderBy('sort_order')->orderByDesc('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('landing::admin.banners.form', ['banner' => new Banner(['is_active' => true, 'sort_order' => (int) Banner::max('sort_order') + 10])]);
    }

    public function store(BannerRequest $request): RedirectResponse
    {
        $this->content->saveBanner(new Banner, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.banners.index')->with('success', 'Banner ditambahkan.');
    }

    public function edit(Banner $landingBanner): View
    {
        return view('landing::admin.banners.form', ['banner' => $landingBanner]);
    }

    public function update(BannerRequest $request, Banner $landingBanner): RedirectResponse
    {
        $this->content->saveBanner($landingBanner, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.banners.index')->with('success', 'Banner diperbarui.');
    }

    public function destroy(Banner $landingBanner): RedirectResponse
    {
        $this->content->delete($landingBanner);

        return redirect()->route('landing.admin.banners.index')->with('success', 'Banner dihapus.');
    }
}
