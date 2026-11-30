package id.skytama.kolektif;

import android.content.pm.ApplicationInfo;
import android.os.Bundle;
import android.view.WindowManager;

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
    }
}
