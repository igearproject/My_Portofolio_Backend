# Laporan Pengujian & Audit Singkat — My Portofolio Backend

Tanggal: 2 Desember 2026
Framework: Laravel 13.45.0 · PHP 8.3.6 · PHPUnit 12.5
Database pengujian: SQLite in-memory (`DB_DATABASE=:memory:`) · Mail: fake

## 1. Ringkasan

- **102 test, 284 assertion — semua lulus** (`php artisan test`).
- Seluruh endpoint API (auth, pages, components, list-components, images, email-list, message-list) dan route web diuji, termasuk kasus validasi, otorisasi, 404, rate limit, cache, dan alur verifikasi email.
- 10 bug/fragilitas ditemukan dan diperbaiki selama pembuatan test.
- Perbaikan keamanan & performa dari `docs/rencana-perbaikan.md` sudah diterapkan; sisa pekerjaan ada di bagian 5 dan 6.

## 2. Cara menjalankan

```bash
cd backend
php artisan test                    # semua test
php artisan test --filter=PageTest  # satu kelas
```

Test memakai SQLite in-memory dan `Mail::fake()`, jadi tidak menyentuh database/SMTP produksi.

## 3. Cakupan pengujian

| Fitur | File test | Jumlah |
|---|---|---|
| Register, login, me, logout, token, rate limit, expiry | `tests/Feature/AuthTest.php` | 15 |
| Middleware admin + CRUD halaman + halaman publik + cache | `tests/Feature/PageTest.php` | 17 |
| CRUD komponen, pencarian, attach/detach halaman | `tests/Feature/ComponentTest.php` | 14 |
| CRUD list component, urutan otomatis, change order | `tests/Feature/ListComponentTest.php` | 13 |
| Upload, daftar, edit, hapus gambar | `tests/Feature/ImageTest.php` | 11 |
| CRUD email list + verifikasi email | `tests/Feature/EmailListTest.php` | 13 |
| Kirim pesan publik, edit/hapus, email verifikasi, rate limit | `tests/Feature/MessageListTest.php` | 14 |
| CORS allowlist | `tests/Feature/CorsTest.php` | 2 |
| Render halaman web (`/`, `/login`, `/register`, `/dashboard`, `/page/{slug}`) | `tests/Feature/WebRoutesTest.php` | 1 |
| Contoh bawaan | `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php` | 2 |

Helper test: `tests/Concerns/ApiHelpers.php` (membuat admin + role, token, page/component/image).

## 4. Bug & fragilitas yang ditemukan lalu diperbaiki

| # | Masalah | Dampak | Perbaikan |
|---|---|---|---|
| 1 | Pencarian gambar memakai class `Component` yang tidak di-import | `GET /api/images?search=` → HTTP 500 | Ganti ke model `Image` |
| 2 | `getOne` gambar memakai `->get()` | ID tidak ada tetap 200 + array kosong | `->first()` + 404 |
| 3 | `edit` list component menulis kolom `name/html/data/style/script` yang tidak ada di tabel | Edit → HTTP 500; respons sukses pun 404 | Update `order_number/page_id/component_id`, return 200 |
| 4 | `edit` pesan mengecek `EmailList::where('id', $id)` (ID pesan, bukan email) | Ganti pengirim selalu 404 | Cek berdasarkan `email_from_id` yang dikirim |
| 5 | Token verifikasi salah justru men-set `verified=false` | Email yang sudah terverifikasi bisa di-unverify orang lain | Tidak lagi mengubah state; pesan error generik |
| 6 | Update halaman parsial menghapus field lain | Kirim `title` saja → `url/type/publish` jadi null | Hanya update field yang ada di request |
| 7 | Nama file upload memakai nama asli mentah | Potensi path traversal & nama file berbahaya | `basename()` + sanitasi karakter + regex saat edit |
| 8 | Attach komponen/list ke page/komponen yang tidak ada | HTTP 500 (FK error) | Validasi `exists` → 400 |
| 9 | Edit halaman dengan URL duplikat | HTTP 500 (unique constraint) | Validasi `unique:pages,url,{id}` → 400 |
| 10 | Relasi `EmailList::messageList` dan `Component::listComponents` tertukar kolom | Relasi mengembalikan data salah | Kolom FK/local key dibetulkan |

## 5. Keamanan: perbaikan yang sudah diterapkan

| # | Temuan | Perbaikan |
|---|---|---|
| S1 | `POST /api/message-list` publik bisa dipakai spam/phishing karena `email_to` bebas | `config/portfolio.php` + `CONTACT_EMAIL`; validasi `Rule::in` dan format email. Test: `test_message_rejects_recipients_other_than_the_owner` |
| S2 | Token Sanctum tidak pernah kedaluwarsa | `SANCTUM_EXPIRATION` (default 7 hari) di `config/sanctum.php`; Sanctum 4 menolak token yang lebih tua dari batas. Test: `test_expired_token_is_rejected` |
| S3 | Endpoint login/register/message/verifikasi bisa di-brute force | `throttle:5,1` untuk login, register, message; `throttle:10,1` untuk verifikasi. Setiap endpoint memakai prefix bucket sendiri (`auth-login`, `auth-register`, `contact-message`, `email-verify`) agar kuota login tidak memblokir form kontak, dan sebaliknya. Test: `test_login_is_rate_limited`, `test_register_is_rate_limited`, `test_message_endpoint_is_rate_limited`, `test_login_rate_limit_does_not_block_registration`, `test_registration_rate_limit_does_not_block_public_message` |
| S4 | CORS wildcard + credentials | Allowlist `CORS_ALLOWED_ORIGINS` + pattern domain; test memastikan origin asing tidak direfleksikan. Test: `CorsTest` |
| S5 | Cookie `token-jwt` tidak `HttpOnly`/`SameSite`, tidak `Secure` | Cookie sekarang `HttpOnly`, `SameSite=Lax`, `Secure` mengikuti `SESSION_SECURE_COOKIE` |
| S6 | `APP_DEBUG=true` pada `.env` berisi kredensial produksi | `.env` diubah ke `APP_DEBUG=false`; `.env.example` tetap aman untuk dev |
| S7 | Role ganda bisa men-shadow admin | `AdminCheck` memakai `exists()` khusus role `admin`. Test: `test_duplicate_roles_do_not_shadow_admin_access` |
| S8 | `baseUrlImage` membocorkan path absolut server | Diganti `url('uploads')`; test memeriksa nilainya |
| S9 | Nama file upload mentah | `basename()` + sanitasi + regex validasi (sudah diperbaiki di bagian 4) |
| S10 | Exception verifikasi bocor ke response | Pesan generik; state `verified` tidak diubah saat token salah |

