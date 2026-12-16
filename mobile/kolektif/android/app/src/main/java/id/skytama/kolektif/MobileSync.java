package id.skytama.kolektif;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.location.Location;
import android.location.LocationManager;
import android.os.Build;
import android.os.CancellationSignal;

import androidx.core.app.NotificationCompat;
import androidx.core.app.NotificationManagerCompat;
import androidx.core.content.ContextCompat;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;
import java.util.UUID;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.atomic.AtomicReference;

/**
 * Logika latar belakang APK yang tetap jalan walau app tertutup (dipakai layanan lokasi, worker
 * notifikasi, dan plugin):
 *  - notifikasi Pusat Notifikasi → notifikasi Android (cek berkala, tanpa Firebase);
 *  - sesi bertugas & antrean titik lokasi (disimpan terenkripsi, dikirim saat online, idempotent).
 * Token & alamat server dibaca dari SecureStore (disimpan saat login di app).
 */
public final class MobileSync {

    public static final String CHANNEL_TASKS = "kolektif_tugas";
    public static final String CHANNEL_DUTY = "kolektif_bertugas";
    private static final int MAX_PENDING_POINTS = 3000;

    private MobileSync() { }

    // ───────────── HTTP ─────────────

    /** Versi APK (versionName) — dikirim ke server agar APK lama bisa ditolak (426). */
    static String appVersion(Context ctx) {
        try { return ctx.getPackageManager().getPackageInfo(ctx.getPackageName(), 0).versionName; }
        catch (Exception e) { return "0.0.0"; }
    }

    /** @return {status, body} ; status -1 = jaringan gagal. */
    static Object[] http(Context ctx, String method, String path, JSONObject body) {
        String server = SecureStore.getQuiet(ctx, "server");
        String token = SecureStore.getQuiet(ctx, "token");
        if (server == null || token == null) return new Object[] { 0, null };
        HttpURLConnection con = null;
        try {
            con = (HttpURLConnection) new URL(server + path).openConnection();
            con.setRequestMethod(method);
            con.setConnectTimeout(15000);
            con.setReadTimeout(20000);
            con.setRequestProperty("Accept", "application/json");
            con.setRequestProperty("Authorization", "Bearer " + token);
            con.setRequestProperty("X-Kolektif-Version", appVersion(ctx));
            if (body != null) {
                con.setDoOutput(true);
                con.setRequestProperty("Content-Type", "application/json");
                try (OutputStream out = con.getOutputStream()) { out.write(body.toString().getBytes(StandardCharsets.UTF_8)); }
            }
            int status = con.getResponseCode();
            StringBuilder sb = new StringBuilder();
            try (BufferedReader r = new BufferedReader(new InputStreamReader(status >= 400 ? con.getErrorStream() : con.getInputStream(), StandardCharsets.UTF_8))) {
                String line;
                while ((line = r.readLine()) != null) sb.append(line);
            } catch (Exception ignored) { }
            JSONObject json = null;
            try { json = new JSONObject(sb.toString()); } catch (Exception ignored) { }
            return new Object[] { status, json };
        } catch (Exception e) {
            return new Object[] { -1, null };
        } finally {
            if (con != null) con.disconnect();
        }
    }

    static String iso(long millis) {
        SimpleDateFormat f = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ssXXX", Locale.US);
        f.setTimeZone(TimeZone.getDefault());
        return f.format(new Date(millis));
    }

    // ───────────── notifikasi ─────────────

