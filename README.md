# Payment Gateway Backend

Backend **core engine** untuk sistem payment gateway (QRIS / Virtual Account / E-money) berbasis **Laravel 11 + Filament v3**, terintegrasi ke provider pembayaran standar **SNAP** (QRIS QR MPM sebagai metode utama).

> **Repo frontend (Next.js):** [odzre/pg-fronted](https://github.com/odzre/pg-fronted) — di-clone sebagai subfolder `pg-fronted/` di deployment (di-exclude dari repo ini via `.gitignore`).

## Arsitektur

```
                       INTERNET                          INTERNET
   [Browser Merchant]           [Provider Pembayaran]   [Merchant Eksternal]
          │                              │ callback             │ X-API-KEY
          ▼                              ▼                      ▼
   [Next.js: partner.odzreshop.id]  ┌─────────────────────────────────────┐
          │                         │  Laravel: admin.odzreshop.id        │
          │ 127.0.0.1:8081 (INTERNAL│  ┌───────────────────────────────┐  │
          └────────────────────────►│  │ /api/v1  (jalur frontend)     │  │
          token Sanctum per-user    │  │ /api/v2  (API publik user)    │  │
                                    │  │ /admin    (Filament)          │  │
                                    │  │ /api/*/webhook (signature)    │  │
                                    │  └──────────┬────────────────────┘  │
                                    └─────────────┼───────────────────────┘
                                                  ▼
                                        [MySQL + Redis]
                                        queue worker + scheduler (T+1 settlement)
```

**Tiga jalur akses dengan proteksi berbeda:**

| Jalur | Untuk | Proteksi |
|---|---|---|
| `/api/v1/*` | Frontend Next.js (satu VPS) | **Network isolation** — hanya bisa diakses dari dalam VPS (nginx `pg-internal` di `127.0.0.1:8081`); dari internet diblokir 403. Autentikasi per-user: Sanctum Bearer / X-API-KEY |
| `/api/v2/*` | Merchant/integrasi eksternal | `X-API-KEY` (permanen sampai di-revoke) + rate limit 60 req/menit per key |
| `/api/*/webhook/*` | Provider pembayaran | Signature HMAC (X-SIGNATURE + X-TIMESTAMP), idempotent (aman retry 3x) |
| `/admin` | Staff internal | Session + role (Super Admin / Admin / Finance) via `canAccessPanel()` |

## Fitur

- **Saldo / Wallet** — mutasi audit trail (`balance_mutations`), anti race-condition via `lockForUpdate`, hitung pakai integer cents.
- **Settlement T+1** otomatis (Scheduler + Queue Job per user, retry manual dari admin).
- **Dashboard Admin (Filament v3)** — pengaturan umum, pengaturan provider (ter-enkripsi), user, API key, transaksi, settlement, fee, callback log, activity log, role & permission (spatie).
- **API v1 (frontend)** — auth, API key, transaksi, saldo, settlement.
- **API v2 (publik merchant)** — `/profile`, `/create-transaksi`, `/cek-status`, `/webhook` (tunggal untuk qris/va/emoney).
- **Session expiry** — token login kedaluwarsa otomatis (`AUTH_TOKEN_TTL_DAYS`, default 7 hari), pruned harian.
- **Integrasi SNAP** — signature asymmetric (RSA-SHA256) + symmetric (HMAC-SHA512), access token di-cache Redis, callback idempotent.

## Tech Stack

Laravel 11 · Filament v3 · MySQL/MariaDB · Redis · Laravel Sanctum · spatie/laravel-permission · spatie/laravel-settings

## Prasyarat

- PHP 8.2+ dengan ekstensi: `intl`, `zip`, `openssl`, `pdo_mysql`, `bcmath`
- MySQL/MariaDB, Redis, Composer 2, Node 20+ & npm (untuk frontend)

## Instalasi (Development)

```bash
git clone https://github.com/odzre/pg-backend.git
cd pg-backend
git clone https://github.com/odzre/pg-fronted.git

composer install
cp .env.example .env
php artisan key:generate
# isi .env: DB_*, REDIS_*, APP_URL (opsional: PAYMENT_PROVIDER_*)

php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
php artisan migrate
php artisan db:seed --class=RoleSeeder    # role + admin@odzreshop.id
php artisan storage:link
php artisan filament:assets

cd pg-fronted
npm install
cp .env.local.example .env.local          # isi SESSION_SECRET & PAYMENT_API_BASE_URL
```

## Menjalankan (Development)

```bash
php artisan serve                                  # backend :8000
php artisan queue:work --queue=default --tries=3   # worker (Redis)
php artisan schedule:work                          # inquiry status + settlement T+1 + prune token

cd pg-fronted && npm run dev                       # frontend :3000
```

## Deployment (Production)

Setup production saat ini (referensi penuh):

| Domain | Isi | Konfigurasi nginx |
|---|---|---|
| `admin.odzreshop.id` | Backend (Laravel + Filament + API v2 + webhook) | `sites-available/admin.odzreshop.id` — `/api/v1/*` diblokir dari publik (`allow 127.0.0.1; deny all`, exception `/api/v1/webhook/*`) |
| `partner.odzreshop.id` | Frontend Next.js | `sites-available/partner.odzreshop.id` — proxy ke `127.0.0.1:3000` |
| (internal) | Entrypoint backend khusus frontend | `sites-available/pg-internal` — `listen 127.0.0.1:8081` |
| `api-docs.odzreshop.id` | Dokumentasi Swagger UI | `sites-available/api-docs.odzreshop.id` — root `/var/www/api-docs`, `openapi.yaml` di-symlink dari `docs/` |

**Service systemd** (enable + auto-restart): `pg-frontend` (Next.js :3000), `pg-queue` (queue worker), `pg-scheduler` (schedule:work).

**HTTPS** via certbot (Let's Encrypt, auto-renew). **Migrasi VPS:** clone kedua repo, jalankan instalasi, salin 4 vhost nginx + 3 unit systemd, buat `.env` baru, `migrate`, rebuild frontend (`npm run build`, bukan cuma restart karena `next start` memakai hasil build).

## Testing

```bash
php artisan test
```

Mencakup: logic saldo, generate/validasi signature, proses callback QRIS (idempotent), dan settlement.

## Dokumentasi API

- **Swagger UI live:** https://api-docs.odzreshop.id
- OpenAPI: `docs/openapi.yaml` · Postman: `docs/postman-collection.json`

**API v2 (publik merchant, prefix `/api/v2`):**

| Method | Endpoint | Auth |
|---|---|---|
| GET | `/profile` | X-API-KEY / Sanctum |
| POST | `/create-transaksi` | X-API-KEY / Sanctum |
| GET | `/cek-status?reference=` | X-API-KEY / Sanctum |
| POST | `/webhook` | signature (internal, qris+va+emoney) |

**API v1 (khusus frontend, hanya dari dalam VPS):**

| Method | Endpoint | Auth |
|---|---|---|
| POST | `/auth/register`, `/auth/login` | public (network-isolated) |
| POST | `/auth/logout`, GET `/auth/me` | Sanctum |
| GET/POST | `/api-keys`, DELETE `/api-keys/{id}` | Sanctum |
| POST | `/transaction/create`, GET `/transactions`, GET `/transaction/{reference}` | X-API-KEY / Sanctum |
| GET | `/balance`, `/balance/mutations`, `/settlement/history` | X-API-KEY / Sanctum |
| POST | `/webhook/{qris,va,emoney}/callback` | signature (legacy) |

## Catatan Branding (penting)

Nama provider **tidak boleh** muncul di area publik/client-facing: path route, field response JSON, pesan error, maupun URL webhook. Gunakan istilah generik (`payment`, `qris`, `gateway`, `provider`). Nama provider hanya boleh ada di kode internal (service class, config, log internal) dan dashboard admin.

## Struktur Folder

```
app/
├── Console/Commands/          # artisan commands (settlement:run)
├── Enums/                     # enum status/payment/balance
├── Exceptions/                # GatewayException, SignatureException, dll
├── Filament/                  # admin panel (Resources + Pages)
├── Http/
│   ├── Controllers/Api/V1/    # API v1 (frontend)
│   ├── Controllers/Api/V2/    # API v2 (publik merchant)
│   ├── Middleware/            # VerifyApiKey, AuthenticateApi
│   ├── Requests/              # Form Requests
│   └── Resources/             # API Resources (transformer)
├── Jobs/                      # queue jobs (QR, inquiry, settlement)
├── Models/                    # Eloquent models
├── Services/                  # PaymentGatewayService, WalletService, dll
└── Support/                   # traits/helpers
```

## Sebelum Go-Live

1. Set credential provider via **Admin → Pengaturan → Provider** (tersimpan ter-enkripsi), aktifkan environment production.
2. **Verifikasi field payload SNAP** (`qrContent`, `expiredDate`, `serviceCode`, `transactionStatus`, header callback) ke dokumentasi resmi provider — nilai saat ini masih asumsi standar BI SNAP.
3. Cek nominal minimum/maksimum QRIS.
4. Uji end-to-end di sandbox, lalu pasang HTTPS dan daftarkan URL callback (`/api/v2/webhook`).
