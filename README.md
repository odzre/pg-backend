# Payment Gateway Backend

Backend **core engine** untuk sistem payment gateway (QRIS / Virtual Account / E-money) berbasis **Laravel 11 + Filament v3**, terintegrasi ke provider pembayaran standar **SNAP** (QRIS QR MPM sebagai metode utama).

Arsitektur **decoupled**: backend menangani seluruh logika bisnis, keamanan, penyimpanan data, dan integrasi upstream; frontend (Next.js) hanya mengonsumsi data via REST API.

```
[Next.js Frontend]
      │  X-API-KEY  /  Sanctum Bearer
      ▼
[Laravel 11 + Filament]  ──►  [Payment Provider (SNAP API)]
      │  validasi key/jwt → proses bisnis    (generate QR, inquiry, terima callback)
      ▼
[MySQL + Redis]
```

## Fitur

- **Saldo / Wallet** user dengan mutasi lengkap (audit trail `balance_mutations`), anti race-condition via `lockForUpdate`.
- **Settlement T+1** otomatis (Scheduler + Queue Job).
- **Dashboard Admin (Filament v3)**: pengaturan umum, pengaturan provider (ter-enkripsi), manajemen user, API key, transaksi, settlement, fee, callback log, activity log, role & permission (spatie).
- **REST API** publik untuk frontend / integrasi eksternal (auth via `X-API-KEY` atau Sanctum token).
- **Integrasi SNAP**: signature asymmetric (RSA-SHA256) + symmetric (HMAC-SHA512), cache access token di Redis, callback idempotent.

## Tech Stack

Laravel 11 · Filament v3 · MySQL · Redis · Laravel Sanctum · spatie/laravel-permission · spatie/laravel-settings · predis

## Prasyarat

- PHP 8.2+ dengan ekstensi: `intl`, `zip`, `openssl`, `pdo_mysql`, `bcmath`
- MySQL 8+, Redis, Composer 2

## Instalasi

```bash
composer install
cp .env.example .env
php artisan key:generate

# isi .env: DB_*, REDIS_*, APP_URL, dan (opsional) PAYMENT_PROVIDER_*

# publish migration spatie/laravel-permission
php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"

php artisan migrate
php artisan db:seed --class=RoleSeeder
php artisan storage:link
php artisan filament:assets
```

## Menjalankan

```bash
php artisan serve            # server
php artisan queue:work --queue=default --tries=3   # worker (Redis)
php artisan schedule:work    # scheduler (inquiry status + settlement T+1)
```

Untuk production gunakan **Supervisor** untuk `queue:work` dan `schedule:work` (atau cron `* * * * * php artisan schedule:run`).

## Testing

```bash
php artisan test
```

Mencakup: logic saldo, generate/validasi signature, proses callback QRIS (idempotent), dan settlement.

## Dokumentasi API

- OpenAPI: `docs/openapi.yaml`
- Postman Collection: `docs/postman-collection.json`

Endpoint publik (prefix `/api/v1`):

| Method | Endpoint | Auth |
|---|---|---|
| POST | `/auth/register` | public |
| POST | `/auth/login` | public |
| POST | `/auth/logout` | Sanctum |
| GET | `/auth/me` | Sanctum |
| GET/POST | `/api-keys` | Sanctum |
| DELETE | `/api-keys/{id}` | Sanctum |
| GET | `/transactions` | X-API-KEY / Sanctum |
| POST | `/transaction/create` | X-API-KEY / Sanctum |
| GET | `/transaction/{reference}` | X-API-KEY / Sanctum |
| GET | `/balance` | X-API-KEY / Sanctum |
| GET | `/balance/mutations` | X-API-KEY / Sanctum |
| GET | `/settlement/history` | X-API-KEY / Sanctum |
| POST | `/webhook/{qris,va,emoney}/callback` | signature |

## Catatan Branding (penting)

Nama provider **tidak boleh** muncul di area publik/client-facing: path route, field response JSON, pesan error, maupun URL webhook. Gunakan istilah generik (`payment`, `qris`, `gateway`, `provider`). Nama provider hanya boleh ada di kode internal (service class, config, log internal) dan dashboard admin.

## Struktur Folder

```
app/
├── Console/Commands/      # artisan commands (settlement:run)
├── Enums/                 # enum status/payment/balance
├── Exceptions/            # GatewayException, SignatureException, dll
├── Filament/              # admin panel (Resources + Pages)
├── Http/
│   ├── Controllers/Api/V1/# REST controllers
│   ├── Middleware/        # VerifyApiKey, AuthenticateApi
│   ├── Requests/          # Form Requests
│   └── Resources/         # API Resources (transformer)
├── Jobs/                  # queue jobs (QR, inquiry, settlement)
├── Models/                # Eloquent models
├── Services/              # PaymentGatewayService, WalletService, dll
└── Support/               # traits/helpers
```

## Sebelum Go-Live

1. Set credential provider via **Admin → Pengaturan → Provider** (tersimpan ter-enkripsi), aktifkan environment production.
2. **Verifikasi field payload SNAP** (`qrContent`, `expiredDate`, `serviceCode`, `transactionStatus`, header callback) ke dokumentasi resmi provider — nilai saat ini masih asumsi standar BI SNAP.
3. Cek nominal minimum/maksimum QRIS.
4. Uji end-to-end di sandbox, lalu pasang HTTPS dan daftarkan URL callback.
