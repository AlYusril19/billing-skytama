# ERD (dibuat otomatis)

> **Jangan edit manual.** Dibuat oleh `php docs/tools/gen_schema.php` dari foreign key aktual. Kolom detail: [SCHEMA.md](SCHEMA.md).
> Relasi tanpa foreign key (mis. `audit_logs.auditable_*` polimorfik, `created_by`/`updated_by` ke `users`) tidak digambar agar diagram tetap terbaca.

## Inti: pelanggan, layanan, tagihan, pembayaran

```mermaid
erDiagram
    CUSTOMERS ||--|{ CUSTOMER_SERVICES : "customer_id"
    SERVICE_PACKAGES ||--|{ CUSTOMER_SERVICES : "service_package_id"
    SERVICE_CATALOGS ||--|{ SERVICE_PACKAGES : "service_catalog_id"
    CUSTOMERS ||--|{ SERVICE_PACKAGE_CHANGES : "customer_id"
    CUSTOMER_SERVICES ||--|{ SERVICE_PACKAGE_CHANGES : "customer_service_id"
    SERVICE_PACKAGES ||--o{ SERVICE_PACKAGE_CHANGES : "from_package_id"
    SERVICE_PACKAGES ||--o{ SERVICE_PACKAGE_CHANGES : "to_package_id"
    BILLING_PERIODS ||--|{ BILLINGS : "billing_period_id"
    CUSTOMERS ||--|{ BILLINGS : "customer_id"
    CUSTOMER_SERVICES ||--|{ BILLINGS : "customer_service_id"
    BILLINGS ||--|{ PAYMENTS : "billing_id"
    CASHIER_RECEIPTS ||--o{ PAYMENTS : "cashier_receipt_id"
    ONLINE_PAYMENTS ||--o{ PAYMENTS : "online_payment_id"
    BILLINGS ||--|{ BILLING_TAKEDOWN_REQUESTS : "billing_id"
    CUSTOMERS ||--o{ BILLING_TAKEDOWN_REQUESTS : "customer_id"
    BILLINGS ||--o{ PAYMENT_CANCELLATIONS : "billing_id"
    CUSTOMERS ||--o{ PAYMENT_CANCELLATIONS : "customer_id"
    CUSTOMERS ||--o{ CANCELLED_TRANSACTIONS : "customer_id"
    PAYMENT_CANCELLATIONS ||--|{ CANCELLED_TRANSACTIONS : "payment_cancellation_id"
    BILLINGS ||--o{ ONLINE_PAYMENTS : "billing_id"
    CUSTOMERS ||--o{ ONLINE_PAYMENTS : "customer_id"
    CUSTOMER_SERVICES ||--o{ ONLINE_PAYMENTS : "customer_service_id"
    PAYMENTS ||--o{ ONLINE_PAYMENTS : "payment_id"
    BILLINGS ||--o{ CUSTOMER_DEPOSITS : "billing_id"
    CUSTOMERS ||--|{ CUSTOMER_DEPOSITS : "customer_id"
    CUSTOMER_SERVICES ||--o{ CUSTOMER_DEPOSITS : "customer_service_id"
    ONLINE_PAYMENTS ||--o{ CUSTOMER_DEPOSITS : "online_payment_id"
    PAYMENTS ||--o{ CUSTOMER_DEPOSITS : "payment_id"
    BILLINGS ||--|{ DEPOSIT_ALLOCATIONS : "billing_id"
    CUSTOMER_DEPOSITS ||--|{ DEPOSIT_ALLOCATIONS : "customer_deposit_id"
    PAYMENTS ||--|{ DEPOSIT_ALLOCATIONS : "payment_id"
    CUSTOMER_DEPOSITS ||--|{ DEPOSIT_REFUNDS : "customer_deposit_id"
    SERVICE_REFUNDS ||--o{ DEPOSIT_REFUNDS : "service_refund_id"
    CUSTOMERS ||--|{ SERVICE_REFUNDS : "customer_id"
    CUSTOMER_SERVICES ||--o{ SERVICE_REFUNDS : "customer_service_id"
    BILLING_PERIODS ||--|{ CUSTOMER_COMPENSATIONS : "billing_period_id"
    CUSTOMERS ||--|{ CUSTOMER_COMPENSATIONS : "customer_id"
    CUSTOMER_SERVICES ||--|{ CUSTOMER_COMPENSATIONS : "customer_service_id"
    BILLINGS ||--|{ COMPENSATION_APPLICATIONS : "billing_id"
    CUSTOMER_COMPENSATIONS ||--|{ COMPENSATION_APPLICATIONS : "customer_compensation_id"
    BILLING_PERIODS ||--|{ COLLECTION_TARGETS : "billing_period_id"
    CUSTOMER_DEPOSITS ||--o{ CASHIER_RECEIPTS : "customer_deposit_id"
    CUSTOMERS ||--|{ CASHIER_RECEIPTS : "customer_id"
    RECEIPT_REPRINT_REQUESTS ||--o{ RECEIPT_PRINTS : "reprint_request_id"
    BILLINGS ||--|{ REVENUE_SHARES : "billing_id"
    CUSTOMERS ||--|{ REVENUE_SHARES : "customer_id"
    CUSTOMER_SERVICES ||--|{ REVENUE_SHARES : "customer_service_id"
    CUSTOMER_SERVICES ||--|{ MITRA_BANDWIDTH_CHANGES : "customer_service_id"
    BILLING_PERIODS ||--|{ MITRA_INVOICE_TAKEDOWNS : "billing_period_id"
    CUSTOMER_SERVICES ||--|{ MITRA_INVOICE_TAKEDOWNS : "customer_service_id"
    BILLINGS ||--|{ MITRA_PAYMENT_CONFIRMATIONS : "billing_id"
    CUSTOMER_SERVICES ||--|{ MITRA_PAYMENT_CONFIRMATIONS : "customer_service_id"
    PAYMENTS ||--o{ MITRA_PAYMENT_CONFIRMATIONS : "payment_id"
```

