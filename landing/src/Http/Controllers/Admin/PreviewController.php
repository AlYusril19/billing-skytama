<?php

namespace Landing\Http\Controllers\Admin;

use App\Models\ServicePackage;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Landing\Http\Controllers\Site\SiteController;
use Landing\Models\AddonService;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;
use Landing\Support\RichText;

/**
 * Pratinjau konten landing dari isian form admin yang BELUM disimpan.
 *
 * Isian form dikirim ke sini (tombol "Pratinjau", tab baru), dirangkai jadi model
 * sementara (tidak pernah di-save), lalu dirender memakai view publik yang sama
 * dengan situs supaya hasilnya persis seperti yang akan tayang. Konten editor
 * disanitasi sama seperti saat disimpan; gambar baru ditampilkan sebagai data URI
 * dan tidak disimpan ke disk. Halaman diberi noindex dan bar "Mode pratinjau".
 */
class PreviewController extends SiteController
{
    public function previewPost(Request $request, ?Post $landingPost = null): View
    {
        $post = $landingPost ? clone $landingPost : new Post;
        $post->forceFill([
            'title' => $this->text($request, 'title', $post->title ?: 'Judul berita'),
            'slug' => $post->slug ?: 'pratinjau',
            'category' => array_key_exists((string) $request->input('category'), Post::CATEGORIES) ? $request->input('category') : ($post->category ?: 'berita'),
            'excerpt' => $this->text($request, 'excerpt', null),
            'body' => RichText::clean((string) $request->input('body')) ?? '',
            'event_location' => $this->text($request, 'event_location', null),
        ]);
        $post->published_at = $this->date($request->input('published_at')) ?? now();
        $post->event_date = $this->date($request->input('event_date'));
        $this->applyImage($request, $post);

        $related = $this->content->latestPosts(4)->where('id', '!=', $post->id)->take(3);

        return $this->preview('post', ['post' => $post, 'related' => $related],
            $post->title, $post->summary(155), $post->image_url, route('landing.admin.posts.index'));
    }

    public function previewService(Request $request, ?AddonService $landingService = null): View
    {
        $service = $landingService ? clone $landingService : new AddonService;
        $service->forceFill([
            'name' => $this->text($request, 'name', $service->name ?: 'Nama layanan'),
            'slug' => $service->slug ?: 'pratinjau',
            'category' => $this->text($request, 'category', $service->category ?: 'Layanan'),
            'summary' => $this->text($request, 'summary', null),
            'description' => RichText::clean((string) $request->input('description')),
            'contact_target' => array_key_exists((string) $request->input('contact_target'), AddonService::TARGETS) ? $request->input('contact_target') : ($service->contact_target ?: 'admin'),
            'button_label' => $this->text($request, 'button_label', null),
            'contact_message' => $this->text($request, 'contact_message', null),
        ]);
        $this->applyImage($request, $service);

        return $this->preview('service', ['service' => $service],
            $service->name, $service->summary, $service->image_url, route('landing.admin.services.index'));
    }

    public function previewPromo(Request $request, ?Promo $landingPromo = null): View
    {
        $promo = $landingPromo ? clone $landingPromo : new Promo;
        $promo->forceFill([
            'title' => $this->text($request, 'title', $promo->title ?: 'Judul promo'),
            'slug' => $promo->slug ?: 'pratinjau',
            'description' => RichText::clean((string) $request->input('description')),
        ]);
        $promo->starts_at = $this->date($request->input('starts_at')) ?? now();
        $promo->ends_at = $this->date($request->input('ends_at'));
        $this->applyImage($request, $promo);

        // Harga & nama paket tetap dari Billing (hanya paket yang Aktif di landing).
        $ids = array_map('intval', (array) $request->input('package_ids', []));
        $packages = $this->content->packages()->whereIn('id', $ids)->values();

        return $this->preview('promo', ['promo' => $promo, 'packages' => $packages],
            $promo->title, Str::limit(RichText::plainText($promo->description), 155), $promo->image_url, route('landing.admin.promos.index'),
            $packages->isEmpty() ? 'Belum ada paket Aktif yang dipilih: kotak "Paket dalam promo" dan tombol Ambil Promo kosong.' : null);
    }

    public function previewPackage(Request $request, ServicePackage $servicePackage): View
    {
        $display = PackageDisplay::firstOrNew(['service_package_id' => $servicePackage->id]);
        $display = clone $display;
        $lines = fn (string $key) => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $request->input($key))), fn ($l) => $l !== ''));
        $display->forceFill([
            'slug' => $display->slug ?: 'pratinjau',
            'tagline' => $this->text($request, 'tagline', null),
            'badge' => $this->text($request, 'badge', null),
            'highlights' => $lines('highlights'),
            'facilities' => $lines('facilities'),
            'usage_note' => $this->text($request, 'usage_note', null),
            'extra_info' => RichText::clean((string) $request->input('extra_info')),
        ]);

        $package = $this->content->previewPackage($display);
        abort_if($package === null, 422, 'Paket ini tidak aktif di Billing, jadi tidak bisa tampil di website.');

        return $this->preview('package', [
            'package' => $package,
            'others' => $this->content->packages()->where('id', '!=', $servicePackage->id)->take(3),
        ], $package['name'], $package['tagline'], null, route('landing.admin.packages.index'),
            $request->input('status') !== PackageDisplay::STATUS_ACTIVE ? 'Status paket bukan "Aktif": setelah disimpan, paket ini tidak tampil di website.' : null);
    }

    private function preview(string $view, array $data, ?string $title, ?string $description, ?string $image, string $backUrl, ?string $warning = null): View
    {
        return $this->page($view, $data, $title, $description, $image)
            ->with('noindex', true)
            ->with('preview', ['back' => $backUrl, 'warning' => $warning]);
    }

    private function text(Request $request, string $key, ?string $default): ?string
    {
        $value = trim((string) $request->input($key));

        return $value === '' ? $default : Str::limit($value, 500, '');
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return filled($value) ? Carbon::parse((string) $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Gambar baru → data URI (tidak disimpan); hapus gambar → kosong; selain itu gambar lama. */
    private function applyImage(Request $request, $model): void
    {
        $file = $request->file('image');
        if ($file instanceof UploadedFile && $file->isValid()
            && in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)
            && $file->getSize() <= config('landing.upload.max_kb') * 1024) {
            $model->image = 'data:'.$file->getMimeType().';base64,'.base64_encode((string) file_get_contents($file->getRealPath()));

            return;
        }

        if ($request->boolean('remove_image')) {
            $model->image = null;
        }
    }
}
