# Architecture

Authentication

Gudang
↓

Billing Login API

↓

Local User Sync

↓

Laravel Auth

## Eloquent Relationship Standard

Seluruh relasi Eloquent menggunakan foreign key dan owner key secara eksplisit.

Contoh:

```php
belongsTo(
    ServiceCatalog::class,
    'service_catalog_id',
    'id'
);

hasMany(
    ServicePackage::class,
    'service_catalog_id',
    'id'
);