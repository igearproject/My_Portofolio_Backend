# Cara Migrate Production Tanpa Menghapus Data

Semua migrasi baru bersifat **additive**:

| Migrasi | Yang dilakukan |
|---|---|
| `add_expires_at_to_personal_access_tokens_table` | Menambah kolom `expires_at` (nullable) |
| `add_performance_indexes` | Menambah 5 index |
| `create_jobs_table` | Membuat tabel `jobs` baru |

Tidak ada `DROP TABLE`, `DROP COLUMN`, `DELETE`, atau `UPDATE` data lama.

## Opsi A — lewat Artisan (paling mudah)

Jika Anda punya akses shell ke server:

```bash
cd /path/ke/backend

# 1. Backup (wajib)
mysqldump -u USER -p NAMA_DB > backup_$(date +%F_%H%M).sql

# 2. Migrate
php artisan down
php artisan migrate --force
php artisan up
```

`php artisan migrate` hanya menjalankan migrasi yang belum pernah jalan. Jangan pakai `migrate:fresh` atau `migrate:refresh` karena keduanya menghapus tabel.

## Opsi B — lewat file SQL (phpMyAdmin / CLI)

Gunakan file `docs/migrate-production.sql`.

### Via CLI

```bash
mysqldump -h HOST -u USER -p NAMA_DB > backup_$(date +%F_%H%M).sql
mysql -h HOST -u USER -p NAMA_DB < docs/migrate-production.sql
```

### Via phpMyAdmin

1. Pilih database production.
2. Tab **Import** → pilih `docs/migrate-production.sql` → **Go**.
3. Jika phpMyAdmin menolak `DELIMITER`, buka file dan jalankan isi procedure secara manual, atau gunakan CLI.

Script ini **idempotent**: aman dijalankan dua kali. Objek yang sudah ada akan dilewati, dan baris di tabel `migrations` hanya ditambahkan jika belum ada.

## Verifikasi setelah migrate

```sql
SHOW COLUMNS FROM personal_access_tokens LIKE 'expires_at';

SHOW INDEX FROM pages WHERE Key_name = 'pages_publish_publish_time_index';
SHOW INDEX FROM list_components WHERE Key_name = 'list_components_page_id_order_number_index';
SHOW INDEX FROM message_list WHERE Key_name = 'message_list_created_at_index';
SHOW INDEX FROM images WHERE Key_name = 'images_created_at_index';
SHOW INDEX FROM components WHERE Key_name = 'components_name_index';

SHOW TABLES LIKE 'jobs';

SELECT migration, batch FROM migrations WHERE migration LIKE '2026_12_02_%';
```

Cek juga jumlah data lama tidak berubah:

```sql
SELECT COUNT(*) FROM pages;
SELECT COUNT(*) FROM message_list;
SELECT COUNT(*) FROM images;
```

Lalu di aplikasi:

```bash
php artisan migrate:status
```

Ketiga migrasi harus berstatus **Ran**.

## Catatan

- Buat index pada jam sepi. Di MySQL, `ALTER TABLE ... ADD INDEX` bisa mengunci tabel sebentar, terutama jika `message_list`/`images` sudah besar.
- Script sudah diuji pada MariaDB 10.11: dijalankan dua kali, semua data lama tetap utuh.
- Queue email baru aktif jika `QUEUE_CONNECTION=database` (atau `redis`) dan `php artisan queue:work` berjalan.
