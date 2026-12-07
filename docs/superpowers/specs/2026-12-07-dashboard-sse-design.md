# Dashboard Saldo SSE — desain

## Tujuan

Satu aplikasi web internal agar operator bisa memperbarui saldo BK, BT, dan BL dari ekspor EFS per periode, dan tim bisa membuka hasil yang sudah diterbitkan. Data dan akun berada dalam PostgreSQL privat. Pengguna memilih satu aplikasi, bukan UI dan API yang dideploy terpisah.

## Pendekatan

- **Dipilih: monolit Laravel + PostgreSQL.** Halaman Blade server-rendered, autentikasi berbasis sesi, dan pengelolaan akun oleh admin; satu deploy aplikasi. Konverter TSV → Excel tetap tersedia dan tidak dijadikan penyimpanan. Rencana Laravel menggantikan rencana implementasi Django sebelumnya.
- **Tidak dipilih: SPA + API.** Perlu autentikasi lintas komponen dan dua deploy, tanpa kebutuhan konsumen API lain yang disebutkan.
- **Tidak dipilih: aplikasi lokal satu operator.** Tidak memenuhi akses dan riwayat bersama.

## Peran dan akses

Admin mengelola akun dan konfigurasi pemetaan. Operator mengimpor, meninjau, dan menerbitkan. Pembaca hanya melihat versi yang sudah diterbitkan dan mengekspornya. Tidak ada pendaftaran publik. Jalankan di jaringan internal dengan TLS; rahasia dan koneksi basis data lewat environment. Jangan bagikan workbook atau data ke layanan desain eksternal.

## Sumber dan kunci penggabungan

1. **Saldo awal:** impor `.xls` rekap BK/BT/BL. Operator memilih sheet, baris header, dan kolom ID, nama, serta saldo. Tampilkan baris fisik dan nilai sebelum menyimpan pemetaan. Simpan konfigurasi per kategori. Jangan pilih sheet berdasarkan kemiripan nama.
2. **Ekspor EFS:** satu TSV berisi satu kategori yang dipilih operator, dengan periode dan tanggal efektif wajib. Deteksi BOM UTF-16LE; terima UTF-8 dengan atau tanpa BOM. Validasi 11 nama kolom; toleransi satu kolom terminal kosong seperti sampel. Simpan `Task Number` dan `Task Name` sebagai teks; pangkas spasi di tepi dan pertahankan nol di depan. Untuk EFS terima angka rupiah sebagai digit ASCII, tanda minus opsional, dan maksimal dua angka desimal setelah titik; tolak sel kosong, pemisah ribuan, dan notasi lain tanpa pembulatan. Simpan eksak dalam PostgreSQL `NUMERIC`. Tampilkan saldo EFS sebelum dan sesudah jurnal terpisah.
3. **Pencocokan:** operator mengusulkan pasangan kode rekap ↔ `Task Number` EFS per kategori; admin mengaktifkannya sebagai versi konfigurasi yang dipakai ulang. Draf merekam versi pemetaan dan tidak boleh diterbitkan jika konfigurasi aktif telah berubah. Tolak kunci ganda, tandai baris yang belum terpetakan, dan jangan menimpa saldo dengan kecocokan berdasarkan nama atau posisi baris. Saldo yang tidak mendapat nilai EFS baru tetap dibawa dari basis dan ditandai sumbernya.
4. **OPEX:** workbook realisasi OPEX merupakan laporan terpisah. Jangan pakai sebagai saldo awal atau sumber penerbitan tanpa kontrak kolom dan kunci yang terverifikasi.

## Impor, rekonsiliasi, dan publikasi

- Mulai dari rekap yang sudah diterbitkan. Untuk revisi periode gunakan versi aktif kategori dan periode itu; untuk periode baru gunakan snapshot kategori dari periode sebelumnya yang paling dekat, atau rekap bila belum ada. Jangan gunakan periode yang lebih baru sebagai basis. File EFS bukan jurnal tambahan: ganti saldo baris yang cocok dengan saldo EFS setelah jurnal.
- Pada EFS, induk adalah ID yang merupakan prefiks ID lain pada batas titik (`01` → `01.001`); baris lainnya rincian. Induk disimpan untuk pembanding, tidak perlu dipetakan, dan tidak dijumlahkan bersama rincian. Pada rekap, operator menandai baris subtotal saat meninjau impor. Bila jumlah rincian tidak sama dengan induk, tampilkan kedua nilai dan selisih tanpa pembulatan. Penerbitan mewajibkan pengakuan eksplisit atas selisih, disimpan bersama operator dan waktu.
- Buat draf, tampilkan hasil pemetaan, baris yang dibawa, selisih, duplikat, dan sumber per baris. Kesalahan skema, nilai tidak valid, kunci ganda, atau baris EFS non-induk yang tidak terpetakan mencegah publikasi. Peringatan hierarki saja tidak mengubah sumber.
- Publikasi atomik dalam transaksi. Versi baru untuk periode/kategori yang sama menggantikan versi aktif; yang lama tetap dapat dibaca. Tolak publikasi saat basis berubah, dan impor berulang dengan hash dan versi pemetaan yang sama untuk kategori/periode yang sama. Koreksi pemetaan mengizinkan file yang sama ditinjau ulang dan diterbitkan sebagai versi baru. Catat operator, waktu, kategori, periode, versi basis, versi pemetaan, dan hash file.

## Permukaan pengguna

Ringkasan saldo per kategori, tabel pencarian/filter yang menunjukkan periode dan sumber saldo, riwayat versi, dan ekspor Excel. Layar impor memisahkan unggah, tinjau, dan terbitkan. Tidak ada skor atau KPI OPEX yang tidak bersumber dari data terverifikasi.

## Kriteria penerimaan

- Contoh TSV asli terbaca: 1 induk, 23 rincian; perbedaan induk dan rincian terlihat tanpa penghitungan ganda.
- Impor rekap `.xls` dan pemilihan pemetaan bisa ditinjau sebelum diterapkan. Impor berikutnya menerbitkan perubahan saldo dan meninggalkan riwayat yang dapat dibuka.
- Akses pembaca tidak dapat menulis; draf, input salah, file identik, dua publikasi bersamaan, dan kegagalan transaksi tidak mengubah snapshot aktif tanpa publikasi sah.
- Browser menampilkan snapshot terbaru dan ekspor Excel sesuai snapshot yang dipilih. Uji memakai fixture sintetis, dengan pemeriksaan lokal sampel asli yang tidak mencetak nilai keuangan.
