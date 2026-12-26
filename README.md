# E-Commerce Backend API (Laravel)

Backend REST API untuk aplikasi E-Commerce **Flutter** dengan stack:
**Flutter | REST API (Laravel 13) | Firebase (Auth & FCM) | SQLite (Cart Lokal) | Google Maps**

---

## Struktur Folder Backend

```text
ecommerce_backend/
├── app/
│   ├── Console/
│   │   └── Commands/                  # F09: Scheduled command auto-cancel pesanan expired & kembalikan stok
│   ├── Enums/                         # Enum: Role, OrderStatus, PaymentStatus, PaymentMethod
│   ├── Events/                        # F13: Event sistem (OrderCreated, PaymentSubmitted, PaymentVerified, OrderStatusUpdated)
│   ├── Listeners/                     # F13: Listener simpan riwayat notifikasi & kirim push FCM
│   ├── Http/
│   │   ├── Controllers/
│   │   │   └── Api/
│   │   │       └── V1/
│   │   │           ├── Auth/          # F01: Verifikasi Firebase ID Token, profil sesi, logout
│   │   │           ├── Public/        # F05, F06: Katalog, pencarian/filter produk, detail produk, kategori, kurir
│   │   │           ├── Customer/      # F02, F08, F09, F12, F14, F15: Profil, alamat, checkout, bayar, pesanan, ulasan, data invoice
│   │   │           ├── Admin/         # F03, F04, F10, F11, F16: Kategori, produk, verifikasi bayar, status pesanan, dashboard
│   │   │           ├── Shared/        # F13: Registrasi FCM device token & inbox notifikasi
│   │   │           └── Webhook/       # F09: Callback payment gateway (opsional Midtrans Snap sandbox)
│   │   ├── Middleware/                # F01: VerifyFirebaseToken, EnsureRole (admin / customer)
│   │   ├── Requests/
│   │   │   ├── Auth/                  # FormRequest autentikasi
│   │   │   ├── Customer/              # FormRequest profil, alamat, checkout, pembayaran, ulasan
│   │   │   ├── Admin/                 # FormRequest kategori, produk, verifikasi bayar, update status/resi
│   │   │   └── Shared/                # FormRequest FCM token
│   │   └── Resources/                 # JSON API Resource agar format respons ke Flutter konsisten
│   ├── Models/                        # Model Eloquent (User, Address, Category, Product, Order, Payment, Review, dll.)
│   ├── Policies/                      # Otorisasi kepemilikan alamat/pesanan/ulasan & akses Admin
│   ├── Providers/                     # Service provider Laravel
│   ├── Services/
│   │   ├── Auth/                      # FirebaseAuthService (verifikasi ID token & sinkronisasi user)
│   │   ├── Cart/                      # Validasi item keranjang SQLite ke stok & harga terbaru di server
│   │   ├── Order/                     # Transaksi checkout atomik, snapshot alamat/item, state machine status
│   │   ├── Payment/                   # Proses transfer manual & integrasi Midtrans sandbox (opsional)
│   │   ├── Shipping/                  # Hitung ongkir dari berat total & jasa kirim
│   │   ├── Review/                    # Simpan ulasan & hitung ulang rata-rata rating produk
│   │   ├── Dashboard/                 # Query agregasi F16 (pesanan per status, pendapatan, produk terlaris)
│   │   ├── Notification/              # Integrasi Firebase Cloud Messaging (FCM) & riwayat notifikasi
│   │   └── Media/                     # Upload & hapus gambar (avatar, produk, bukti transfer)
│   └── Support/                       # Helper format respons API standar (success / error / pagination)
├── bootstrap/                         # Konfigurasi bootstrap Laravel (routing, middleware, exception JSON API)
├── config/                            # Konfigurasi aplikasi (+ rencana firebase.php, midtrans.php, ecommerce.php)
├── database/
│   ├── factories/                     # Factory untuk seeding & testing
│   ├── migrations/                    # Skema tabel database
│   └── seeders/                       # Data awal (admin, kategori, produk, kurir)
├── routes/
│   ├── api/                           # Pemisahan route API per modul (auth, public, customer, admin, webhook)
│   ├── console.php                    # Registrasi scheduler & artisan command
│   └── web.php                        # Route web default
├── storage/
│   └── app/
│       ├── public/
│       │   ├── avatars/               # F02: Foto profil pelanggan
│       │   └── products/              # F04: Gambar produk (galeri)
│       └── private/
│           └── payment-proofs/        # F09: Bukti transfer (disimpan private, diakses via endpoint ber-autentikasi)
└── tests/
    ├── Feature/
    │   └── Api/
    │       └── V1/
    │           ├── Auth/
    │           ├── Public/
    │           ├── Customer/
    │           ├── Admin/
    │           └── Webhook/
    └── Unit/
```

---

## Ringkasan Pemetaan User Flow (F01–F16)

