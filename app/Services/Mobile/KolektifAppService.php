<?php

namespace App\Services\Mobile;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Configuration\ConfigurationService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Versi APK Skytama Kolektif yang diizinkan mengakses server + file APK terbaru untuk diunduh petugas.
 *
 * Diatur admin di Konfigurasi → Aplikasi Kolektif, disimpan sebagai satu konfigurasi JSON
 * (`kolektif_app`, tanpa tabel baru). File APK disimpan di disk privat `local` dan disajikan lewat
 * rute unduhan publik (APK tidak memberi akses apa pun tanpa login akun Gudang).
 *
 * Mengenali request dari APK: header `X-Kolektif-Version` (APK ≥ 1.5.1), origin WebView Capacitor
 * `http://localhost`, atau User-Agent `Dalvik/` (layanan latar Android APK lama). APK lama tidak
 * mengirim versi → dianggap 0.0.0 sehingga tertolak begitu versi minimum diisi.
 */
class KolektifAppService
{
    public const CONFIG_KEY = 'kolektif_app';

    public const VERSION_HEADER = 'X-Kolektif-Version';

    public const DISK = 'local';

    public const DIR = 'kolektif-apk';

    public const MAX_KB = 102400; // 100 MB

    public const VERSION_PATTERN = '/^\d{1,3}\.\d{1,3}\.\d{1,3}$/';

    public function __construct(
        private ConfigurationService $config,
        private AuditLogger $audit,
    ) {}

    public function get(): array
    {
        return Cache::remember('kolektif-app', 300, function () {
            $saved = json_decode((string) $this->config->get(self::CONFIG_KEY, ''), true) ?: [];

            return array_merge([
                'min_version' => null,
                'latest_version' => null,
                'apk_path' => null,
                'apk_size' => null,
                'apk_sha256' => null,
                'release_notes' => null,
                'uploaded_at' => null,
                'uploaded_by' => null,
                'updated_at' => null,
            ], $saved);
        });
    }

    public function hasApk(): bool
    {
        $s = $this->get();

        return $s['apk_path'] && Storage::disk(self::DISK)->exists($s['apk_path']);
    }

    public function downloadUrl(): ?string
    {
        return $this->hasApk() ? route('kolektif.download') : null;
    }

    public function downloadName(): string
    {
        return 'skytama-kolektif-'.($this->get()['latest_version'] ?: 'terbaru').'.apk';
    }

    /** Request ini datang dari APK Skytama Kolektif (versi mana pun)? */
    public function isAppRequest(Request $request): bool
    {
        return $request->headers->has(self::VERSION_HEADER)
            || $request->headers->get('Origin') === 'http://localhost'
            || str_starts_with((string) $request->userAgent(), 'Dalvik/');
    }

    /** Versi yang dikirim APK; APK lama (tanpa header) = null. */
    public function requestVersion(Request $request): ?string
    {
        $v = trim((string) $request->headers->get(self::VERSION_HEADER, ''));

        return preg_match(self::VERSION_PATTERN, $v) ? $v : null;
    }

    /** Null bila boleh lewat; selain itu info penolakan (426). */
    public function rejection(Request $request): ?array
    {
        $min = $this->get()['min_version'];
        if (! $min || ! $this->isAppRequest($request)) {
            return null;
        }
        $version = $this->requestVersion($request);
        if ($version && version_compare($version, $min, '>=')) {
            return null;
        }

        return $this->updateInfo($version);
    }

    /** Info pembaruan untuk APK (juga ikut di profil mobile sebagai pemberitahuan versi baru). */
    public function updateInfo(?string $currentVersion = null): array
    {
        $s = $this->get();
        $url = $this->downloadUrl();
        $message = 'Aplikasi Skytama Kolektif '.($currentVersion ? 'versi '.$currentVersion : 'versi lama').' sudah tidak didukung. '
            .'Perbarui ke versi '.$s['min_version'].' atau lebih baru'
            .($url ? ' (unduh: '.$url.').' : ' (minta file APK terbaru ke admin).')
            .' Catatan yang belum terkirim tetap aman dan terkirim setelah diperbarui.';

        return [
            'message' => $message,
            'code' => 'app_update_required',
            'current_version' => $currentVersion,
            'min_version' => $s['min_version'],
            'latest_version' => $s['latest_version'],
            'download_url' => $url,
        ];
    }

