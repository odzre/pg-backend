# AGENTS.md

Panduan untuk AI agent yang bekerja di repository ini (Laravel 11 payment gateway backend).

> Frontend Next.js ada di repo terpisah: [odzre/pg-fronted](https://github.com/odzre/pg-fronted), di-clone sebagai subfolder `pg-fronted/` (di-exclude `.gitignore` repo ini). Jangan pernah commit isi `pg-fronted/` ke repo backend.

## Commands

```bash
composer install            # install dependencies
php artisan test            # jalankan test (PHPUnit)
php artisan pint            # format code (Laravel Pint)
php artisan migrate         # jalankan migrasi
php artisan db:seed --class=RoleSeeder
php artisan route:list      # daftar route
php artisan queue:work --queue=default --tries=3
php artisan schedule:work
php artisan settlement:run  # trigger settlement manual (--user=ID untuk per user)
```

Setelah mengubah kode di production: `php artisan optimize:clear && php artisan optimize`. Setelah mengubah kode frontend: `npm run build && systemctl restart pg-frontend` (bukan sekadar restart — `next start` memakai hasil build).

## Arsitektur

Layered: **Controller (tipis) → Service (logika bisnis) → Model**.

- `app/Http/Controllers/Api/V1/` — API v1, khusus frontend Next.js (network-isolated).
- `app/Http/Controllers/Api/V2/` — API v2 publik merchant: `ProfileController`, `TransactionController` (`create-transaksi`, `cek-status`), `WebhookController` (webhook tunggal qris/va/emoney, channel auto-detect).
- `app/Services/` — inti bisnis:
  - `PaymentGatewayService` — integrasi SNAP (signature, token cache Redis, generate QR, inquiry, verifikasi callback). **Nama class generik**.
  - `SignatureService` — signature asymmetric (RSA-SHA256) & symmetric (HMAC-SHA512).
  - `WalletService` — saldo (credit/debit, `lockForUpdate`).
  - `SettlementService` — settlement T+1.
  - `TransactionService` — orkestrasi transaksi (create + async QR via job + callback idempotent). Callback URL yang didaftarkan ke provider: `config('payment.callback.path')` = `/api/v2/webhook`.
  - `ApiKeyService`, `SettingsService`, `FeeService`, `ProviderSettingsService`.
- `app/Http/Middleware/`:
  - `VerifyApiKey` — X-API-KEY (hash SHA-256, rate limit 60/menit per key via Redis, log ke `activity_logs`).
  - `AuthenticateApi` — terima **X-API-KEY atau** Sanctum Bearer; dipakai endpoint data v1 & v2.
- `app/Jobs/` — `GenerateQrisJob` (retry 3x, `failed()` menandai transaksi failed), `InquiryPendingTransactionJob` (polling tiap 5 menit), `ProcessDailySettlementJob`, `SettleUserJob`.
- `app/Filament/` — admin panel (Resources + Pages). Akses panel dibatasi `User::canAccessPanel()` → role Super Admin/Admin/Finance + status active.

## Model Keamanan (WAJIB dipahami)

1. **Network isolation jalur v1** — `/api/v1/*` di production HANYA bisa diakses dari dalam VPS lewat nginx `pg-internal` (`127.0.0.1:8081`); dari internet diblokir nginx (403), kecuali `/api/v1/webhook/*` (signature). Jangan tambah endpoint sensitif ke v1 dengan asumsi "belum ada auth" — pintu fisiknya yang menjaga.
2. **API v2 = publik** — setiap endpoint v1-style yang ditambahkan ke v2 WAJIB lewat middleware `auth.api` (X-API-KEY / Sanctum). API key **permanen** sampai di-revoke (tidak ada expiry).
3. **Token login (Sanctum) expired 7 hari** — diatur `AUTH_TOKEN_TTL_DAYS` via `AuthController::issueToken()`. Scheduler menjalankan `sanctum:prune-expired` harian. Frontend menangani 401 → hapus session → redirect `/login`.
4. **Webhook = signature** — tidak pakai API key; wajib `verifyCallbackSignature()` sebelum proses apa pun. **Idempotent**: provider retry sampai 3x untuk `partnerReferenceNo` yang sama.

## Konvensi Wajib

### 1. Uang = integer CENTS
Semua operasi moneter dihitung dalam **sen (integer)**, bukan float. Pakai `toCents()` / `fromCents()` (lihat `WalletService`). Kolom DB `decimal(20,2)`; cast `decimal:2` mengembalikan string.

### 2. Mutasi saldo harus lewat `WalletService`
Jangan update kolom `balance` langsung. Selalu `credit()`/`debit()` agar `balance_mutations` tercatat dan row di-lock (`lockForUpdate`) dalam `DB::transaction`.

### 3. Callback harus IDEMPOTENT
`TransactionService::syncStatusFromProvider()` mengunci row transaksi dan hanya kredit saldo sekali (guard `status === success`). Jangan tambah logika kredit di luar method ini — dipakai bersama oleh webhook v1, webhook v2, DAN inquiry job.

### 4. Signature SNAP
Format string-to-sign: `METHOD:path:accessToken:sha256(body):timestamp`. Asymmetric untuk access token, symmetric (HMAC-SHA512) untuk transaksi & verifikasi callback. Body yang di-sign harus persis sama dengan body yang dikirim (raw string).

### 5. Kolom encrypted = TEXT, bukan VARCHAR
Field dengan cast `encrypted` (payload base64 iv+value+mac) bisa >255 karakter. Kolomnya wajib `text()` — lihat migration `2026_08_20_000001_widen_encrypted_columns_to_text.php` (fix bug `secret_key` & `client_secret`).

### 6. REDAKSI nama provider (KRITIS)
Nama provider **TIDAK BOLEH** muncul di:
- path route, nama parameter response JSON, pesan error, URL webhook,
- nama class/file service (gunakan generik: `PaymentGatewayService`, `provider`),
- apapun yang berpotensi terekspos ke client (termasuk nama tabel — gunakan `provider_settings`/`provider_tokens`).

Provider boleh disebut hanya di: `config/payment.php`, log internal, dashboard admin (Filament).

### 7. Response JSON konsisten
Gunakan trait `App\Support\ApiResponse`:
```json
{ "success": true,  "message": "...", "data": { } }
{ "success": false, "message": "...", "errors": null }
```
List paginated: `data.items` + `data.pagination` (lihat helper `pagination()` di trait).

### 8. Enum
Status/payment/balance pakai enum di `app/Enums/` (backed string enum), di-cast di model. Jangan hardcode string status.

## Testing

- `tests/Unit/SignatureServiceTest.php` — tanpa DB.
- `tests/Feature/*` — pakai `RefreshDatabase` (sqlite `:memory:` di `phpunit.xml`).
- Money assertion pakai string persis (`'9900.00'`), bukan float.

## Catatan Integrasi Provider

- Field payload SNAP (`qrContent`, `expiredDate`, `serviceCode`, `transactionStatus`, header callback) masih **asumsi standar BI SNAP** — verifikasi ke dokumentasi resmi provider sebelum go-live. Ada TODO di `PaymentGatewayService` dan `TransactionService`.

## Referensi Cepat Production

- Path: backend `/var/www/pg-backend`, frontend `/var/www/pg-backend/pg-fronted`, docs `/var/www/api-docs`.
- nginx: `admin.odzreshop.id` (publik, v1 diblokir), `partner.odzreshop.id` (proxy :3000), `pg-internal` (127.0.0.1:8081), `api-docs.odzreshop.id`.
- systemd: `pg-frontend`, `pg-queue`, `pg-scheduler`.
- Rate limit: backstop per-IP 600/menit (traffic frontend = 1 IP loopback); proteksi utama = auth per-user + 60/menit per API key.
