package id.skytama.kolektif;

import android.Manifest;
import android.annotation.SuppressLint;
import android.bluetooth.BluetoothAdapter;
import android.bluetooth.BluetoothDevice;
import android.bluetooth.BluetoothManager;
import android.bluetooth.BluetoothSocket;
import android.content.Context;
import android.content.Intent;
import android.net.Uri;
import android.content.pm.ApplicationInfo;
import android.content.pm.PackageManager;
import android.os.Build;
import android.util.Base64;

import androidx.biometric.BiometricManager;
import androidx.biometric.BiometricPrompt;
import androidx.core.content.ContextCompat;
import androidx.fragment.app.FragmentActivity;

import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;
import com.getcapacitor.PermissionState;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;

import java.io.File;
import java.io.OutputStream;
import java.util.Set;
import java.util.UUID;


/**
 * Fitur native APK Skytama Kolektif:
 *  - getSecret / setSecret / removeSecret : nilai rahasia (token, kunci DB, hash PIN) dienkripsi
 *    AES-256-GCM dengan kunci di Android Keystore (tidak bisa diekspor dari HP).
 *  - deviceSecurity : deteksi root / emulator / build debug.
 *  - biometricAvailable / biometricAuth : sidik jari (BIOMETRIC_STRONG).
 *  - printers / print : printer thermal Bluetooth (SPP/RFCOMM), data ESC/POS mentah (base64).
 *  - getLocation : geotag sekali ambil (bukti kunjungan/setoran; GPS jalan tanpa internet).
 *  - startDuty / stopDuty / dutyStatus / flushLocations : sesi bertugas & lokasi berkala
 *    (DutyLocationService, notifikasi "Lokasi dibagikan" selalu tampil).
 *  - enableNotifications / disableNotifications / pollNotifications : notifikasi dari server
 *    (cek berkala WorkManager ±15 menit tanpa Firebase, plus langsung saat app dibuka).
 */
@CapacitorPlugin(
    name = "KolektifNative",
    permissions = {
        @Permission(strings = { Manifest.permission.BLUETOOTH_CONNECT }, alias = "bluetooth"),
        @Permission(strings = { Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION }, alias = "location"),
        @Permission(strings = { Manifest.permission.POST_NOTIFICATIONS }, alias = "notifications")
    }
)
public class KolektifNativePlugin extends Plugin {

    private static final UUID SPP_UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB");

    // ───────────── penyimpanan rahasia (Android Keystore) ─────────────

    @PluginMethod
    public void setSecret(PluginCall call) {
        String key = call.getString("key");
        String value = call.getString("value");
        if (key == null || value == null) { call.reject("key & value wajib"); return; }
        try {
            SecureStore.set(getContext(), key, value);
            call.resolve();
        } catch (Exception e) {
            call.reject("Gagal menyimpan data aman: " + e.getMessage());
        }
    }

    @PluginMethod
    public void getSecret(PluginCall call) {
        String key = call.getString("key");
        JSObject ret = new JSObject();
        if (key == null) { ret.put("value", null); call.resolve(ret); return; }
        try {
            ret.put("value", SecureStore.get(getContext(), key));
            call.resolve(ret);
        } catch (Exception e) {
            call.reject("Gagal membaca data aman: " + e.getMessage());
        }
    }

    @PluginMethod
    public void removeSecret(PluginCall call) {
        String key = call.getString("key");
        if (key != null) SecureStore.remove(getContext(), key);
        call.resolve();
    }

    // ───────────── keamanan perangkat ─────────────

    @PluginMethod
    public void deviceSecurity(PluginCall call) {
        JSObject ret = new JSObject();
        ret.put("rooted", isRooted());
        ret.put("emulator", isEmulator());
        ret.put("debuggable", (getContext().getApplicationInfo().flags & ApplicationInfo.FLAG_DEBUGGABLE) != 0);
        call.resolve(ret);
    }

