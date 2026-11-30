<?php

namespace Landing\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Landing\Http\Present;
use Landing\Http\Requests\RegistrationRequest;
use Landing\Models\AddonService;
use Landing\Models\Post;
use Landing\Services\RegistrationService;
use Landing\Services\SiteContent;
use Landing\Support\WhatsAppLink;

/**
 * API konten publik untuk frontend situs (tanpa login, baca-saja kecuali pendaftaran).
 * Hanya data yang memang tampil di website; tidak ada data internal Billing.
 */
class PublicContentController extends Controller
{
    public function __construct(private SiteContent $content) {}

    /** Semua isi halaman utama dalam satu request. */
    public function home(): JsonResponse
    {
        $s = $this->content->settings();

        return response()->json(['data' => [
            'company' => $this->companyPayload(),
            'hero' => ['title' => $s->get('hero_title'), 'subtitle' => $s->get('hero_subtitle')],
            'about' => ['title' => $s->get('about_title'), 'text' => $s->get('about_text')],
            'advantages' => array_map(fn ($r) => ['title' => $r[0], 'text' => $r[1]], $s->rows('advantages', 2)),
            'coverage' => ['areas' => $s->lines('coverage_areas'), 'note' => $s->get('coverage_note')],
            'testimonials' => array_map(fn ($r) => ['name' => $r[0], 'location' => $r[1], 'text' => $r[2]], $s->rows('testimonials', 3)),
            'banners' => $this->content->banners()->map(fn ($b) => Present::banner($b))->all(),
            'packages' => $this->content->packages()->map(fn ($p) => Present::package($p))->all(),
            'promos' => $this->promoPayload(),
            'services' => $this->servicePayload(),
            'posts' => $this->content->latestPosts(3)->map(fn ($p) => Present::post($p))->all(),
            'gallery' => $this->content->gallery()->take(8)->map(fn ($g) => Present::gallery($g))->values()->all(),
        ]]);
    }

    public function packages(): JsonResponse
    {
        return response()->json(['data' => $this->content->packages()->map(fn ($p) => Present::package($p))->all()]);
    }

    public function package(string $slug): JsonResponse
    {
        $package = $this->content->package($slug);
        abort_if($package === null, 404, 'Paket tidak ditemukan.');

        return response()->json(['data' => Present::package($package)]);
    }

    public function promos(): JsonResponse
    {
        return response()->json(['data' => $this->promoPayload()]);
    }

    public function services(): JsonResponse
    {
        return response()->json(['data' => $this->servicePayload()]);
    }

    public function posts(Request $request): JsonResponse
    {
        $category = $request->query('category');
        $posts = Post::visible()
            ->when(array_key_exists((string) $category, Post::CATEGORIES), fn ($q) => $q->where('category', $category))
            ->orderByDesc('published_at')
            ->paginate(min(max((int) $request->query('per_page', 9), 1), 30));

        return response()->json([
            'data' => $posts->getCollection()->map(fn ($p) => Present::post($p))->all(),
            'meta' => ['current_page' => $posts->currentPage(), 'last_page' => $posts->lastPage(), 'total' => $posts->total()],
        ]);
    }

    public function post(string $slug): JsonResponse
    {
        $post = Post::visible()->where('slug', $slug)->first();
        abort_if($post === null, 404, 'Berita tidak ditemukan.');

        return response()->json(['data' => Present::post($post, true)]);
    }

    public function gallery(Request $request): JsonResponse
    {
        $category = (string) $request->query('category', '');

        return response()->json(['data' => $this->content->gallery()
            ->when($category !== '', fn ($c) => $c->where('category', $category))
            ->map(fn ($g) => Present::gallery($g))->values()->all()]);
    }

    public function register(RegistrationRequest $request, RegistrationService $registrations): JsonResponse
    {
        $result = $registrations->submit($request->safe()->except('website'));

        return response()->json([
            'message' => $result['channel'] === RegistrationService::CHANNEL_GATEWAY
                ? 'Pendaftaran terkirim. Tim kami akan segera menghubungi Anda melalui WhatsApp.'
                : 'Lanjutkan pendaftaran dengan mengirim pesan WhatsApp ke Admin.',
            'data' => $result,
        ], 201);
    }

    private function companyPayload(): array
    {
        $company = $this->content->company();
        $s = $this->content->settings();

        return $company + [
            'whatsapp_url' => WhatsAppLink::to($this->content->whatsappNumber('admin'), 'Halo Admin '.$company['brand'].', saya ingin bertanya tentang layanan internet.'),
            'office_hours' => $s->get('office_hours'),
            'support_hours' => $s->get('support_hours'),
            'maps_embed_url' => $s->get('maps_embed_url') ?: null,
            'portal_url' => $this->content->portalUrl(),
            'social' => array_filter([
                'facebook' => $s->get('social_facebook'), 'instagram' => $s->get('social_instagram'),
                'tiktok' => $s->get('social_tiktok'), 'youtube' => $s->get('social_youtube'),
            ]),
        ];
    }

    private function promoPayload(): array
    {
        return $this->content->promos()
            ->map(fn ($row) => Present::promo($row['promo'], $row['packages']->map(fn ($p) => Present::package($p))->all()))
            ->all();
    }

    private function servicePayload(): array
    {
        return $this->content->services()->map(fn (AddonService $s) => Present::service($s, $this->content->serviceWhatsAppUrl($s)))->all();
    }
}