## Penagihan kolektif

```mermaid
erDiagram
    COLLECTION_TEAMS ||--o{ COLLECTION_COLLECTORS : "team_id"
    USERS ||--|{ COLLECTION_COLLECTORS : "user_id"
    USERS ||--|{ COLLECTION_VILLAGE_PICS : "collector_user_id"
    BILLING_PERIODS ||--|{ COLLECTION_ASSIGNMENTS : "billing_period_id"
    USERS ||--o{ COLLECTION_ASSIGNMENTS : "collector_user_id"
    CUSTOMERS ||--|{ COLLECTION_ASSIGNMENTS : "customer_id"
    COLLECTION_TEAMS ||--o{ COLLECTION_ASSIGNMENTS : "team_id"
    COLLECTION_ASSIGNMENTS ||--|{ COLLECTION_ASSIGNMENT_BILLINGS : "assignment_id"
    BILLINGS ||--|{ COLLECTION_ASSIGNMENT_BILLINGS : "billing_id"
    COLLECTION_ASSIGNMENTS ||--|{ COLLECTION_VISITS : "assignment_id"
    USERS ||--o{ COLLECTION_VISITS : "collector_user_id"
    COLLECTION_ASSIGNMENTS ||--|{ COLLECTION_RECEIPTS : "assignment_id"
    BILLINGS ||--|{ COLLECTION_RECEIPTS : "billing_id"
    USERS ||--|{ COLLECTION_RECEIPTS : "collector_user_id"
    PAYMENTS ||--o{ COLLECTION_RECEIPTS : "payment_id"
    COLLECTION_VISITS ||--o{ COLLECTION_RECEIPTS : "visit_id"
    BILLING_PERIODS ||--|{ COLLECTION_COLLECTOR_TARGETS : "billing_period_id"
    COLLECTION_TEAMS ||--o{ COLLECTION_COLLECTOR_TARGETS : "team_id"
    USERS ||--o{ COLLECTION_COLLECTOR_TARGETS : "user_id"
    USERS ||--o{ COLLECTION_SYNC_ITEMS : "resolved_by"
    USERS ||--|{ COLLECTION_SYNC_ITEMS : "user_id"
    COLLECTION_VISITS ||--o{ COLLECTION_SYNC_ITEMS : "visit_id"
    USERS ||--|{ COLLECTION_SYNC_STATES : "user_id"
    USERS ||--|{ COLLECTION_DUTY_SESSIONS : "user_id"
    COLLECTION_DUTY_SESSIONS ||--o{ COLLECTION_LOCATIONS : "duty_session_id"
    USERS ||--|{ COLLECTION_LOCATIONS : "user_id"
    BILLING_PERIODS ||--|{ BILLINGS : "billing_period_id"
    CUSTOMERS ||--|{ BILLINGS : "customer_id"
    USERS ||--o{ CUSTOMERS : "mitra_user_id"
    BILLINGS ||--|{ PAYMENTS : "billing_id"
    USERS ||--o{ PAYMENTS : "cash_holder_id"
```

## Jaringan MikroTik

```mermaid
erDiagram
    CUSTOMER_SERVICES ||--|{ SERVICE_CONNECTIONS : "customer_service_id"
    NETWORK_MONITOR_EVENTS ||--o{ SERVICE_CONNECTIONS : "ip_down_event_id"
    NETWORK_ROUTERS ||--o{ SERVICE_CONNECTIONS : "network_router_id"
    NETWORK_MONITOR_EVENTS ||--o{ SERVICE_CONNECTIONS : "ppp_down_event_id"
    CUSTOMER_SERVICES ||--|{ NETWORK_ACTIONS : "customer_service_id"
    NETWORK_ROUTERS ||--o{ NETWORK_ACTIONS : "network_router_id"
    NETWORK_ACTIONS ||--o{ NETWORK_ACTIONS : "retry_of_id"
    NETWORK_ACTIONS ||--|{ NETWORK_ACTION_LOGS : "network_action_id"
    NETWORK_ROUTERS ||--|{ NETWORK_SYNC_LOGS : "network_router_id"
    CUSTOMER_SERVICES ||--o{ NETWORK_MONITOR_EVENTS : "customer_service_id"
    NETWORK_ROUTERS ||--o{ NETWORK_MONITOR_EVENTS : "network_router_id"
```

## Portal pelanggan

```mermaid
erDiagram
    CUSTOMERS ||--|{ CUSTOMER_ACCOUNTS : "customer_id"
    CUSTOMER_ACCOUNTS ||--|{ CUSTOMER_ACCOUNT_TOKENS : "customer_account_id"
    CUSTOMER_ACCOUNTS ||--o{ CUSTOMER_CHANGE_REQUESTS : "customer_account_id"
    CUSTOMERS ||--|{ CUSTOMER_CHANGE_REQUESTS : "customer_id"
    CUSTOMER_ACCOUNTS ||--o{ ONLINE_PAYMENTS : "customer_account_id"
    CUSTOMERS ||--o{ ONLINE_PAYMENTS : "customer_id"
```

## Landing page

```mermaid
erDiagram
    SERVICE_PACKAGES ||--|{ LANDING_PACKAGE_DISPLAYS : "service_package_id"
    LANDING_PROMOS ||--|{ LANDING_PROMO_PACKAGE : "landing_promo_id"
    SERVICE_PACKAGES ||--|{ LANDING_PROMO_PACKAGE : "service_package_id"
```