    private boolean isRooted() {
        String tags = Build.TAGS;
        if (tags != null && tags.contains("test-keys")) return true;
        String[] paths = {
            "/system/bin/su", "/system/xbin/su", "/sbin/su", "/system/su", "/system/bin/.ext/.su",
            "/system/usr/we-need-root/su-backup", "/data/local/su", "/data/local/bin/su", "/data/local/xbin/su",
            "/su/bin/su", "/system/app/Superuser.apk", "/data/adb/magisk", "/system/xbin/daemonsu",
        };
        for (String p : paths) if (new File(p).exists()) return true;
        String[] packages = {
            "com.topjohnwu.magisk", "eu.chainfire.supersu", "com.noshufou.android.su", "com.koushikdutta.superuser",
            "com.kingroot.kinguser", "com.thirdparty.superuser", "com.yellowes.su",
        };
        PackageManager pm = getContext().getPackageManager();
        for (String pkg : packages) {
            try { pm.getPackageInfo(pkg, 0); return true; } catch (PackageManager.NameNotFoundException ignored) { }
        }
        return false;
    }

    private boolean isEmulator() {
        String fp = Build.FINGERPRINT == null ? "" : Build.FINGERPRINT;
        String model = Build.MODEL == null ? "" : Build.MODEL;
        String hw = Build.HARDWARE == null ? "" : Build.HARDWARE;
        String product = Build.PRODUCT == null ? "" : Build.PRODUCT;
        return fp.startsWith("generic") || fp.contains("emulator") || fp.contains("sdk_gphone")
            || model.contains("Emulator") || model.contains("Android SDK built for")
            || hw.contains("goldfish") || hw.contains("ranchu")
            || product.contains("sdk_gphone") || product.contains("emulator") || product.startsWith("sdk");
    }

    // ───────────── biometrik ─────────────

    @PluginMethod
    public void biometricAvailable(PluginCall call) {
        int r = BiometricManager.from(getContext()).canAuthenticate(BiometricManager.Authenticators.BIOMETRIC_STRONG);
        JSObject ret = new JSObject();
        ret.put("available", r == BiometricManager.BIOMETRIC_SUCCESS);
        call.resolve(ret);
    }

    @PluginMethod
    public void biometricAuth(PluginCall call) {
        String reason = call.getString("reason", "Buka aplikasi");
        FragmentActivity activity = getActivity();
        activity.runOnUiThread(() -> {
            BiometricPrompt prompt = new BiometricPrompt(activity, ContextCompat.getMainExecutor(activity),
                new BiometricPrompt.AuthenticationCallback() {
                    @Override
                    public void onAuthenticationSucceeded(BiometricPrompt.AuthenticationResult result) {
                        JSObject ret = new JSObject();
                        ret.put("ok", true);
                        call.resolve(ret);
                    }

                    @Override
                    public void onAuthenticationError(int code, CharSequence msg) {
                        call.reject(String.valueOf(msg));
                    }
                });
            prompt.authenticate(new BiometricPrompt.PromptInfo.Builder()
                .setTitle("Skytama Kolektif")
                .setSubtitle(reason)
                .setNegativeButtonText("Pakai PIN")
                .setAllowedAuthenticators(BiometricManager.Authenticators.BIOMETRIC_STRONG)
                .build());
        });
    }

    // ───────────── lokasi & bertugas ─────────────

    private boolean locationGranted() {
        return getPermissionState("location") == PermissionState.GRANTED;
    }

    @PluginMethod
    public void getLocation(PluginCall call) {
        if (!locationGranted()) { requestPermissionForAlias("location", call, "getLocationAfterPermission"); return; }
        doGetLocation(call);
    }

    @PermissionCallback
    private void getLocationAfterPermission(PluginCall call) {
        if (!locationGranted()) { JSObject r = new JSObject(); r.put("available", false); r.put("reason", "denied"); call.resolve(r); return; }
        doGetLocation(call);
    }

