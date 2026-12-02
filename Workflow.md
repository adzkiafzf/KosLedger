# KosLedger — Workflow & Cara Kerja Lengkap

## Daftar Isi
1. [Gambaran Umum Arsitektur](#1-gambaran-umum-arsitektur)
2. [Struktur Project Lengkap](#2-struktur-project-lengkap)
3. [Alur Autentikasi (Login)](#3-alur-autentikasi-login)
4. [Sistem Routing Frontend (SPA)](#4-sistem-routing-frontend-spa)
5. [Sistem Role & Akses](#5-sistem-role--akses)
6. [Alur Manajemen Tagihan (Bill)](#6-alur-manajemen-tagihan-bill)
7. [Alur Pembayaran via Midtrans (Gateway)](#7-alur-pembayaran-via-midtrans-gateway)
8. [Alur Pembayaran Manual (Bendahara)](#8-alur-pembayaran-manual-bendahara)
9. [Alur Webhook Midtrans](#9-alur-webhook-midtrans)
10. [Alur Pencatatan Blockchain](#10-alur-pencatatan-blockchain)
11. [Alur Notifikasi Telegram](#11-alur-notifikasi-telegram)
12. [Alur Dashboard per Role](#12-alur-dashboard-per-role)
13. [Penyimpanan Data (Database)](#13-penyimpanan-data-database)
14. [Relasi Antar Model](#14-relasi-antar-model)

---

## 1. Gambaran Umum Arsitektur

```
Browser (SPA)
    │
    │  Hash-based routing (#login, #admin, #bendahara-tagihan, dst.)
    │
    ▼
resources/js/  ← Frontend Vanilla JS + Vite
    │
    │  HTTP/JSON via Axios (/api/*)
    │
    ▼
routes/api.php  ← Laravel API Routes
    │
    ├── Middleware: auth:sanctum (token Bearer)
    ├── Middleware: role:admin|bendahara|pemilik|anggota
    │
    ▼
app/Http/Controllers/  ← Business Logic
    │
    ├── Models (Eloquent ORM)  →  database/database.sqlite
    │
    ├── Jobs (Queue)
    │     ├── RecordPaymentOnChain  →  blockchain/signer/ (Node.js)
    │     │                                  │
    │     │                                  ▼
    │     │                         Ethereum Sepolia Testnet
    │     │                         (Smart Contract: PaymentHashRegistry.sol)
    │     │
    │     ├── SendPaymentNotification  →  Telegram Bot API
    │     └── SendDueReminders         →  Telegram Bot API
    │
    └── WebhookController
          ├── POST /api/webhooks/payment  ← Midtrans callback
          └── POST /api/webhooks/telegram ← Telegram Bot update
```

---

## 2. Struktur Project Lengkap

```
KosLedger/
├── Workflow.md                        ← File ini
└── kos-ledger/                        ← Root aplikasi Laravel
    │
    ├── app/
    │   ├── Http/
    │   │   ├── Controllers/
    │   │   │   ├── AuthController.php          Login, logout, me
    │   │   │   ├── BillController.php          CRUD tagihan
    │   │   │   ├── CashTransactionController.php  Pengeluaran/pemasukan kas
    │   │   │   ├── ChainRecordController.php   Verifikasi & retry blockchain
    │   │   │   ├── DashboardController.php     Data ringkasan per role
    │   │   │   ├── OccupancyController.php     Manajemen hunian kamar
    │   │   │   ├── PaymentController.php       Checkout, manual, expire
    │   │   │   ├── ReportController.php        Laporan keuangan & hunian
    │   │   │   ├── RoomController.php          CRUD kamar
    │   │   │   ├── TelegramController.php      Link akun & kirim reminder
    │   │   │   ├── UserController.php          CRUD pengguna (admin)
    │   │   │   └── WebhookController.php       Terima callback Midtrans & Telegram
    │   │   └── Middleware/
    │   │       └── RoleMiddleware.php          Cek role user dari token
    │   │
    │   ├── Jobs/
    │   │   ├── RecordPaymentOnChain.php        Kirim hash ke blockchain (async)
    │   │   ├── SendDueReminders.php            Kirim reminder tagihan jatuh tempo
    │   │   └── SendPaymentNotification.php     Kirim notif sukses bayar ke Telegram
    │   │
    │   └── Models/
    │       ├── User.php              id, name, nickname, username, role, telegram_chat_id, is_active
    │       ├── Room.php              id, room_number, floor, type, price, status
    │       ├── Occupancy.php         id, user_id, room_id, start_date, end_date, status
    │       ├── Bill.php              id, occupancy_id, period, due_date, total_amount, status, created_by
    │       ├── BillItem.php          id, bill_id, category, description, amount
    │       ├── Payment.php           id, bill_id, method, provider_order_id, amount, status, paid_at, recorded_by
    │       ├── CashTransaction.php   id, type(income/expense), amount, trx_date, description
    │       ├── ChainRecord.php       id, payment_id, payment_ref, payload_hash, tx_hash, chain_status
    │       ├── NotificationLog.php   id, user_id, bill_id, type, status, sent_at
    │       ├── TelegramLinkCode.php  id, user_id, code, used, expires_at
    │       └── WebhookEvent.php      id, provider_event_id, payment_id, signature_valid, payload, processing_status
    │
    ├── blockchain/
    │   └── signer/
    │       └── index.js              Node.js sidecar — jembatan Laravel ↔ Ethereum
    │                                 Endpoints: GET /health, GET /is-recorded,
    │                                            POST /record, GET /verify
    │
    ├── contracts/
    │   └── src/
    │       └── PaymentHashRegistry.sol   Smart contract Solidity di Sepolia
    │                                     Fungsi: recordPayment, isRecorded,
    │                                             getPaymentRecord, getPaymentHash
    │
    ├── database/
    │   ├── migrations/               Skema tabel (SQLite)
    │   └── database.sqlite           File database utama
    │
    ├── resources/
    │   └── js/
    │       ├── api/                  Wrapper Axios per domain
    │       │   ├── client.js         Instance axios + interceptor token & error
    │       │   ├── auth.js           login(), logout(), me()
    │       │   ├── bills.js          getBills(), getBill(), createBill(), checkout()
    │       │   ├── payments.js       getPayments(), expirePayment(), chain records
    │       │   ├── rooms.js          getRooms(), getRoom(), createRoom()
    │       │   ├── occupancies.js    getOccupancies(), createOccupancy()
    │       │   ├── users.js          getUsers(), createUser(), deactivateUser()
    │       │   ├── dashboard.js      getDashboard() per role
    │       │   ├── reports.js        getFinanceReport(), getOccupancyReport()
    │       │   ├── cash-transactions.js  getTransactions(), createTransaction()
    │       │   └── notifications.js  getNotifications()
    │       │
    │       ├── core/
    │       │   ├── router.js         Hash router: render(), go(), startRouter()
    │       │   ├── session.js        Token & user di localStorage/sessionStorage
    │       │   └── roles.js          HOME, MENUS, canOpen() per role
    │       │
    │       ├── components/
    │       │   ├── layout.js         shell() — sidebar + navbar HTML
    │       │   ├── ui.js             toast(), modal(), closeModal()
    │       │   ├── form.js           fieldHtml(), validate(), setFieldError()
    │       │   ├── charts.js         Render grafik
    │       │   ├── states.js         loadingView(), errorView()
    │       │   └── widgets.js        Komponen UI reusable
    │       │
    │       ├── pages/
    │       │   ├── index.js          Daftar route → file halaman (lazy import)
    │       │   ├── login.js          Halaman login
    │       │   ├── admin/            Dashboard, users, rooms, occupants, reports, profil
    │       │   ├── bendahara/        Dashboard, rooms, occupants, bills, payments, expenses, reports, profil
    │       │   ├── anggota/          Dashboard, rooms, bills, pembayaran, riwayat, layanan, profil
    │       │   └── pemilik/          Dashboard, rooms, occupants, bills, payments, expenses, reports, profil
    │       │
    │       └── utils/
    │           └── format.js         formatRupiah(), formatDate(), esc()
    │
    ├── routes/
    │   ├── api.php                   Semua endpoint REST API
    │   └── web.php                   Satu route: GET / → spa.blade.php
    │
    └── resources/views/
        └── spa.blade.php             Shell HTML — mount point <div id="app">
```

---

## 3. Alur Autentikasi (Login)

```
User klik "Masuk"
    │
    ▼
pages/login.js → onSubmit()
    │  Ambil username, password, remember dari form
    │
    ▼
api/auth.js → login(username, password)
    │  POST /api/auth/login
    │
    ▼
AuthController@login
    │  1. Validasi input (required)
    │  2. Rate limit: max 5 percobaan per IP per 60 detik
    │  3. Cari User WHERE username = ? AND is_active = true
    │  4. Hash::check(password, user.password)
    │  5. Buat Sanctum token: user->createToken('api')
    │
    ▼  Response: { data: {id,name,nickname,username,role}, token }
    │
    ▼
session.js → setSession(user, token, remember)
    │  remember=true  → simpan ke localStorage
    │  remember=false → simpan ke sessionStorage
    │  Key: "kosledger.token" dan "kosledger.user"
    │
    ▼
router.js → go(HOME[user.role])
    │  admin    → #admin
    │  bendahara → #bendahara
    │  pemilik  → #pemilik
    │  anggota  → #anggota
    │
    ▼
Halaman dashboard role masing-masing ditampilkan
```

**Data tersimpan di:** `personal_access_tokens` (tabel Sanctum) + localStorage/sessionStorage browser

---

## 4. Sistem Routing Frontend (SPA)

```
Browser load / → web.php → spa.blade.php → <div id="app">
    │
    ▼
app.js → startRouter()
    │  Pasang event listener: window.addEventListener('hashchange', render)
    │  Panggil render() pertama kali
    │
    ▼
router.js → render()
    │
    ├── Baca location.hash (misal: #bendahara-tagihan → key = "bendahara-tagihan")
    ├── Cek isLoggedIn() dari session.js
    │
    ├── Belum login + key bukan "login" → redirect ke #login
    ├── Sudah login + key = "login"     → redirect ke HOME[role]
    ├── Sudah login + !canOpen(role, key) → toast error + redirect HOME
    │
    ▼
loadPage(key, ctx)
    │  Lookup routes[key] dari pages/index.js
    │  Dynamic import (lazy load) file halaman
    │  Panggil page({ user, key }) → { html, after? }
    │
    ▼
Inject html ke <div id="view">
Panggil after() untuk pasang event listener
```

**Aturan akses halaman:** `canOpen(role, key)` — key harus diawali nama role (misal "bendahara-tagihan" hanya untuk role "bendahara"), kecuali halaman "notifikasi" yang bisa diakses semua role.

---

## 5. Sistem Role & Akses

| Role | Halaman Awal | Akses Utama |
|------|-------------|-------------|
| `admin` | `#admin` | Manajemen user, kamar, hunian, laporan hunian |
| `bendahara` | `#bendahara` | Tagihan, pembayaran, pengeluaran, laporan keuangan |
| `pemilik` | `#pemilik` | Monitoring semua data (read-only), laporan |
| `anggota` | `#anggota` | Tagihan sendiri, bayar, riwayat pembayaran |

**Di backend:** `RoleMiddleware.php` membaca `$request->user()->role` dan mencocokkan dengan daftar role yang diizinkan di `routes/api.php`.

---

## 6. Alur Manajemen Tagihan (Bill)

### Bendahara Membuat Tagihan

```
Bendahara buka #bendahara-tagihan
    │
    ▼
pages/bendahara/bills.js
    │  GET /api/bills → BillController@index
    │  Filter: period, status
    │  Data: bills + occupancy.user + occupancy.room
    │
    ▼  Klik "Buat Tagihan"
    │
    ▼
POST /api/bills → BillController@store
    │  Validasi: occupancy_id, period (YYYY-MM), due_date, items[]
    │  Cek duplikat: bill WHERE occupancy_id + period sudah ada → 409
    │  Hitung total_amount = sum(items[].amount)
    │  Simpan ke tabel: bills + bill_items
    │
    ▼  Data tersimpan di:
       - Tabel bills: id, occupancy_id, period, due_date, total_amount, status='unpaid', created_by
       - Tabel bill_items: id, bill_id, category, description, amount
```

### Anggota Melihat Tagihan

```
Anggota buka #anggota-tagihan
    │
    ▼
GET /api/bills → BillController@index
    │  Karena role=anggota: WHERE occupancy.user_id = auth user id
    │  Hanya tagihan milik sendiri yang dikembalikan
```

---

## 7. Alur Pembayaran via Midtrans (Gateway)

```
Anggota klik "Bayar" pada tagihan
    │
    ▼
POST /api/bills/{bill}/checkout → PaymentController@checkout
    │  1. Cek bill.occupancy.user_id === auth user id (403 jika bukan milik sendiri)
    │  2. Cek bill.status !== 'paid' (409 jika sudah lunas)
    │  3. Cek tidak ada payment pending untuk bill ini (409)
    │  4. Generate order_id: "KL-{bill_id}-{random8}"
    │  5. Simpan Payment: method='gateway', status='pending', amount=bill.total_amount
    │  6. Panggil Midtrans Snap API → dapat snap_token
    │
    ▼  Response: { payment_id, order_id, snap_token }
    │
    ▼
Frontend buka Midtrans Snap popup dengan snap_token
    │  User pilih metode bayar (QRIS, VA, transfer, dll.)
    │  User selesaikan pembayaran
    │
    ▼
Midtrans kirim callback ke:
POST /api/webhooks/payment → WebhookController@midtrans
    │  (lihat Alur Webhook di bawah)
```

**Data tersimpan di:** Tabel `payments` (status awal: `pending`)

---

## 8. Alur Pembayaran Manual (Bendahara)

```
Bendahara klik "Catat Pembayaran Manual" pada tagihan
    │
    ▼
POST /api/bills/{bill}/manual-payment → PaymentController@manualPayment
    │  Validasi: amount, paid_at, note
    │  Cek bill.status !== 'paid'
    │  Cek tidak ada payment success sebelumnya
    │
    ▼  DB Transaction:
    │  1. Simpan Payment: method='manual', status='success', recorded_by=user.id
    │  2. Update bill.status = 'paid'
    │
    ▼
dispatch(RecordPaymentOnChain) → antrian queue
    │  (lihat Alur Blockchain di bawah)
    │
    ▼  Data tersimpan di:
       - Tabel payments: method='manual', status='success', paid_at, recorded_by
       - Tabel bills: status='paid'
```

---

## 9. Alur Webhook Midtrans

```
Midtrans POST /api/webhooks/payment
    │
    ▼
WebhookController@midtrans
    │
    ├── 1. Verifikasi signature:
    │      SHA512(order_id + status_code + gross_amount + server_key)
    │      Tidak cocok → simpan WebhookEvent(signature_valid=false) → return 400
    │
    ├── 2. Cari Payment WHERE provider_order_id = order_id
    │      Tidak ada → simpan WebhookEvent(processing_status='skipped') → return 200
    │
    ├── 3. Cocokkan nominal: webhook.gross_amount === payment.amount
    │      Tidak cocok → simpan WebhookEvent(processing_status='failed') → return 400
    │
    ├── 4. Idempotensi: cek WebhookEvent WHERE provider_event_id sudah 'processed'
    │      Sudah ada → return 200 (tidak proses ulang)
    │
    ├── 5. Simpan WebhookEvent baru (processing_status='failed' dulu)
    │
    ├── 6. Cek status final: jika payment sudah success/failed/expired
    │      → update event ke 'skipped', return 200
    │
    └── 7. DB Transaction:
           a. Update payment: status, provider_transaction_id, payment_type, paid_at, raw_notification
           b. Jika status='success':
              - Update bill.status = 'paid'
              - dispatch(RecordPaymentOnChain)
              - dispatch(SendPaymentNotification)
           c. Update WebhookEvent.processing_status = 'processed'
    │
    ▼  Data tersimpan di:
       - Tabel webhook_events: semua event dari Midtrans
       - Tabel payments: status diperbarui
       - Tabel bills: status='paid' jika sukses
```

---

## 10. Alur Pencatatan Blockchain

```
Job: RecordPaymentOnChain (dijalankan async via queue)
    │
    ▼
app/Jobs/RecordPaymentOnChain.php
    │
    ├── 1. Load Payment, cek status === 'success'
    │
    ├── 2. Cek config: signer_url, contract_address, signer_token
    │      Tidak lengkap → simpan ChainRecord(chain_status='failed')
    │
    ├── 3. Buat atau ambil ChainRecord:
    │      payment_ref = '0x' + random 32 bytes (unik per payment)
    │      chain_status = 'pending'
    │
    ├── 4. Hitung payload_hash (ChainRecordController::computeHash):
    │      payload = JSON { schema_version, payment_ref, amount, status, verified_at }
    │      hash = '0x' + SHA256(payload)
    │
    ├── 5. Cek apakah sudah tercatat: GET signer/is-recorded?payment_ref=...
    │      Sudah ada → verifikasi hash cocok → update chain_status='recorded'
    │
    └── 6. Kirim ke blockchain: POST signer/record { payment_ref, payload_hash }
           │
           ▼
           blockchain/signer/index.js (Node.js)
               │  Terima request dari Laravel
               │  Panggil contract.recordPayment(payment_ref, payload_hash)
               │  Tunggu konfirmasi 1 blok
               │  Return { tx_hash }
               │
               ▼
               Ethereum Sepolia Testnet
               contracts/src/PaymentHashRegistry.sol
               mapping(bytes32 => PaymentRecord) records
               Emit event PaymentHashRecorded
           │
           ▼
           Update ChainRecord:
           tx_hash, contract_address, chain_status='recorded', recorded_at
    │
    ▼  Data tersimpan di:
       - Tabel chain_records: payment_ref, payload_hash, tx_hash, chain_status='recorded'
       - Blockchain Sepolia: immutable record (tidak bisa diubah)
```

### Verifikasi Blockchain (oleh user)

```
User klik "Verifikasi" pada detail pembayaran
    │
    ▼
POST /api/chain-records/{payment}/verify → ChainRecordController@verify
    │
    ├── 1. Hitung ulang hash dari data payment lokal
    ├── 2. Bandingkan dengan payload_hash di tabel chain_records (local_match)
    ├── 3. Panggil GET signer/verify?payment_ref=... → dapat onchain_hash
    ├── 4. Bandingkan recomputed_hash dengan onchain_hash (chain_match)
    │
    ▼  Response: { match, local_match, chain_match, stored_hash, recomputed_hash, onchain_hash, tx_hash }
```

---

## 11. Alur Notifikasi Telegram

### Link Akun Telegram

```
Anggota klik "Hubungkan Telegram"
    │
    ▼
POST /api/telegram/link-code → TelegramController@linkCode
    │  Generate kode unik, simpan ke tabel telegram_link_codes
    │  expires_at = 10 menit dari sekarang
    │
    ▼  Response: { code, deep_link: "t.me/BotName?start={code}" }
    │
    ▼
Anggota klik link → buka Telegram → kirim /start {code} ke bot
    │
    ▼
POST /api/webhooks/telegram → WebhookController@telegram
    │  Verifikasi X-Telegram-Bot-Api-Secret-Token header
    │  Cari TelegramLinkCode WHERE code=? AND used=false AND expires_at > now
    │  Update user.telegram_chat_id = chat_id dari Telegram
    │  Update link_code.used = true
    │  Kirim pesan konfirmasi ke user via Telegram API
    │
    ▼  Data tersimpan di:
       - Tabel users: telegram_chat_id diisi
       - Tabel telegram_link_codes: used=true
```

### Notifikasi Pembayaran Sukses

```
Job: SendPaymentNotification (dijalankan async setelah payment sukses)
    │
    ▼
app/Jobs/SendPaymentNotification.php
    │  Load Payment → Bill → Occupancy → User
    │  Cek user.telegram_chat_id ada
    │  Kirim pesan ke Telegram API: POST /bot{token}/sendMessage
    │  Simpan NotificationLog: type='payment_success', status='sent'/'failed'
    │
    ▼  Data tersimpan di:
       - Tabel notification_logs: user_id, bill_id, type, status, sent_at
```

### Reminder Tagihan Jatuh Tempo

```
Job: SendDueReminders (dijadwalkan via Laravel Scheduler)
    │
    ▼
app/Jobs/SendDueReminders.php
    │  Cari bills WHERE due_date mendekati hari ini AND status='unpaid'
    │  Untuk setiap bill → kirim Telegram ke user terkait
    │  Simpan NotificationLog: type='due_reminder'
```

---

## 12. Alur Dashboard per Role

| Role | Endpoint | Data yang Diambil |
|------|----------|-------------------|
| Admin | GET /api/dashboard/admin | total_rooms, occupied_rooms, available_rooms, active_tenants, active_occupancies |
| Bendahara | GET /api/dashboard/treasurer | total_income, total_expense, balance, unpaid_bills, unpaid_amount, recent_transactions |
| Anggota | GET /api/dashboard/member | unpaid_bills, nearest_due, recent_bills, linked_telegram |
| Pemilik | GET /api/dashboard/owner | total_rooms, occupied_rooms, active_tenants, total_income, total_expense, balance, unpaid_amount |

Semua data diambil langsung dari tabel `rooms`, `users`, `occupancies`, `bills`, `cash_transactions` tanpa cache.

---

## 13. Penyimpanan Data (Database)

File database: `kos-ledger/database/database.sqlite`

| Tabel | Fungsi |
|-------|--------|
| `users` | Semua pengguna (admin, bendahara, pemilik, anggota) |
| `personal_access_tokens` | Token Sanctum untuk autentikasi API |
| `rooms` | Data kamar kos |
| `occupancies` | Hubungan user ↔ kamar (hunian aktif/selesai) |
| `bills` | Tagihan bulanan per hunian |
| `bill_items` | Rincian item tagihan (sewa, listrik, air, dll.) |
| `payments` | Transaksi pembayaran (gateway/manual) |
| `cash_transactions` | Pemasukan & pengeluaran kas kos |
| `webhook_events` | Log semua callback dari Midtrans |
| `chain_records` | Status pencatatan blockchain per payment |
| `notification_logs` | Log notifikasi Telegram yang dikirim |
| `telegram_link_codes` | Kode sementara untuk link akun Telegram |
| `jobs` | Antrian job async (queue) |
| `cache` | Cache Laravel |

---

## 14. Relasi Antar Model

```
User
 └── hasMany Occupancy
       └── hasMany Bill
             ├── hasMany BillItem
             └── hasMany Payment
                   └── hasOne ChainRecord

Room
 └── hasMany Occupancy

CashTransaction  (berdiri sendiri, tidak terhubung ke Bill/Payment)

NotificationLog  → belongsTo User, belongsTo Bill
TelegramLinkCode → belongsTo User
WebhookEvent     → belongsTo Payment
```

### Alur Data Lengkap: Dari Klik Bayar Sampai Blockchain

```
User (anggota) klik Bayar
    │
    ▼ POST /api/bills/{id}/checkout
    │
    ├── Tabel payments ← INSERT (status=pending, method=gateway)
    │
    ▼ Midtrans Snap popup
    │
    ▼ User bayar → Midtrans callback
    │
    ▼ POST /api/webhooks/payment
    │
    ├── Tabel webhook_events ← INSERT
    ├── Tabel payments ← UPDATE (status=success, paid_at, raw_notification)
    ├── Tabel bills ← UPDATE (status=paid)
    │
    ▼ Queue: RecordPaymentOnChain
    │
    ├── Tabel chain_records ← INSERT (chain_status=pending)
    ├── Signer Node.js → Ethereum Sepolia
    ├── Tabel chain_records ← UPDATE (chain_status=recorded, tx_hash)
    │
    ▼ Queue: SendPaymentNotification
    │
    ├── Telegram API → pesan ke user
    └── Tabel notification_logs ← INSERT
```