    /** Ringkas untuk profil APK: versi minimum & terbaru + link unduh (untuk banner "versi baru"). */
    public function forDevice(): array
    {
        $s = $this->get();

        return [
            'min_version' => $s['min_version'],
            'latest_version' => $this->hasApk() ? $s['latest_version'] : null,
            'download_url' => $this->downloadUrl(),
            'release_notes' => $s['release_notes'],
        ];
    }

    public static function rules(): array
    {
        return [
            'min_version' => ['nullable', 'regex:'.self::VERSION_PATTERN],
            'apk' => ['nullable', 'file', 'max:'.self::MAX_KB],
            'latest_version' => ['nullable', 'required_with:apk', 'regex:'.self::VERSION_PATTERN],
            'release_notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function save(array $data, ?UploadedFile $apk, User $actor): array
    {
        $old = $this->get();
        $s = $old;

        if ($apk) {
            if (strtolower($apk->getClientOriginalExtension()) !== 'apk' || ! $this->looksLikeApk($apk->getRealPath())) {
                throw ValidationException::withMessages(['apk' => 'File harus berupa APK Android (.apk).']);
            }
            $path = $apk->storeAs(self::DIR, 'skytama-kolektif-'.$data['latest_version'].'-'.now()->format('YmdHis').'.apk', self::DISK);
            if ($old['apk_path'] && $old['apk_path'] !== $path) {
                Storage::disk(self::DISK)->delete($old['apk_path']);
            }
            $s['apk_path'] = $path;
            $s['apk_size'] = $apk->getSize();
            $s['apk_sha256'] = hash_file('sha256', Storage::disk(self::DISK)->path($path));
            $s['latest_version'] = $data['latest_version'];
            $s['uploaded_at'] = now()->toIso8601String();
            $s['uploaded_by'] = $actor->name;
        } elseif (! empty($data['latest_version']) && $s['apk_path']) {
            $s['latest_version'] = $data['latest_version'];
        }

        $min = $data['min_version'] ?? null;
        // Versi minimum di atas APK yang tersedia = semua petugas terkunci tanpa bisa memperbarui.
        if ($min && $s['latest_version'] && version_compare($min, $s['latest_version'], '>')) {
            throw ValidationException::withMessages(['min_version' => 'Versi minimum tidak boleh lebih tinggi dari versi APK yang diunggah ('.$s['latest_version'].').']);
        }
        $s['min_version'] = $min ?: null;
        $s['release_notes'] = trim((string) ($data['release_notes'] ?? '')) ?: null;
        $s['updated_at'] = now()->toIso8601String();

        $this->config->set(self::CONFIG_KEY, json_encode($s), 'mobile', 'json', 'APK Skytama Kolektif: versi minimum & file terbaru');
        Cache::forget('kolektif-app');

        $this->audit->record('configuration.kolektif_app_updated', 'configurations', null,
            array_intersect_key($old, array_flip(['min_version', 'latest_version', 'apk_sha256'])),
            array_intersect_key($s, array_flip(['min_version', 'latest_version', 'apk_sha256'])),
            'Pengaturan APK Skytama Kolektif diubah', [], $actor);

        return $s;
    }

    /** APK = arsip ZIP berisi AndroidManifest.xml. */
    private function looksLikeApk(string $file): bool
    {
        $fh = @fopen($file, 'rb');
        if (! $fh) {
            return false;
        }
        $magic = fread($fh, 4);
        fclose($fh);
        if ($magic !== "PK\x03\x04") {
            return false;
        }
        if (! class_exists(\ZipArchive::class)) {
            return true;
        }
        $zip = new \ZipArchive;
        if ($zip->open($file) !== true) {
            return false;
        }
        $ok = $zip->locateName('AndroidManifest.xml') !== false;
        $zip->close();

        return $ok;
    }
}
