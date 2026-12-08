# Serap — Saldo SSE

Aplikasi internal untuk membaca dan menerbitkan saldo BK, BT, dan BL. Laravel/Blade menggunakan satu aplikasi dan satu database; tidak ada pendaftaran publik. Konverter TSV ke Excel di root repo tetap terpisah.

## Jalankan secara lokal

Dari `dashboard/laravel`, gunakan PHP 8.3+ dengan PDO untuk database pilihan, BCMath, Mbstring, dan ekstensi PhpSpreadsheet dari Composer. SQLite dipakai untuk pengembangan lokal; PostgreSQL adalah target produksi.

```sh
composer install
```

Jika belum ada `.env`, salin `.env.example` ke `.env` dan jalankan `php artisan key:generate`. Untuk SQLite baru, buat file kosong `database/database.sqlite` jika belum ada. **Jangan** jalankan `migrate:fresh` pada database yang berisi data pengguna.

```sh
php artisan migrate
php artisan serap:buat-admin
php artisan serve --host=127.0.0.1
```

Buka `http://127.0.0.1:8000`, masuk dengan NPP admin yang baru dibuat, lalu kelola akun Admin dan Visitor melalui **Akses & peran**. Aplikasi memuat CSS dari `public/css`; halaman operasional tidak butuh build Node. Login ini memakai akun lokal, bukan SSO BNI.

Saat memperbarui instalasi lama, tetapkan NPP yang benar dan unik pada akun lama sebelum membuka akses. Email lama tetap tersimpan, tetapi tidak bisa dipakai untuk masuk. Akun tanpa NPP tidak bisa masuk sampai NPP ditetapkan.

Migrasi peran memindahkan akun Reader dan Operator lama ke Visitor. Akun Admin tetap memiliki akses pengelolaan. Jika migrasi dibatalkan, akun Visitor kembali menjadi Reader.

## Alur penggunaan

1. Admin membuka **Impor data → Rekap awal** untuk mengunggah workbook, memilih sheet, memeriksa baris fisik, dan menetapkan kolom kode, nama, dan saldo. Gunakan kolom/baris awal untuk melihat bagian sheet di luar pratinjau pertama. Tinjau draf sebelum menerbitkan saldo awal.
2. Admin memasangkan Task Number EFS dengan kode rekap di **Pemetaan**, lalu meninjau dan mengaktifkan versinya.
3. Admin mengunggah satu TSV EFS per kategori dan periode. Perbaiki galat yang memblokir, lalu tinjau dan akui selisih sebelum menerbitkan. Admin dapat menghapus draf dari layar tinjauan.
4. Visitor dan Admin dapat membuka saldo terbit, riwayat, serta detail akun. Ekspor Excel menggunakan snapshot yang dipilih.

Simpan berkas sumber di penyimpanan internal yang berwenang. Jangan memasukkan workbook produksi atau `.env` ke Git.

## Deployment internal

Sajikan hanya direktori `public/` di belakang HTTPS. Gunakan `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` dengan HTTPS, dan `SESSION_SECURE_COOKIE=true`. Untuk PostgreSQL, isi `DB_CONNECTION=pgsql`, `DB_*`, dan verifikasi sertifikat server (`DB_SSLMODE=verify-full` dengan CA yang sesuai). Simpan kredensial dan `APP_KEY` di pengelola rahasia. Jangan mengekspos endpoint aplikasi atau database ke internet publik. Buat admin awal lewat `serap:buat-admin`; jangan memakai akun pengembangan di produksi.

Jalankan `php artisan schedule:run` setiap menit agar berkas rekap sementara dibersihkan. Jika HTTPS berakhir pada reverse proxy, konfigurasikan Laravel untuk memercayai hanya alamat proxy itu agar pembatasan login per IP tidak memakai alamat proxy untuk semua pengguna. Rotasi atau nonaktifkan akun demo yang telanjur ada di database dari versi lama; seeder sekarang tidak membuat akun.

Sebelum migrasi rilis, cadangkan PostgreSQL (`pg_dump -Fc`) dan uji `pg_restore` pada database terpisah. Jalankan `php artisan migrate --force` pada target yang telah disetujui. Batasi `upload_max_filesize`/`post_max_size` dan batas badan request server agar konsisten dengan validasi aplikasi. Uji publikasi bersamaan pada PostgreSQL terisolasi sebelum rilis; SQLite bukan bukti penguncian antarsesi PostgreSQL.

## Verifikasi pengembangan

```sh
composer validate
composer audit --locked
php artisan test
php artisan view:cache
```

Tes Laravel memakai fixture sintetis dan SQLite dalam memori. Nilai lama yang sudah dibulatkan oleh SQLite sebelum migrasi penyimpanan desimal eksak tidak bisa dipulihkan tanpa sumber aslinya.
