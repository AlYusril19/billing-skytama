<?php

namespace Landing\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Landing\Http\Requests\RegistrationRequest;
use Landing\Models\Post;
use Landing\Services\RegistrationService;
use Landing\Services\SiteContent;
use Landing\Support\RichText;

/** Halaman publik SKYTAMA (render server / Blade). */
class SiteController extends Controller
{
    public function __construct(protected SiteContent $content) {}

    public function home(): View
    {
        $s = $this->content->settings();

        return $this->page('home', [
            'banners' => $this->content->banners(),
            'packages' => $this->content->packages(),
            'promos' => $this->content->promos(),
            'services' => $this->content->services()->take(6),
            'posts' => $this->content->latestPosts(3),
            'gallery' => $this->content->gallery()->take(8),
            'advantages' => $s->rows('advantages', 2),
            'areas' => $s->lines('coverage_areas'),
            'testimonials' => $s->rows('testimonials', 3),
        ], $s->get('seo_title'), $s->get('seo_description'));
    }

    public function packages(): View
    {
        return $this->page('packages', ['packages' => $this->content->packages()], 'Paket Internet', 'Pilihan paket internet unlimited '.$this->brand().' beserta harga per bulan.');
    }

    public function package(string $slug): View
    {
        $package = $this->content->package($slug);
        abort_if($package === null, 404);

        return $this->page('package', [
            'package' => $package,
            'others' => $this->content->packages()->where('slug', '!=', $slug)->take(3),
        ], $package['name'], $package['tagline'] ?: 'Paket internet '.$package['name'].' '.$this->brand().'.');
    }

    public function promo(string $slug): View
    {
        $promo = $this->content->promo($slug);
        abort_if($promo === null, 404);

        return $this->page('promo', $promo, $promo['promo']->title, Str::limit(RichText::plainText($promo['promo']->description), 155), $promo['promo']->image_url);
    }

    public function services(): View
    {
        return $this->page('services', ['services' => $this->content->services()], 'Layanan Lainnya', 'Layanan pendukung '.$this->brand().': hotspot, dedicated, CCTV, website & hosting, dan instalasi jaringan.');
    }

    public function service(string $slug): View
    {
        $service = $this->content->services()->firstWhere('slug', $slug);
        abort_if($service === null, 404);

        return $this->page('service', ['service' => $service], $service->name, $service->summary, $service->image_url);
    }

    public function posts(Request $request): View
    {
        $category = $request->query('kategori');
        $posts = Post::visible()
            ->when(array_key_exists((string) $category, Post::CATEGORIES), fn ($q) => $q->where('category', $category))
            ->orderByDesc('published_at')->paginate(9)->withQueryString();

        return $this->page('posts', ['posts' => $posts, 'category' => $category], 'Berita & Informasi', 'Kabar terbaru, acara, dan lowongan kerja '.$this->brand().'.');
    }

    public function post(string $slug): View
    {
        $post = Post::visible()->where('slug', $slug)->firstOrFail();

        return $this->page('post', [
            'post' => $post,
            'related' => $this->content->latestPosts(4)->where('id', '!=', $post->id)->take(3),
        ], $post->title, $post->summary(155), $post->image_url, 'article');
    }

    public function gallery(): View
    {
        $items = $this->content->gallery();

        return $this->page('gallery', ['items' => $items, 'categories' => $items->pluck('category')->unique()->values()], 'Galeri', 'Dokumentasi jaringan, instalasi pelanggan, dan kegiatan '.$this->brand().'.');
    }

    public function register(Request $request): View
    {
        return $this->page('register', [
            'packages' => $this->content->packages(),
            'selected' => (string) $request->query('paket', ''),
        ], 'Daftar Pasang Baru', 'Isi formulir pendaftaran internet '.$this->brand().'. Tim kami akan menghubungi Anda melalui WhatsApp.');
    }

    public function submit(RegistrationRequest $request, RegistrationService $registrations): RedirectResponse
    {
        $result = $registrations->submit($request->safe()->except('website'));

        return redirect()->route('landing.site.register.thanks')->with('landing_registration', $result);
    }

    public function thanks(Request $request): View|RedirectResponse
    {
        $result = $request->session()->get('landing_registration');
        if (! is_array($result)) {
            return redirect()->route('landing.site.register');
        }

        $response = $this->page('thanks', ['result' => $result], 'Pendaftaran Diterima', null);
        $response->with('noindex', true);

        return $response;
    }

    public function sitemap(): Response
    {
        $urls = collect([route('landing.site.home'), route('landing.site.packages'), route('landing.site.services'), route('landing.site.posts'), route('landing.site.gallery'), route('landing.site.register')])
            ->merge($this->content->packages()->map(fn ($p) => route('landing.site.package', $p['slug'])))
            ->merge($this->content->promos()->map(fn ($r) => route('landing.site.promo', $r['promo']->slug)))
            ->merge($this->content->services()->map(fn ($s) => route('landing.site.service', $s->slug)))
            ->merge(Post::visible()->orderByDesc('published_at')->limit(500)->pluck('slug')->map(fn ($slug) => route('landing.site.post', $slug)));

        return response()->view('landing::site.sitemap', ['urls' => $urls], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        return response("User-agent: *\nDisallow: /daftar/terima-kasih\n\nSitemap: ".route('landing.site.sitemap')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function brand(): string
    {
        return $this->content->company()['brand'];
    }

    /** Render halaman dengan data bersama layout (perusahaan, menu, kontak, SEO). */
    protected function page(string $view, array $data, ?string $title, ?string $description, ?string $image = null, string $type = 'website'): View
    {
        $s = $this->content->settings();
        $company = $this->content->company();
        $brand = $company['brand'];

        return view('landing::site.'.$view, $data + [
            'company' => $company,
            'settings' => $s,
            'portalUrl' => $this->content->portalUrl(),
            'adminWhatsApp' => $this->content->adminWhatsAppUrl(),
            'hasPromo' => $this->content->promos()->isNotEmpty(),
            'seo' => [
                'title' => $view === 'home' ? ($title ?: $brand) : trim(($title ? $title.' — ' : '').$brand),
                'description' => $description ?: $s->get('seo_description'),
                'image' => $image ?: $company['logo'],
                'type' => $type,
                'canonical' => url()->current(),
            ],
        ]);
    }
}
