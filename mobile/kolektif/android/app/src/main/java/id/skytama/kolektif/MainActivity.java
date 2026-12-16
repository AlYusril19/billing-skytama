package id.skytama.kolektif;

import android.content.pm.ApplicationInfo;
import android.os.Bundle;
import android.view.WindowManager;
import android.webkit.WebView;

import androidx.activity.OnBackPressedCallback;

import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {
    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(KolektifNativePlugin.class);
        super.onCreate(savedInstanceState);

        // Build rilis: blokir screenshot, rekam layar & pratinjau di daftar app terbaru.
        // Build debug dibiarkan agar bisa diuji/di-screenshot di emulator.
        boolean debuggable = (getApplicationInfo().flags & ApplicationInfo.FLAG_DEBUGGABLE) != 0;
        if (!debuggable) {
            getWindow().setFlags(WindowManager.LayoutParams.FLAG_SECURE, WindowManager.LayoutParams.FLAG_SECURE);
        }

        // Tombol Kembali Android. Tanpa ini (Capacitor tanpa plugin App) app langsung tertutup.
        // Urutan: app menutup lembar/menu yang terbuka → halaman sebelumnya → di beranda / layar PIN
        // app diminimalkan (tidak ditutup, sesi & antrean tetap jalan).
        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                WebView web = getBridge() != null ? getBridge().getWebView() : null;
                if (web == null) { moveTaskToBack(true); return; }
                web.evaluateJavascript("window.KolektifBack ? window.KolektifBack() : 'history'", result -> {
                    String r = result == null ? "" : result.replace("\"", "");
                    if ("handled".equals(r)) return;
                    if (!"minimize".equals(r) && web.canGoBack()) web.goBack();
                    else moveTaskToBack(true);
                });
            }
        });

        // Sesi bertugas yang masih aktif (mis. HP restart / app dimatikan sistem) dilanjutkan.
        if (SecureStore.getQuiet(this, "duty_session") != null && MobileSync.hasLocationPermission(this)) {
            try { DutyLocationService.start(this); } catch (Exception ignored) { }
        }
    }
}
