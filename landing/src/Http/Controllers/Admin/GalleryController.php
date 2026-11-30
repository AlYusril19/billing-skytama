<?php

namespace Landing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Landing\Http\Requests\GalleryItemRequest;
use Landing\Http\Requests\GalleryUploadRequest;
use Landing\Models\GalleryItem;
use Landing\Services\ContentService;

class GalleryController extends Controller
{
    public function __construct(private ContentService $content) {}

    public function index(Request $request): View
    {
        $archived = $request->boolean('archived');
        $category = (string) $request->query('category', '');

        return view('landing::admin.gallery.index', [
            'items' => GalleryItem::query()
                ->when($archived, fn ($q) => $q->onlyTrashed())
                ->when($category !== '', fn ($q) => $q->where('category', $category))
                ->orderBy('sort_order')->orderByDesc('id')
                ->paginate(24)->withQueryString(),
            'archived' => $archived,
            'category' => $category,
            'categories' => $this->categories(),
            'archivedCount' => GalleryItem::onlyTrashed()->count(),
        ]);
    }

    public function store(GalleryUploadRequest $request): RedirectResponse
    {
        $items = $this->content->uploadGallery($request->file('images', []), $request->safe()->except('images'));

        return redirect()->route('landing.admin.gallery.index')->with('success', count($items).' foto diunggah.');
    }

    public function edit(GalleryItem $landingGalleryItem): View
    {
        return view('landing::admin.gallery.edit', ['item' => $landingGalleryItem, 'categories' => $this->categories()]);
    }

    public function update(GalleryItemRequest $request, GalleryItem $landingGalleryItem): RedirectResponse
    {
        $this->content->saveGalleryItem($landingGalleryItem, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.gallery.index')->with('success', 'Foto diperbarui.');
    }

    /** Arsipkan (soft delete): foto hilang dari situs, file tetap disimpan. */
    public function archive(GalleryItem $landingGalleryItem): RedirectResponse
    {
        $landingGalleryItem->delete();

        return back()->with('success', 'Foto diarsipkan.');
    }

    public function restore(GalleryItem $landingGalleryItem): RedirectResponse
    {
        $landingGalleryItem->restore();

        return back()->with('success', 'Foto dipulihkan dari arsip.');
    }

    /** Hapus permanen — hanya untuk foto yang sudah diarsipkan. */
    public function forceDelete(GalleryItem $landingGalleryItem): RedirectResponse
    {
        if (! $landingGalleryItem->trashed()) {
            return back()->with('error', 'Arsipkan foto terlebih dahulu sebelum menghapus permanen.');
        }

        $this->content->forceDeleteGalleryItem($landingGalleryItem);

        return back()->with('success', 'Foto dihapus permanen.');
    }

    /** @return list<string> */
    private function categories(): array
    {
        return GalleryItem::withTrashed()->distinct()->pluck('category')->merge(GalleryItem::CATEGORY_SUGGESTIONS)->unique()->sort()->values()->all();
    }
}
