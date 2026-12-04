package id.skytama.kolektif;

import android.content.Context;

import androidx.annotation.NonNull;
import androidx.work.Constraints;
import androidx.work.ExistingPeriodicWorkPolicy;
import androidx.work.NetworkType;
import androidx.work.PeriodicWorkRequest;
import androidx.work.WorkManager;
import androidx.work.Worker;
import androidx.work.WorkerParameters;

import java.util.concurrent.TimeUnit;

/**
 * Cek berkala (±15 menit, minimum Android) tanpa Firebase: notifikasi baru dari server tampil
 * sebagai notifikasi HP walau app tertutup, sekaligus mengirim antrean lokasi bertugas yang tertunda.
 */
public class NotificationPollWorker extends Worker {

    private static final String WORK = "kolektif-notifications";

    public NotificationPollWorker(@NonNull Context ctx, @NonNull WorkerParameters params) { super(ctx, params); }

    public static void schedule(Context ctx) {
        PeriodicWorkRequest req = new PeriodicWorkRequest.Builder(NotificationPollWorker.class, 15, TimeUnit.MINUTES)
            .setConstraints(new Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
            .build();
        WorkManager.getInstance(ctx).enqueueUniquePeriodicWork(WORK, ExistingPeriodicWorkPolicy.KEEP, req);
    }

    public static void cancel(Context ctx) {
        WorkManager.getInstance(ctx).cancelUniqueWork(WORK);
    }

    @NonNull
    @Override
    public Result doWork() {
        if (SecureStore.getQuiet(getApplicationContext(), "token") == null) return Result.success();
        MobileSync.flush(getApplicationContext());
        MobileSync.pollNotifications(getApplicationContext(), true, false);
        return Result.success();
    }
}