    static void ensureChannels(Context ctx) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return;
        NotificationManager nm = ctx.getSystemService(NotificationManager.class);
        NotificationChannel tasks = new NotificationChannel(CHANNEL_TASKS, "Tugas & pemberitahuan", NotificationManager.IMPORTANCE_HIGH);
        tasks.setDescription("Penugasan baru, perpindahan pelanggan, persetujuan, dan pemberitahuan lain dari kantor.");
        NotificationChannel duty = new NotificationChannel(CHANNEL_DUTY, "Status bertugas (lokasi dibagikan)", NotificationManager.IMPORTANCE_LOW);
        duty.setDescription("Tampil selama Anda bertugas dan lokasi dibagikan ke kantor.");
        nm.createNotificationChannel(tasks);
        nm.createNotificationChannel(duty);
    }

    static PendingIntent openAppIntent(Context ctx) {
        Intent i = new Intent(ctx, MainActivity.class).setFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        return PendingIntent.getActivity(ctx, 0, i, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
    }

    /**
     * Ambil notifikasi baru (id > terakhir) dan tandai terbaca di server. showSystem: tampilkan
     * sebagai notifikasi Android (dipakai saat app di latar belakang / tertutup).
     * init: hanya mencatat id terakhir (saat login pertama, agar notifikasi lama tidak membanjiri).
     */
    @SuppressLint("MissingPermission")
    public static synchronized JSONArray pollNotifications(Context ctx, boolean showSystem, boolean init) {
        JSONArray shown = new JSONArray();
        String last = SecureStore.getQuiet(ctx, "notif_last_id");
        long lastId = last == null ? 0 : Long.parseLong(last);
        Object[] r = http(ctx, "GET", "/api/v1/mobile/notifications?after_id=" + lastId, null);
        if ((int) r[0] != 200 || r[1] == null) return shown;
        try {
            JSONObject json = (JSONObject) r[1];
            if (init) {
                SecureStore.set(ctx, "notif_last_id", String.valueOf(json.optLong("latest_id", lastId)));
                return shown;
            }
            JSONArray data = json.optJSONArray("data");
            if (data == null || data.length() == 0) return shown;
            ensureChannels(ctx);
            boolean canPost = Build.VERSION.SDK_INT < 33
                || ContextCompat.checkSelfPermission(ctx, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED;
            JSONArray ids = new JSONArray();
            long maxId = lastId;
            for (int i = 0; i < data.length(); i++) {
                JSONObject n = data.getJSONObject(i);
                long id = n.getLong("id");
                maxId = Math.max(maxId, id);
                ids.put(id);
                shown.put(n);
                if (showSystem && canPost) {
                    NotificationManagerCompat.from(ctx).notify((int) (id % Integer.MAX_VALUE),
                        new NotificationCompat.Builder(ctx, CHANNEL_TASKS)
                            .setSmallIcon(R.mipmap.ic_launcher)
                            .setContentTitle(n.optString("title", "Skytama Kolektif"))
                            .setContentText(n.optString("body", ""))
                            .setStyle(new NotificationCompat.BigTextStyle().bigText(n.optString("body", "")))
                            .setPriority("high".equals(n.optString("priority")) ? NotificationCompat.PRIORITY_HIGH : NotificationCompat.PRIORITY_DEFAULT)
                            .setContentIntent(openAppIntent(ctx))
                            .setAutoCancel(true)
                            .build());
                }
            }
            SecureStore.set(ctx, "notif_last_id", String.valueOf(maxId));
            http(ctx, "POST", "/api/v1/mobile/notifications/read", new JSONObject().put("ids", ids));
        } catch (Exception ignored) { }
        return shown;
    }

    // ───────────── lokasi ─────────────

    static boolean hasLocationPermission(Context ctx) {
        return ContextCompat.checkSelfPermission(ctx, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED
            || ContextCompat.checkSelfPermission(ctx, Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED;
    }

    /** Lokasi sekali ambil: posisi terakhir bila masih segar (< 2 menit), kalau tidak tunggu fix baru. */
    @SuppressLint("MissingPermission")
    public static Location currentLocation(Context ctx, long timeoutMs) {
        if (!hasLocationPermission(ctx)) return null;
        LocationManager lm = (LocationManager) ctx.getSystemService(Context.LOCATION_SERVICE);
        if (lm == null) return null;
        Location best = null;
        for (String p : lm.getProviders(true)) {
            try {
                Location l = lm.getLastKnownLocation(p);
                if (l != null && (best == null || l.getTime() > best.getTime())) best = l;
            } catch (Exception ignored) { }
        }
        if (best != null && System.currentTimeMillis() - best.getTime() < 120000 && best.getAccuracy() < 100) return best;

        String provider = lm.isProviderEnabled(LocationManager.GPS_PROVIDER) ? LocationManager.GPS_PROVIDER
            : lm.isProviderEnabled(LocationManager.NETWORK_PROVIDER) ? LocationManager.NETWORK_PROVIDER : null;
        if (provider == null) return best;
        AtomicReference<Location> got = new AtomicReference<>();
        CountDownLatch latch = new CountDownLatch(1);
        try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                CancellationSignal cancel = new CancellationSignal();
                lm.getCurrentLocation(provider, cancel, ContextCompat.getMainExecutor(ctx), l -> { got.set(l); latch.countDown(); });
                if (!latch.await(timeoutMs, TimeUnit.MILLISECONDS)) cancel.cancel();
            } else {
                lm.requestSingleUpdate(provider, l -> { got.set(l); latch.countDown(); }, android.os.Looper.getMainLooper());
                latch.await(timeoutMs, TimeUnit.MILLISECONDS);
            }
        } catch (Exception ignored) { }
        return got.get() != null ? got.get() : best;
    }

    /** Simpan satu titik lokasi bertugas ke antrean terenkripsi. */
    static synchronized void enqueuePoint(Context ctx, String sessionUuid, Location l) {
        try {
            String raw = SecureStore.get(ctx, "loc_pending");
            JSONArray arr = raw == null ? new JSONArray() : new JSONArray(raw);
            arr.put(new JSONObject()
                .put("client_uuid", UUID.randomUUID().toString())
                .put("session_uuid", sessionUuid)
                .put("latitude", l.getLatitude())
                .put("longitude", l.getLongitude())
                .put("accuracy", Math.round(l.getAccuracy()))
                .put("recorded_at", iso(l.getTime())));
            while (arr.length() > MAX_PENDING_POINTS) arr.remove(0);
            SecureStore.set(ctx, "loc_pending", arr.toString());
        } catch (Exception ignored) { }
    }

    static int pendingPoints(Context ctx) {
        try { String raw = SecureStore.get(ctx, "loc_pending"); return raw == null ? 0 : new JSONArray(raw).length(); }
        catch (Exception e) { return 0; }
    }

    /**
     * Kirim yang tertunda, berurutan: mulai sesi → titik lokasi → akhir sesi. Setiap langkah
     * idempotent di server, jadi aman diulang setelah sinyal putus.
     */
    public static synchronized void flush(Context ctx) {
        try {
            String start = SecureStore.get(ctx, "duty_start_pending");
            if (start != null) {
                Object[] r = http(ctx, "POST", "/api/v1/collection/my/duty/start", new JSONObject(start));
                if ((int) r[0] == 201 || (int) r[0] == 200 || (int) r[0] == 422 || (int) r[0] == 403) SecureStore.remove(ctx, "duty_start_pending");
                else return; // belum terkirim → titik ditahan dulu
            }
            String raw = SecureStore.get(ctx, "loc_pending");
            if (raw != null) {
                JSONArray arr = new JSONArray(raw);
                while (arr.length() > 0) {
                    JSONArray batch = new JSONArray();
                    for (int i = 0; i < Math.min(200, arr.length()); i++) batch.put(arr.get(i));
                    Object[] r = http(ctx, "POST", "/api/v1/collection/my/locations", new JSONObject().put("points", batch));
                    int status = (int) r[0];
                    if (status != 200 && status != 422) return; // jaringan / sesi login → coba lagi nanti
                    JSONArray rest = new JSONArray();
                    for (int i = batch.length(); i < arr.length(); i++) rest.put(arr.get(i));
                    arr = rest;
                    SecureStore.set(ctx, "loc_pending", arr.toString());
                }
            }
            String end = SecureStore.get(ctx, "duty_end_pending");
            if (end != null) {
                Object[] r = http(ctx, "POST", "/api/v1/collection/my/duty/end", new JSONObject(end));
                if ((int) r[0] == 200 || (int) r[0] == 422 || (int) r[0] == 403) SecureStore.remove(ctx, "duty_end_pending");
            }
        } catch (Exception ignored) { }
    }
}
