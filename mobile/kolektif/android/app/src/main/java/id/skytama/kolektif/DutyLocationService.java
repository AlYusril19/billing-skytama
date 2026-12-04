package id.skytama.kolektif;

import android.app.Notification;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.pm.ServiceInfo;
import android.location.Location;
import android.os.Build;
import android.os.Handler;
import android.os.HandlerThread;
import android.os.IBinder;
import android.os.PowerManager;

import androidx.core.app.NotificationCompat;

/**
 * Layanan "bertugas": selama petugas menekan Mulai bertugas s.d. Selesai, ambil lokasi tiap N
 * menit, simpan terenkripsi, dan kirim ke server saat online. Notifikasi "Lokasi dibagikan" selalu
 * tampil (tidak bisa disembunyikan) selama layanan berjalan — transparan bagi petugas.
 * Tidak ada pelacakan di luar sesi bertugas.
 */
public class DutyLocationService extends Service {

    private static final int NOTIF_ID = 4201;
    private HandlerThread thread;
    private Handler handler;
    private String sessionUuid;
    private long intervalMs;
    private long startedAt;

    public static void start(Context ctx) {
        Intent i = new Intent(ctx, DutyLocationService.class);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) ctx.startForegroundService(i);
        else ctx.startService(i);
    }

    public static void stop(Context ctx) {
        ctx.stopService(new Intent(ctx, DutyLocationService.class));
    }

    @Override
    public void onCreate() {
        super.onCreate();
        thread = new HandlerThread("kolektif-duty");
        thread.start();
        handler = new Handler(thread.getLooper());
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        sessionUuid = SecureStore.getQuiet(this, "duty_session");
        String interval = SecureStore.getQuiet(this, "duty_interval_min");
        String started = SecureStore.getQuiet(this, "duty_started_ms");
        if (sessionUuid == null) { stopSelf(); return START_NOT_STICKY; }
        intervalMs = Math.max(1, interval == null ? 10 : Integer.parseInt(interval)) * 60_000L;
        startedAt = started == null ? System.currentTimeMillis() : Long.parseLong(started);

        MobileSync.ensureChannels(this);
        Notification n = buildNotification();
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            startForeground(NOTIF_ID, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION);
        } else {
            startForeground(NOTIF_ID, n);
        }
        handler.removeCallbacksAndMessages(null);
        handler.post(tick);
        return START_STICKY; // dihidupkan ulang sistem bila dimatikan saat masih bertugas
    }

    private final Runnable tick = new Runnable() {
        @Override
        public void run() {
            PowerManager pm = (PowerManager) getSystemService(POWER_SERVICE);
            PowerManager.WakeLock wl = pm.newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "kolektif:duty");
            wl.acquire(60_000);
            try {
                Location l = MobileSync.currentLocation(DutyLocationService.this, 30_000);
                if (l != null) MobileSync.enqueuePoint(DutyLocationService.this, sessionUuid, l);
                MobileSync.flush(DutyLocationService.this);
                MobileSync.pollNotifications(DutyLocationService.this, true, false);
            } finally {
                if (wl.isHeld()) wl.release();
            }
            handler.postDelayed(this, intervalMs);
        }
    };

    private Notification buildNotification() {
        java.text.SimpleDateFormat f = new java.text.SimpleDateFormat("HH:mm", java.util.Locale.getDefault());
        return new NotificationCompat.Builder(this, MobileSync.CHANNEL_DUTY)
            .setSmallIcon(R.mipmap.ic_launcher)
            .setContentTitle("Bertugas — lokasi dibagikan")
            .setContentText("Sejak " + f.format(new java.util.Date(startedAt)) + ", tiap " + (intervalMs / 60000) + " menit. Akhiri dari app bila selesai.")
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setContentIntent(MobileSync.openAppIntent(this))
            .build();
    }

    @Override
    public void onDestroy() {
        if (handler != null) handler.removeCallbacksAndMessages(null);
        if (thread != null) thread.quitSafely();
        super.onDestroy();
    }

    @Override
    public IBinder onBind(Intent intent) { return null; }
}
