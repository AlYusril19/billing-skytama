<?php

namespace Landing\Services;

use App\Models\ServicePackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Landing\Models\AddonService;
use Landing\Models\Banner;
use Landing\Models\GalleryItem;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;
use Landing\Support\ImageStore;
use Landing\Support\Slug;

/**
 * Penulisan konten landing (dipakai controller web & API admin).
 * Data masuk sudah divalidasi FormRequest.
 */
class ContentService
{
    public function __construct(private ImageStore $images) {}

    public function saveBanner(Banner $banner, array $data, ?UploadedFile $image): Banner
    {
        return $this->saveWithImage($banner, $data, $image, 'banners');
    }

    public function saveService(AddonService $service, array $data, ?UploadedFile $image): AddonService
    {
        $service->fill(Arr::except($data, ['image', 'remove_image']));
        $service->slug = Slug::unique($service, ($data['slug'] ?? '') ?: $service->name);

        return $this->saveWithImage($service, [], $image, 'services', (bool) ($data['remove_image'] ?? false));
    }

    public function savePost(Post $post, array $data, ?UploadedFile $image): Post
    {
        $post->fill(Arr::except($data, ['image', 'remove_image']));
        $post->slug = Slug::unique($post, ($data['slug'] ?? '') ?: $post->title);

        // Dipublikasikan tanpa tanggal → sekarang. Draft boleh menyimpan jadwal.
        if ($post->status === Post::STATUS_PUBLISHED && $post->published_at === null) {
            $post->published_at = now();
        }

        return $this->saveWithImage($post, [], $image, 'posts', (bool) ($data['remove_image'] ?? false));
    }

    public function setPostStatus(Post $post, string $status): Post
    {
        $post->status = $status;
        if ($status === Post::STATUS_PUBLISHED && $post->published_at === null) {
            $post->published_at = now();
        }
        $post->save();

        return $post;
    }

    /**
     * Upload banyak foto sekaligus dengan kategori yang sama.
     *
     * @param  list<UploadedFile>  $files
     * @return list<GalleryItem>
     */
    public function uploadGallery(array $files, array $data): array
    {
        $order = (int) GalleryItem::withTrashed()->max('sort_order');
        $items = [];

        foreach ($files as $i => $file) {
            $items[] = GalleryItem::create([
                'title' => $data['title'] ?? null,
                'description' => $data['description'] ?? null,
                'category' => $data['category'],
                'image' => $this->images->store($file, 'gallery'),
                'sort_order' => $order + ($i + 1) * 10,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        }

        return $items;
    }

    public function saveGalleryItem(GalleryItem $item, array $data, ?UploadedFile $image): GalleryItem
    {
        return $this->saveWithImage($item, $data, $image, 'gallery');
    }

    /** Hapus permanen foto yang sudah diarsipkan (file ikut dihapus). */
    public function forceDeleteGalleryItem(GalleryItem $item): void
    {
        $path = $item->image;
        $item->forceDelete();
        $this->images->delete($path);
    }

    public function savePromo(Promo $promo, array $data, ?UploadedFile $image): Promo
    {
        return DB::transaction(function () use ($promo, $data, $image) {
            $promo->fill(Arr::except($data, ['image', 'remove_image', 'package_ids', 'slug']));
            $promo->slug = Slug::unique($promo, ($data['slug'] ?? '') ?: $promo->title);
            $this->saveWithImage($promo, [], $image, 'promos', (bool) ($data['remove_image'] ?? false));
            $promo->packages()->sync($data['package_ids'] ?? []);
            SiteContent::flush();

            return $promo;
        });
    }

    /**
     * Info pemasaran paket. Satu baris per paket Billing (dibuat saat pertama disimpan).
     * Tidak pernah menulis ke service_packages.
     */
    public function savePackageDisplay(ServicePackage $package, array $data): PackageDisplay
    {
        $display = PackageDisplay::firstOrNew(['service_package_id' => $package->id]);
        $display->fill(Arr::except($data, ['slug']));
        $display->slug = Slug::unique($display, ($data['slug'] ?? '') ?: $package->name);
        $display->save();

        return $display;
    }

    public function delete(Model $model): void
    {
        $path = $model->getAttribute('image');
        $model->delete();

        if (! method_exists($model, 'trashed')) {
            $this->images->delete($path);
        }
    }

    private function saveWithImage(Model $model, array $data, ?UploadedFile $image, string $folder, bool $remove = false): Model
    {
        $model->fill(Arr::except($data, ['image', 'remove_image']));
        $old = $model->getOriginal('image');

        if ($image) {
            $model->setAttribute('image', $this->images->store($image, $folder));
        } elseif ($remove || ($data['remove_image'] ?? false)) {
            $model->setAttribute('image', null);
        }

        $model->save();

        if ($old && $old !== $model->getAttribute('image')) {
            $this->images->delete($old);
        }

        return $model;
    }
}
