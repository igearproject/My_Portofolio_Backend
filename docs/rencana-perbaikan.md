# Rencana Perbaikan Keamanan & Performa

Status: **selesai (kecuali item ditunda)** — branch `upgrade/laravel-13`
Acuan: `docs/testing-report.md`

## A. Keamanan

- [x] A1. Rate limit khusus `/api/auth/login` & `/api/auth/register` (5/menit)
- [x] A2. Rate limit endpoint publik `message-list` (5/menit) & verifikasi email (10/menit)
- [x] A3. Token Sanctum punya masa berlaku (`SANCTUM_EXPIRATION`, default 7 hari)
- [x] A4. Cookie `token-jwt`: `HttpOnly`, `SameSite=Lax`, `Secure` mengikuti `SESSION_SECURE_COOKIE`
- [x] A5. CORS: hapus wildcard `*`, pakai allowlist origin + pattern domain
- [x] A6. `APP_DEBUG=false` pada `.env` (produksi)
- [x] A7. Recipient `email_to` dibatasi ke `CONTACT_EMAIL` + validasi format email
- [x] A8. `AdminCheck` pakai `exists` role `admin` (tidak ter-shadow role lain)
- [x] A9. `baseUrlImage` tidak membocorkan path absolut server
- [x] A10. Sanitasi nama file upload & pesan exception verifikasi

## B. Performa

- [x] B1. Migration index: pages, list_components, message_list, images, components
- [x] B2. Cache publik `pages-publish` & `page/{url}` + invalidasi otomatis saat model berubah
- [x] B3. Email verifikasi & forward di-queue (`ShouldQueue`) + migration tabel `jobs`
- [x] B4. Query waktu pakai `now()` langsung (bukan format string Carbon)
- [x] B5. `AdminCheck` satu query `exists`
- [ ] B6. Paginasi `/api/components` — **ditunda** (mengubah kontrak API, perlu koordinasi frontend)
- [x] B7. Catatan deploy: `php artisan optimize`, OPcache, index MySQL (dokumentasi di laporan)

## C. Pengujian

- [x] C1. Test rate limit login/register
- [x] C2. Test rate limit message
- [x] C3. Test token expiry
- [x] C4. Test recipient allowlist
- [x] C5. Test cache publik + invalidasi
- [x] C6. Test role ganda tidak men-shadow admin
- [x] C7. Test queued mail
- [x] C8. Jalankan seluruh suite — **102 passed (284 assertions)**

## D. Dokumentasi

- [x] D1. Update `docs/testing-report.md` dengan status perbaikan
- [x] D2. Catat variabel `.env` baru (`SANCTUM_EXPIRATION`, `CONTACT_EMAIL`, `CORS_ALLOWED_ORIGINS`)

## E. Sisa pekerjaan (opsional, belum dikerjakan)

- [ ] E1. Unique index `roles.user_id` atau kolom `users.is_admin`
- [ ] E2. Kebijakan password lebih kuat + lockout/2FA admin
- [ ] E3. Nonaktifkan registrasi publik / tambah verifikasi email saat register
- [ ] E4. Validasi MIME & ukuran upload gambar
- [ ] E5. Sanitasi HTML komponen di server
- [ ] E6. HTTP cache/ETag, full-text search, object storage/CDN
- [ ] E7. Aktifkan `QUEUE_CONNECTION=database/redis` + jalankan worker di server

## Catatan / risiko implementasi

- Cache memakai payload array (bukan objek) agar aman terhadap `serializable_classes=false` di Laravel 13.
- Queue memakai driver yang sedang aktif; dengan `QUEUE_CONNECTION=sync` email tetap terkirim langsung. Untuk async, set `database`/`redis` dan jalankan worker.
- Rate limit memakai cache store; pada produksi gunakan Redis agar konsisten antar node.
- `auth:sanctum` masih menerima session web (`sanctum.guard = ['web']`), jadi cookie session yang aktif bisa mengakses API tanpa token. `SameSite=Lax` mengurangi risiko CSRF; jika API murni token, kosongkan guard web.
- Migrasi `add_expires_at_to_personal_access_tokens_table` diperlukan karena Sanctum 4 menulis kolom `expires_at`, sedangkan migration lama belum memilikinya.
