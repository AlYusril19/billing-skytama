# Skema Database (dibuat otomatis)

> **Jangan edit manual.** Dibuat oleh `php docs/tools/gen_schema.php` dari struktur aktual database `by_claude_billing` pada 2026-12-30 17:53.
> Penjelasan konsep, aturan & alur transaksi: [DATABASE.md](../DATABASE.md). Diagram relasi: [ERD.md](ERD.md).

Total **88 tabel**. Kolom `Kunci`: PRI = primary key, UNI = unik, MUL = ter-index / foreign key.

> ⚠️ Tabel tanpa deskripsi di generator (tambahkan ke `$modules`): cash_accounts

## Daftar isi

- **Pelanggan & layanan**: [customers](#customers), [code_sequences](#code_sequences), [customer_files](#customer_files), [customer_ratings](#customer_ratings), [customer_services](#customer_services), [service_catalogs](#service_catalogs), [service_packages](#service_packages), [service_package_changes](#service_package_changes), [service_connections](#service_connections)
- **Penagihan**: [billing_periods](#billing_periods), [billings](#billings), [collection_targets](#collection_targets), [compensation_applications](#compensation_applications), [customer_compensations](#customer_compensations), [receipt_prints](#receipt_prints), [receipt_reprint_requests](#receipt_reprint_requests), [cashier_offices](#cashier_offices), [cashier_receipts](#cashier_receipts), [opening_balance_batches](#opening_balance_batches)
- **Pembayaran & saldo**: [manual_billing_requests](#manual_billing_requests), [billing_takedown_requests](#billing_takedown_requests), [payment_cancellations](#payment_cancellations), [cancelled_transactions](#cancelled_transactions), [payments](#payments), [company_bank_accounts](#company_bank_accounts), [online_payments](#online_payments), [customer_deposits](#customer_deposits), [deposit_allocations](#deposit_allocations), [deposit_refunds](#deposit_refunds), [service_refunds](#service_refunds)
- **Penagihan kolektif**: [collection_collectors](#collection_collectors), [collection_teams](#collection_teams), [collection_village_pics](#collection_village_pics), [collection_assignments](#collection_assignments), [collection_assignment_billings](#collection_assignment_billings), [collection_visits](#collection_visits), [collection_receipts](#collection_receipts), [collection_collector_targets](#collection_collector_targets), [collection_sync_items](#collection_sync_items), [collection_sync_states](#collection_sync_states), [collection_duty_sessions](#collection_duty_sessions), [collection_locations](#collection_locations)
- **Portal pelanggan**: [customer_accounts](#customer_accounts), [customer_account_tokens](#customer_account_tokens), [customer_change_requests](#customer_change_requests)
- **Jaringan MikroTik**: [network_routers](#network_routers), [network_actions](#network_actions), [network_action_logs](#network_action_logs), [network_sync_logs](#network_sync_logs), [network_monitor_events](#network_monitor_events), [revenue_shares](#revenue_shares), [mitra_bandwidth_changes](#mitra_bandwidth_changes), [mitra_invoice_takedowns](#mitra_invoice_takedowns), [mitra_payment_confirmations](#mitra_payment_confirmations)
- **Notifikasi, konfigurasi & audit**: [notification_logs](#notification_logs), [user_notifications](#user_notifications), [comments](#comments), [comment_mentions](#comment_mentions), [chat_conversations](#chat_conversations), [chat_messages](#chat_messages), [configurations](#configurations), [audit_logs](#audit_logs), [integration_settings](#integration_settings), [api_clients](#api_clients)
- **Landing page**: [landing_settings](#landing_settings), [landing_banners](#landing_banners), [landing_addon_services](#landing_addon_services), [landing_posts](#landing_posts), [landing_gallery_items](#landing_gallery_items), [landing_package_displays](#landing_package_displays), [landing_promos](#landing_promos), [landing_promo_package](#landing_promo_package)
- **User & hak akses**: [user_themes](#user_themes), [users](#users), [roles](#roles), [permissions](#permissions), [role_has_permissions](#role_has_permissions), [model_has_roles](#model_has_roles), [model_has_permissions](#model_has_permissions), [password_reset_tokens](#password_reset_tokens)
- **Infrastruktur Laravel**: [sessions](#sessions), [cache](#cache), [cache_locks](#cache_locks), [jobs](#jobs), [job_batches](#job_batches), [failed_jobs](#failed_jobs), [migrations](#migrations)

## Pelanggan & layanan

### customers

Data pelanggan (soft delete = arsip / blacklist). NIK & NPWP unik; phone boleh kosong & boleh sama.

Model: `App\Models\Customer` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_code` | varchar(255) |  |  | UNI |
| `name` | varchar(255) |  |  |  |
| `alias` | varchar(150) | ya |  | MUL |
| `company` | varchar(255) | ya |  |  |
| `pic` | varchar(255) | ya |  |  |
| `nik` | varchar(20) |  |  | UNI |
| `npwp` | varchar(25) | ya |  | UNI |
| `email` | varchar(255) | ya |  |  |
| `phone` | varchar(255) | ya |  |  |
| `village` | varchar(255) | ya |  |  |
| `address` | text | ya |  |  |
| `latitude` | decimal(10,7) | ya |  |  |
| `longitude` | decimal(10,7) | ya |  |  |
| `google_maps_url` | text |  |  |  |
| `installation_location` | varchar(255) | ya |  |  |
| `installation_date` | date | ya |  |  |
| `status` | varchar(255) |  | `active` |  |
| `is_mitra` | tinyint(1) |  | `0` | MUL |
| `mitra_user_id` | bigint(20) unsigned | ya |  | UNI |
| `notes` | text | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `mitra_user_id` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** `customers_alias_index` (alias); `customers_created_by_foreign` (created_by); UNIQUE `customers_customer_code_unique` (customer_code); `customers_is_mitra_index` (is_mitra); UNIQUE `customers_mitra_user_id_unique` (mitra_user_id); UNIQUE `customers_nik_unique` (nik); UNIQUE `customers_npwp_unique` (npwp); `customers_updated_by_foreign` (updated_by)

### code_sequences

Penghitung nomor urut kode (mis. customer_code) per periode reset; dikunci saat dipakai.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `name` | varchar(50) |  |  | MUL |
| `scope` | varchar(20) |  | `` |  |
| `last_value` | bigint(20) unsigned |  | `0` |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Index:** UNIQUE `code_sequences_name_scope_unique` (name,scope)

### customer_files

Berkas lampiran customer.

Model: `App\Models\CustomerFile`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `type` | varchar(255) |  |  |  |
| `disk` | varchar(255) |  | `public` |  |
| `path` | varchar(255) |  |  |  |
| `file_name` | varchar(255) | ya |  |  |
| `mime_type` | varchar(255) | ya |  |  |
| `file_size` | bigint(20) unsigned | ya |  |  |
| `description` | text | ya |  |  |
| `uploaded_by` | bigint(20) unsigned | ya |  | MUL |
| `is_primary` | tinyint(1) |  | `0` |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `customer_id` → `customers.id` (on delete cascade); `uploaded_by` → `users.id` (on delete set null)

**Index:** `customer_files_customer_id_foreign` (customer_id); `customer_files_uploaded_by_foreign` (uploaded_by)

### customer_ratings

Rating pelanggan semu 1–10 (tabel turunan, dihitung harian `customers:rate`): skor, tier prioritas, kandidat undian, rincian komponen JSON, versi rumus. Pelanggan terarsip tidak dinilai.

Model: `App\Models\CustomerRating`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_id` | bigint(20) unsigned |  |  | UNI |
| `customer_service_id` | bigint(20) unsigned | ya |  | MUL |
| `score` | tinyint(3) unsigned |  |  | MUL |
| `score_raw` | decimal(5,2) |  |  |  |
| `tier` | varchar(10) |  |  |  |
| `raffle_eligible` | tinyint(1) |  | `0` | MUL |
| `service_status` | varchar(20) |  |  |  |
| `tenure_months` | smallint(5) unsigned |  | `0` |  |
| `overdue_count` | smallint(5) unsigned |  | `0` |  |
| `overdue_amount` | decimal(15,2) |  | `0.00` |  |
| `outstanding_amount` | decimal(15,2) |  | `0.00` |  |
| `components` | longtext |  |  |  |
| `formula_version` | varchar(20) |  |  |  |
| `calculated_at` | timestamp |  | `current_timestamp()` | MUL on update current_timestamp() |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `customer_id` → `customers.id` (on delete cascade); `customer_service_id` → `customer_services.id` (on delete set null)

**Index:** `customer_ratings_calculated_at_index` (calculated_at); UNIQUE `customer_ratings_customer_id_unique` (customer_id); `customer_ratings_customer_service_id_foreign` (customer_service_id); `customer_ratings_raffle_eligible_score_index` (raffle_eligible,score); `customer_ratings_score_score_raw_index` (score,score_raw)

### customer_services

Layanan internet pelanggan (aturan: 1 customer = 1 layanan aktif). Status pending/active/suspended/terminated.

Model: `App\Models\CustomerService` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `service_package_id` | bigint(20) unsigned |  |  | MUL |
| `service_number` | varchar(255) |  |  | UNI |
| `activation_date` | date | ya |  |  |
| `billing_start_date` | date | ya |  |  |
| `billing_day` | tinyint(3) unsigned | ya |  |  |
| `billing_term` | varchar(10) |  | `prepaid` |  |
| `first_billing_policy` | varchar(30) | ya |  |  |
| `first_billing_snapshot` | longtext | ya |  |  |
| `monthly_price` | decimal(15,2) |  |  |  |
| `base_price` | decimal(15,2) | ya |  |  |
| `price_components` | longtext | ya |  |  |
| `bandwidth_down` | int(10) unsigned | ya |  |  |
| `bandwidth_up` | int(10) unsigned | ya |  |  |
| `price_per_mbps` | decimal(15,2) | ya |  |  |
| `cashback_amount` | decimal(15,2) | ya |  |  |
| `cashback_payout_day` | tinyint(3) unsigned | ya |  |  |
| `installation_fee` | decimal(15,2) |  | `0.00` |  |
| `status` | varchar(255) |  | `pending` | MUL |
| `suspension_tolerance_until` | date | ya |  |  |
| `suspension_tolerance_note` | text | ya |  |  |
| `notes` | text | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete cascade); `service_package_id` → `service_packages.id` (on delete restrict); `updated_by` → `users.id` (on delete set null)

**Index:** `customer_services_created_by_foreign` (created_by); `customer_services_customer_id_foreign` (customer_id); UNIQUE `customer_services_service_number_unique` (service_number); `customer_services_service_package_id_foreign` (service_package_id); `customer_services_status_index` (status); `customer_services_updated_by_foreign` (updated_by)

### service_catalogs

Katalog / kelompok layanan (induk paket).

Model: `App\Models\ServiceCatalog` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `code` | varchar(255) |  |  | UNI |
| `name` | varchar(255) |  |  |  |
| `service_type` | varchar(20) |  | `broadband` |  |
| `description` | text | ya |  |  |
| `is_active` | tinyint(1) |  | `1` |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** UNIQUE `service_catalogs_code_unique` (code); `service_catalogs_created_by_foreign` (created_by); `service_catalogs_updated_by_foreign` (updated_by)

### service_packages

Paket internet & harga bulanan (sumber harga untuk billing dan landing page).

Model: `App\Models\ServicePackage` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `service_catalog_id` | bigint(20) unsigned |  |  | MUL |
| `package_code` | varchar(255) |  |  | UNI |
| `name` | varchar(255) |  |  |  |
| `download_speed` | int(11) | ya |  |  |
| `upload_speed` | int(11) | ya |  |  |
| `monthly_price` | decimal(15,2) |  |  |  |
| `installation_fee` | decimal(15,2) |  | `0.00` |  |
| `is_active` | tinyint(1) |  | `1` |  |
| `description` | text | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `service_catalog_id` → `service_catalogs.id` (on delete cascade); `updated_by` → `users.id` (on delete set null)

**Index:** `service_packages_created_by_foreign` (created_by); UNIQUE `service_packages_package_code_unique` (package_code); `service_packages_service_catalog_id_foreign` (service_catalog_id); `service_packages_updated_by_foreign` (updated_by)

### service_package_changes

Riwayat & jadwal ubah paket (upgrade prorata / downgrade siklus berikutnya).

Model: `App\Models\ServicePackageChange`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_service_id` | bigint(20) unsigned |  |  | MUL |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `from_package_id` | bigint(20) unsigned | ya |  | MUL |
| `to_package_id` | bigint(20) unsigned | ya |  | MUL |
| `from_package_name` | varchar(255) |  |  |  |
| `to_package_name` | varchar(255) |  |  |  |
| `from_speed` | varchar(50) | ya |  |  |
| `to_speed` | varchar(50) | ya |  |  |
| `from_price` | decimal(15,2) |  |  |  |
| `to_price` | decimal(15,2) |  |  |  |
| `from_breakdown` | longtext | ya |  |  |
| `to_breakdown` | longtext | ya |  |  |
| `direction` | varchar(20) |  |  |  |
| `effective_date` | date |  |  |  |
| `status` | varchar(20) |  | `scheduled` | MUL |
| `applied_at` | timestamp | ya |  |  |
| `billing_adjustments` | longtext | ya |  |  |
| `notes` | text | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `cancelled_by` | bigint(20) unsigned | ya |  | MUL |
| `cancelled_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `cancelled_by` → `users.id` (on delete set null); `created_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete restrict); `customer_service_id` → `customer_services.id` (on delete cascade); `from_package_id` → `service_packages.id` (on delete set null); `to_package_id` → `service_packages.id` (on delete set null)

**Index:** `package_changes_due` (status,effective_date); `package_changes_service_status` (customer_service_id,status); `service_package_changes_cancelled_by_foreign` (cancelled_by); `service_package_changes_created_by_foreign` (created_by); `service_package_changes_customer_id_foreign` (customer_id); `service_package_changes_from_package_id_foreign` (from_package_id); `service_package_changes_to_package_id_foreign` (to_package_id)

### service_connections

Pemetaan layanan ke router MikroTik & PPPoE secret; monitoring IP layanan dedicated/mitra (ip_*).

Model: `App\Models\ServiceConnection`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_service_id` | bigint(20) unsigned |  |  | UNI |
| `network_router_id` | bigint(20) unsigned | ya |  | MUL |
| `pppoe_username` | varchar(255) | ya |  |  |
| `ip_address` | varchar(255) | ya |  |  |
| `monitor_method` | varchar(10) | ya |  |  |
| `monitor_port` | smallint(5) unsigned | ya |  |  |
| `mac_address` | varchar(255) | ya |  |  |
| `olt` | varchar(255) | ya |  |  |
| `pon` | varchar(255) | ya |  |  |
| `onu_sn` | varchar(255) | ya |  |  |
| `onu_model` | varchar(255) | ya |  |  |
| `port` | varchar(255) | ya |  |  |
| `vlan` | int(11) | ya |  |  |
| `profile` | varchar(255) | ya |  |  |
| `is_active` | tinyint(1) |  | `1` |  |
| `notes` | text | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `secret_ref` | varchar(50) | ya |  |  |
| `original_profile` | varchar(100) | ya |  |  |
| `mapped_at` | timestamp | ya |  |  |
| `mapped_by` | bigint(20) unsigned | ya |  | MUL |
| `secret_exists` | tinyint(1) | ya |  |  |
| `secret_disabled` | tinyint(1) | ya |  |  |
| `secret_profile` | varchar(100) | ya |  |  |
| `ppp_online` | tinyint(1) |  | `0` |  |
| `ppp_address` | varchar(50) | ya |  |  |
| `ppp_uptime` | varchar(50) | ya |  |  |
| `ppp_last_seen_at` | timestamp | ya |  |  |
| `ppp_down_since` | timestamp | ya |  |  |
| `ppp_down_event_id` | bigint(20) unsigned | ya |  | MUL |
| `ip_online` | tinyint(1) | ya |  |  |
| `ip_latency_ms` | decimal(8,2) | ya |  |  |
| `ip_loss_percent` | tinyint(3) unsigned | ya |  |  |
| `ip_checked_at` | timestamp | ya |  |  |
| `ip_last_seen_at` | timestamp | ya |  |  |
| `ip_down_since` | timestamp | ya |  |  |
| `ip_down_event_id` | bigint(20) unsigned | ya |  | MUL |
| `last_synced_at` | timestamp | ya |  |  |

**Foreign key:** `customer_service_id` → `customer_services.id` (on delete cascade); `ip_down_event_id` → `network_monitor_events.id` (on delete set null); `mapped_by` → `users.id` (on delete set null); `network_router_id` → `network_routers.id` (on delete set null); `ppp_down_event_id` → `network_monitor_events.id` (on delete set null)

**Index:** `service_connections_customer_service_id_foreign` (customer_service_id); UNIQUE `service_connections_customer_service_id_unique` (customer_service_id); `service_connections_ip_down_event_id_foreign` (ip_down_event_id); `service_connections_mapped_by_foreign` (mapped_by); UNIQUE `service_connections_network_router_id_pppoe_username_unique` (network_router_id,pppoe_username); `service_connections_ppp_down_event_id_foreign` (ppp_down_event_id)

## Penagihan

### billing_periods

Periode tagihan bulanan (kode BPYYYYMM), status draft/generated/closed.

Model: `App\Models\BillingPeriod` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `code` | varchar(255) |  |  | UNI |
| `month` | tinyint(3) unsigned |  |  |  |
| `year` | smallint(5) unsigned |  |  |  |
| `start_date` | date |  |  |  |
| `end_date` | date |  |  |  |
| `billing_date` | date |  |  |  |
| `status` | enum('draft','generated','closed') |  | `draft` |  |
| `generated_at` | timestamp | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** UNIQUE `billing_periods_code_unique` (code); `billing_periods_created_by_foreign` (created_by); `billing_periods_updated_by_foreign` (updated_by)

### billings

Tagihan (invoice) per layanan per periode. Status unpaid/paid/cancelled; snapshot nama, paket, nomor layanan.

Model: `App\Models\Billing` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `billing_period_id` | bigint(20) unsigned |  |  | MUL |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `customer_service_id` | bigint(20) unsigned |  |  | MUL |
| `invoice_number` | varchar(255) |  |  | UNI |
| `billing_type` | varchar(20) |  | `regular` |  |
| `billing_term` | varchar(10) |  | `prepaid` |  |
| `customer_name` | varchar(255) |  |  |  |
| `service_number` | varchar(255) |  |  |  |
| `package_name` | varchar(255) |  |  |  |
| `period_start` | date | ya |  |  |
| `period_end` | date | ya |  |  |
| `period_days` | smallint(5) unsigned | ya |  |  |
| `billed_days` | smallint(5) unsigned | ya |  |  |
| `monthly_price` | decimal(12,2) |  |  |  |
| `subscription_amount` | decimal(12,2) | ya |  |  |
| `prorate_snapshot` | longtext | ya |  |  |
| `price_breakdown` | longtext | ya |  |  |
| `installation_fee` | decimal(12,2) |  | `0.00` |  |
| `discount` | decimal(12,2) |  | `0.00` |  |
| `tax` | decimal(12,2) |  | `0.00` |  |
| `total_amount` | decimal(12,2) |  |  |  |
| `due_date` | date |  |  |  |
| `status` | enum('unpaid','paid','cancelled') |  | `unpaid` | MUL |
| `paid_at` | timestamp | ya |  |  |
| `notes` | text | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `billing_period_id` → `billing_periods.id` (on delete cascade); `created_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete cascade); `customer_service_id` → `customer_services.id` (on delete cascade); `updated_by` → `users.id` (on delete set null)

**Index:** `billings_billing_period_id_foreign` (billing_period_id); `billings_created_by_foreign` (created_by); `billings_customer_id_foreign` (customer_id); `billings_customer_service_id_foreign` (customer_service_id); `billings_customer_status_index` (customer_id,status); UNIQUE `billings_invoice_number_unique` (invoice_number); UNIQUE `billings_period_service_unique` (billing_period_id,customer_service_id); `billings_status_due_date_index` (status,due_date); `billings_updated_by_foreign` (updated_by)

### collection_targets

Snapshot Target 1/2 penagihan PERUSAHAAN per periode.

Model: `App\Models\CollectionTarget`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `billing_period_id` | bigint(20) unsigned |  |  | UNI |
| `target_1` | decimal(5,2) |  |  |  |
| `target_2` | decimal(5,2) |  |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `billing_period_id` → `billing_periods.id` (on delete cascade); `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** UNIQUE `collection_targets_billing_period_id_unique` (billing_period_id); `collection_targets_created_by_foreign` (created_by); `collection_targets_updated_by_foreign` (updated_by)

### compensation_applications

Penerapan kompensasi ke tagihan (potongan).

Model: `App\Models\CompensationApplication`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_compensation_id` | bigint(20) unsigned |  |  | MUL |
| `billing_id` | bigint(20) unsigned |  |  | MUL |
| `amount` | decimal(12,2) |  |  |  |
| `created_at` | timestamp | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete restrict); `customer_compensation_id` → `customer_compensations.id` (on delete restrict)

**Index:** `compensation_applications_billing_id_index` (billing_id); UNIQUE `compensation_applications_unique` (customer_compensation_id,billing_id)

### customer_compensations

Pengajuan kompensasi gangguan (draft/approved/cancelled).

Model: `App\Models\CustomerCompensation`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `compensation_number` | varchar(255) |  |  | UNI |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `customer_service_id` | bigint(20) unsigned |  |  | MUL |
| `billing_period_id` | bigint(20) unsigned |  |  | MUL |
| `method` | varchar(20) |  |  |  |
| `downtime_start` | datetime | ya |  |  |
| `downtime_end` | datetime | ya |  |  |
| `downtime_minutes` | int(10) unsigned | ya |  |  |
| `cycle_start` | date |  |  |  |
| `cycle_end` | date |  |  |  |
| `cycle_minutes` | int(10) unsigned | ya |  |  |
| `percentage` | decimal(5,2) | ya |  |  |
| `base_price` | decimal(12,2) |  |  |  |
| `amount` | decimal(12,2) |  |  |  |
| `applied_amount` | decimal(12,2) |  | `0.00` |  |
| `status` | varchar(20) |  | `pending` |  |
| `reason` | text |  |  |  |
| `calculation` | longtext | ya |  |  |
| `group_key` | varchar(40) | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `approved_by` | bigint(20) unsigned | ya |  | MUL |
| `approved_at` | timestamp | ya |  |  |
| `cancelled_by` | bigint(20) unsigned | ya |  | MUL |
| `cancelled_at` | timestamp | ya |  |  |
| `cancel_reason` | text | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `approved_by` → `users.id` (on delete set null); `billing_period_id` → `billing_periods.id` (on delete restrict); `cancelled_by` → `users.id` (on delete set null); `created_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete restrict); `customer_service_id` → `customer_services.id` (on delete restrict)

**Index:** `customer_compensations_approved_by_foreign` (approved_by); `customer_compensations_billing_period_id_status_index` (billing_period_id,status); `customer_compensations_cancelled_by_foreign` (cancelled_by); UNIQUE `customer_compensations_compensation_number_unique` (compensation_number); `customer_compensations_created_by_foreign` (created_by); `customer_compensations_customer_id_foreign` (customer_id); `customer_compensations_customer_service_id_status_index` (customer_service_id,status)

### receipt_prints

Log setiap kali kwitansi (kasir KWK, pembayaran KWP, kolektif) dibuka dalam mode cetak: original / reprint, dasar izin (first, own_limit, admin, approved).

Model: `App\Models\ReceiptPrint`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `printable_type` | varchar(255) |  |  | MUL |
| `printable_id` | bigint(20) unsigned |  |  |  |
| `user_id` | bigint(20) unsigned | ya |  | MUL |
| `kind` | varchar(20) |  |  |  |
| `basis` | varchar(20) |  |  |  |
| `reprint_request_id` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp |  | `current_timestamp()` |  |

**Foreign key:** `reprint_request_id` → `receipt_reprint_requests.id` (on delete set null); `user_id` → `users.id` (on delete set null)

**Index:** `receipt_prints_printable_type_printable_id_index` (printable_type,printable_id); `receipt_prints_reprint_request_id_foreign` (reprint_request_id); `receipt_prints_user_id_foreign` (user_id)

### receipt_reprint_requests

Permintaan cetak ulang kwitansi di luar batas (lebih dari 3x / lewat hari transaksi): pending → approved/rejected oleh admin (receipts.reprint), approved → used setelah dicetak.

Model: `App\Models\ReceiptReprintRequest`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `printable_type` | varchar(255) |  |  | MUL |
| `printable_id` | bigint(20) unsigned |  |  |  |
| `receipt_number` | varchar(40) |  |  |  |
| `customer_name` | varchar(255) | ya |  |  |
| `requested_by` | bigint(20) unsigned |  |  | MUL |
| `reason` | varchar(255) |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `decided_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_at` | timestamp | ya |  |  |
| `decision_note` | varchar(255) | ya |  |  |
| `used_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `decided_by` → `users.id` (on delete set null); `requested_by` → `users.id` (on delete restrict)

**Index:** `receipt_reprint_requests_decided_by_foreign` (decided_by); `receipt_reprint_requests_printable_type_printable_id_index` (printable_type,printable_id); `receipt_reprint_requests_requested_by_foreign` (requested_by); `receipt_reprint_requests_status_created_at_index` (status,created_at)

### cashier_offices

Kantor kasir (geofence): titik latitude/longitude + radius_m. Akun role kasir-magang hanya bisa menyimpan pembayaran lewat APK dari dalam radius kantor aktif; kasir lain bebas. Lokasi transaksi dicatat di audit_logs.

Model: `App\Models\CashierOffice`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `name` | varchar(100) |  |  |  |
| `latitude` | decimal(10,7) |  |  |  |
| `longitude` | decimal(10,7) |  |  |  |
| `radius_m` | int(10) unsigned |  |  |  |
| `is_active` | tinyint(1) |  | `1` |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### cashier_receipts

Kwitansi loket kasir (KWK-yymmdd-nnnn): satu transaksi tunai di kantor; uang diterima, kembalian, titipan deposit, snapshot rincian tagihan (items). Baris payments menunjuk lewat cashier_receipt_id.

Model: `App\Models\CashierReceipt`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `receipt_number` | varchar(30) |  |  | UNI |
| `client_uuid` | char(36) | ya |  | UNI |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `cashier_user_id` | bigint(20) unsigned |  |  | MUL |
| `received_at` | datetime |  |  | MUL |
| `total_paid` | decimal(15,2) |  | `0.00` |  |
| `deposit_amount` | decimal(15,2) |  | `0.00` |  |
| `cash_received` | decimal(15,2) |  |  |  |
| `change_amount` | decimal(15,2) |  | `0.00` |  |
| `customer_deposit_id` | bigint(20) unsigned | ya |  | MUL |
| `items` | longtext |  |  |  |
| `notes` | varchar(255) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `cancelled_at` | timestamp | ya |  |  |
| `cancelled_by` | bigint(20) unsigned | ya |  | MUL |
| `cancel_reason` | varchar(500) | ya |  |  |

**Foreign key:** `cancelled_by` → `users.id` (on delete set null); `cashier_user_id` → `users.id` (on delete restrict); `customer_deposit_id` → `customer_deposits.id` (on delete set null); `customer_id` → `customers.id` (on delete restrict)

**Index:** `cashier_receipts_cancelled_by_foreign` (cancelled_by); `cashier_receipts_cashier_user_id_received_at_index` (cashier_user_id,received_at); UNIQUE `cashier_receipts_client_uuid_unique` (client_uuid); `cashier_receipts_customer_deposit_id_foreign` (customer_deposit_id); `cashier_receipts_customer_id_foreign` (customer_id); UNIQUE `cashier_receipts_receipt_number_unique` (receipt_number); `cashier_receipts_received_at_index` (received_at)

### opening_balance_batches

Batch impor saldo awal (migrasi piutang dari pembukuan lama): total, total kontrol, ID tagihan/deposit di items, status posted/reverted.

Model: `App\Models\OpeningBalanceBatch`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `code` | varchar(30) |  |  | UNI |
| `cutover_date` | date |  |  |  |
| `status` | varchar(20) |  | `posted` |  |
| `file_name` | varchar(191) | ya |  |  |
| `file_hash` | varchar(64) | ya |  | MUL |
| `rows_total` | int(10) unsigned |  | `0` |  |
| `billing_count` | int(10) unsigned |  | `0` |  |
| `billing_amount` | decimal(15,2) |  | `0.00` |  |
| `deposit_count` | int(10) unsigned |  | `0` |  |
| `deposit_amount` | decimal(15,2) |  | `0.00` |  |
| `control_receivable` | decimal(15,2) |  | `0.00` |  |
| `control_deposit` | decimal(15,2) |  | `0.00` |  |
| `items` | longtext | ya |  |  |
| `notes` | text | ya |  |  |
| `posted_by` | bigint(20) unsigned | ya |  | MUL |
| `posted_at` | timestamp | ya |  |  |
| `reverted_by` | bigint(20) unsigned | ya |  | MUL |
| `reverted_at` | timestamp | ya |  |  |
| `revert_reason` | varchar(500) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `posted_by` → `users.id` (on delete set null); `reverted_by` → `users.id` (on delete set null)

**Index:** UNIQUE `opening_balance_batches_code_unique` (code); `opening_balance_batches_file_hash_index` (file_hash); `opening_balance_batches_posted_by_foreign` (posted_by); `opening_balance_batches_reverted_by_foreign` (reverted_by)

## Pembayaran & saldo

### manual_billing_requests

Pengajuan tagihan manual masa migrasi per pelanggan: daftar perubahan per layanan per bulan (items), total sebelum-sesudah, dan keputusan superadmin / owner.

Model: `App\Models\ManualBillingRequest`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `items` | longtext |  |  |  |
| `excess_to_deposit` | tinyint(1) |  | `0` |  |
| `total_before` | decimal(15,2) |  |  |  |
| `total_after` | decimal(15,2) |  |  |  |
| `reason` | varchar(500) |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `requested_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_at` | timestamp | ya |  |  |
| `decision_note` | varchar(500) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `customer_id` → `customers.id` (on delete cascade); `decided_by` → `users.id` (on delete set null); `requested_by` → `users.id` (on delete set null)

**Index:** `manual_billing_requests_customer_id_foreign` (customer_id); `manual_billing_requests_decided_by_foreign` (decided_by); `manual_billing_requests_requested_by_foreign` (requested_by); `manual_billing_requests_status_index` (status)

### billing_takedown_requests

Pengajuan take down / koreksi tagihan pelanggan biasa oleh operator: isian form (payload), total sebelum-sesudah, dan keputusan pemegang billings.takedown.

Model: `App\Models\BillingTakedownRequest`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `billing_id` | bigint(20) unsigned |  |  | MUL |
| `customer_id` | bigint(20) unsigned | ya |  | MUL |
| `invoice_number` | varchar(255) |  |  |  |
| `action` | varchar(20) |  |  |  |
| `payload` | longtext |  |  |  |
| `total_before` | decimal(15,2) |  |  |  |
| `total_after` | decimal(15,2) |  |  |  |
| `reason` | varchar(500) |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `requested_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_at` | timestamp | ya |  |  |
| `decision_note` | varchar(500) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete cascade); `customer_id` → `customers.id` (on delete set null); `decided_by` → `users.id` (on delete set null); `requested_by` → `users.id` (on delete set null)

**Index:** `billing_takedown_requests_billing_id_foreign` (billing_id); `billing_takedown_requests_customer_id_foreign` (customer_id); `billing_takedown_requests_decided_by_foreign` (decided_by); `billing_takedown_requests_requested_by_foreign` (requested_by); `billing_takedown_requests_status_index` (status)

### payment_cancellations

Pengajuan pembatalan transaksi salah catat: jenis (kind) + subject_id, alasan, salinan data, dan keputusan pemegang payments.cancel-approve.

Model: `App\Models\PaymentCancellation`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `payment_id` | bigint(20) unsigned | ya |  | MUL |
| `billing_id` | bigint(20) unsigned | ya |  | MUL |
| `customer_id` | bigint(20) unsigned | ya |  | MUL |
| `invoice_number` | varchar(50) | ya |  |  |
| `amount` | decimal(15,2) |  |  |  |
| `payment_date` | date |  |  |  |
| `payment_method` | varchar(50) | ya |  |  |
| `payment_snapshot` | longtext |  |  |  |
| `reason` | varchar(500) |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `requested_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_at` | timestamp | ya |  | MUL |
| `decision_note` | varchar(500) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `kind` | varchar(20) |  | `payment` | MUL |
| `subject_id` | bigint(20) unsigned | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete set null); `customer_id` → `customers.id` (on delete set null); `decided_by` → `users.id` (on delete set null); `requested_by` → `users.id` (on delete set null)

**Index:** `payment_cancellations_billing_id_foreign` (billing_id); `payment_cancellations_customer_id_foreign` (customer_id); `payment_cancellations_decided_at_idx` (decided_at); `payment_cancellations_decided_by_foreign` (decided_by); `payment_cancellations_kind_subject_id_index` (kind,subject_id); `payment_cancellations_payment_id_index` (payment_id); `payment_cancellations_requested_by_foreign` (requested_by); `payment_cancellations_status_created_at_index` (status,created_at)

### cancelled_transactions

Arsip baris uang yang dibatalkan (pembayaran, deposit, pemakaian saldo, refund deposit): sumber, id asli, dan salinan isinya. Dibaca API finance agar id yang sama tetap terkirim berstatus dibatalkan.

Model: `App\Models\CancelledTransaction`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `payment_cancellation_id` | bigint(20) unsigned |  |  | MUL |
| `source` | varchar(20) |  |  | MUL |
| `original_id` | bigint(20) unsigned |  |  |  |
| `customer_id` | bigint(20) unsigned | ya |  | MUL |
| `number` | varchar(50) | ya |  |  |
| `transaction_date` | date |  |  |  |
| `amount` | decimal(15,2) |  |  |  |
| `snapshot` | longtext |  |  |  |
| `cancelled_at` | timestamp |  | `current_timestamp()` | MUL |

**Foreign key:** `customer_id` → `customers.id` (on delete set null); `payment_cancellation_id` → `payment_cancellations.id` (on delete restrict)

**Index:** `cancelled_transactions_cancelled_at_index` (cancelled_at); `cancelled_transactions_customer_id_foreign` (customer_id); `cancelled_transactions_payment_cancellation_id_foreign` (payment_cancellation_id); UNIQUE `cancelled_transactions_source_original_id_unique` (source,original_id)

### payments

Pembayaran tagihan (manual, Duitku, deposit, setoran kolektif yang disahkan). Info bank transfer (bank asal & rekening tujuan) & verifikasi.

Model: `App\Models\Payment`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `billing_id` | bigint(20) unsigned |  |  | MUL |
| `cashier_receipt_id` | bigint(20) unsigned | ya |  | MUL |
| `amount` | decimal(12,2) |  |  |  |
| `payment_date` | date |  |  | MUL |
| `payment_method` | varchar(255) | ya |  | MUL |
| `sender_bank` | varchar(20) | ya |  |  |
| `sender_bank_name` | varchar(100) | ya |  |  |
| `sender_account_number` | varchar(50) | ya |  |  |
| `sender_account_name` | varchar(150) | ya |  |  |
| `transfer_date` | date | ya |  |  |
| `destination_account_id` | bigint(20) unsigned | ya |  | MUL |
| `reference_number` | varchar(255) | ya |  |  |
| `notes` | text | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `verified_at` | timestamp | ya |  | MUL |
| `verified_by` | bigint(20) unsigned | ya |  | MUL |
| `verification_note` | varchar(500) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  | MUL |
| `cash_account_id` | bigint(20) unsigned | ya |  | MUL |
| `online_payment_id` | bigint(20) unsigned | ya |  | MUL |
| `book_date` | date | ya |  |  |
| `receipt_group` | varchar(40) | ya |  |  |
| `proof_path` | varchar(255) | ya |  |  |
| `cash_holder_id` | bigint(20) unsigned | ya |  | MUL |
| `cash_received_date` | date | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete cascade); `cash_account_id` → `cash_accounts.id` (on delete restrict); `cash_holder_id` → `users.id` (on delete restrict); `cashier_receipt_id` → `cashier_receipts.id` (on delete set null); `created_by` → `users.id` (on delete set null); `destination_account_id` → `company_bank_accounts.id` (on delete restrict); `online_payment_id` → `online_payments.id` (on delete set null); `verified_by` → `users.id` (on delete set null)

**Index:** `payments_bank_filter_idx` (payment_method,sender_bank,payment_date); `payments_billing_id_foreign` (billing_id); `payments_cashier_receipt_id_foreign` (cashier_receipt_id); `payments_cash_account_id_foreign` (cash_account_id); `payments_cash_holder_id_foreign` (cash_holder_id); `payments_created_by_foreign` (created_by); `payments_destination_date_idx` (destination_account_id,payment_date); `payments_online_payment_id_foreign` (online_payment_id); `payments_payment_date_index` (payment_date); `payments_updated_at_idx` (updated_at); `payments_verified_at_index` (verified_at); `payments_verified_by_foreign` (verified_by)

### company_bank_accounts

Rekening perusahaan = rekening tujuan transfer pelanggan (bank, nomor, atas nama, aktif). Dirujuk payments / customer_deposits / collection_receipts.destination_account_id untuk pencocokan mutasi; bank & nomor dikunci setelah dipakai.

Model: `App\Models\CompanyBankAccount`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `bank_code` | varchar(20) |  |  | MUL |
| `bank_name` | varchar(100) | ya |  |  |
| `account_number` | varchar(50) |  |  |  |
| `account_name` | varchar(150) |  |  |  |
| `label` | varchar(100) | ya |  |  |
| `is_active` | tinyint(1) |  | `1` | MUL |
| `sort_order` | smallint(5) unsigned |  | `0` |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** UNIQUE `company_bank_accounts_bank_number_unique` (bank_code,account_number); `company_bank_accounts_created_by_foreign` (created_by); `company_bank_accounts_is_active_sort_order_index` (is_active,sort_order); `company_bank_accounts_updated_by_foreign` (updated_by)

### online_payments

Transaksi Duitku (checkout, status, callback) untuk tagihan / isi saldo.

Model: `App\Models\OnlinePayment`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `billing_id` | bigint(20) unsigned | ya |  | MUL |
| `customer_id` | bigint(20) unsigned | ya |  | MUL |
| `customer_service_id` | bigint(20) unsigned | ya |  | MUL |
| `customer_account_id` | bigint(20) unsigned | ya |  | MUL |
| `gateway` | varchar(20) |  | `duitku` |  |
| `purpose` | varchar(20) |  | `billing` |  |
| `source` | varchar(20) |  | `admin` |  |
| `merchant_order_id` | varchar(50) |  |  | UNI |
| `reference` | varchar(100) | ya |  | MUL |
| `amount` | decimal(15,2) |  |  |  |
| `payment_url` | text | ya |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `payment_code` | varchar(20) | ya |  |  |
| `fee` | decimal(15,2) | ya |  |  |
| `net_amount` | decimal(15,2) | ya |  |  |
| `fee_source` | varchar(10) | ya |  |  |
| `fee_checked_at` | timestamp | ya |  |  |
| `expires_at` | timestamp | ya |  |  |
| `paid_at` | timestamp | ya |  |  |
| `settlement_date` | date | ya |  |  |
| `last_checked_at` | timestamp | ya |  |  |
| `payment_id` | bigint(20) unsigned | ya |  | MUL |
| `needs_review` | tinyint(1) |  | `0` |  |
| `review_note` | varchar(255) | ya |  |  |
| `callback_payload` | longtext | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  | MUL |
| `is_sandbox` | tinyint(1) | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete cascade); `created_by` → `users.id` (on delete set null); `customer_account_id` → `customer_accounts.id` (on delete set null); `customer_id` → `customers.id` (on delete set null); `customer_service_id` → `customer_services.id` (on delete set null); `payment_id` → `payments.id` (on delete set null)

**Index:** `online_payments_billing_id_status_index` (billing_id,status); `online_payments_created_by_foreign` (created_by); `online_payments_customer_account_id_foreign` (customer_account_id); `online_payments_customer_id_purpose_index` (customer_id,purpose); `online_payments_customer_service_id_foreign` (customer_service_id); UNIQUE `online_payments_merchant_order_id_unique` (merchant_order_id); `online_payments_payment_id_foreign` (payment_id); `online_payments_reference_index` (reference); `online_payments_status_expires_at_index` (status,expires_at); `online_payments_status_paid_at_index` (status,paid_at); `online_payments_updated_at_idx` (updated_at)

### customer_deposits

Saldo / deposit pelanggan (manual, kelebihan bayar, online, refund layanan).

Model: `App\Models\CustomerDeposit`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `deposit_number` | varchar(255) |  |  | UNI |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `customer_service_id` | bigint(20) unsigned | ya |  | MUL |
| `amount` | decimal(12,2) |  |  |  |
| `allocated_amount` | decimal(12,2) |  | `0.00` |  |
| `refunded_amount` | decimal(12,2) |  | `0.00` |  |
| `source` | varchar(20) |  |  |  |
| `is_cash` | tinyint(1) |  | `1` |  |
| `payment_method` | varchar(50) | ya |  |  |
| `reference_number` | varchar(100) | ya |  |  |
| `destination_account_id` | bigint(20) unsigned | ya |  | MUL |
| `received_date` | date |  |  | MUL |
| `notes` | text | ya |  |  |
| `payment_id` | bigint(20) unsigned | ya |  | MUL |
| `online_payment_id` | bigint(20) unsigned | ya |  | MUL |
| `billing_id` | bigint(20) unsigned | ya |  | MUL |
| `idempotency_key` | varchar(100) | ya |  | UNI |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  | MUL |
| `cash_account_id` | bigint(20) unsigned | ya |  | MUL |
| `receipt_group` | varchar(40) | ya |  |  |
| `proof_path` | varchar(255) | ya |  |  |
| `cash_holder_id` | bigint(20) unsigned | ya |  | MUL |
| `cash_received_date` | date | ya |  |  |
| `verified_at` | timestamp | ya |  |  |
| `verified_by` | bigint(20) unsigned | ya |  | MUL |
| `verification_note` | varchar(500) | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete set null); `cash_account_id` → `cash_accounts.id` (on delete restrict); `cash_holder_id` → `users.id` (on delete restrict); `created_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete restrict); `customer_service_id` → `customer_services.id` (on delete restrict); `destination_account_id` → `company_bank_accounts.id` (on delete restrict); `online_payment_id` → `online_payments.id` (on delete set null); `payment_id` → `payments.id` (on delete set null); `verified_by` → `users.id` (on delete set null)

**Index:** `customer_deposits_billing_id_foreign` (billing_id); `customer_deposits_cash_account_id_foreign` (cash_account_id); `customer_deposits_cash_holder_id_foreign` (cash_holder_id); `customer_deposits_created_by_foreign` (created_by); `customer_deposits_customer_id_received_date_index` (customer_id,received_date); `customer_deposits_customer_service_id_foreign` (customer_service_id); UNIQUE `customer_deposits_deposit_number_unique` (deposit_number); `customer_deposits_destination_account_id_foreign` (destination_account_id); UNIQUE `customer_deposits_idempotency_key_unique` (idempotency_key); `customer_deposits_online_payment_id_foreign` (online_payment_id); `customer_deposits_payment_id_foreign` (payment_id); `customer_deposits_received_date_index` (received_date); `customer_deposits_updated_at_idx` (updated_at); `customer_deposits_verified_by_foreign` (verified_by)

### deposit_allocations

Pemakaian saldo deposit untuk membayar tagihan.

Model: `App\Models\DepositAllocation`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_deposit_id` | bigint(20) unsigned |  |  | MUL |
| `billing_id` | bigint(20) unsigned |  |  | MUL |
| `payment_id` | bigint(20) unsigned |  |  | UNI |
| `amount` | decimal(12,2) |  |  |  |
| `automatic` | tinyint(1) |  | `0` |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete restrict); `created_by` → `users.id` (on delete set null); `customer_deposit_id` → `customer_deposits.id` (on delete restrict); `payment_id` → `payments.id` (on delete restrict)

**Index:** `deposit_allocations_billing_id_index` (billing_id); `deposit_allocations_created_by_foreign` (created_by); `deposit_allocations_customer_deposit_id_foreign` (customer_deposit_id); UNIQUE `deposit_allocations_payment_id_unique` (payment_id)

### deposit_refunds

Refund saldo deposit ke pelanggan.

Model: `App\Models\DepositRefund`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_deposit_id` | bigint(20) unsigned |  |  | MUL |
| `amount` | decimal(12,2) |  |  |  |
| `refund_date` | date |  |  | MUL |
| `payment_method` | varchar(50) | ya |  |  |
| `reference_number` | varchar(100) | ya |  |  |
| `reason` | text |  |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  | MUL |
| `source_account_id` | bigint(20) unsigned | ya |  | MUL |
| `source_cash_id` | bigint(20) unsigned | ya |  | MUL |
| `recipient_bank` | varchar(100) | ya |  |  |
| `recipient_account_number` | varchar(50) | ya |  |  |
| `recipient_account_name` | varchar(150) | ya |  |  |
| `proof_path` | varchar(255) | ya |  |  |
| `service_refund_id` | bigint(20) unsigned | ya |  | MUL |

**Foreign key:** `created_by` → `users.id` (on delete set null); `customer_deposit_id` → `customer_deposits.id` (on delete restrict); `service_refund_id` → `service_refunds.id` (on delete restrict); `source_account_id` → `company_bank_accounts.id` (on delete restrict); `source_cash_id` → `cash_accounts.id` (on delete restrict)

**Index:** `deposit_refunds_created_at_idx` (created_at); `deposit_refunds_created_by_foreign` (created_by); `deposit_refunds_customer_deposit_id_foreign` (customer_deposit_id); `deposit_refunds_refund_date_index` (refund_date); `deposit_refunds_service_refund_id_foreign` (service_refund_id); `deposit_refunds_source_account_id_foreign` (source_account_id); `deposit_refunds_source_cash_id_foreign` (source_cash_id)

### service_refunds

Antrian refund saat layanan diputus (sisa hari prabayar).

Model: `App\Models\ServiceRefund`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `refund_number` | varchar(30) |  |  | UNI |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `customer_service_id` | bigint(20) unsigned | ya |  | MUL |
| `amount` | decimal(15,2) |  |  |  |
| `reason` | varchar(255) |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `details` | longtext | ya |  |  |
| `paid_date` | date | ya |  |  |
| `payment_method` | varchar(30) | ya |  |  |
| `reference_number` | varchar(100) | ya |  |  |
| `paid_by` | bigint(20) unsigned | ya |  | MUL |
| `paid_at` | timestamp | ya |  |  |
| `cancel_reason` | varchar(500) | ya |  |  |
| `cancelled_by` | bigint(20) unsigned | ya |  | MUL |
| `cancelled_at` | timestamp | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  | MUL |
| `source_account_id` | bigint(20) unsigned | ya |  | MUL |
| `source_cash_id` | bigint(20) unsigned | ya |  | MUL |
| `recipient_bank` | varchar(100) | ya |  |  |
| `recipient_account_number` | varchar(50) | ya |  |  |
| `recipient_account_name` | varchar(150) | ya |  |  |
| `proof_path` | varchar(255) | ya |  |  |

**Foreign key:** `cancelled_by` → `users.id` (on delete set null); `created_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete restrict); `customer_service_id` → `customer_services.id` (on delete set null); `paid_by` → `users.id` (on delete set null); `source_account_id` → `company_bank_accounts.id` (on delete restrict); `source_cash_id` → `cash_accounts.id` (on delete restrict)

**Index:** `service_refunds_cancelled_by_foreign` (cancelled_by); `service_refunds_created_by_foreign` (created_by); `service_refunds_customer_id_status_index` (customer_id,status); `service_refunds_customer_service_id_foreign` (customer_service_id); `service_refunds_paid_by_foreign` (paid_by); UNIQUE `service_refunds_refund_number_unique` (refund_number); `service_refunds_source_account_id_foreign` (source_account_id); `service_refunds_source_cash_id_foreign` (source_cash_id); `service_refunds_status_created_at_index` (status,created_at); `service_refunds_updated_at_idx` (updated_at)

## Penagihan kolektif

### collection_collectors

User yang ditunjuk sebagai petugas kolektif (aktif/nonaktif, tim).

Model: `App\Models\Collector`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `user_id` | bigint(20) unsigned |  |  | UNI |
| `team_id` | bigint(20) unsigned | ya |  | MUL |
| `is_active` | tinyint(1) |  | `1` |  |
| `notes` | varchar(255) | ya |  |  |
| `activated_at` | datetime | ya |  |  |
| `deactivated_at` | datetime | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `team_id` → `collection_teams.id` (on delete set null); `updated_by` → `users.id` (on delete set null); `user_id` → `users.id` (on delete cascade)

**Index:** `collection_collectors_created_by_foreign` (created_by); `collection_collectors_team_id_foreign` (team_id); `collection_collectors_updated_by_foreign` (updated_by); UNIQUE `collection_collectors_user_id_unique` (user_id)

### collection_teams

Tim / kelompok penagihan.

Model: `App\Models\CollectionTeam`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `name` | varchar(100) |  |  | UNI |
| `description` | varchar(255) | ya |  |  |
| `is_active` | tinyint(1) |  | `1` |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** `collection_teams_created_by_foreign` (created_by); UNIQUE `collection_teams_name_unique` (name); `collection_teams_updated_by_foreign` (updated_by)

### collection_village_pics

PIC penagihan per desa (riwayat: baris lama ditutup ended_at).

Model: `App\Models\CollectionVillagePic`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `village_key` | varchar(150) |  |  | MUL |
| `village_name` | varchar(150) |  |  |  |
| `collector_user_id` | bigint(20) unsigned |  |  | MUL |
| `started_at` | datetime |  |  |  |
| `ended_at` | datetime | ya |  |  |
| `notes` | varchar(255) | ya |  |  |
| `assigned_by` | bigint(20) unsigned | ya |  | MUL |
| `ended_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `assigned_by` → `users.id` (on delete set null); `collector_user_id` → `users.id` (on delete restrict); `ended_by` → `users.id` (on delete set null)

**Index:** `collection_village_pics_assigned_by_foreign` (assigned_by); `collection_village_pics_collector_user_id_foreign` (collector_user_id); `collection_village_pics_ended_by_foreign` (ended_by); `collection_village_pics_village_key_ended_at_index` (village_key,ended_at)

### collection_assignments

Penugasan pelanggan ke petugas per periode (snapshot nominal tanggung jawab).

Model: `App\Models\CollectionAssignment`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `billing_period_id` | bigint(20) unsigned |  |  | MUL |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `customer_service_id` | bigint(20) unsigned | ya |  | MUL |
| `collector_user_id` | bigint(20) unsigned | ya |  | MUL |
| `team_id` | bigint(20) unsigned | ya |  | MUL |
| `source` | varchar(20) |  |  |  |
| `village_key` | varchar(150) | ya |  |  |
| `village_name` | varchar(150) | ya |  |  |
| `responsibility_amount` | decimal(15,2) |  | `0.00` |  |
| `last_visit_status` | varchar(30) |  | `not_visited` |  |
| `last_visit_at` | datetime | ya |  |  |
| `assigned_at` | datetime |  |  |  |
| `ended_at` | datetime | ya |  |  |
| `end_reason` | varchar(30) | ya |  |  |
| `notes` | varchar(500) | ya |  |  |
| `assigned_by` | bigint(20) unsigned | ya |  | MUL |
| `ended_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `assigned_by` → `users.id` (on delete set null); `billing_period_id` → `billing_periods.id` (on delete restrict); `collector_user_id` → `users.id` (on delete restrict); `customer_id` → `customers.id` (on delete restrict); `customer_service_id` → `customer_services.id` (on delete set null); `ended_by` → `users.id` (on delete set null); `team_id` → `collection_teams.id` (on delete set null)

**Index:** `collection_assignments_assigned_by_foreign` (assigned_by); `collection_assignments_billing_period_id_village_key_index` (billing_period_id,village_key); `collection_assignments_collector_user_id_ended_at_index` (collector_user_id,ended_at); `collection_assignments_customer_id_foreign` (customer_id); `collection_assignments_customer_service_id_foreign` (customer_service_id); `collection_assignments_ended_by_foreign` (ended_by); `collection_assignments_team_id_foreign` (team_id); `coll_assign_period_customer_idx` (billing_period_id,customer_id,ended_at)

### collection_assignment_billings

Tagihan yang tercakup dalam penugasan + outstanding saat ditugaskan.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `assignment_id` | bigint(20) unsigned |  |  | MUL |
| `billing_id` | bigint(20) unsigned |  |  | MUL |
| `outstanding_snapshot` | decimal(15,2) |  |  |  |

**Foreign key:** `assignment_id` → `collection_assignments.id` (on delete cascade); `billing_id` → `billings.id` (on delete restrict)

**Index:** UNIQUE `collection_assignment_billings_assignment_id_billing_id_unique` (assignment_id,billing_id); `collection_assignment_billings_billing_id_foreign` (billing_id)

### collection_visits

Hasil kunjungan petugas (status tindak lanjut, janji bayar, nomor kwitansi).

Model: `App\Models\CollectionVisit`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `assignment_id` | bigint(20) unsigned |  |  | MUL |
| `collector_user_id` | bigint(20) unsigned | ya |  | MUL |
| `status` | varchar(30) |  |  |  |
| `visited_at` | datetime |  |  |  |
| `notes` | varchar(1000) | ya |  |  |
| `reason` | varchar(500) | ya |  |  |
| `promised_date` | date | ya |  |  |
| `receipt_number` | varchar(40) | ya |  | UNI |
| `client_receipt_code` | varchar(40) | ya |  | UNI |
| `client_uuid` | char(36) | ya |  | UNI |
| `device_recorded_at` | datetime | ya |  |  |
| `server_received_at` | datetime | ya |  |  |
| `channel` | varchar(10) |  | `web` |  |
| `latitude` | decimal(10,7) | ya |  |  |
| `longitude` | decimal(10,7) | ya |  |  |
| `location_accuracy` | int(10) unsigned | ya |  |  |
| `location_at` | datetime | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `assignment_id` → `collection_assignments.id` (on delete restrict); `collector_user_id` → `users.id` (on delete set null)

**Index:** `collection_visits_assignment_id_visited_at_index` (assignment_id,visited_at); UNIQUE `collection_visits_client_receipt_code_unique` (client_receipt_code); UNIQUE `collection_visits_client_uuid_unique` (client_uuid); `collection_visits_collector_user_id_foreign` (collector_user_id); UNIQUE `collection_visits_receipt_number_unique` (receipt_number)

### collection_receipts

Setoran petugas (pending → disahkan menjadi payment / ditolak).

Model: `App\Models\CollectionReceipt`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `assignment_id` | bigint(20) unsigned |  |  | MUL |
| `visit_id` | bigint(20) unsigned | ya |  | MUL |
| `billing_id` | bigint(20) unsigned |  |  | MUL |
| `collector_user_id` | bigint(20) unsigned |  |  | MUL |
| `amount` | decimal(15,2) |  |  |  |
| `received_at` | date |  |  |  |
| `device_recorded_at` | datetime | ya |  |  |
| `payment_method` | varchar(30) |  | `cash` |  |
| `sender_bank` | varchar(20) | ya |  |  |
| `sender_bank_name` | varchar(100) | ya |  |  |
| `sender_account_number` | varchar(50) | ya |  |  |
| `sender_account_name` | varchar(150) | ya |  |  |
| `destination_account_id` | bigint(20) unsigned | ya |  | MUL |
| `reference_number` | varchar(100) | ya |  |  |
| `notes` | varchar(500) | ya |  |  |
| `proof_path` | varchar(255) | ya |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `reviewed_by` | bigint(20) unsigned | ya |  | MUL |
| `reviewed_at` | datetime | ya |  |  |
| `review_note` | varchar(500) | ya |  |  |
| `payment_id` | bigint(20) unsigned | ya |  | UNI |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `assignment_id` → `collection_assignments.id` (on delete restrict); `billing_id` → `billings.id` (on delete restrict); `collector_user_id` → `users.id` (on delete restrict); `destination_account_id` → `company_bank_accounts.id` (on delete restrict); `payment_id` → `payments.id` (on delete set null); `reviewed_by` → `users.id` (on delete set null); `visit_id` → `collection_visits.id` (on delete set null)

**Index:** `collection_receipts_assignment_id_foreign` (assignment_id); `collection_receipts_billing_id_status_index` (billing_id,status); `collection_receipts_collector_user_id_foreign` (collector_user_id); `collection_receipts_destination_account_id_foreign` (destination_account_id); UNIQUE `collection_receipts_payment_id_unique` (payment_id); `collection_receipts_reviewed_by_foreign` (reviewed_by); `collection_receipts_status_created_at_index` (status,created_at); `collection_receipts_visit_id_foreign` (visit_id)

### collection_collector_targets

Target khusus / snapshot target petugas & tim per periode.

Model: `App\Models\CollectorTarget`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `billing_period_id` | bigint(20) unsigned |  |  | MUL |
| `user_id` | bigint(20) unsigned | ya |  | MUL |
| `team_id` | bigint(20) unsigned | ya |  | MUL |
| `target_1` | decimal(5,2) |  |  |  |
| `target_2` | decimal(5,2) |  |  |  |
| `is_custom` | tinyint(1) |  | `0` |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `billing_period_id` → `billing_periods.id` (on delete restrict); `created_by` → `users.id` (on delete set null); `team_id` → `collection_teams.id` (on delete restrict); `updated_by` → `users.id` (on delete set null); `user_id` → `users.id` (on delete restrict)

**Index:** `collection_collector_targets_created_by_foreign` (created_by); `collection_collector_targets_team_id_foreign` (team_id); `collection_collector_targets_updated_by_foreign` (updated_by); `collection_collector_targets_user_id_foreign` (user_id); UNIQUE `collection_targets_scope_unique` (billing_period_id,user_id,team_id)

### collection_sync_items

Transaksi offline dari aplikasi petugas (idempotensi UUID, hasil & konflik).

Model: `App\Models\CollectionSyncItem`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `client_uuid` | char(36) |  |  | UNI |
| `user_id` | bigint(20) unsigned |  |  | MUL |
| `assignment_id` | bigint(20) unsigned | ya |  |  |
| `outcome` | varchar(20) |  |  |  |
| `amount` | decimal(15,2) | ya |  |  |
| `payload` | longtext |  |  |  |
| `proof_path` | varchar(255) | ya |  |  |
| `device_recorded_at` | datetime |  |  |  |
| `received_at` | datetime |  |  |  |
| `status` | varchar(20) |  |  | MUL |
| `conflict_code` | varchar(40) | ya |  |  |
| `message` | varchar(500) | ya |  |  |
| `visit_id` | bigint(20) unsigned | ya |  | MUL |
| `app_version` | varchar(30) | ya |  |  |
| `resolution` | varchar(20) | ya |  |  |
| `resolution_note` | varchar(500) | ya |  |  |
| `resolved_by` | bigint(20) unsigned | ya |  | MUL |
| `resolved_at` | datetime | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `resolved_by` → `users.id` (on delete set null); `user_id` → `users.id` (on delete restrict); `visit_id` → `collection_visits.id` (on delete set null)

**Index:** UNIQUE `collection_sync_items_client_uuid_unique` (client_uuid); `collection_sync_items_resolved_by_foreign` (resolved_by); `collection_sync_items_status_resolved_at_index` (status,resolved_at); `collection_sync_items_user_id_created_at_index` (user_id,created_at); `collection_sync_items_visit_id_foreign` (visit_id)

### collection_sync_states

Status sinkronisasi terakhir per petugas / perangkat.

Model: `App\Models\CollectionSyncState`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `user_id` | bigint(20) unsigned |  |  | UNI |
| `last_snapshot_at` | datetime | ya |  |  |
| `last_sync_at` | datetime | ya |  |  |
| `last_success_at` | datetime | ya |  |  |
| `last_heartbeat_at` | datetime | ya |  |  |
| `pending_count` | int(10) unsigned |  | `0` |  |
| `failed_count` | int(10) unsigned |  | `0` |  |
| `display_mode` | varchar(20) | ya |  |  |
| `storage_persisted` | tinyint(1) | ya |  |  |
| `app_version` | varchar(30) | ya |  |  |
| `user_agent` | varchar(250) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `user_id` → `users.id` (on delete cascade)

**Index:** UNIQUE `collection_sync_states_user_id_unique` (user_id)

### collection_duty_sessions

Sesi "bertugas" petugas (dimulai & diakhiri petugas di APK); lokasi berkala hanya dicatat di dalam sesi ini.

Model: `App\Models\CollectionDutySession`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `client_uuid` | char(36) |  |  | UNI |
| `user_id` | bigint(20) unsigned |  |  | MUL |
| `started_at` | datetime |  |  |  |
| `ended_at` | datetime | ya |  |  |
| `end_reason` | varchar(20) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `user_id` → `users.id` (on delete cascade)

**Index:** UNIQUE `collection_duty_sessions_client_uuid_unique` (client_uuid); `collection_duty_sessions_user_id_started_at_index` (user_id,started_at)

### collection_locations

Titik lokasi berkala petugas saat bertugas (idempotent per UUID); dihapus otomatis setelah masa simpan (bawaan 90 hari).

Model: `App\Models\CollectionLocation`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `client_uuid` | char(36) |  |  | UNI |
| `user_id` | bigint(20) unsigned |  |  | MUL |
| `duty_session_id` | bigint(20) unsigned | ya |  | MUL |
| `latitude` | decimal(10,7) |  |  |  |
| `longitude` | decimal(10,7) |  |  |  |
| `accuracy` | int(10) unsigned | ya |  |  |
| `recorded_at` | datetime |  |  | MUL |
| `received_at` | datetime |  |  |  |

**Foreign key:** `duty_session_id` → `collection_duty_sessions.id` (on delete cascade); `user_id` → `users.id` (on delete cascade)

**Index:** UNIQUE `collection_locations_client_uuid_unique` (client_uuid); `collection_locations_duty_session_id_foreign` (duty_session_id); `collection_locations_recorded_at_index` (recorded_at); `collection_locations_user_id_recorded_at_index` (user_id,recorded_at)

## Portal pelanggan

### customer_accounts

Akun login portal pelanggan (guard customer).

Model: `App\Models\CustomerAccount`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_id` | bigint(20) unsigned |  |  | UNI |
| `password` | varchar(255) | ya |  |  |
| `status` | varchar(20) |  | `invited` | MUL |
| `request_phone` | varchar(30) | ya |  |  |
| `requested_at` | timestamp | ya |  |  |
| `approved_by` | bigint(20) unsigned | ya |  | MUL |
| `approved_at` | timestamp | ya |  |  |
| `invited_by` | bigint(20) unsigned | ya |  | MUL |
| `invited_at` | timestamp | ya |  |  |
| `activated_at` | timestamp | ya |  |  |
| `password_changed_at` | timestamp | ya |  |  |
| `last_login_at` | timestamp | ya |  |  |
| `last_login_ip` | varchar(45) | ya |  |  |
| `disabled_reason` | varchar(255) | ya |  |  |
| `disabled_by` | bigint(20) unsigned | ya |  | MUL |
| `disabled_at` | timestamp | ya |  |  |
| `remember_token` | varchar(100) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `approved_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete cascade); `disabled_by` → `users.id` (on delete set null); `invited_by` → `users.id` (on delete set null)

**Index:** `customer_accounts_approved_by_foreign` (approved_by); UNIQUE `customer_accounts_customer_id_unique` (customer_id); `customer_accounts_disabled_by_foreign` (disabled_by); `customer_accounts_invited_by_foreign` (invited_by); `customer_accounts_status_index` (status)

### customer_account_tokens

Token API portal pelanggan.

Model: `App\Models\CustomerAccountToken`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_account_id` | bigint(20) unsigned |  |  | MUL |
| `type` | varchar(20) |  |  |  |
| `token_hash` | varchar(64) |  |  | UNI |
| `name` | varchar(100) | ya |  |  |
| `expires_at` | timestamp |  | `current_timestamp()` | on update current_timestamp() |
| `used_at` | timestamp | ya |  |  |
| `last_used_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `customer_account_id` → `customer_accounts.id` (on delete cascade)

**Index:** `customer_account_tokens_customer_account_id_type_index` (customer_account_id,type); UNIQUE `customer_account_tokens_token_hash_unique` (token_hash)

### customer_change_requests

Permintaan ubah data pelanggan dari portal (disetujui admin).

Model: `App\Models\CustomerChangeRequest`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `customer_account_id` | bigint(20) unsigned | ya |  | MUL |
| `old_values` | longtext |  |  |  |
| `new_values` | longtext |  |  |  |
| `reason` | varchar(255) | ya |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `review_note` | varchar(255) | ya |  |  |
| `reviewed_by` | bigint(20) unsigned | ya |  | MUL |
| `reviewed_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `customer_account_id` → `customer_accounts.id` (on delete set null); `customer_id` → `customers.id` (on delete cascade); `reviewed_by` → `users.id` (on delete set null)

**Index:** `customer_change_requests_customer_account_id_foreign` (customer_account_id); `customer_change_requests_customer_id_status_index` (customer_id,status); `customer_change_requests_reviewed_by_foreign` (reviewed_by); `customer_change_requests_status_created_at_index` (status,created_at)

## Jaringan MikroTik

### network_routers

Router MikroTik (kredensial terenkripsi).

Model: `App\Models\NetworkRouter` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `name` | varchar(100) |  |  |  |
| `host` | varchar(255) |  |  |  |
| `port` | int(10) unsigned |  | `8728` |  |
| `use_ssl` | tinyint(1) |  | `0` |  |
| `username` | varchar(100) |  |  |  |
| `password` | text |  |  |  |
| `timeout` | smallint(5) unsigned |  | `10` |  |
| `isolation_profile` | varchar(100) | ya |  |  |
| `location` | varchar(255) | ya |  |  |
| `notes` | text | ya |  |  |
| `is_active` | tinyint(1) |  | `1` |  |
| `identity` | varchar(255) | ya |  |  |
| `routeros_version` | varchar(50) | ya |  |  |
| `last_status` | varchar(20) |  | `unknown` |  |
| `last_seen_at` | timestamp | ya |  |  |
| `last_checked_at` | timestamp | ya |  |  |
| `last_error` | varchar(500) | ya |  |  |
| `health` | longtext | ya |  |  |
| `active_sessions` | int(10) unsigned | ya |  |  |
| `last_synced_at` | timestamp | ya |  |  |
| `offline_alerted_at` | timestamp | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** `network_routers_created_by_foreign` (created_by); `network_routers_updated_by_foreign` (updated_by)

### network_actions

Tindakan suspend / restore (persetujuan, antrian, verifikasi router).

Model: `App\Models\NetworkAction`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `uuid` | char(36) |  |  | UNI |
| `customer_service_id` | bigint(20) unsigned |  |  | MUL |
| `network_router_id` | bigint(20) unsigned | ya |  | MUL |
| `pppoe_username` | varchar(100) | ya |  |  |
| `type` | varchar(20) |  |  |  |
| `method` | varchar(20) | ya |  |  |
| `status` | varchar(20) |  |  | MUL |
| `source` | varchar(30) |  | `manual` |  |
| `reason` | text | ya |  |  |
| `billing_snapshot` | longtext | ya |  |  |
| `requested_by` | bigint(20) unsigned | ya |  | MUL |
| `approved_by` | bigint(20) unsigned | ya |  | MUL |
| `approved_at` | timestamp | ya |  |  |
| `cancelled_by` | bigint(20) unsigned | ya |  | MUL |
| `retry_of_id` | bigint(20) unsigned | ya |  | MUL |
| `attempts` | tinyint(3) unsigned |  | `0` |  |
| `next_attempt_at` | timestamp | ya |  |  |
| `started_at` | timestamp | ya |  |  |
| `finished_at` | timestamp | ya |  |  |
| `verified_at` | timestamp | ya |  |  |
| `before_state` | longtext | ya |  |  |
| `after_state` | longtext | ya |  |  |
| `error` | varchar(1000) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `approved_by` → `users.id` (on delete set null); `cancelled_by` → `users.id` (on delete set null); `customer_service_id` → `customer_services.id` (on delete cascade); `network_router_id` → `network_routers.id` (on delete set null); `requested_by` → `users.id` (on delete set null); `retry_of_id` → `network_actions.id` (on delete set null)

**Index:** `network_actions_approved_by_foreign` (approved_by); `network_actions_cancelled_by_foreign` (cancelled_by); `network_actions_customer_service_id_status_index` (customer_service_id,status); `network_actions_network_router_id_foreign` (network_router_id); `network_actions_requested_by_foreign` (requested_by); `network_actions_retry_of_id_foreign` (retry_of_id); `network_actions_status_updated_at_index` (status,updated_at); UNIQUE `network_actions_uuid_unique` (uuid)

### network_action_logs

Log langkah eksekusi tindakan jaringan.

Model: `App\Models\NetworkActionLog`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `network_action_id` | bigint(20) unsigned |  |  | MUL |
| `step` | varchar(30) |  |  |  |
| `level` | varchar(10) |  | `info` |  |
| `message` | varchar(1000) |  |  |  |
| `context` | longtext | ya |  |  |
| `created_at` | timestamp | ya |  |  |

**Foreign key:** `network_action_id` → `network_actions.id` (on delete cascade)

**Index:** `network_action_logs_network_action_id_foreign` (network_action_id)

### network_sync_logs

Log sinkronisasi PPPoE secret (dipangkas model:prune).

Model: `App\Models\NetworkSyncLog`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `network_router_id` | bigint(20) unsigned |  |  | MUL |
| `type` | varchar(20) |  |  |  |
| `status` | varchar(20) |  |  |  |
| `started_at` | timestamp | ya |  |  |
| `finished_at` | timestamp | ya |  |  |
| `secrets_count` | int(10) unsigned | ya |  |  |
| `active_count` | int(10) unsigned | ya |  |  |
| `matched_count` | int(10) unsigned | ya |  |  |
| `unmatched_secrets_count` | int(10) unsigned | ya |  |  |
| `missing_secrets_count` | int(10) unsigned | ya |  |  |
| `details` | longtext | ya |  |  |
| `error` | varchar(1000) | ya |  |  |
| `triggered_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |

**Foreign key:** `network_router_id` → `network_routers.id` (on delete cascade); `triggered_by` → `users.id` (on delete set null)

**Index:** `network_sync_logs_network_router_id_type_id_index` (network_router_id,type,id); `network_sync_logs_triggered_by_foreign` (triggered_by)

### network_monitor_events

Riwayat gangguan client (PPPoE / dedicated, priority high di details) / router / area; dipangkas 90 hari setelah selesai.

Model: `App\Models\NetworkMonitorEvent`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `kind` | varchar(10) |  |  | MUL |
| `network_router_id` | bigint(20) unsigned | ya |  | MUL |
| `customer_service_id` | bigint(20) unsigned | ya |  | MUL |
| `pppoe_username` | varchar(255) | ya |  |  |
| `group_type` | varchar(10) | ya |  |  |
| `group_key` | varchar(255) | ya |  |  |
| `label` | varchar(255) | ya |  |  |
| `started_at` | timestamp |  | `current_timestamp()` | on update current_timestamp() |
| `ended_at` | timestamp | ya |  |  |
| `duration_seconds` | int(10) unsigned | ya |  |  |
| `end_reason` | varchar(20) | ya |  |  |
| `details` | longtext | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  | MUL |

**Foreign key:** `customer_service_id` → `customer_services.id` (on delete set null); `network_router_id` → `network_routers.id` (on delete set null)

**Index:** `network_monitor_events_customer_service_id_foreign` (customer_service_id); `network_monitor_events_kind_ended_at_index` (kind,ended_at); `network_monitor_events_kind_group_type_group_key_ended_at_index` (kind,group_type,group_key,ended_at); `network_monitor_events_network_router_id_foreign` (network_router_id); `network_monitor_events_updated_at_index` (updated_at)

### revenue_shares

Revenue share / cashback pelanggan mitra per tagihan lunas (terpisah dari invoice), dicairkan admin.

Model: `App\Models\RevenueShare`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `number` | varchar(40) |  |  | UNI |
| `customer_id` | bigint(20) unsigned |  |  | MUL |
| `customer_service_id` | bigint(20) unsigned |  |  | MUL |
| `billing_id` | bigint(20) unsigned |  |  | MUL |
| `customer_name` | varchar(255) |  |  |  |
| `service_number` | varchar(50) |  |  |  |
| `invoice_number` | varchar(50) |  |  |  |
| `period_start` | date | ya |  |  |
| `period_end` | date | ya |  |  |
| `billing_total` | decimal(15,2) |  |  |  |
| `amount` | decimal(15,2) |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `payout_date` | date |  |  |  |
| `paid_at` | timestamp | ya |  |  |
| `paid_by` | bigint(20) unsigned | ya |  | MUL |
| `payout_method` | varchar(30) | ya |  |  |
| `payout_reference` | varchar(100) | ya |  |  |
| `notes` | text | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  | MUL |
| `source_account_id` | bigint(20) unsigned | ya |  | MUL |
| `source_cash_id` | bigint(20) unsigned | ya |  | MUL |
| `recipient_bank` | varchar(100) | ya |  |  |
| `recipient_account_number` | varchar(50) | ya |  |  |
| `recipient_account_name` | varchar(150) | ya |  |  |
| `proof_path` | varchar(255) | ya |  |  |
| `cancelled_at` | timestamp | ya |  |  |
| `cancelled_by` | bigint(20) unsigned | ya |  | MUL |
| `cancel_reason` | varchar(500) | ya |  |  |
| `payout_recorded_at` | timestamp | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete restrict); `cancelled_by` → `users.id` (on delete set null); `created_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete restrict); `customer_service_id` → `customer_services.id` (on delete restrict); `paid_by` → `users.id` (on delete set null); `source_account_id` → `company_bank_accounts.id` (on delete restrict); `source_cash_id` → `cash_accounts.id` (on delete restrict); `updated_by` → `users.id` (on delete set null)

**Index:** `revenue_shares_billing_id_idx` (billing_id); `revenue_shares_cancelled_by_foreign` (cancelled_by); `revenue_shares_created_by_foreign` (created_by); `revenue_shares_customer_id_status_index` (customer_id,status); `revenue_shares_customer_service_id_foreign` (customer_service_id); UNIQUE `revenue_shares_number_unique` (number); `revenue_shares_paid_by_foreign` (paid_by); `revenue_shares_source_account_id_foreign` (source_account_id); `revenue_shares_source_cash_id_foreign` (source_cash_id); `revenue_shares_status_payout_date_index` (status,payout_date); `revenue_shares_updated_at_idx` (updated_at); `revenue_shares_updated_by_foreign` (updated_by)

### mitra_bandwidth_changes

Riwayat bandwidth & harga internet per Mbps mitra reseller per tanggal berlaku (dasar hitung cashback prorata upgrade).

Model: `App\Models\MitraBandwidthChange`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_service_id` | bigint(20) unsigned |  |  | MUL |
| `effective_date` | date |  |  |  |
| `bandwidth_down` | int(10) unsigned |  |  |  |
| `bandwidth_up` | int(10) unsigned | ya |  |  |
| `price_per_mbps` | decimal(15,2) |  |  |  |
| `notes` | varchar(255) | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `customer_service_id` → `customer_services.id` (on delete cascade)

**Index:** `mitra_bandwidth_changes_created_by_foreign` (created_by); UNIQUE `mitra_bw_service_date_unique` (customer_service_id,effective_date)

### mitra_invoice_takedowns

Permintaan take down (pembatalan) invoice mitra satu bulan yang belum dibayar; disetujui / ditolak pemegang mitras.invoices.takedown (superadmin / owner).

Model: `App\Models\MitraInvoiceTakedown`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `customer_service_id` | bigint(20) unsigned |  |  | MUL |
| `billing_period_id` | bigint(20) unsigned |  |  | MUL |
| `billing_ids` | longtext |  |  |  |
| `invoice_numbers` | varchar(255) |  |  |  |
| `total_amount` | decimal(15,2) |  |  |  |
| `reason` | varchar(500) |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `requested_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_at` | timestamp | ya |  |  |
| `decision_note` | varchar(500) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `billing_period_id` → `billing_periods.id` (on delete cascade); `customer_service_id` → `customer_services.id` (on delete cascade); `decided_by` → `users.id` (on delete set null); `requested_by` → `users.id` (on delete set null)

**Index:** `mitra_invoice_takedowns_billing_period_id_foreign` (billing_period_id); `mitra_invoice_takedowns_customer_service_id_foreign` (customer_service_id); `mitra_invoice_takedowns_decided_by_foreign` (decided_by); `mitra_invoice_takedowns_requested_by_foreign` (requested_by); `mitra_invoice_takedowns_status_created_at_index` (status,created_at)

### mitra_payment_confirmations

Konfirmasi pembayaran manual dari portal mitra: bukti transfer, bank asal, rekening tujuan, nominal, tanggal; diputuskan pemegang payments.create (diterima → payment_id).

Model: `App\Models\MitraPaymentConfirmation`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `billing_id` | bigint(20) unsigned |  |  | MUL |
| `customer_service_id` | bigint(20) unsigned |  |  | MUL |
| `amount` | decimal(15,2) |  |  |  |
| `transfer_date` | date |  |  |  |
| `sender_bank` | varchar(20) |  |  |  |
| `sender_bank_name` | varchar(100) | ya |  |  |
| `sender_account_number` | varchar(50) | ya |  |  |
| `sender_account_name` | varchar(100) | ya |  |  |
| `destination_account_id` | bigint(20) unsigned | ya |  | MUL |
| `reference_number` | varchar(100) | ya |  |  |
| `notes` | text | ya |  |  |
| `proof_path` | varchar(255) |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `submitted_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_by` | bigint(20) unsigned | ya |  | MUL |
| `decided_at` | timestamp | ya |  |  |
| `decision_note` | varchar(500) | ya |  |  |
| `payment_id` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete cascade); `customer_service_id` → `customer_services.id` (on delete cascade); `decided_by` → `users.id` (on delete set null); `destination_account_id` → `company_bank_accounts.id` (on delete set null); `payment_id` → `payments.id` (on delete set null); `submitted_by` → `users.id` (on delete set null)

**Index:** `mitra_payment_confirmations_billing_id_status_index` (billing_id,status); `mitra_payment_confirmations_customer_service_id_foreign` (customer_service_id); `mitra_payment_confirmations_decided_by_foreign` (decided_by); `mitra_payment_confirmations_destination_account_id_foreign` (destination_account_id); `mitra_payment_confirmations_payment_id_foreign` (payment_id); `mitra_payment_confirmations_status_index` (status); `mitra_payment_confirmations_submitted_by_foreign` (submitted_by)

## Notifikasi, konfigurasi & audit

### notification_logs

Antrian & riwayat WhatsApp / Telegram (pending/sending/sent/failed).

Model: `App\Models\NotificationLog`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `channel` | varchar(20) |  |  | MUL |
| `type` | varchar(50) |  |  |  |
| `recipient` | varchar(100) |  |  |  |
| `recipient_name` | varchar(255) | ya |  |  |
| `message` | text |  |  |  |
| `status` | varchar(20) |  | `pending` | MUL |
| `attempts` | tinyint(3) unsigned |  | `0` |  |
| `last_error` | text | ya |  |  |
| `driver` | varchar(30) | ya |  |  |
| `provider_message_id` | varchar(255) | ya |  |  |
| `sent_at` | timestamp | ya |  |  |
| `dedupe_key` | varchar(150) | ya |  | UNI |
| `customer_id` | bigint(20) unsigned | ya |  | MUL |
| `billing_id` | bigint(20) unsigned | ya |  | MUL |
| `payment_id` | bigint(20) unsigned | ya |  | MUL |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `billing_id` → `billings.id` (on delete set null); `created_by` → `users.id` (on delete set null); `customer_id` → `customers.id` (on delete set null); `payment_id` → `payments.id` (on delete set null)

**Index:** `notification_logs_billing_id_foreign` (billing_id); `notification_logs_channel_type_index` (channel,type); `notification_logs_created_by_foreign` (created_by); `notification_logs_customer_id_foreign` (customer_id); UNIQUE `notification_logs_dedupe_key_unique` (dedupe_key); `notification_logs_payment_id_foreign` (payment_id); `notification_logs_status_created_at_index` (status,created_at)

### user_notifications

Notification Center: notifikasi in-app per user (kategori approval/comment/mention/activity/system, status baca & arsip, status approval disinkronkan dari objek sumber). Lihat NOTIFICATION_CENTER.md.

Model: `App\Models\UserNotification`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `user_id` | bigint(20) unsigned |  |  | MUL |
| `category` | varchar(20) |  |  |  |
| `type` | varchar(60) |  |  |  |
| `module` | varchar(30) |  |  |  |
| `priority` | varchar(10) |  | `normal` |  |
| `title` | varchar(160) |  |  |  |
| `body` | text | ya |  |  |
| `reference` | varchar(80) | ya |  | MUL |
| `url` | varchar(500) | ya |  |  |
| `subject_type` | varchar(255) | ya |  | MUL |
| `subject_id` | bigint(20) unsigned | ya |  |  |
| `approval_status` | varchar(20) | ya |  |  |
| `action_permission` | varchar(60) | ya |  |  |
| `actor_id` | bigint(20) unsigned | ya |  | MUL |
| `actor_name` | varchar(120) | ya |  |  |
| `dedupe_key` | varchar(150) | ya |  |  |
| `read_at` | timestamp | ya |  |  |
| `archived_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `actor_id` → `users.id` (on delete set null); `user_id` → `users.id` (on delete cascade)

**Index:** `user_notifications_actor_id_foreign` (actor_id); `user_notifications_reference_index` (reference); `user_notifications_subject_type_subject_id_index` (subject_type,subject_id); `user_notifications_user_id_archived_at_read_at_index` (user_id,archived_at,read_at); `user_notifications_user_id_category_created_at_index` (user_id,category,created_at); `user_notifications_user_id_created_at_index` (user_id,created_at); UNIQUE `user_notifications_user_id_dedupe_key_unique` (user_id,dedupe_key)

### comments

Diskusi: komentar polymorphic pada tagihan/pembayaran/setoran/penugasan/kunjungan (soft delete oleh penulis). Lihat NOTIFICATION_CENTER.md bagian 13.

Model: `App\Models\Comment` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `commentable_type` | varchar(255) |  |  | MUL |
| `commentable_id` | bigint(20) unsigned |  |  |  |
| `user_id` | bigint(20) unsigned |  |  | MUL |
| `body` | text |  |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `user_id` → `users.id` (on delete cascade)

**Index:** `comments_commentable_type_commentable_id_created_at_index` (commentable_type,commentable_id,created_at); `comments_commentable_type_commentable_id_index` (commentable_type,commentable_id); `comments_user_id_foreign` (user_id)

### comment_mentions

User yang di-mention (@nama) di sebuah komentar; hanya user yang berhak melihat objeknya.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `comment_id` | bigint(20) unsigned |  |  | MUL |
| `user_id` | bigint(20) unsigned |  |  | MUL |
| `created_at` | timestamp | ya |  |  |

**Foreign key:** `comment_id` → `comments.id` (on delete cascade); `user_id` → `users.id` (on delete cascade)

**Index:** UNIQUE `comment_mentions_comment_id_user_id_unique` (comment_id,user_id); `comment_mentions_user_id_index` (user_id)

### chat_conversations

Chat privat 1-on-1: pasangan user unik (user_one_id < user_two_id). Hanya dua peserta yang bisa membaca.

Model: `App\Models\ChatConversation`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `user_one_id` | bigint(20) unsigned |  |  | MUL |
| `user_two_id` | bigint(20) unsigned |  |  | MUL |
| `last_message_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `user_one_id` → `users.id` (on delete cascade); `user_two_id` → `users.id` (on delete cascade)

**Index:** UNIQUE `chat_conversations_user_one_id_user_two_id_unique` (user_one_id,user_two_id); `chat_conversations_user_two_id_index` (user_two_id)

### chat_messages

Isi pesan chat privat, TERENKRIPSI (cast encrypted, APP_KEY), dan/atau satu gambar ≤ 250 KB atau pesan suara terenkripsi di disk privat; reply_to_id (balasan), ref_type/ref_id (data yang dibahas) + read_at. Tidak dicatat di audit log.

Model: `App\Models\ChatMessage`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `conversation_id` | bigint(20) unsigned |  |  | MUL |
| `sender_id` | bigint(20) unsigned |  |  | MUL |
| `reply_to_id` | bigint(20) unsigned | ya |  | MUL |
| `ref_type` | varchar(20) | ya |  | MUL |
| `ref_id` | bigint(20) unsigned | ya |  |  |
| `body` | text | ya |  |  |
| `image_path` | varchar(255) | ya |  |  |
| `image_size` | int(10) unsigned | ya |  |  |
| `image_width` | smallint(5) unsigned | ya |  |  |
| `image_height` | smallint(5) unsigned | ya |  |  |
| `voice_path` | varchar(255) | ya |  |  |
| `voice_mime` | varchar(20) | ya |  |  |
| `voice_size` | int(10) unsigned | ya |  |  |
| `voice_duration` | smallint(5) unsigned | ya |  |  |
| `read_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `conversation_id` → `chat_conversations.id` (on delete cascade); `reply_to_id` → `chat_messages.id` (on delete set null); `sender_id` → `users.id` (on delete cascade)

**Index:** `chat_messages_conversation_id_id_index` (conversation_id,id); `chat_messages_conversation_id_sender_id_read_at_index` (conversation_id,sender_id,read_at); `chat_messages_ref_type_ref_id_index` (ref_type,ref_id); `chat_messages_reply_to_id_foreign` (reply_to_id); `chat_messages_sender_id_foreign` (sender_id)

### configurations

Konfigurasi aplikasi key-value (perusahaan, billing, notifikasi, target, prorata).

Model: `App\Models\Configuration`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `key` | varchar(255) |  |  | UNI |
| `value` | text | ya |  |  |
| `type` | varchar(255) |  | `string` |  |
| `group` | varchar(255) |  | `general` |  |
| `description` | varchar(255) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Index:** UNIQUE `configurations_key_unique` (key)

### audit_logs

Audit trail (hanya tambah; trigger DB menolak update/delete).

Model: `App\Models\AuditLog` · Trigger: `audit_logs_no_update` (BEFORE UPDATE), `audit_logs_no_delete` (BEFORE DELETE)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `user_id` | bigint(20) unsigned | ya |  | MUL |
| `user_name` | varchar(255) | ya |  |  |
| `actor_type` | varchar(20) |  | `user` |  |
| `event` | varchar(60) |  |  | MUL |
| `module` | varchar(40) |  |  | MUL |
| `description` | varchar(255) | ya |  |  |
| `auditable_type` | varchar(255) | ya |  | MUL |
| `auditable_id` | bigint(20) unsigned | ya |  |  |
| `old_values` | longtext | ya |  |  |
| `new_values` | longtext | ya |  |  |
| `meta` | longtext | ya |  |  |
| `ip_address` | varchar(45) | ya |  |  |
| `user_agent` | varchar(255) | ya |  |  |
| `method` | varchar(10) | ya |  |  |
| `url` | text | ya |  |  |
| `created_at` | timestamp |  | `current_timestamp()` | MUL |

**Index:** `audit_logs_auditable_type_auditable_id_index` (auditable_type,auditable_id); `audit_logs_created_at_index` (created_at); `audit_logs_event_index` (event); `audit_logs_module_created_at_index` (module,created_at); `audit_logs_user_id_created_at_index` (user_id,created_at)

### integration_settings

Koneksi API keluar diatur dari web (Gudang, WhatsApp, Telegram, Duitku), menimpa .env; satu baris per field, rahasia terenkripsi APP_KEY.

Model: `App\Models\IntegrationSetting`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `service` | varchar(40) |  |  | MUL |
| `key` | varchar(60) |  |  |  |
| `value` | text | ya |  |  |
| `is_secret` | tinyint(1) |  | `0` |  |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `updated_by` → `users.id` (on delete set null)

**Index:** UNIQUE `integration_settings_service_key_unique` (service,key); `integration_settings_updated_by_foreign` (updated_by)

### api_clients

Klien API per project (web teknisi, web finance): hash SHA-256 API key, permission, whitelist IP, terakhir dipakai.

Model: `App\Models\ApiClient`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `code` | varchar(40) |  |  | UNI |
| `name` | varchar(100) |  |  |  |
| `description` | varchar(255) | ya |  |  |
| `key_prefix` | varchar(16) |  |  |  |
| `key_hash` | char(64) |  |  | UNI |
| `permissions` | longtext |  |  |  |
| `allowed_ips` | longtext | ya |  |  |
| `is_active` | tinyint(1) |  | `1` |  |
| `last_used_at` | timestamp | ya |  |  |
| `last_used_ip` | varchar(45) | ya |  |  |
| `key_rotated_at` | timestamp | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** UNIQUE `api_clients_code_unique` (code); `api_clients_created_by_foreign` (created_by); UNIQUE `api_clients_key_hash_unique` (key_hash); `api_clients_updated_by_foreign` (updated_by)

## Landing page

### landing_settings

Pengaturan landing (WA admin/sales, hero, profil, SEO).

Model: `Landing\Models\Setting`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `key` | varchar(100) |  |  | UNI |
| `value` | text | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Index:** UNIQUE `landing_settings_key_unique` (key)

### landing_banners

Slider / banner.

Model: `Landing\Models\Banner`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `title` | varchar(150) |  |  |  |
| `subtitle` | varchar(300) | ya |  |  |
| `image` | varchar(255) |  |  |  |
| `button_label` | varchar(50) | ya |  |  |
| `button_url` | varchar(500) | ya |  |  |
| `sort_order` | int(10) unsigned |  | `0` |  |
| `is_active` | tinyint(1) |  | `1` | MUL |
| `starts_at` | datetime | ya |  |  |
| `ends_at` | datetime | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** `landing_banners_created_by_foreign` (created_by); `landing_banners_is_active_sort_order_index` (is_active,sort_order); `landing_banners_updated_by_foreign` (updated_by)

### landing_addon_services

Katalog layanan tambahan (CCTV, hosting, dll.).

Model: `Landing\Models\AddonService`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `name` | varchar(150) |  |  |  |
| `slug` | varchar(170) |  |  | UNI |
| `category` | varchar(100) |  |  |  |
| `summary` | varchar(300) | ya |  |  |
| `description` | text | ya |  |  |
| `image` | varchar(255) | ya |  |  |
| `contact_target` | varchar(10) |  | `admin` |  |
| `button_label` | varchar(50) | ya |  |  |
| `contact_message` | varchar(500) | ya |  |  |
| `sort_order` | int(10) unsigned |  | `0` |  |
| `is_active` | tinyint(1) |  | `1` | MUL |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** `landing_addon_services_created_by_foreign` (created_by); `landing_addon_services_is_active_sort_order_index` (is_active,sort_order); UNIQUE `landing_addon_services_slug_unique` (slug); `landing_addon_services_updated_by_foreign` (updated_by)

### landing_posts

Berita / acara / karir.

Model: `Landing\Models\Post`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `title` | varchar(200) |  |  |  |
| `slug` | varchar(220) |  |  | UNI |
| `category` | varchar(20) |  |  |  |
| `excerpt` | varchar(400) | ya |  |  |
| `body` | longtext |  |  |  |
| `image` | varchar(255) | ya |  |  |
| `status` | varchar(20) |  | `draft` | MUL |
| `published_at` | datetime | ya |  |  |
| `event_date` | date | ya |  |  |
| `event_location` | varchar(200) | ya |  |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** `landing_posts_created_by_foreign` (created_by); UNIQUE `landing_posts_slug_unique` (slug); `landing_posts_status_published_at_index` (status,published_at); `landing_posts_updated_by_foreign` (updated_by)

### landing_gallery_items

Galeri foto (soft delete = arsip).

Model: `Landing\Models\GalleryItem` · Soft delete (`deleted_at`)

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `title` | varchar(150) | ya |  |  |
| `description` | varchar(500) | ya |  |  |
| `category` | varchar(100) |  |  |  |
| `image` | varchar(255) |  |  |  |
| `sort_order` | int(10) unsigned |  | `0` |  |
| `is_active` | tinyint(1) |  | `1` | MUL |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** `landing_gallery_items_created_by_foreign` (created_by); `landing_gallery_items_is_active_category_sort_order_index` (is_active,category,sort_order); `landing_gallery_items_updated_by_foreign` (updated_by)

### landing_package_displays

Info pemasaran & status publikasi paket (harga tetap dari service_packages).

Model: `Landing\Models\PackageDisplay`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `service_package_id` | bigint(20) unsigned |  |  | UNI |
| `status` | varchar(20) |  | `hidden` |  |
| `slug` | varchar(170) |  |  | UNI |
| `tagline` | varchar(150) | ya |  |  |
| `badge` | varchar(40) | ya |  |  |
| `highlights` | longtext | ya |  |  |
| `facilities` | longtext | ya |  |  |
| `usage_note` | text | ya |  |  |
| `extra_info` | text | ya |  |  |
| `sort_order` | int(10) unsigned |  | `0` |  |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `service_package_id` → `service_packages.id` (on delete cascade); `updated_by` → `users.id` (on delete set null)

**Index:** `landing_package_displays_created_by_foreign` (created_by); UNIQUE `landing_package_displays_service_package_id_unique` (service_package_id); UNIQUE `landing_package_displays_slug_unique` (slug); `landing_package_displays_updated_by_foreign` (updated_by)

### landing_promos

Promo paket.

Model: `Landing\Models\Promo`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `title` | varchar(150) |  |  |  |
| `slug` | varchar(170) |  |  | UNI |
| `description` | text | ya |  |  |
| `image` | varchar(255) | ya |  |  |
| `starts_at` | datetime |  |  |  |
| `ends_at` | datetime | ya |  |  |
| `status` | varchar(20) |  | `draft` | MUL |
| `created_by` | bigint(20) unsigned | ya |  | MUL |
| `updated_by` | bigint(20) unsigned | ya |  | MUL |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `created_by` → `users.id` (on delete set null); `updated_by` → `users.id` (on delete set null)

**Index:** `landing_promos_created_by_foreign` (created_by); UNIQUE `landing_promos_slug_unique` (slug); `landing_promos_status_starts_at_index` (status,starts_at); `landing_promos_updated_by_foreign` (updated_by)

### landing_promo_package

Pivot promo ↔ paket.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `landing_promo_id` | bigint(20) unsigned |  |  | PRI |
| `service_package_id` | bigint(20) unsigned |  |  | PRI |

**Foreign key:** `landing_promo_id` → `landing_promos.id` (on delete cascade); `service_package_id` → `service_packages.id` (on delete cascade)

**Index:** `landing_promo_package_service_package_id_foreign` (service_package_id)

## User & hak akses

### user_themes

Tema tampilan pilihan pengguna (JSON); tidak ada baris = tampilan bawaan.

Model: `App\Models\UserTheme`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `user_id` | bigint(20) unsigned |  |  | PRI |
| `settings` | longtext |  |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Foreign key:** `user_id` → `users.id` (on delete cascade)

### users

User Billing (salinan user Gudang: master_user_id, role Gudang, status).

Model: `App\Models\User`

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `name` | varchar(255) |  |  |  |
| `email` | varchar(255) |  |  | UNI |
| `email_verified_at` | timestamp | ya |  |  |
| `password` | varchar(255) | ya |  |  |
| `nohp` | varchar(255) | ya |  |  |
| `id_telegram` | varchar(255) | ya |  |  |
| `remember_token` | varchar(100) | ya |  |  |
| `last_login_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `master_user_id` | bigint(20) unsigned |  |  | UNI |
| `role` | varchar(255) |  | `staff` |  |
| `status` | varchar(255) |  | `aktif` |  |
| `photo` | varchar(255) | ya |  |  |
| `alamat` | varchar(255) | ya |  |  |
| `tanggal_lahir` | date | ya |  |  |
| `last_sync_at` | timestamp | ya |  |  |
| `last_seen_at` | timestamp | ya |  |  |

**Index:** UNIQUE `users_email_unique` (email); UNIQUE `users_master_user_id_unique` (master_user_id)

### roles

Role spatie (superadmin, admin, operator, kolektif + role kustom).

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `name` | varchar(255) |  |  | MUL |
| `guard_name` | varchar(255) |  |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Index:** UNIQUE `roles_name_guard_name_unique` (name,guard_name)

### permissions

Permission spatie (daftar resmi di App\Support\Permissions).

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `name` | varchar(255) |  |  | MUL |
| `guard_name` | varchar(255) |  |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

**Index:** UNIQUE `permissions_name_guard_name_unique` (name,guard_name)

### role_has_permissions

Pivot role ↔ permission.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `permission_id` | bigint(20) unsigned |  |  | PRI |
| `role_id` | bigint(20) unsigned |  |  | PRI |

**Foreign key:** `permission_id` → `permissions.id` (on delete cascade); `role_id` → `roles.id` (on delete cascade)

**Index:** `role_has_permissions_role_id_foreign` (role_id)

### model_has_roles

Pivot user ↔ role.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `role_id` | bigint(20) unsigned |  |  | PRI |
| `model_type` | varchar(255) |  |  | PRI |
| `model_id` | bigint(20) unsigned |  |  | PRI |

**Foreign key:** `role_id` → `roles.id` (on delete cascade)

**Index:** `model_has_roles_model_id_model_type_index` (model_id,model_type)

### model_has_permissions

Pivot user ↔ permission langsung (tidak dipakai aplikasi; permission diberikan lewat role).

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `permission_id` | bigint(20) unsigned |  |  | PRI |
| `model_type` | varchar(255) |  |  | PRI |
| `model_id` | bigint(20) unsigned |  |  | PRI |

**Foreign key:** `permission_id` → `permissions.id` (on delete cascade)

**Index:** `model_has_permissions_model_id_model_type_index` (model_id,model_type)

### password_reset_tokens

Bawaan Laravel (fitur reset password lokal dinonaktifkan; login via Gudang).

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `email` | varchar(255) |  |  | PRI |
| `token` | varchar(255) |  |  |  |
| `created_at` | timestamp | ya |  |  |

## Infrastruktur Laravel

### sessions

Session web (SESSION_DRIVER=database).

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | varchar(255) |  |  | PRI |
| `user_id` | bigint(20) unsigned | ya |  | MUL |
| `ip_address` | varchar(45) | ya |  |  |
| `user_agent` | text | ya |  |  |
| `payload` | longtext |  |  |  |
| `last_activity` | int(11) |  |  | MUL |

**Index:** `sessions_last_activity_index` (last_activity); `sessions_user_id_index` (user_id)

### cache

Cache database (CACHE_STORE=database).

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `key` | varchar(255) |  |  | PRI |
| `value` | mediumtext |  |  |  |
| `expiration` | int(11) |  |  | MUL |

**Index:** `cache_expiration_index` (expiration)

### cache_locks

Lock cache.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `key` | varchar(255) |  |  | PRI |
| `owner` | varchar(255) |  |  |  |
| `expiration` | int(11) |  |  | MUL |

**Index:** `cache_locks_expiration_index` (expiration)

### jobs

Antrian job (QUEUE_CONNECTION=database), mis. ExecuteNetworkAction.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `queue` | varchar(255) |  |  | MUL |
| `payload` | longtext |  |  |  |
| `attempts` | tinyint(3) unsigned |  |  |  |
| `reserved_at` | int(10) unsigned | ya |  |  |
| `available_at` | int(10) unsigned |  |  |  |
| `created_at` | int(10) unsigned |  |  |  |

**Index:** `jobs_queue_index` (queue)

### job_batches

Batch job bawaan Laravel.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | varchar(255) |  |  | PRI |
| `name` | varchar(255) |  |  |  |
| `total_jobs` | int(11) |  |  |  |
| `pending_jobs` | int(11) |  |  |  |
| `failed_jobs` | int(11) |  |  |  |
| `failed_job_ids` | longtext |  |  |  |
| `options` | mediumtext | ya |  |  |
| `cancelled_at` | int(11) | ya |  |  |
| `created_at` | int(11) |  |  |  |
| `finished_at` | int(11) | ya |  |  |

### failed_jobs

Job gagal.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PRI auto_increment |
| `uuid` | varchar(255) |  |  | UNI |
| `connection` | text |  |  |  |
| `queue` | text |  |  |  |
| `payload` | longtext |  |  |  |
| `exception` | longtext |  |  |  |
| `failed_at` | timestamp |  | `current_timestamp()` |  |

**Index:** UNIQUE `failed_jobs_uuid_unique` (uuid)

### migrations

Riwayat migration.

| Kolom | Tipe | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | int(10) unsigned |  |  | PRI auto_increment |
| `migration` | varchar(255) |  |  |  |
| `batch` | int(11) |  |  |  |

## Tabel lain

- `cash_accounts`
