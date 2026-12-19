<?php

namespace App\Http\Controllers;

use App\Services\System\PanduanCron;
use App\Services\System\PanduanServer;
use App\Services\System\ServerHealthService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Kesehatan server: paket / ekstensi yang kurang & pengaturan yang perlu dibenahi. Khusus superadmin. */
class ServerHealthController extends Controller
{
    public function __invoke(Request $request, ServerHealthService $health): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $groups = $health->groups();

        return view('system.server-health', [
            'groups' => $groups,
            'summary' => $health->summary($groups),
            'checkedAt' => now(),
            'panduan' => self::panduanAman(),
            'scheduler' => $health->schedulerStatus(),
        ]);
    }

    /** Skrip pemasang scheduler (.sh) untuk server ini; dijalankan superadmin sendiri dengan sudo. */
    public function skripScheduler(Request $request): Response
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return response(PanduanCron::skrip(), 200, [
            'Content-Type' => 'text/x-shellscript; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="pasang-scheduler.sh"',
        ]);
    }

    /**
     * Popup hanya pelengkap: bila gagal disusun (fungsi PHP dimatikan, izin folder, dll.) halaman tetap tampil
     * tanpa tombol Panduan server; penyebabnya dicatat di laravel.log.
     */
    private static function panduanAman(): ?array
    {
        try {
            return self::panduan();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Isi popup Panduan server; bagian khusus billing ada di sini. */
    private static function panduan(): array
    {
        $user = PanduanCron::untukServer()['user'] ?: 'www-data';

        return PanduanServer::untukServer([
            'tugas' => [
                'Buat tagihan bulanan (01:00) dan terapkan perubahan paket (00:30).',
                'Pengingat & pengiriman notifikasi WhatsApp (08:00, lalu tiap menit pukul 07:00–21:00).',
                'Sinkron & rekonsiliasi pembayaran online (tiap 30 menit, 03:15).',
                'Pemantauan router, sinkron PPPoE, proses suspend/restore, ping dedicated (tiap 1–15 menit).',
                'Worker antrean jaringan (queue:work tiap menit), rating pelanggan (04:00), pembersihan log & lokasi (02:30).',
            ],
            'antrean' => config('services.routeros.scheduler_worker')
                ? 'Antrean '.config('queue.default').' dijalankan oleh scheduler (queue:work tiap menit), jadi tidak perlu supervisor selama cron scheduler aktif.'
                : 'NETWORK_SCHEDULER_WORKER=false: jalankan worker sendiri, mis. systemd/supervisor: php artisan queue:work --queue=network,default.',
            'perintah' => [
                ['judul' => 'Cek antrean & job gagal', 'ket' => 'Job menumpuk = worker/scheduler tidak jalan.',
                    'kode' => 'cd '.base_path()."\nsudo -u ".$user.' php artisan queue:failed'."\nsudo -u ".$user.' php artisan schedule:list'],
            ],
        ]);
    }
}
