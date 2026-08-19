# AGENTS.md

Panduan untuk AI agent yang bekerja di repository ini (Laravel 11 payment gateway backend).

## Commands

```bash
composer install            # install dependencies
php artisan test            # jalankan test (PHPUnit)
php artisan pint             # format code (Laravel Pint)
php artisan migrate          # jalankan migrasi
php artisan db:seed --class=RoleSeeder
php artisan route:list       # daftar route
php artisan queue:work --queue=default --tries=3
php artisan schedule:work
```

## Arsitektur

Layered: **Controller (tipis) → Service (logika bisnis) → Model**.

- `app/Http/Controllers/Api/V1/` — REST controllers. Harus tipis, delegasikan ke service.
- `app/Services/` — inti bisnis:
  - `PaymentGatewayService` — integrasi SNAP (signature, token, generate QR, inquiry, verifikasi callback). **Nama class generik**.
  - `SignatureService` — signature asymmetric (RSA-SHA256) & symmetric (HMAC-SHA512).
  - `WalletService` — saldo (credit/debit, `lockForUpdate`).
  - `SettlementService` — settlement T+1.
  - `TransactionService` — orkestrasi transaksi (create + async QR + callback idempotent).
  - `ApiKeyService`, `SettingsService`, `FeeService`, `ProviderSettingsService`.
- `app/Http/Middleware/` — `VerifyApiKey` (X-API-KEY), `AuthenticateApi` (X-API-KEY **atau** Sanctum).
- `app/Jobs/` — `GenerateQrisJob`, `InquiryPendingTransactionJob`, `ProcessDailySettlementJob`, `SettleUserJob`.
- `app/Filament/` — admin panel (Resources + Pages).
- `app/Enums/`, `app/Exceptions/`, `app/Http/Resources/` (API transformers), `app/Support/` (traits).

## Konvensi Wajib

### 1. Uang = integer CENTS
Semua operasi moneter dihitung dalam **sen (integer)**, bukan float. Pakai `toCents()` / `fromCents()` (lihat `WalletService`). Kolom DB `decimal(20,2)`; cast `decimal:2` mengembalikan string.

### 2. Mutasi saldo harus lewat `WalletService`
Jangan update kolom `balance` langsung. Selalu `credit()`/`debit()` agar `balance_mutations` tercatat dan row di-lock (`lockForUpdate`) dalam `DB::transaction`.

### 3. Callback harus IDEMPOTENT
Provider me-retry callback hingga 3x. `TransactionService::syncStatusFromProvider()` mengunci row transaksi dan hanya kredit saldo sekali (guard `status === success`). Jangan tambah logika kredit di luar method ini.

### 4. Signature SNAP
Format string-to-sign: `METHOD:path:accessToken:sha256(body):timestamp`. Asymmetric untuk access token, symmetric (HMAC-SHA512) untuk transaksi & verifikasi callback. Body yang di-sign harus persis sama dengan body yang dikirim (raw string).

### 5. REDAKSI nama provider (KRITIS)
Nama provider **TIDAK BOLEH** muncul di:
- path route, nama parameter response JSON, pesan error, URL webhook,
- nama class/file service (gunakan generik: `PaymentGatewayService`, `provider`),
- apapun yang berpotensi terekspos ke client (termasuk nama tabel — hindari nama tabel ber-brand, gunakan `provider_settings`/`provider_tokens`).

Provider boleh disebut hanya di: `config/payment.php`, log internal, dashboard admin (Filament).

### 6. Response JSON konsisten
Gunakan trait `App\Support\ApiResponse`:
```json
{ "success": true,  "message": "...", "data": { } }
{ "success": false, "message": "...", "errors": null }
```

### 7. Enum
Status/payment/balance pakai enum di `app/Enums/` (backed string enum), di-cast di model. Jangan hardcode string status.

## Testing

- `tests/Unit/SignatureServiceTest.php` — tanpa DB.
- `tests/Feature/*` — pakai `RefreshDatabase` (sqlite `:memory:` di `phpunit.xml`).
- Money assertion pakai string persis (`'9900.00'`), bukan float.

## Catatan Integrasi Provider

- Field payload SNAP (`qrContent`, `expiredDate`, `serviceCode`, `transactionStatus`, header callback) masih **asumsi standar BI SNAP** — verifikasi ke dokumentasi resmi provider sebelum go-live. Ada TODO di `PaymentGatewayService` dan `TransactionService`.