## 5b. Risiko yang masih tersisa

| Tingkat | Temuan | Rekomendasi |
|---|---|---|
| Sedang | Password minimal 6 karakter, tanpa lockout/2FA | Naikkan minimal 8–12, cek password bocor, 2FA untuk admin |
| Sedang | Registrasi publik terbuka | Tambah verifikasi email saat register, captcha, atau nonaktifkan register bila tidak dipakai |
| Sedang | Session web juga diterima `auth:sanctum` (`sanctum.guard = ['web']`) | Jika API murni token, set `SANCTUM_GUARD`/guard kosong; `SameSite=Lax` sudah mengurangi CSRF |
| Rendah | Komponen menyimpan HTML/script mentah dan dikirim ke publik | Sanitasi HTML di server/frontend; batasi `script` hanya untuk admin tepercaya |
| Rendah | Tidak ada unique index `roles.user_id` | Tambah unique index atau kolom `users.is_admin` |
| Rendah | Verifikasi email memakai token di URL | Pertimbangkan token sekali pakai berumur pendek + hash di DB |
| Rendah | Upload gambar tanpa validasi MIME/ukuran | Validasi `image|mimes:...|max:2048` dan generate nama acak |

## 6. Performa: yang sudah diterapkan & sisa peluang

| Status | Optimasi | Detail |
|---|---|---|
| ✅ | Index database | `pages(publish, publish_time)`, `list_components(page_id, order_number)`, `message_list(created_at)`, `images(created_at)`, `components(name)` — migrasi `2026_12_02_000001` |
| ✅ | Cache halaman publik | `App\Support\ContentCache` (TTL 5 menit, versioned key) untuk `pages-publish` dan `page/{url}`; otomatis invalidasi lewat model event `saved`/`deleted` |
| ✅ | Query waktu | `Carbon::now()->format(...)` diganti `now()` agar index `publish_time` terpakai |
| ✅ | Query admin | `AdminCheck` menjadi satu query `exists()` dan tidak ter-shadow role lain |
| ✅ | Antrikan email | `EmailVerification` & `MailToMe` implement `ShouldQueue`; migration tabel `jobs`. **Aktif hanya jika `QUEUE_CONNECTION=database/redis` dan worker dijalankan** |
| ⏳ | Paginasi `/api/components` | Ditunda — mengubah kontrak API dan perlu penyesuaian frontend |
| ⏳ | HTTP cache | Tambah `Cache-Control`/`ETag` untuk GET publik; `immutable` untuk file gambar |
| ⏳ | Pencarian | `LIKE '%kata%'` tidak memakai index; pakai full-text/prefix search bila data besar, escape `%`/`_` |
| ⏳ | Deploy | `php artisan optimize` (config/route/view cache), OPcache, buffer pool MySQL, gzip/brotli |
| ⏳ | Media | Pindahkan upload ke object storage/CDN + thumbnail; jangan layani file besar lewat PHP |

Catatan queue: dengan `QUEUE_CONNECTION=sync` (default `.env` saat ini) email tetap dikirim langsung. Untuk mendapat manfaat performa, set `QUEUE_CONNECTION=database` (tabel `jobs` sudah disediakan) atau `redis`, lalu jalankan `php artisan queue:work`. Tanpa worker, email tidak akan terkirim.

Estimasi: cache halaman publik + index + queue email adalah tiga perubahan dengan rasio manfaat/usaha terbaik. Untuk endpoint baca publik, cache 5 menit sudah menurunkan beban DB hampir 100% pada trafik berulang.

## 7. Catatan lingkungan & deployment

- Suite berjalan di SQLite in-memory; perilaku MySQL (tipe kolom, index, FK) tetap perlu diuji di staging.
- `phpunit.xml` sekarang mengaktifkan `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:`.
- `storage/app/public` + symlink `public/storage` sudah aktif.
- Migrasi baru: `2026_12_02_000000_add_expires_at_to_personal_access_tokens_table`, `2026_12_02_000001_add_performance_indexes`, `2026_12_02_000002_create_jobs_table`. Jalankan `php artisan migrate` di staging/produksi.
- Alternatif tanpa Artisan: `docs/migrate-production.sql` (additive + idempotent, sudah diuji di MariaDB 10.11). Panduan: `docs/cara-migrate-production.md`.
- Variabel `.env` baru: `SANCTUM_EXPIRATION`, `CONTACT_EMAIL`, `CORS_ALLOWED_ORIGINS` (lihat `.env.example`).
- Perubahan ada di branch `upgrade/laravel-13` dan belum di-commit.
- Checklist lengkap ada di `docs/rencana-perbaikan.md`.