| Kode | Fungsi | Role | Lokasi Utama di Backend |
| :--- | :--- | :--- | :--- |
| **F01** | Registrasi dan Login | Admin, Pelanggan | `Controllers/Api/V1/Auth`, `Middleware`, `Services/Auth` |
| **F02** | Kelola Profil dan Alamat | Pelanggan | `Controllers/Api/V1/Customer`, `Requests/Customer`, `storage/app/public/avatars` |
| **F03** | Kelola Kategori Produk | Admin | `Controllers/Api/V1/Admin`, `Requests/Admin` |
| **F04** | Kelola Produk | Admin | `Controllers/Api/V1/Admin`, `Services/Media`, `storage/app/public/products` |
| **F05** | Katalog dan Pencarian Produk | Pelanggan | `Controllers/Api/V1/Public` |
| **F06** | Detail Produk | Pelanggan | `Controllers/Api/V1/Public`, `Http/Resources` |
| **F07** | Kelola Keranjang Belanja | Pelanggan | *SQLite di Flutter* (backend hanya validasi item saat checkout di F08) |
| **F08** | Checkout Pesanan | Pelanggan | `Controllers/Api/V1/Customer`, `Services/Cart`, `Services/Order`, `Services/Shipping` |
| **F09** | Pembayaran Pesanan | Pelanggan | `Controllers/Api/V1/Customer`, `Controllers/Api/V1/Webhook`, `Services/Payment`, `Console/Commands`, `storage/app/private/payment-proofs` |
| **F10** | Verifikasi Pembayaran | Admin | `Controllers/Api/V1/Admin`, `Services/Payment`, `Services/Order` |
| **F11** | Kelola Status Pesanan | Admin | `Controllers/Api/V1/Admin`, `Services/Order` |
| **F12** | Riwayat dan Lacak Pesanan | Pelanggan | `Controllers/Api/V1/Customer`, `Policies` |
| **F13** | Notifikasi Push *(Opsional)* | Admin, Pelanggan | `Controllers/Api/V1/Shared`, `Events`, `Listeners`, `Services/Notification` |
| **F14** | Ulasan dan Rating Produk | Pelanggan | `Controllers/Api/V1/Customer`, `Services/Review` |
| **F15** | Unduh Invoice | Pelanggan | `Controllers/Api/V1/Customer` *(PDF dibuat di Flutter; backend menyediakan data invoice)* |
| **F16** | Dashboard Penjualan | Admin | `Controllers/Api/V1/Admin`, `Services/Dashboard` |

---

## Catatan Tabel Database Utama

Rancangan tabel yang disarankan saat membuat migration:

- `users` (`firebase_uid`, `name`, `email`, `phone`, `avatar_path`, `role`, `is_active`)
- `addresses` (`user_id`, `recipient_name`, `phone`, `full_address`, `latitude`, `longitude`, `is_primary`)
- `categories` (`name` unique, `description`)
- `products` (`category_id`, `name`, `description`, `price`, `stock`, `weight_grams`, `sold_count`, `rating_avg`, `rating_count`, `is_active`)
- `product_images` (`product_id`, `path`, `sort_order`)
- `shipping_couriers` (`code`, `name`, `rate_per_kg`, `etd`, `is_active`)
- `vouchers` *(opsional)* (`code`, `discount_type`, `value`, `min_purchase`, `quota`, `expired_at`, `is_active`)
- `orders` (`order_number`, `invoice_number`, `user_id`, `status`, snapshot alamat & kurir, `subtotal`, `shipping_cost`, `discount_amount`, `total`, `tracking_number`, `payment_deadline`, `cancel_reason`, `completed_at`)
- `order_items` (`order_id`, `product_id`, snapshot `product_name`/`price`/`weight_grams`, `qty`, `subtotal`)
- `order_status_logs` (`order_id`, `from_status`, `to_status`, `note`, `changed_by`, `created_at`)
- `payments` (`order_id`, `method`, `status`, `amount`, `bank_name`, `sender_name`, `proof_path`, `gateway_ref`, `rejection_reason`, `verified_by`, `verified_at`)
- `reviews` (`order_item_id` unique, `order_id`, `product_id`, `user_id`, `rating`, `comment`)
- `device_tokens` (`user_id`, `fcm_token` unique, `platform`, `last_used_at`)
- `notifications` (`user_id`, `type`, `title`, `body`, `data`, `read_at`)

---

## Setup Lingkungan & Catatan Penting

1. **Versi PHP:** Pastikan PHP yang aktif di terminal adalah **PHP 8.4+** (sesuai kebutuhan dependensi `vendor/` Laravel 13 di project ini).
2. **Aktifkan API Routing:**
   ```bash
   php artisan install:api
   ```
3. **Buat Symlink Storage Publik (avatar & gambar produk):**
   ```bash
   php artisan storage:link
   ```
4. **Install Laravel Boost (opsional untuk pengembangan berbantuan AI):**
   ```bash
   composer require laravel/boost --dev
   php artisan boost:install
   ```
5. **Keamanan File Bukti Bayar:** File bukti transfer pada `storage/app/private/payment-proofs/` tidak boleh diakses publik langsung; layani melalui endpoint API terautentikasi.
