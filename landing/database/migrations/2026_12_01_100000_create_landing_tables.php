<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Phase 13 — tabel konten landing page (prefix landing_).
 *
 * Tidak ada tabel Billing yang diubah. Paket hanya DIRUJUK lewat
 * service_package_id; nama, kecepatan & harga tetap dibaca dari Billing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('landing_banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('subtitle', 300)->nullable();
            $table->string('image');
            $table->string('button_label', 50)->nullable();
            $table->string('button_url', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('landing_addon_services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 170)->unique();
            $table->string('category', 100);
            $table->string('summary', 300)->nullable();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->string('contact_target', 10)->default('admin'); // admin | sales
            $table->string('button_label', 50)->nullable();
            $table->string('contact_message', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('landing_posts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->string('category', 20); // berita | acara | karir | info
            $table->string('excerpt', 400)->nullable();
            $table->longText('body');
            $table->string('image')->nullable();
            $table->string('status', 20)->default('draft'); // draft | published | archived
            $table->dateTime('published_at')->nullable();
            $table->date('event_date')->nullable();
            $table->string('event_location', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'published_at']);
        });

        Schema::create('landing_gallery_items', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('category', 100);
            $table->string('image');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes(); // arsip
            $table->index(['is_active', 'category', 'sort_order']);
        });

        Schema::create('landing_package_displays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_package_id')->unique()->constrained('service_packages')->cascadeOnDelete();
            $table->string('status', 20)->default('hidden'); // hidden | active | archived
            $table->string('slug', 170)->unique();
            $table->string('tagline', 150)->nullable();
            $table->string('badge', 40)->nullable();
            $table->json('highlights')->nullable();
            $table->json('facilities')->nullable();
            $table->text('usage_note')->nullable();
            $table->text('extra_info')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('landing_promos', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('slug', 170)->unique();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('status', 20)->default('draft'); // draft | active | archived
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('landing_promo_package', function (Blueprint $table) {
            $table->foreignId('landing_promo_id')->constrained('landing_promos')->cascadeOnDelete();
            $table->foreignId('service_package_id')->constrained('service_packages')->cascadeOnDelete();
            $table->primary(['landing_promo_id', 'service_package_id']);
        });

        // Permission grup `landing` (didefinisikan di App\Support\Permissions).
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (Permissions::GROUPS['landing']['permissions'] as $name => $label) {
            $permission = Permission::findOrCreate($name, 'web');
            // Superadmin selalu memegang semua permission (aturan RolePermissionSeeder).
            foreach ([Permissions::SUPERADMIN, Permissions::ADMIN, Permissions::OPERATOR] as $role) {
                if (in_array($name, Permissions::defaultsFor($role), true)) {
                    Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_promo_package');
        Schema::dropIfExists('landing_promos');
        Schema::dropIfExists('landing_package_displays');
        Schema::dropIfExists('landing_gallery_items');
        Schema::dropIfExists('landing_posts');
        Schema::dropIfExists('landing_addon_services');
        Schema::dropIfExists('landing_banners');
        Schema::dropIfExists('landing_settings');

        Permission::where('name', 'like', 'landing.%')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
