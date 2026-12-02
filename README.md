## Quick Migrate Guide

```bash
git clone https://github.com/ludymisc/Ilsogno
cd ilsogno-app

composer install
npm install
npm run build

cp .env.example .env
php artisan key:generate
```

## Fill .env

| Variabel `.env` | Fungsi | Contoh / Nilai Lokal | Catatan untuk Teman Kelompok |
| --- | --- | --- | --- |
| `APP_NAME` | Nama aplikasi / judul panel | `"Ilsogno POS"` | Boleh pakai tanda kutip jika ada spasi; kosongkan di `.env.example` atau isi nama project |
| `APP_ENV` | Lingkungan jalan aplikasi | `local` | Biarkan `local` saat pengembangan di komputer masing-masing |
| `APP_KEY` | Kunci enkripsi sesi, cookie, dan data Laravel | *(kosong di `.env.example`)* | Jalankan `php artisan key:generate` di `.env` masing-masing setelah *clone* |
| `APP_DEBUG` | Menampilkan detail error dan stack trace | `true` | Pakai `true` saat dev lokal; ubah ke `false` jika dipakai di lingkungan publik |
| `APP_URL` | Base URL aplikasi yang diakses browser | `http://localhost:8000` | Sesuaikan port atau domain lokal bila menjalankan server di port lain |
| `DB_CONNECTION` | Driver database yang dipakai | *database yang dipakai* | pgsql atau msyql atau sqlite |
| `DB_HOST` | Alamat host server database | `127.0.0.1` | Gunakan `127.0.0.1` atau `localhost` sesuai konfigurasi database lokal |
| `DB_PORT` | Port koneksi database | *port database anda* | Port default Database |
| `DB_DATABASE` | Nama database target | *nama database anda* | Buat dulu database kosong ini di PostgreSQL sebelum `php artisan migrate` |
| `DB_USERNAME` | Username koneksi database | *isi dengan username anda* | Sesuaikan dengan user PostgreSQL di mesin masing-masing |
| `DB_PASSWORD` | Password user database | *isi dengan password db anda* | Jangan tulis password asli ke `.env.example`; isi di `.env` lokal masing-masing |

## Create database
```bash
php artisan migrate
php artisan migrate:fresh --seed
```

# New Feature
added upload image for product