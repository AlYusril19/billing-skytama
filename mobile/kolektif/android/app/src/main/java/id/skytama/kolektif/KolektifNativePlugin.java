package id.skytama.kolektif;

import android.Manifest;
import android.annotation.SuppressLint;
import android.bluetooth.BluetoothAdapter;
import android.bluetooth.BluetoothDevice;
import android.bluetooth.BluetoothManager;
import android.bluetooth.BluetoothSocket;
import android.content.Context;
import android.content.SharedPreferences;
import android.content.pm.ApplicationInfo;
import android.content.pm.PackageManager;
import android.os.Build;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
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
import java.nio.charset.StandardCharsets;
import java.security.KeyStore;
import java.util.Set;
import java.util.UUID;

import javax.crypto.Cipher;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;

/**
 * Fitur native APK Skytama Kolektif:
 *  - getSecret / setSecret / removeSecret : nilai rahasia (token, kunci DB, hash PIN) dienkripsi
 *    AES-256-GCM dengan kunci di Android Keystore (tidak bisa diekspor dari HP).
 *  - deviceSecurity : deteksi root / emulator / build debug.
 *  - biometricAvailable / biometricAuth : sidik jari (BIOMETRIC_STRONG).
 *  - printers / print : printer thermal Bluetooth (SPP/RFCOMM), data ESC/POS mentah (base64).
 */
@CapacitorPlugin(
    name = "KolektifNative",
    permissions = {
        @Permission(strings = { Manifest.permission.BLUETOOTH_CONNECT }, alias = "bluetooth")
    }
)
public class KolektifNativePlugin extends Plugin {

    private static final String KEY_ALIAS = "skytama_kolektif_master";
    private static final String PREFS = "kolektif_secure";
    private static final UUID SPP_UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB");

    // ───────────── penyimpanan rahasia (Android Keystore) ─────────────

    private SecretKey masterKey() throws Exception {
        KeyStore ks = KeyStore.getInstance("AndroidKeyStore");
        ks.load(null);
        if (ks.containsAlias(KEY_ALIAS)) {
            return ((KeyStore.SecretKeyEntry) ks.getEntry(KEY_ALIAS, null)).getSecretKey();
        }
        KeyGenerator gen = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore");
        gen.init(new KeyGenParameterSpec.Builder(KEY_ALIAS, KeyProperties.PURPOSE_ENCRYPT | KeyProperties.PURPOSE_DECRYPT)
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256)
            .build());
        return gen.generateKey();
    }

    private SharedPreferences prefs() {
        return getContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }

    @PluginMethod
    public void setSecret(PluginCall call) {
        String key = call.getString("key");
        String value = call.getString("value");
        if (key == null || value == null) { call.reject("key & value wajib"); return; }
        try {
            Cipher c = Cipher.getInstance("AES/GCM/NoPadding");
            c.init(Cipher.ENCRYPT_MODE, masterKey());
            byte[] iv = c.getIV();
            byte[] ct = c.doFinal(value.getBytes(StandardCharsets.UTF_8));
            byte[] all = new byte[iv.length + ct.length];
            System.arraycopy(iv, 0, all, 0, iv.length);
            System.arraycopy(ct, 0, all, iv.length, ct.length);
            prefs().edit().putString(key, Base64.encodeToString(all, Base64.NO_WRAP)).commit();
            call.resolve();
        } catch (Exception e) {
            call.reject("Gagal menyimpan data aman: " + e.getMessage());
        }
    }

    @PluginMethod
    public void getSecret(PluginCall call) {
        String key = call.getString("key");
        JSObject ret = new JSObject();
        String stored = key == null ? null : prefs().getString(key, null);
        if (stored == null) { ret.put("value", null); call.resolve(ret); return; }
        try {
            byte[] all = Base64.decode(stored, Base64.NO_WRAP);
            Cipher c = Cipher.getInstance("AES/GCM/NoPadding");
            c.init(Cipher.DECRYPT_MODE, masterKey(), new GCMParameterSpec(128, all, 0, 12));
            byte[] pt = c.doFinal(all, 12, all.length - 12);
            ret.put("value", new String(pt, StandardCharsets.UTF_8));
            call.resolve(ret);
        } catch (Exception e) {
            call.reject("Gagal membaca data aman: " + e.getMessage());
        }
    }

    @PluginMethod
    public void removeSecret(PluginCall call) {
        String key = call.getString("key");
        if (key != null) prefs().edit().remove(key).commit();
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
                a.cancelDiscovery();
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
            } catch (Exception e) {
                call.reject("Printer tidak terhubung. Pastikan printer menyala & dekat. (" + e.getMessage() + ")");
            } finally {
                if (socket != null) try { socket.close(); } catch (Exception ignored) { }
            }
        }).start();
    }
}