    private void doGetLocation(PluginCall call) {
        long timeout = call.getInt("timeoutMs", 10000);
        new Thread(() -> {
            android.location.Location l = MobileSync.currentLocation(getContext(), timeout);
            JSObject r = new JSObject();
            if (l == null) { r.put("available", false); r.put("reason", "no_fix"); call.resolve(r); return; }
            r.put("available", true);
            r.put("latitude", l.getLatitude());
            r.put("longitude", l.getLongitude());
            r.put("accuracy", Math.round(l.getAccuracy()));
            r.put("time", MobileSync.iso(l.getTime()));
            // Lokasi palsu (aplikasi "fake GPS" / mock location): server kasir menolaknya.
            boolean mocked = Build.VERSION.SDK_INT >= 31 ? l.isMock() : l.isFromMockProvider();
            r.put("mocked", mocked);
            call.resolve(r);
        }).start();
    }

    /** Mulai bertugas: simpan sesi, minta izin lokasi & notifikasi, jalankan layanan latar depan. */
    @PluginMethod
    public void startDuty(PluginCall call) {
        if (!locationGranted()) { requestPermissionForAlias("location", call, "startDutyAfterPermission"); return; }
        doStartDuty(call);
    }

    @PermissionCallback
    private void startDutyAfterPermission(PluginCall call) {
        if (!locationGranted()) { call.reject("Izin lokasi ditolak. Bertugas membutuhkan izin lokasi (Pengaturan → Aplikasi → Skytama Kolektif → Izin → Lokasi)."); return; }
        doStartDuty(call);
    }

    private void doStartDuty(PluginCall call) {
        String session = call.getString("sessionUuid");
        if (session == null) { call.reject("sessionUuid wajib"); return; }
        int interval = call.getInt("intervalMinutes", 10);
        long now = System.currentTimeMillis();
        try {
            SecureStore.set(getContext(), "duty_session", session);
            SecureStore.set(getContext(), "duty_interval_min", String.valueOf(interval));
            SecureStore.set(getContext(), "duty_started_ms", String.valueOf(now));
            SecureStore.set(getContext(), "duty_start_pending", new org.json.JSONObject()
                .put("client_uuid", session).put("started_at", MobileSync.iso(now)).toString());
            DutyLocationService.start(getContext());
            JSObject r = new JSObject();
            r.put("sessionUuid", session);
            r.put("startedAt", MobileSync.iso(now));
            call.resolve(r);
        } catch (Exception e) {
            call.reject("Gagal memulai bertugas: " + e.getMessage());
        }
    }

    /** Selesai bertugas: hentikan layanan, catat akhir sesi (dikirim saat online). reason: manual | logout */
    @PluginMethod
    public void stopDuty(PluginCall call) {
        String session = SecureStore.getQuiet(getContext(), "duty_session");
        DutyLocationService.stop(getContext());
        try {
            if (session != null) {
                SecureStore.set(getContext(), "duty_end_pending", new org.json.JSONObject()
                    .put("client_uuid", session).put("ended_at", MobileSync.iso(System.currentTimeMillis()))
                    .put("reason", call.getString("reason", "manual")).toString());
            }
            SecureStore.remove(getContext(), "duty_session");
            SecureStore.remove(getContext(), "duty_started_ms");
        } catch (Exception ignored) { }
        new Thread(() -> MobileSync.flush(getContext())).start();
        call.resolve();
    }

    @PluginMethod
    public void dutyStatus(PluginCall call) {
        JSObject r = new JSObject();
        String session = SecureStore.getQuiet(getContext(), "duty_session");
        String started = SecureStore.getQuiet(getContext(), "duty_started_ms");
        r.put("active", session != null);
        r.put("sessionUuid", session);
        r.put("startedAt", started == null ? null : MobileSync.iso(Long.parseLong(started)));
        r.put("pendingPoints", MobileSync.pendingPoints(getContext()));
        r.put("locationGranted", locationGranted());
        call.resolve(r);
    }

