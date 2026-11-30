> **Arsip.** Catatan tahap awal proyek; sebagian sudah tidak sesuai kode. Panduan terkini: [README.md](../README.md).

## Customer Index

Fitur:

- Menampilkan daftar customer
- Pagination
- Badge status
- Empty state jika data kosong

# Customer Create

Flow

```text
Create Form
    ↓
StoreCustomerRequest
    ↓
CustomerController
    ↓
CustomerService
    ↓
Customer::create()
```

Menggunakan:

- Form Request
- Service Layer
- Database Transaction

## Create Customer

Alur:

Form
↓
StoreCustomerRequest
↓
CustomerService
↓
Database
↓
Redirect ke Customer Index

## Update Customer

Flow

```text
Edit Form
    ↓
UpdateCustomerRequest
    ↓
CustomerController
    ↓
CustomerService
    ↓
Customer::update()
    ↓
Redirect
```

## Delete Customer

Menggunakan Soft Delete.

Flow:

Customer List
    ↓
Confirm
    ↓
CustomerService::delete()
    ↓
Soft Delete
    ↓
Redirect