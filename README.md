# ARSIP-BKSDA

Aplikasi web untuk mengelola arsip BKSDA: mengunggah dokumen, membaca PDF dan register Excel, meninjau hasil ekstraksi, mengelola metadata arsip, serta mengekspor data.

## Fitur

- Login dan dashboard ringkasan arsip.
- Unggah PDF, XLS, dan XLSX dengan validasi format berkas.
- Ekstraksi teks PDF digital dan OCR lokal untuk PDF hasil pindai menggunakan Tesseract bahasa Indonesia.
- Impor register BKSDA dari Excel, termasuk pemrosesan melalui antrean.
- Pratinjau dokumen dan formulir review dalam satu halaman; hasil OCR dapat ditandai untuk verifikasi.
- Pemrosesan ulang dengan AI sebagai opsi manual. Kredensial AI dikelola dari menu **Pengaturan Sistem → Kredensial AI**.
- Metadata standar BKSDA, filter arsip, klasifikasi retensi JRA, dan ekspor Excel/PDF.
- Panduan penggunaan di dalam aplikasi.

## Persyaratan

Panduan ini menggunakan Ubuntu/Debian sebagai laptop server.

- PHP 8.2 atau lebih baru dan ekstensi PDO SQLite.
- Composer 2.
- Node.js 18 atau lebih baru dan npm.
- Tesseract OCR beserta data bahasa Indonesia (`ind`).
- Poppler (`pdftoppm`) untuk mengubah halaman PDF menjadi gambar OCR.
- Git.

Laptop lain yang membuka aplikasi cukup memiliki browser dan terhubung ke jaringan yang sama; PHP dan database hanya dipasang di laptop server.

## Instalasi baru di laptop server

### 1. Pasang dependensi sistem

```bash
sudo apt update
sudo apt install -y git curl unzip composer nodejs npm \
  php-cli php-mbstring php-xml php-curl php-sqlite3 php-zip php-gd php-bcmath php-intl \
  tesseract-ocr tesseract-ocr-ind poppler-utils
```

Pastikan alat OCR tersedia dan Tesseract menampilkan bahasa `ind`:

```bash
php -v
composer --version
node --version
tesseract --list-langs
pdftoppm -v
```

### 2. Ambil kode dan pasang dependensi aplikasi

```bash
git clone --branch update/arsip-bksda-nov-2026 \
  https://github.com/WoodenChest-Dev/arsip-bksda.git arsip-bksda
cd arsip-bksda
composer install --no-interaction
npm ci
npm run build
cp .env.example .env
```

### 3. Atur lingkungan lokal

Buat database SQLite:

```bash
touch database/database.sqlite
pwd
```

Edit `.env`. Ganti `<IP-LAPTOP-SERVER>` dengan alamat IPv4 laptop server dan `<PATH-PROYEK>` dengan lokasi absolut dari perintah `pwd`.

```dotenv
APP_ENV=local
APP_DEBUG=false
APP_URL=http://<IP-LAPTOP-SERVER>:8000

DB_CONNECTION=sqlite
DB_DATABASE=<PATH-PROYEK>/database/database.sqlite

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=database
```

Kemudian buat application key, tabel database, dan akun operator:

```bash
php artisan key:generate
php artisan migrate --force
php artisan make:filament-user
```

Ikuti prompt untuk membuat email dan kata sandi operator. Jangan jalankan `php artisan db:seed` pada server yang akan dipakai bersama: seeder bawaan membuat akun demo dengan kata sandi yang tidak aman.

### 4. Jalankan aplikasi dan antrean

Buka dua terminal di folder proyek. Biarkan keduanya tetap berjalan.

Terminal pertama — worker untuk impor dan ekstraksi latar belakang:

```bash
php artisan queue:work --queue=file-extraction,ai-processing,default --tries=1
```

Terminal kedua — server web yang dapat menerima koneksi dari jaringan lokal:

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

Untuk melihat alamat IPv4 server:

```bash
hostname -I
```

Izinkan koneksi TCP port `8000` hanya dari jaringan lokal melalui firewall. Contoh jika subnet Wi-Fi adalah `192.168.100.0/24`:

```bash
sudo ufw allow from 192.168.100.0/24 to any port 8000 proto tcp
```

Sesuaikan subnet dengan jaringan yang digunakan. Jangan membuka port ini ke internet publik.

## Mengakses dari laptop lain

1. Sambungkan laptop client ke Wi-Fi/LAN yang sama dengan laptop server.
2. Buka browser dan kunjungi `http://<IP-LAPTOP-SERVER>:8000/admin`.
3. Login menggunakan akun operator yang dibuat dengan `php artisan make:filament-user`.

Contoh: jika alamat IPv4 laptop server `192.168.100.76`, buka `http://192.168.100.76:8000/admin`. Alamat IP dapat berubah saat laptop tersambung ulang ke jaringan; jalankan `hostname -I` lagi bila aplikasi tidak dapat diakses.

Pastikan laptop server tidak tidur dan kedua perintah (`queue:work` dan `artisan serve`) tetap berjalan. Jika server hanya perlu digunakan pada laptop itu sendiri, gunakan `http://127.0.0.1:8000/admin`.

## Cara menggunakan aplikasi

1. Login, lalu buka **Unggah Arsip**.
2. Unggah PDF untuk ekstraksi teks/OCR atau pilih impor register untuk berkas XLS/XLSX.
3. Tunggu status antrean selesai. Jika status tetap **Pending**, pastikan worker `queue:work` aktif.
4. Buka hasil review, periksa pratinjau dokumen dan metadata, lalu koreksi atau tandai bagian yang perlu verifikasi.
5. Simpan hasil. Kelola arsip dan filter data melalui **Data Terpilah**; ekspor baris terpilih ke Excel atau PDF.
6. Untuk menggunakan fallback AI, tambahkan kredensial provider melalui menu **Kredensial AI** terlebih dahulu.

## Pembaruan kode

Setelah mengambil perubahan terbaru:

```bash
composer install --no-interaction
npm ci
npm run build
php artisan migrate --force
```

Mulai ulang server web dan worker queue setelah pembaruan. Jangan mengganti `APP_KEY` pada instalasi yang sudah menyimpan data terenkripsi.

## Backup dan keamanan

- Backup database `database/database.sqlite` dan berkas arsip privat di `storage/app/private` secara berkala.
- Gunakan kata sandi kuat dan jangan bagikan akun operator.
- `APP_DEBUG` harus tetap `false` saat aplikasi diakses perangkat lain.
- Server `artisan serve` ditujukan untuk pengembangan/jaringan lokal tepercaya, bukan hosting internet publik. Untuk akses publik, gunakan deployment Laravel dengan web server, HTTPS, worker terkelola, firewall, dan database yang dikelola dengan aman.
- Jangan mengunggah `.env`, kredensial AI, database, atau berkas arsip ke repositori.

## Pengujian

```bash
php artisan test
```