    @PluginMethod
    public void flushLocations(PluginCall call) {
        new Thread(() -> {
            MobileSync.flush(getContext());
            JSObject r = new JSObject();
            r.put("pendingPoints", MobileSync.pendingPoints(getContext()));
            call.resolve(r);
        }).start();
    }

    // ───────────── notifikasi dari server ─────────────

    /** Izinkan notifikasi (Android 13+) & jadwalkan cek berkala. init: catat id terakhir tanpa menampilkan. */
    @PluginMethod
    public void enableNotifications(PluginCall call) {
        if (Build.VERSION.SDK_INT >= 33 && getPermissionState("notifications") != PermissionState.GRANTED) {
            requestPermissionForAlias("notifications", call, "enableNotificationsAfterPermission");
            return;
        }
        doEnableNotifications(call);
    }

    @PermissionCallback
    private void enableNotificationsAfterPermission(PluginCall call) { doEnableNotifications(call); }

    private void doEnableNotifications(PluginCall call) {
        MobileSync.ensureChannels(getContext());
        NotificationPollWorker.schedule(getContext());
        boolean init = Boolean.TRUE.equals(call.getBoolean("init", false));
        new Thread(() -> {
            if (init && SecureStore.getQuiet(getContext(), "notif_last_id") == null) MobileSync.pollNotifications(getContext(), false, true);
            JSObject r = new JSObject();
            r.put("granted", Build.VERSION.SDK_INT < 33 || getPermissionState("notifications") == PermissionState.GRANTED);
            call.resolve(r);
        }).start();
    }

    /** Hanya membaca izin notifikasi (tanpa meminta izin). */
    @PluginMethod
    public void notificationStatus(PluginCall call) {
        JSObject r = new JSObject();
        r.put("granted", Build.VERSION.SDK_INT < 33 || getPermissionState("notifications") == PermissionState.GRANTED);
        call.resolve(r);
    }

    /** Buka link (unduhan APK terbaru) di browser HP. Hanya http/https. */
    @PluginMethod
    public void openUrl(PluginCall call) {
        String url = call.getString("url", "");
        if (!(url.startsWith("https://") || url.startsWith("http://"))) { call.reject("Link tidak valid."); return; }
        try {
            Intent i = new Intent(Intent.ACTION_VIEW, Uri.parse(url));
            i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            getContext().startActivity(i);
            call.resolve();
        } catch (Exception e) {
            call.reject("Tidak ada browser untuk membuka link.");
        }
    }

    // ───────────── izin & pengaturan HP ─────────────

    private String stateOf(String alias) {
        if ("bluetooth".equals(alias) && Build.VERSION.SDK_INT < 31) return "granted";      // izin runtime sejak Android 12
        if ("notifications".equals(alias) && Build.VERSION.SDK_INT < 33) return "granted";  // izin runtime sejak Android 13
        PermissionState st = getPermissionState(alias);
        return st == null ? "prompt" : st.toString();
    }

    private JSObject permissionSnapshot() {
        JSObject r = new JSObject();
        r.put("location", stateOf("location"));
        r.put("notifications", stateOf("notifications"));
        r.put("bluetooth", stateOf("bluetooth"));
        boolean gps = false;
        try {
            android.location.LocationManager lm = (android.location.LocationManager) getContext().getSystemService(Context.LOCATION_SERVICE);
            if (lm != null) {
                gps = Build.VERSION.SDK_INT >= 28 ? lm.isLocationEnabled()
                    : (lm.isProviderEnabled(android.location.LocationManager.GPS_PROVIDER) || lm.isProviderEnabled(android.location.LocationManager.NETWORK_PROVIDER));
            }
        } catch (Exception ignored) { }
        r.put("locationEnabled", gps);
        BluetoothAdapter a = adapter();
        r.put("bluetoothEnabled", a != null && a.isEnabled());
        return r;
    }

