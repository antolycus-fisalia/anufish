# Tindak lanjut laporan keamanan Anufish

Tanggal: 3 Desember 2026. Dasar: laporan EDUSAFE, Bank Sampah, dan screenshot ZAP
pengujian 19 November 2026. Perubahan ini dilakukan pada kode lokal; belum merupakan
bukti bahwa server publik sudah memakai perubahan atau bebas kerentanan.

## Perubahan aplikasi

| Temuan | Penanganan |
| --- | --- |
| Avatar sidebar tetap inisial | Sidebar dan profil menggunakan resolver foto yang sama, dengan inisial cadangan bila gambar tidak tersedia. Nama file unggahan baru berbeda sehingga URL ikut berubah. |
| Gambar tidak tampil di moderasi | Detail moderasi menampilkan gambar unggahan, judul sebagai teks alternatif, dan placeholder jika gagal dimuat. Akses admin tetap diperiksa. |
| Header keamanan kurang | Middleware global menambahkan CSP, X-Frame-Options, nosniff, Referrer-Policy, no-store, dan HSTS pada HTTPS. Respons error juga diberi header. |
| Cookie sesi | Default Secure aktif untuk APP_ENV=production; HttpOnly dan SameSite=Lax dipertahankan. XSRF-TOKEN tetap dapat dibaca JavaScript sesuai mekanisme Laravel. |
| Pesan debug | APP_ENV=production menonaktifkan debug aplikasi meski APP_DEBUG tidak sengaja bernilai true. |
| Jalur gambar | Daftar pola jalur yang diizinkan membatasi avatar, gambar artikel, pembersihan file artikel/avatar, dan pembacaan foto scan ke direktori dan format gambar masing-masing. |
| SQL Injection | Alur register/login tetap menggunakan Eloquent dan parameter binding. Ditambahkan pengujian input mirip SQL sebagai data dan penolakan bypass login. Alert historis belum dinyatakan false positive ataupun terkonfirmasi. |
| Skrip eksternal/SRI | Layout saat ini memakai bundel Vite lokal, bukan skrip CDN. CSP membatasi skrip ke origin sendiri dan nonce per request. |
| Dependensi alat build | npm audit awal melaporkan 4 paket terdampak (concurrently, shell-quote, vite, ws). Lockfile diperbarui dalam rentang versi kompatibel; npm audit fix kemudian melaporkan 0 kerentanan. Ini temuan dependensi tambahan, bukan pembuktian alert ZAP historis. |
| Dependensi PHP | Composer audit awal menemukan 19 advisory pada 6 paket. Laravel diperbarui dari 13.34.0 ke 13.45.0; html-sanitizer 7.4.25, http-foundation/http-kernel 8.1.13, mailer/routing 8.1.12, serta prompts 0.3.28. Setelah pembaruan tidak ada advisory yang dilaporkan. |

### Batas kebijakan CSP

CSP (Content Security Policy) membatasi sumber konten browser. Build Alpine standar
masih memerlukan `unsafe-eval` untuk ekspresi komponennya. Inline script/event handler
tidak diizinkan; style inline masih diperlukan untuk Alpine dan komponen UI. Gambar
HTTPS eksternal diperbolehkan untuk foto ikan dan konten artikel. CSP sengaja tidak
dipasang pada APP_ENV=local agar Vite dev server/HMR berjalan; staging/production
harus memakai hasil `npm run build`. Ini bukan kebijakan CSP paling ketat.

HSTS hanya untuk host saat ini; tidak menambahkan includeSubDomains/preload tanpa
memastikan semua subdomain mendukung HTTPS. CSP tidak menggantikan sanitasi HTML.

## Penerapan server

File `deploy/nginx-security.conf` dan `deploy/php-security.ini` merupakan konfigurasi
untuk dipasang, belum konfigurasi server yang sudah aktif. Header file statis harus
diatur di nginx/CDN karena request tersebut tidak melalui Laravel.

1. Identifikasi versi PHP-FPM dan nginx beserta versi paket distribusinya. Cocokkan
   CVE dari ekspor ZAP dengan advisory vendor serta status patch/backport. Perbarui
   paket yang benar-benar terdampak; menyembunyikan nomor versi bukan patch.
2. Pastikan document root menunjuk `public/`, hanya front controller `index.php`
   dieksekusi, dotfile tidak disajikan, dan direktori upload tidak mengeksekusi PHP.
3. Terapkan snippet nginx pada virtual host HTTPS dan tinjau pewarisan add_header.
   Jangan menambahkan CSP statis pada respons PHP yang sudah memiliki CSP nonce.
   Jalankan `nginx -t` sebelum reload. Terapkan PHP ini pada FPM yang benar.
4. Set APP_ENV=production, APP_DEBUG=false, APP_URL sesuai URL publik,
   SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true, SESSION_SAME_SITE=lax.
   Pastikan tidak ada override env yang melemahkan cookie.
5. Bila TLS berakhir di reverse proxy, daftarkan hanya alamat proxy yang dipercaya
   dan pastikan X-Forwarded-Proto benar. Jangan mempercayai semua proxy begitu saja.
6. Pasang dependensi sesuai lockfile dengan `composer install --no-dev --optimize-autoloader`
   dan `npm ci`, jalankan `npm run build`, `php artisan storage:link` bila belum ada,
   `php artisan config:cache`, dan `php artisan view:cache` pada deployment.
