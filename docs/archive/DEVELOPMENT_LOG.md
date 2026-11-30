> **Arsip.** Catatan tahap awal proyek; sebagian sudah tidak sesuai kode. Panduan terkini: [README.md](../README.md).

## 2026-07-28

11:50 WIB

Melanjutkan pengembangan UI Kit.

- Menambahkan Button Components.
- Menambahkan Select Component.
- Menambahkan Textarea Component.
- Siap digunakan pada modul Customer.

## 2026-07-28

14:32 WIB

Melanjutkan pengembangan UI Kit.

- Menambahkan Filter Component.
- Menambahkan Search Component.
- Menambahkan Table Wrapper.
- Menambahkan Action Button Group.
- Menambahkan Empty State.
- Menyiapkan fondasi halaman CRUD standar.

## 2026-07-28

16:07 WIB

### Customer Module

Selesai mengimplementasikan fitur Create Customer.

- Halaman Create selesai.
- Integrasi Form Request selesai.
- Integrasi CustomerService selesai.
- Penyimpanan database berhasil.
- Redirect ke halaman Index berhasil.

# Development Log

## Tanggal
28 Juli 2026

---

# Sprint

## Master Service Catalog (Completed)

### Target
Menyelesaikan CRUD Master Service Catalog dan memulai pengembangan Master Service Package.

---

# Service Catalog

## Database

### Perubahan

- Menghapus field `category`.
- Menggunakan Soft Delete.
- Menambahkan audit field:
  - `created_by`
  - `updated_by`

### Struktur akhir

```text
id
code
name
description
is_active
created_by
updated_by
created_at
updated_at
deleted_at
```

---

## Model

### Relasi

```text
ServiceCatalog
    hasMany(ServicePackage)
```

### Menggunakan

- SoftDeletes
- Fillable
- Cast boolean pada `is_active`

---

## Service Layer

File

```
app/Services/ServiceCatalog/ServiceCatalogService.php
```

Method yang telah dibuat

- paginate()
- create()
- update()
- delete()
- generateCode()
- getActive()

### generateCode()

Generate kode otomatis.

Format

```
CAT0001
CAT0002
CAT0003
```

### getActive()

Mengambil seluruh katalog yang aktif.

Digunakan untuk dropdown pada Master Service Package.

---

## Form Request

Selesai dibuat

- StoreServiceCatalogRequest
- UpdateServiceCatalogRequest

---

## Controller

CRUD telah selesai.

Method

- index()
- create()
- store()
- edit()
- update()
- destroy()

Semua business logic tetap berada di Service Layer.

---

## View

Selesai dibuat

- index.blade.php
- create.blade.php
- edit.blade.php

---

## Fitur

- List Data
- Pagination
- Empty State
- Create
- Edit
- Update
- Soft Delete
- Flash Message

---

# Perbaikan Component

## x-form.select

### Sebelumnya

Component hanya mendukung

```blade
:options="[]"
```

Sehingga dropdown yang berasal dari database tidak dapat digunakan.

---

### Setelah diperbaiki

Component sekarang mendukung dua mode.

#### Static Option

```blade
<x-form.select
    :options="[
        1 => 'Aktif',
        0 => 'Tidak Aktif'
    ]"/>
```

#### Dynamic Option

```blade
<x-form.select>

    @foreach(...)

        <option>...</option>

    @endforeach

</x-form.select>
```

Implementasi

```blade
@if ($slot->isNotEmpty())

    {{ $slot }}

@else

    ...

@endif
```

Dengan perubahan ini satu component dapat digunakan untuk seluruh kebutuhan dropdown pada aplikasi.

---

## x-button

### Sebelumnya

Component

```
x-button.action
```

digunakan untuk dua fungsi berbeda.

- Button Group
- Tombol Tambah Data

Hal ini menyebabkan penggunaan component menjadi tidak konsisten.

---

### Setelah diperbaiki

#### x-button.action

Digunakan sebagai wrapper Button Group.

Contoh

```blade
<x-button.action>

    <x-button.edit />

    <x-button.delete />

</x-button.action>
```

#### x-button.create

Digunakan untuk tombol Create.

Contoh

```blade
<x-button.create
    :href="route(...)">

    Tambah Data

</x-button.create>
```

Dengan demikian setiap component memiliki satu tanggung jawab yang jelas.

---

# Master Service Package

Mulai dikembangkan.

---

## Arsitektur

```text
Service Catalog
        │
        ▼
Service Package
        │
        ▼
Customer Service
        │
        ▼
Billing
```

---

## Service Layer

File

```
app/Services/ServicePackage/ServicePackageService.php
```

Method

- paginate()

Menggunakan eager loading

```php
with('catalog')
```

untuk menghindari N+1 Query.

---

## Controller

Method yang telah dibuat

- index()
- create()

---

## Create View

Halaman Create telah dibuat.

Field

- Service Catalog
- Nama Paket
- Download Speed
- Upload Speed
- Monthly Price
- Installation Fee
- Description

---

## Dropdown Service Catalog

Menggunakan

```php
ServiceCatalogService::getActive()
```

Bug ditemukan karena component select belum mendukung slot.

Bug telah diperbaiki dan dropdown sekarang dapat menampilkan seluruh Service Catalog.

---

# Keputusan Arsitektur

Diputuskan bahwa Service Package tetap menggunakan relasi

```text
service_catalog_id
```

bukan field `category`.

Sehingga struktur menjadi

```text
Service Catalog
        │
        ▼
Service Package
```

Relasi lebih sederhana dan mudah dikembangkan.

---

# Progress

## Authentication

✅ Selesai

## Dashboard

✅ Selesai

## Customer

✅ Selesai

## Service Catalog

✅ CRUD Selesai

## Service Package

🚧 Sedang dikembangkan

Progress saat ini

- Index
- Create
- Dropdown Catalog

---

# Next Sprint

## Service Package

Target berikutnya

- Store
- Validation
- Auto Generate Package Code
- Edit
- Update
- Delete
- Table Index

Setelah Service Package selesai akan dilanjutkan ke

```text
Customer
    ↓
Customer Service
    ↓
Service Connection
    ↓
Billing
```

---

# Catatan

Seluruh modul mengikuti standar arsitektur aplikasi.

- Controller tetap tipis.
- Business Logic berada pada Service Layer.
- Validasi menggunakan Form Request.
- Seluruh master data menggunakan Soft Delete.
- Kode master dibuat otomatis oleh sistem.
- Component Blade dibuat reusable agar dapat digunakan pada seluruh modul.