    /** Status izin (location / notifications / bluetooth: granted | denied | prompt | prompt-with-rationale) + GPS & Bluetooth nyala. */
    @PluginMethod
    public void permissionStatus(PluginCall call) { call.resolve(permissionSnapshot()); }

    /** Minta satu izin (alias: location | notifications | bluetooth). Selalu resolve dengan status terbaru. */
    @PluginMethod
    public void requestPermission(PluginCall call) {
        String alias = call.getString("alias", "");
        if (!("location".equals(alias) || "notifications".equals(alias) || "bluetooth".equals(alias))) { call.reject("Izin tidak dikenal."); return; }
        if ("granted".equals(stateOf(alias))) { call.resolve(permissionSnapshot()); return; }
        requestPermissionForAlias(alias, call, "requestPermissionDone");
    }

    @PermissionCallback
    private void requestPermissionDone(PluginCall call) {
        if ("notifications".equals(call.getString("alias")) && "granted".equals(stateOf("notifications"))) {
            MobileSync.ensureChannels(getContext());
            NotificationPollWorker.schedule(getContext());
        }
        call.resolve(permissionSnapshot());
    }

    /** Buka pengaturan HP: app (izin aplikasi) | location (GPS) | notifications | bluetooth. */
    @PluginMethod
    public void openSettings(PluginCall call) {
        String target = call.getString("target", "app");
        String pkg = getContext().getPackageName();
        Intent i;
        switch (target) {
            case "location": i = new Intent(android.provider.Settings.ACTION_LOCATION_SOURCE_SETTINGS); break;
            case "bluetooth": i = new Intent(android.provider.Settings.ACTION_BLUETOOTH_SETTINGS); break;
            case "notifications":
                if (Build.VERSION.SDK_INT >= 26) {
                    i = new Intent(android.provider.Settings.ACTION_APP_NOTIFICATION_SETTINGS);
                    i.putExtra(android.provider.Settings.EXTRA_APP_PACKAGE, pkg);
                    break;
                }
                // fallthrough
            default:
                i = new Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", pkg, null));
        }
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        try {
            getContext().startActivity(i);
        } catch (Exception e) {
            try {
                Intent f = new Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", pkg, null));
                f.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
                getContext().startActivity(f);
            } catch (Exception ignored) { call.reject("Pengaturan tidak bisa dibuka."); return; }
        }
        call.resolve();
    }

    @PluginMethod
    public void disableNotifications(PluginCall call) {
        NotificationPollWorker.cancel(getContext());
        SecureStore.remove(getContext(), "notif_last_id");
        call.resolve();
    }

    /** Ambil notifikasi baru sekarang (app di depan): dikembalikan ke JS untuk ditampilkan di app. */
    @PluginMethod
    public void pollNotifications(PluginCall call) {
        boolean showSystem = Boolean.TRUE.equals(call.getBoolean("showSystem", false));
        new Thread(() -> {
            JSObject r = new JSObject();
            r.put("items", MobileSync.pollNotifications(getContext(), showSystem, false));
            call.resolve(r);
        }).start();
    }

    // ───────────── printer Bluetooth ─────────────

    private boolean needsBluetoothPermission() {
        return Build.VERSION.SDK_INT >= Build.VERSION_CODES.S && getPermissionState("bluetooth") != PermissionState.GRANTED;
    }

    private BluetoothAdapter adapter() {
        BluetoothManager bm = (BluetoothManager) getContext().getSystemService(Context.BLUETOOTH_SERVICE);
        return bm == null ? null : bm.getAdapter();
    }

    @PluginMethod
    public void printers(PluginCall call) {
        if (needsBluetoothPermission()) { requestPermissionForAlias("bluetooth", call, "printersAfterPermission"); return; }
        listPrinters(call);
    }