7. Periksa login, profil, moderasi, upload, kamera, galeri, console CSP, dan header
   halaman normal/error/static pada KEDUA hostname yang disebut laporan.

## Temuan yang memerlukan bukti tambahan

- SQL Injection: ekspor alert berisi URL, parameter spesifik, attack, evidence,
  confidence, baseline request/response dan perbandingan yang berulang. Kendalikan
  token CSRF, sesi, validasi, redirect, rate limit dan konten dinamis saat retest.
- Path Traversal: perlu endpoint/parameter serta bukti akses file di luar batas.
  Penguatan jalur gambar lokal bukan bukti akar penyebab alert historis telah ditemukan.
- Big Redirect: body redirect besar bukan kebocoran dengan sendirinya. Periksa
  apakah ada data sensitif. Aplikasi memakai redirect standar Laravel; data dinamis
  diberi Cache-Control no-store. Jangan menghapus body respons semata untuk
  menyembunyikan alert pemindai.
- Authentication/Session Identified, timestamp, dan cache review adalah informasi
  untuk ditinjau, bukan otomatis celah. XSRF-TOKEN tanpa HttpOnly adalah disengaja.

## Koreksi laporan

Laporan EDUSAFE tidak boleh menganggap SQL Injection Critical terkonfirmasi hanya
berdasarkan alert. Screenshot memperlihatkan 4 kategori High, 3 Medium, 9 Low dan
4 Informational; angka ini berbeda dari jumlah instance dan kelompok pembahasan.
Laporan Bank Sampah lebih hati-hati tetapi kesimpulan keamanan umum tetap harus
dibatasi pada cakupan dan bukti pengujian. Pisahkan bug fungsional, indikasi keamanan,
kerentanan terkonfirmasi, dan status retest. Dua dokumen sumber tidak ditimpa.

## Verifikasi lokal

- PHPUnit: **323 tes, 1.809 assertions, seluruhnya lulus**, termasuk 8 tes regresi baru.
- Tes frontend Node: **35 tes lulus**.
- Build produksi Vite: **berhasil**.
- Pemeriksaan gaya Pint pada 10 file PHP yang diubah/ditambahkan: **lulus**.
- Validasi composer.json: **valid**.
- Audit dependensi npm: **0 kerentanan dilaporkan** setelah perbaikan.
- Audit dependensi Composer: **0 advisory dilaporkan** setelah perbaikan.

PHPUnit dijalankan dengan PHP 8.5.13 di container lokal terisolasi, SQLite in-memory,
penyimpanan palsu, dan kunci pengujian sintetis. Hasil ini tidak memvalidasi PHP/nginx
server publik atau seluruh variasi serangan SQL. Active scan ulang ZAP dan kamera
perangkat nyata masih belum terverifikasi.

### Pemeriksaan browser tambahan

Pemeriksaan memakai salinan aplikasi dalam container sementara di loopback lokal,
database SQLite dan akun admin/artikel/gambar sintetis. Data aplikasi asli tidak
dipakai atau diubah. Bundel produksi dipakai dengan APP_ENV=testing sehingga CSP
aktif; header CSP dan nosniff juga diperiksa pada respons HTTP lokal.

| Skenario | Hasil |
| --- | --- |
| Foto sidebar desktop | Gambar berhasil dimuat dan terlihat pada kotak 40 × 40 piksel. |
| Gambar moderasi desktop | Gambar sintetis 640 × 360 berhasil dimuat, terlihat, dan mempertahankan rasio gambar. |
| Tampilan ponsel (viewport 375 piksel) | Gambar moderasi terlihat tanpa luapan horizontal; foto sidebar terlihat setelah navigasi dibuka. Ini emulasi ukuran layar, bukan perangkat ponsel nyata. |
| Gambar gagal dimuat | Penggantian URL gambar pada DOM pengujian memunculkan inisial BR di sidebar dan teks “Gambar tidak tersedia” di moderasi. |
| Tombol Ambil Foto | Permintaan kamera dijalankan, tetapi browser pengujian menolak izin. Pesan penolakan terlihat, status kembali idle, dan pengguna diarahkan ke pengaturan izin atau Unggah Foto. |
| Pilih foto setelah kamera ditolak | PNG sintetis berhasil dipilih; preview tampil, pesan error kamera hilang, dan tombol Proses Identifikasi aktif. Permintaan identifikasi eksternal tidak dijalankan. |
| Tes otomatis kamera | Delapan tes kamera dijalankan ulang dan lulus: izin, perangkat tidak ditemukan/sibuk, HTTPS, pembatalan, konversi JPEG, pelepasan stream, dan pemilihan file. Ini simulasi, bukan bukti kamera fisik bekerja. |

Tidak ditemukan masalah baru pada skenario tampilan yang diperiksa; tidak ada
perubahan kode aplikasi tambahan. Pengambilan foto nyata, pemilihan kamera belakang
ponsel, dan dialog kamera bawaan masih perlu diperiksa pada perangkat dengan izin
kamera. Penolakan izin browser tidak diakali. Server/container pengujian dihentikan
setelah pemeriksaan; fixture dan skrip sementara dibersihkan.

Artefak kerja: node_modules dan public/build lokal diperbarui; lockfile Composer/npm
ikut berubah. Dokumen sumber DOCX tetap utuh. Ringkasan ini merupakan catatan perubahan,
bukan pernyataan semua alert telah ditutup di produksi.
