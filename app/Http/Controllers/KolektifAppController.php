<?php

namespace App\Http\Controllers;

use App\Services\Mobile\KolektifAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Konfigurasi → Aplikasi Kolektif: versi minimum APK yang boleh mengakses server & file APK terbaru.
 * Unduhan APK publik (tanpa login): APK tidak memberi akses apa pun tanpa akun Gudang, dan petugas
 * dengan APK lama memang tidak bisa login lagi untuk mengambilnya.
 */
class KolektifAppController extends Controller
{
    public function __construct(private KolektifAppService $app) {}

    public function edit(): View
    {
        return view('configurations.kolektif-app', [
            'settings' => $this->app->get(),
            'hasApk' => $this->app->hasApk(),
            'downloadUrl' => $this->app->downloadUrl(),
            'maxMb' => (int) (KolektifAppService::MAX_KB / 1024),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(KolektifAppService::rules(), [
            'min_version.regex' => 'Format versi minimum: angka.angka.angka (mis. 1.5.1).',
            'latest_version.regex' => 'Format versi APK: angka.angka.angka (mis. 1.5.1).',
            'latest_version.required_with' => 'Isi versi APK yang diunggah.',
            'apk.max' => 'Ukuran APK maksimal '.(int) (KolektifAppService::MAX_KB / 1024).' MB.',
            'apk.uploaded' => 'APK gagal diunggah (periksa batas upload_max_filesize / post_max_size PHP).',
        ]);

        $this->app->save($data, $request->file('apk'), $request->user());

        return redirect()->route('configurations.kolektif-app')->with('success', 'Pengaturan aplikasi kolektif disimpan.');
    }

    public function download(): StreamedResponse
    {
        abort_unless($this->app->hasApk(), 404, 'APK belum diunggah admin.');
        $path = $this->app->get()['apk_path'];

        return Storage::disk(KolektifAppService::DISK)->download($path, $this->app->downloadName(), [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Cache-Control' => 'no-store',
        ]);
    }
}