    @PermissionCallback
    private void printersAfterPermission(PluginCall call) {
        if (needsBluetoothPermission()) { call.reject("Izin Bluetooth ditolak. Aktifkan di Pengaturan aplikasi."); return; }
        listPrinters(call);
    }

    @SuppressLint("MissingPermission")
    private void listPrinters(PluginCall call) {
        BluetoothAdapter a = adapter();
        if (a == null) { call.reject("HP ini tidak punya Bluetooth."); return; }
        if (!a.isEnabled()) { call.reject("Bluetooth mati. Nyalakan Bluetooth dulu."); return; }
        JSArray list = new JSArray();
        Set<BluetoothDevice> bonded = a.getBondedDevices();
        if (bonded != null) {
            for (BluetoothDevice d : bonded) {
                JSObject o = new JSObject();
                o.put("name", d.getName());
                o.put("address", d.getAddress());
                list.put(o);
            }
        }
        JSObject ret = new JSObject();
        ret.put("devices", list);
        call.resolve(ret);
    }

    @PluginMethod
    public void print(PluginCall call) {
        if (needsBluetoothPermission()) { requestPermissionForAlias("bluetooth", call, "printAfterPermission"); return; }
        doPrint(call);
    }

    @PermissionCallback
    private void printAfterPermission(PluginCall call) {
        if (needsBluetoothPermission()) { call.reject("Izin Bluetooth ditolak. Aktifkan di Pengaturan aplikasi."); return; }
        doPrint(call);
    }

    @SuppressLint("MissingPermission")
    private void doPrint(PluginCall call) {
        String address = call.getString("address");
        String data = call.getString("data");
        BluetoothAdapter a = adapter();
        if (a == null || !a.isEnabled()) { call.reject("Bluetooth mati. Nyalakan Bluetooth dulu."); return; }
        if (address == null || data == null) { call.reject("Printer belum dipilih."); return; }
        byte[] bytes = Base64.decode(data, Base64.NO_WRAP);
        new Thread(() -> {
            BluetoothSocket socket = null;
            try {
                BluetoothDevice device = a.getRemoteDevice(address);
                // App tidak pernah memindai perangkat (printer dipilih dari daftar yang sudah di-pair).
                // Di Android 12+ cancelDiscovery() butuh izin BLUETOOTH_SCAN yang tidak kita minta →
                // SecurityException "Need ...BLUETOOTH_SCAN permission". Hanya dipanggil di Android 11 ke bawah.
                if (Build.VERSION.SDK_INT < Build.VERSION_CODES.S) {
                    try { a.cancelDiscovery(); } catch (SecurityException ignored) { }
                }
                try {
                    socket = device.createRfcommSocketToServiceRecord(SPP_UUID);
                    socket.connect();
                } catch (Exception first) {
                    // Sebagian printer murah hanya menerima koneksi "insecure".
                    if (socket != null) try { socket.close(); } catch (Exception ignored) { }
                    socket = device.createInsecureRfcommSocketToServiceRecord(SPP_UUID);
                    socket.connect();
                }
                OutputStream out = socket.getOutputStream();
                // Kirim bertahap agar buffer printer tidak meluap.
                for (int i = 0; i < bytes.length; i += 512) {
                    out.write(bytes, i, Math.min(512, bytes.length - i));
                    out.flush();
                    Thread.sleep(30);
                }
                Thread.sleep(400 + bytes.length / 4);
                call.resolve();
            } catch (SecurityException e) {
                call.reject("Izin Bluetooth belum diberikan. Buka Pengaturan HP → Aplikasi → Skytama Kolektif → Izin → Perangkat di sekitar → Izinkan.");
            } catch (Exception e) {
                call.reject("Printer tidak terhubung. Pastikan printer menyala, sudah di-pair, dan dekat. (" + e.getMessage() + ")");
            } finally {
                if (socket != null) try { socket.close(); } catch (Exception ignored) { }
            }
        }).start();
    }
}
