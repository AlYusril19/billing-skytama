# Skytama Billing
# Roadmap Development

> Last Update: 28 Juli 2026

---

# Progress

| Module | Status |
|---------|:------:|
| Authentication | ✅ |
| Dashboard | ✅ |
| Customer | ✅ |
| Service Catalog | ✅ |
| Service Package | 🚧 |
| Customer Service | ⏳ |
| Service Connection | ⏳ |
| Billing | ⏳ |
| Invoice | ⏳ |
| Payment | ⏳ |
| Ticketing | ⏳ |
| Technician | ⏳ |
| Reporting | ⏳ |

---

# Phase 1
## Foundation

### Authentication

- [x] Login API Gudang
- [x] User Synchronization
- [x] Role Management
- [x] Middleware

---

### Dashboard

- [x] Dashboard Layout
- [x] Sidebar
- [x] Navbar
- [x] Component Layout

---

### Reusable Components

- [x] Card
- [x] Table
- [x] Filter
- [x] Alert
- [x] Page Header
- [x] Empty State

### Form Components

- [x] Input
- [x] Select
- [x] Textarea

### Button Components

- [x] Create
- [x] Save
- [x] Cancel
- [x] Edit
- [x] Delete
- [x] Action Group

---

# Phase 2
## Master Data

## Customer

Status

✅ Completed

Fitur

- [x] CRUD
- [x] Customer File
- [x] Customer Service
- [x] Service Connection

---

## Service Catalog

Status

✅ Completed

Fitur

- [x] CRUD
- [x] Auto Generate Code
- [x] Soft Delete
- [x] Service Layer
- [x] Form Request

---

## Service Package

Status

🚧 In Progress

Progress

- [x] Model
- [x] Migration
- [x] Relationship
- [x] Index
- [x] Create
- [x] Dropdown Catalog

Remaining

- [ ] Store
- [ ] Validation
- [ ] Auto Generate Package Code
- [ ] Edit
- [ ] Update
- [ ] Delete
- [ ] Index Table
- [ ] Search
- [ ] Filter

---

# Phase 3
## Customer Service

Status

⏳ Planned

Target

- Customer memiliki lebih dari satu layanan.
- Menghubungkan Customer dengan Service Package.

Fitur

- [ ] CRUD
- [ ] Multiple Service
- [ ] Active / Suspend
- [ ] Installation Date
- [ ] Billing Start Date

---

## Service Connection

Status

⏳ Planned

Fitur

- [ ] ONU
- [ ] OLT
- [ ] Router
- [ ] VLAN
- [ ] PPPoE
- [ ] Static IP
- [ ] MAC Address
- [ ] Location

---

# Phase 4
## Billing

Status

⏳ Planned

Fitur

- [ ] Generate Billing
- [ ] Billing Period
- [ ] Prorate
- [ ] Installation Fee
- [ ] Additional Charge
- [ ] Discount
- [ ] Tax
- [ ] Penalty
- [ ] Payment Status

---

## Invoice

Status

⏳ Planned

Fitur

- [ ] Invoice Number
- [ ] PDF
- [ ] Print
- [ ] WhatsApp
- [ ] Email

---

## Payment

Status

⏳ Planned

Fitur

- [ ] Cash
- [ ] Transfer
- [ ] QRIS
- [ ] Payment History
- [ ] Partial Payment
- [ ] Over Payment

---

# Phase 5
## Ticketing

Status

⏳ Planned

Target

Menghubungkan Customer dengan Teknisi.

Fitur

- [ ] Open Ticket
- [ ] Assignment
- [ ] Progress
- [ ] SLA
- [ ] Close Ticket
- [ ] Rating

---

## Technician

Status

⏳ Planned

Fitur

- [ ] Daily Task
- [ ] Attendance
- [ ] Installation
- [ ] Maintenance
- [ ] Material Usage

---

# Phase 6
## Reporting

Status

⏳ Planned

Dashboard

- [ ] Revenue
- [ ] Active Customer
- [ ] New Customer
- [ ] Suspend Customer
- [ ] Technician Performance

Billing

- [ ] Paid
- [ ] Unpaid
- [ ] Aging
- [ ] Monthly Revenue

Network

- [ ] OLT Usage
- [ ] Package Distribution
- [ ] Customer Distribution

---

# Technical Improvement

## Architecture

- [x] Service Layer
- [x] Form Request
- [x] Soft Delete
- [x] Audit Trail

Remaining

- [ ] Repository Pattern (Optional)
- [ ] Event & Listener
- [ ] Notification
- [ ] Activity Log
- [ ] Queue

---

# Coding Standard

Seluruh modul wajib mengikuti standar berikut.

- Service Layer
- Thin Controller
- Form Request Validation
- Soft Delete
- Auto Generate Code
- Reusable Blade Component
- Flash Message
- Pagination
- Search & Filter
- Consistent Naming Convention

---

# Next Target

Sprint Berikutnya

✅ Menyelesaikan Master Service Package.

Setelah Master Service Package selesai akan dilanjutkan ke:

Customer Service

↓

Service Connection

↓

Billing

↓

Invoice

↓

Payment

↓

Ticketing

↓

Reporting