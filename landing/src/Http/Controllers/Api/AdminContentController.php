<?php

namespace Landing\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Landing\Http\Present;
use Landing\Http\Requests\AddonServiceRequest;
use Landing\Http\Requests\BannerRequest;
use Landing\Http\Requests\GalleryItemRequest;
use Landing\Http\Requests\GalleryUploadRequest;
use Landing\Http\Requests\PackageDisplayRequest;
use Landing\Http\Requests\PostRequest;
use Landing\Http\Requests\PromoRequest;
use Landing\Http\Requests\SettingsRequest;
use Landing\Models\AddonService;
use Landing\Models\Banner;
use Landing\Models\GalleryItem;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;
use Landing\Services\ContentService;
use Landing\Support\LandingSettings;

/**
 * API pengelolaan Konfigurasi Landing Page (token admin / API key).
 * Aturan & validasi sama dengan halaman web (FormRequest & ContentService yang sama).
 */
class AdminContentController extends Controller
{
    public function __construct(private ContentService $content) {}

    // ── Pengaturan ──
    public function settings(LandingSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->all()]);
    }

    public function updateSettings(SettingsRequest $request, LandingSettings $settings): JsonResponse
    {
        $settings->update($request->validated());

        return response()->json(['message' => 'Pengaturan landing page disimpan.', 'data' => $settings->all()]);
    }

    // ── Banner ──
    public function banners(): JsonResponse
    {
        return response()->json(['data' => Banner::orderBy('sort_order')->orderByDesc('id')->get()->map(fn ($b) => Present::banner($b, true))]);
    }

    public function storeBanner(BannerRequest $request): JsonResponse
    {
        $banner = $this->content->saveBanner(new Banner, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Banner ditambahkan.', 'data' => Present::banner($banner, true)], 201);
    }

    public function updateBanner(BannerRequest $request, Banner $landingBanner): JsonResponse
    {
        $banner = $this->content->saveBanner($landingBanner, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Banner diperbarui.', 'data' => Present::banner($banner, true)]);
    }

    public function destroyBanner(Banner $landingBanner): JsonResponse
    {
        $this->content->delete($landingBanner);

        return response()->json(['message' => 'Banner dihapus.']);
    }

    // ── Tampilan paket ──
    public function packages(): JsonResponse
    {
        $displays = PackageDisplay::all()->keyBy('service_package_id');

        return response()->json(['data' => ServicePackage::with('catalog:id,name,is_active')->orderBy('monthly_price')->get()->map(function (ServicePackage $p) use ($displays) {
            $d = $displays->get($p->id);

            return [
                'service_package_id' => $p->id,
                'billing' => [
                    'code' => $p->package_code, 'name' => $p->name, 'catalog' => $p->catalog?->name,
                    'download_speed' => $p->download_speed, 'upload_speed' => $p->upload_speed,
                    'monthly_price' => (float) $p->monthly_price, 'installation_fee' => (float) $p->installation_fee,
                    'is_active' => (bool) ($p->is_active && $p->catalog?->is_active),
                ],
                'display' => $d ? $d->only(['status', 'slug', 'tagline', 'badge', 'highlights', 'facilities', 'usage_note', 'extra_info', 'sort_order']) : ['status' => PackageDisplay::STATUS_HIDDEN],
            ];
        })]);
    }

    public function updatePackage(PackageDisplayRequest $request, ServicePackage $servicePackage): JsonResponse
    {
        $display = $this->content->savePackageDisplay($servicePackage, $request->validated());

        return response()->json(['message' => 'Tampilan paket disimpan.', 'data' => $display->only(['service_package_id', 'status', 'slug', 'tagline', 'badge', 'highlights', 'facilities', 'usage_note', 'extra_info', 'sort_order'])]);
    }

    // ── Promo ──
    public function promos(): JsonResponse
    {
        return response()->json(['data' => Promo::with('packages:id,name')->orderByDesc('starts_at')->get()
            ->map(fn (Promo $p) => Present::promo($p, $p->packages->map->only(['id', 'name'])->all(), true))]);
    }

    public function storePromo(PromoRequest $request): JsonResponse
    {
        $promo = $this->content->savePromo(new Promo, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Promo disimpan.', 'data' => Present::promo($promo, $promo->packages()->pluck('service_packages.id')->all(), true)], 201);
    }

    public function updatePromo(PromoRequest $request, Promo $landingPromo): JsonResponse
    {
        $promo = $this->content->savePromo($landingPromo, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Promo diperbarui.', 'data' => Present::promo($promo, $promo->packages()->pluck('service_packages.id')->all(), true)]);
    }

    public function destroyPromo(Promo $landingPromo): JsonResponse
    {
        $this->content->delete($landingPromo);

        return response()->json(['message' => 'Promo dihapus.']);
    }

    // ── Layanan tambahan ──
    public function services(): JsonResponse
    {
        return response()->json(['data' => AddonService::orderBy('sort_order')->orderBy('name')->get()->map(fn ($s) => Present::service($s, null, true))]);
    }

    public function storeService(AddonServiceRequest $request): JsonResponse
    {
        $service = $this->content->saveService(new AddonService, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Layanan tambahan ditambahkan.', 'data' => Present::service($service, null, true)], 201);
    }

    public function updateService(AddonServiceRequest $request, AddonService $landingService): JsonResponse
    {
        $service = $this->content->saveService($landingService, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Layanan tambahan diperbarui.', 'data' => Present::service($service, null, true)]);
    }

    public function destroyService(AddonService $landingService): JsonResponse
    {
        $this->content->delete($landingService);

        return response()->json(['message' => 'Layanan tambahan dihapus.']);
    }

    // ── Berita & acara ──
    public function posts(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $posts = Post::query()
            ->when(array_key_exists((string) $status, Post::STATUSES), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => $posts->getCollection()->map(fn ($p) => Present::post($p, true, true))->all(),
            'meta' => ['current_page' => $posts->currentPage(), 'last_page' => $posts->lastPage(), 'total' => $posts->total()],
        ]);
    }

    public function storePost(PostRequest $request): JsonResponse
    {
        $post = $this->content->savePost(new Post, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Berita disimpan.', 'data' => Present::post($post, true, true)], 201);
    }

    public function updatePost(PostRequest $request, Post $landingPost): JsonResponse
    {
        $post = $this->content->savePost($landingPost, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Berita diperbarui.', 'data' => Present::post($post, true, true)]);
    }

    public function postStatus(Request $request, Post $landingPost): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Post::STATUSES))]]);
        $post = $this->content->setPostStatus($landingPost, $data['status']);

        return response()->json(['message' => 'Status berita: '.Post::STATUSES[$post->status].'.', 'data' => Present::post($post, false, true)]);
    }

    public function destroyPost(Post $landingPost): JsonResponse
    {
        $this->content->delete($landingPost);

        return response()->json(['message' => 'Berita dihapus.']);
    }

    // ── Galeri ──
    public function gallery(Request $request): JsonResponse
    {
        $items = GalleryItem::query()
            ->when($request->boolean('archived'), fn ($q) => $q->onlyTrashed())
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->query('category')))
            ->orderBy('sort_order')->orderByDesc('id')->paginate(48);

        return response()->json([
            'data' => $items->getCollection()->map(fn ($g) => Present::gallery($g, true))->all(),
            'meta' => ['current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total()],
        ]);
    }

    public function uploadGallery(GalleryUploadRequest $request): JsonResponse
    {
        $items = $this->content->uploadGallery($request->file('images', []), $request->safe()->except('images'));

        return response()->json(['message' => count($items).' foto diunggah.', 'data' => array_map(fn ($g) => Present::gallery($g, true), $items)], 201);
    }

    public function updateGalleryItem(GalleryItemRequest $request, GalleryItem $landingGalleryItem): JsonResponse
    {
        $item = $this->content->saveGalleryItem($landingGalleryItem, $request->validated(), $request->file('image'));

        return response()->json(['message' => 'Foto diperbarui.', 'data' => Present::gallery($item, true)]);
    }

    public function archiveGalleryItem(GalleryItem $landingGalleryItem): JsonResponse
    {
        $landingGalleryItem->delete();

        return response()->json(['message' => 'Foto diarsipkan.']);
    }

    public function restoreGalleryItem(GalleryItem $landingGalleryItem): JsonResponse
    {
        $landingGalleryItem->restore();

        return response()->json(['message' => 'Foto dipulihkan.', 'data' => Present::gallery($landingGalleryItem, true)]);
    }
}
