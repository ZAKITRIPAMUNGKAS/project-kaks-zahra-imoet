<?php

namespace Database\Seeders;

use App\Models\BudgetGroup;
use App\Models\User;
use App\Services\PublicationService;
use Illuminate\Database\Seeder;

class FixedParameterSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('role', User::ROLE_ADMIN)->first();
        if ($admin === null) {
            return;
        }

        $byCategory = [
            'BK' => [
                ['efs_task_number' => '01.001', 'rekap_code' => '5060030001', 'account_name' => 'Beban Penggunaan Kertas/Alat Tulis Menulis (Beban Keperluan Kantor )'],
                ['efs_task_number' => '01.002', 'rekap_code' => '5060030002', 'account_name' => 'Beban Penggunaan Formulir Cetakan'],
                ['efs_task_number' => '01.003', 'rekap_code' => '5060090001', 'account_name' => 'Beban Listrik'],
                ['efs_task_number' => '01.004', 'rekap_code' => '5060030003', 'account_name' => 'Beban Benda Benda Pos'],
                ['efs_task_number' => '01.005', 'rekap_code' => '5060030004', 'account_name' => 'Beban Materai'],
                ['efs_task_number' => '01.006', 'rekap_code' => '5060060001', 'account_name' => 'Beban Pengangkutan dan Pengepakan'],
                ['efs_task_number' => '01.007', 'rekap_code' => '5060090002', 'account_name' => 'Beban Pengadaan Air'],
                ['efs_task_number' => '01.008', 'rekap_code' => '5060030005', 'account_name' => 'Beban Rapat Kerja'],
                ['efs_task_number' => '01.009', 'rekap_code' => '5060030006', 'account_name' => 'Beban Pengelolaan Arsip'],
                ['efs_task_number' => '01.010', 'rekap_code' => '5060030007', 'account_name' => 'Beban Bisnis Kartu & Merchant'],
                ['efs_task_number' => '01.011', 'rekap_code' => '5060030008', 'account_name' => 'Beban pengamanan dan penerbitan'],
                ['efs_task_number' => '01.012', 'rekap_code' => '5060030009', 'account_name' => 'Beban Pakaian Dinas & Operasional Kantor'],
                ['efs_task_number' => '01.013', 'rekap_code' => '5060030010', 'account_name' => 'Beban Kehumasan'],
                ['efs_task_number' => '01.014', 'rekap_code' => '5060100002', 'account_name' => 'Beban pengadaan Buku dan Majalah'],
                ['efs_task_number' => '01.015', 'rekap_code' => '5060990003', 'account_name' => 'Beban Premi Asuransi Gedung / Bangunan'],
                ['efs_task_number' => '01.016', 'rekap_code' => '5060990004', 'account_name' => 'Beban premi Asuransi Perabotan untuk perlengkapan'],
                ['efs_task_number' => '01.017', 'rekap_code' => '5060990005', 'account_name' => 'Beban premi Asuransi Perabotan alat pengangkutan'],
                ['efs_task_number' => '01.018', 'rekap_code' => '5060990006', 'account_name' => 'Beban premi Asuransi Cash In Transit'],
                ['efs_task_number' => '01.019', 'rekap_code' => '5060990007', 'account_name' => 'Beban premi Asuransi CICB untuk Save Deposit Box'],
                ['efs_task_number' => '01.020', 'rekap_code' => '5060990008', 'account_name' => 'Beban premi Asuransi penyimpanan surat Berharga'],
                ['efs_task_number' => '01.021', 'rekap_code' => '5060990009', 'account_name' => 'Beban premi Asuaransi Nasabah Penyimpan Dana'],
                ['efs_task_number' => '01.022', 'rekap_code' => '5060990010', 'account_name' => 'Beban premi Asuaransi Fidelity Guarantee'],
                ['efs_task_number' => '01.023', 'rekap_code' => '5060010001', 'account_name' => 'Beban Penggunaan Tenaga Kerja Outsourcing'],
                ['efs_task_number' => '01.024', 'rekap_code' => '5060010002', 'account_name' => 'Beban magang Bina BNI'],
                ['efs_task_number' => '01.025', 'rekap_code' => '5060990011', 'account_name' => 'Beban Bonus Sales Non Pegawai / Tenaga Outsourcing'],
                ['efs_task_number' => '01.026', 'rekap_code' => '5060030011', 'account_name' => 'Beban pengadaan Perabotan & Perlengkapan Kel. 1'],
                ['efs_task_number' => '01.027', 'rekap_code' => '5060030012', 'account_name' => 'Beban pengadaan Perabotan & Perlengkapan Kel. 2'],
                ['efs_task_number' => '01.028', 'rekap_code' => '5060030013', 'account_name' => 'Beban pengadaan Perabotan & Perlengkapan Mesin ATM'],
                ['efs_task_number' => '01.029', 'rekap_code' => '5060060002', 'account_name' => 'Beban pengadaan Alat Pengangkutan Kel. 1'],
                ['efs_task_number' => '01.030', 'rekap_code' => '5060060003', 'account_name' => 'Beban pengadaan Alat Pengangkutan Kel. 2'],
                ['efs_task_number' => '01.031', 'rekap_code' => '5060030014', 'account_name' => 'Beban Pengadaan Mesin Kantor'],
                ['efs_task_number' => '01.032', 'rekap_code' => '5060040001', 'account_name' => 'Beban Perbaikan & Pemeliharaan Perabotan & Perlengkapan Untuk Kantor'],
                ['efs_task_number' => '01.033', 'rekap_code' => '5060040002', 'account_name' => 'Beban Perbaikan & Pemeliharaan Perabotan & Perlengkapan Bukan Untuk Kantor'],
                ['efs_task_number' => '01.034', 'rekap_code' => '5060040003', 'account_name' => 'Beban Perbaikan & Pemeliharaan Perabotan & Perlengkapan Capital Lease'],
                ['efs_task_number' => '01.035', 'rekap_code' => '5060040004', 'account_name' => 'Beban Perbaikan & Pemeliharaan Perabotan & Perlengkapan Alat Pengangkutan Untuk Kantor'],
                ['efs_task_number' => '01.036', 'rekap_code' => '5060040005', 'account_name' => 'Beban Perbaikan & Pemeliharaan Perabotan & Perlengkapan Alat Pengangkutan Bukan Untuk Kantor'],
                ['efs_task_number' => '01.037', 'rekap_code' => '5060040006', 'account_name' => 'Beban Perbaikan & Pemeliharaan Perabotan & Perlengkapan Alat Pengangkutan Capital lease'],
                ['efs_task_number' => '01.038', 'rekap_code' => '5060040007', 'account_name' => 'Beban Perbaikan & Pemeliharaan mesin Kantor untuk kantor'],
                ['efs_task_number' => '01.039', 'rekap_code' => '5060040008', 'account_name' => 'Beban Perbaikan & Pemeliharaan mesin Kantor Bukan untuk kantor'],
                ['efs_task_number' => '01.040', 'rekap_code' => '5060040009', 'account_name' => 'Beban Perbaikan & Pemeliharaan mesin Kantor Bukan Capital lease'],
                ['efs_task_number' => '01.041', 'rekap_code' => '5060040010', 'account_name' => 'Beban Perbaikan & Pemeliharaan Gedung /Bangunan Untuk Kantor'],
                ['efs_task_number' => '01.042', 'rekap_code' => '5060040011', 'account_name' => 'Beban Perbaikan & Pemeliharaan Gedung /Bangunan Bukan Untuk Kantor'],
                ['efs_task_number' => '01.043', 'rekap_code' => '5060040012', 'account_name' => 'Beban Perbaikan & Pemeliharaan Gedung /Bangunan Capital Lease'],
                ['efs_task_number' => '01.044', 'rekap_code' => '5060040013', 'account_name' => 'Beban Perbaikan & Pemeliharaan Peralatan Tek & Tel Kel.2 Capital Lease'],
                ['efs_task_number' => '01.045', 'rekap_code' => '5060050001', 'account_name' => 'Beban Sewa Tanah'],
                ['efs_task_number' => '01.046', 'rekap_code' => '5060050002', 'account_name' => 'Beban Sewa Gedung Bangunan Kantor'],
                ['efs_task_number' => '01.047', 'rekap_code' => '5060050003', 'account_name' => 'Beban Sewa Gedung Bangunan Bukan Kantor'],
                ['efs_task_number' => '01.048', 'rekap_code' => '5060050004', 'account_name' => 'Beban Sewa Perabotan/Perlengkapan Kantor'],
                ['efs_task_number' => '01.049', 'rekap_code' => '5060050005', 'account_name' => 'Beban Sewa Perabotan/Perlengkapan Bukan Untuk Kantor'],
                ['efs_task_number' => '01.050', 'rekap_code' => '5060050006', 'account_name' => 'Beban Sewa Kendaraan Dinas'],
                ['efs_task_number' => '01.051', 'rekap_code' => '5060050007', 'account_name' => 'Beban Sewa Kendaraan Operasional'],
                ['efs_task_number' => '01.052', 'rekap_code' => '5060050008', 'account_name' => 'Beban Amortisasi Sewa Tanah'],
                ['efs_task_number' => '01.053', 'rekap_code' => '5060050009', 'account_name' => 'Beban Amortisasi Sewa Gedung/Bangunan Kantor'],
                ['efs_task_number' => '01.054', 'rekap_code' => '5060050010', 'account_name' => 'Beban Amortisasi Sewa Gedung/Bangunan Bukan Kantor'],
                ['efs_task_number' => '01.055', 'rekap_code' => '5060050011', 'account_name' => 'Beban Amortisasi Sewa Perabotan/Perlengkapan Kantor'],
                ['efs_task_number' => '01.056', 'rekap_code' => '5060050012', 'account_name' => 'Beban Amortisasi Sewa Perabotan/Perlengkapan Bukan Untuk Kantor'],
                ['efs_task_number' => '01.057', 'rekap_code' => '5060050013', 'account_name' => 'Beban Amortisasi Sewa Kendaraan Dinas'],
                ['efs_task_number' => '01.058', 'rekap_code' => '5060050014', 'account_name' => 'Beban Amortisasi Sewa Kendaraan operasional'],
                ['efs_task_number' => '01.059', 'rekap_code' => '5060070001', 'account_name' => 'Beban Perjalanan Dinas Umum'],
                ['efs_task_number' => '01.060', 'rekap_code' => '5060070002', 'account_name' => 'Beban Perjalanan Dinas Pindah'],
                ['efs_task_number' => '01.061', 'rekap_code' => '5060070003', 'account_name' => 'Beban Perjalanan Dinas Sakit'],
                ['efs_task_number' => '01.062', 'rekap_code' => '5060070004', 'account_name' => 'Beban Perjalanan Dinas Cash Supply / Remise / Overdraft'],
                ['efs_task_number' => '01.063', 'rekap_code' => '5060070005', 'account_name' => 'Beban Kontrak Rumah Pegawai Pindah'],
                ['efs_task_number' => '01.064', 'rekap_code' => '5040010002', 'account_name' => 'Beban Materi Iklan'],
                ['efs_task_number' => '01.065', 'rekap_code' => '5040010003', 'account_name' => 'Beban Point Reward Non Nasabah'],
                ['efs_task_number' => '01.066', 'rekap_code' => '5040010004', 'account_name' => 'Beban Pemasaran Dana Kredit & Jasa'],
                ['efs_task_number' => '01.067', 'rekap_code' => '5040010005', 'account_name' => 'Beban Dalam Rangka Peluncuran BNI Baru'],
                ['efs_task_number' => '01.068', 'rekap_code' => '5040010006', 'account_name' => 'Beban Executive Lounge'],
                ['efs_task_number' => '01.069', 'rekap_code' => '5040010007', 'account_name' => 'Beban Sponsorship'],
                ['efs_task_number' => '01.070', 'rekap_code' => '5040010008', 'account_name' => 'Beban Pelaksanaan Event / Business Gathering'],
                ['efs_task_number' => '01.071', 'rekap_code' => '5040010009', 'account_name' => 'Beban Souvenir / Merchandising'],
                ['efs_task_number' => '01.072', 'rekap_code' => '5040010010', 'account_name' => 'Beban Hadiah / insentif Dalam Rangka Penghimpunan Dana'],
                ['efs_task_number' => '01.073', 'rekap_code' => '5040010011', 'account_name' => 'Beban Amortisasi Materi Iklan'],
                ['efs_task_number' => '01.074', 'rekap_code' => '5040010012', 'account_name' => 'Beban Promosi Leaflet/Alat Promosi Lainnya'],
                ['efs_task_number' => '01.075', 'rekap_code' => '5040010013', 'account_name' => 'Beban Promosi Kepada Nasabah'],
                ['efs_task_number' => '01.076', 'rekap_code' => '5040010014', 'account_name' => 'Beban Advertising Kartu Kredit'],
                ['efs_task_number' => '01.077', 'rekap_code' => '5040010015', 'account_name' => 'Beban Promotion Kartu Kredit'],
                ['efs_task_number' => '01.078', 'rekap_code' => '5040010016', 'account_name' => 'Beban Supporting Kartu Kredit'],
                ['efs_task_number' => '01.079', 'rekap_code' => '5040010017', 'account_name' => 'Beban Sponsorship Kartu Kredit'],
                ['efs_task_number' => '01.080', 'rekap_code' => '5040010018', 'account_name' => 'Beban Amortisasi Billboard/Leaflet'],
                ['efs_task_number' => '01.081', 'rekap_code' => '5040010019', 'account_name' => 'Beban Point Reward Untuk Nasabah'],
                ['efs_task_number' => '01.082', 'rekap_code' => '5040010020', 'account_name' => 'Beban Undian Berhadiah Untuk Nasabah'],
                ['efs_task_number' => '01.083', 'rekap_code' => '5040010001', 'account_name' => 'Beban Hadiah / insentif Dalam Rangka Penghimpunan Dana'],
                ['efs_task_number' => '01.084', 'rekap_code' => '5060100001', 'account_name' => 'Beban pengkajian & Pengembangan'],
                ['efs_task_number' => '01.085', 'rekap_code' => '5060990002', 'account_name' => 'Beban Perluasan Saluran Distribusi (Cabang, ATM, dll)'],
                ['efs_task_number' => '01.086', 'rekap_code' => '5060080001', 'account_name' => 'Beban Hononarium Konsultan, Penilai, Aktuaris & Tenaga Ahli Dalam Negeri'],
                ['efs_task_number' => '01.087', 'rekap_code' => '5060080002', 'account_name' => 'Beban Hononarium Konsultan Luar Negeri'],
                ['efs_task_number' => '01.088', 'rekap_code' => '5060080003', 'account_name' => 'Beban Hononarium Akuntan Publik'],
            ],
            'BT' => [
                ['efs_task_number' => '01.001', 'rekap_code' => '5060990012', 'account_name' => 'Beban Alokasi Penggunaan Software Otomasi Pelayanan Bank'],
                ['efs_task_number' => '01.002', 'rekap_code' => '5060990013', 'account_name' => 'Beban Alokasi Penggunaan Hardware Otomasi Pelayanan Bank'],
                ['efs_task_number' => '01.003', 'rekap_code' => '5060040015', 'account_name' => 'Beban Pemeliharaan/Perbaikan Software Otomasi Pelayanan Bank'],
                ['efs_task_number' => '01.004', 'rekap_code' => '5060040016', 'account_name' => 'Beban Pemeliharaan/Perbaikan Hardware Alat Penunjang Otomasi Bank -ATM'],
                ['efs_task_number' => '01.005', 'rekap_code' => '5060040017', 'account_name' => 'Beban Pemeliharaan/Perbaikan Alat Penunjang Otomasi Pelayanan Bank'],
                ['efs_task_number' => '01.006', 'rekap_code' => '5060030015', 'account_name' => 'Beban Komputer Supplies Otomasi Pelayanan Bank'],
                ['efs_task_number' => '01.007', 'rekap_code' => '5060040018', 'account_name' => 'beban Penggantian Suku Cadang Otomasi Pelayanan Bank'],
                ['efs_task_number' => '01.008', 'rekap_code' => '5060050018', 'account_name' => 'Beban Sewa Software'],
                ['efs_task_number' => '01.009', 'rekap_code' => '5060050020', 'account_name' => 'Beban Sewa Hardware'],
                ['efs_task_number' => '01.010', 'rekap_code' => '5060040019', 'account_name' => 'Beban Pemeliharaan/Perbaikan Software'],
                ['efs_task_number' => '01.011', 'rekap_code' => '5060040020', 'account_name' => 'Beban Pemeliharaan/Perbaikan Hardware'],
                ['efs_task_number' => '01.012', 'rekap_code' => '5060050022', 'account_name' => 'Beban Amortisasi Sewa Software'],
                ['efs_task_number' => '01.013', 'rekap_code' => '5060050024', 'account_name' => 'Beban Sewa Otomasi kantor Lainnya'],
                ['efs_task_number' => '01.014', 'rekap_code' => '5060020001', 'account_name' => 'Beban Telekomunikasi Telex & Single Side Band (SSB)'],
                ['efs_task_number' => '01.015', 'rekap_code' => '5060020002', 'account_name' => 'Beban Telekomunikasi Telepon/Fax'],
                ['efs_task_number' => '01.016', 'rekap_code' => '5060020003', 'account_name' => 'Beban Telekomunikasi Hub/VSAT'],
                ['efs_task_number' => '01.017', 'rekap_code' => '5060020004', 'account_name' => 'Beban Telekomunikasi Frame Relay'],
                ['efs_task_number' => '01.018', 'rekap_code' => '5060020005', 'account_name' => 'Beban Telekomunikasi Lease Line/Lease Chanel'],
                ['efs_task_number' => '01.019', 'rekap_code' => '5060020006', 'account_name' => 'Beban Sewa Saluran Komunikasi Data Otomasi Pelayanan Bank'],
                ['efs_task_number' => '01.020', 'rekap_code' => '5060020007', 'account_name' => 'Beban Amortisasi Telekomunikasi Hub/VSAT'],
                ['efs_task_number' => '01.021', 'rekap_code' => '5060020008', 'account_name' => 'Beban Amortisasi Lease Line/Lease Chanel'],
                ['efs_task_number' => '01.022', 'rekap_code' => '5060110001', 'account_name' => 'Beban Pengadaan Teknologi & Teknologi Kelp. 1'],
                ['efs_task_number' => '01.023', 'rekap_code' => '5060110002', 'account_name' => 'Beban Pengadaan Teknologi & Teknologi Kelp. 2'],
            ],
            'BL' => [
                ['efs_task_number' => '01.001', 'rekap_code' => '5980050001', 'account_name' => 'Beban Premi Asuransi Jiwa Agunan Kredit PX'],
                ['efs_task_number' => '01.002', 'rekap_code' => '5980050002', 'account_name' => 'Beban Premi Asuransi Jiwa Debitur'],
                ['efs_task_number' => '01.003', 'rekap_code' => '5980090001', 'account_name' => 'Beban Taksasi Agunan Kredit Hapus Buku'],
                ['efs_task_number' => '01.004', 'rekap_code' => '5980090002', 'account_name' => 'Beban Notaris Transaksi Pinjaman'],
                ['efs_task_number' => '01.005', 'rekap_code' => '5980090003', 'account_name' => 'Beban Penagihan Kredit melalui Upaya Litigasi'],
                ['efs_task_number' => '01.006', 'rekap_code' => '5980090004', 'account_name' => 'Beban Karena Fasilitas Kredit'],
                ['efs_task_number' => '01.007', 'rekap_code' => '5980090006', 'account_name' => 'Beban Transaksi Kredit Lainnya'],
                ['efs_task_number' => '01.008', 'rekap_code' => '5980090005', 'account_name' => 'Beban Akuisisi Kredit'],
                ['efs_task_number' => '01.009', 'rekap_code' => '5980110001', 'account_name' => 'Beban Penyelesaian Atas Perkara'],
                ['efs_task_number' => '01.010', 'rekap_code' => '5980110002', 'account_name' => 'Beban Global Charges Depkor / Nostro'],
                ['efs_task_number' => '01.011', 'rekap_code' => '5980110003', 'account_name' => 'Beban Transaksi Antar Bank'],
                ['efs_task_number' => '01.012', 'rekap_code' => '5980110004', 'account_name' => 'Beban Elektronik Banking'],
                ['efs_task_number' => '01.013', 'rekap_code' => '5980110005', 'account_name' => 'Beban Transaksi Jasa-Jasa'],
                ['efs_task_number' => '01.014', 'rekap_code' => '5980110006', 'account_name' => 'Beban Transaksi Impor'],
                ['efs_task_number' => '01.015', 'rekap_code' => '5980110007', 'account_name' => 'Beban Transaksi Ekspor'],
                ['efs_task_number' => '01.016', 'rekap_code' => '5980110008', 'account_name' => 'Beban Rebate Transaksi LN'],
                ['efs_task_number' => '01.017', 'rekap_code' => '5980110009', 'account_name' => 'Beban Transaksi Surat Berharga'],
                ['efs_task_number' => '01.018', 'rekap_code' => '5980110010', 'account_name' => 'Beban Pengiriman Surat Berharga'],
                ['efs_task_number' => '01.019', 'rekap_code' => '5980110012', 'account_name' => 'Beban Transaksi Bisnis Kartu'],
                ['efs_task_number' => '01.020', 'rekap_code' => '5980110013', 'account_name' => 'Beban Transaksi Non Kredit Lainnya'],
                ['efs_task_number' => '01.021', 'rekap_code' => '5980110011', 'account_name' => 'Beban Akuisisi Dana Pihak Ketiga'],
                ['efs_task_number' => '01.022', 'rekap_code' => '5020020001', 'account_name' => 'Beban Propisi/Komisi Penghimpunan Dana'],
                ['efs_task_number' => '01.024', 'rekap_code' => '5020040004', 'account_name' => 'Beban Propisi/Komisi Pinjaman Yang Diterima'],
                ['efs_task_number' => '01.025', 'rekap_code' => '5020990001', 'account_name' => 'Beban Propisi/Komisi Card Center - Valuta Asing'],
                ['efs_task_number' => '01.026', 'rekap_code' => '5020990004', 'account_name' => 'Beban Propisi/Fee Kerjasama Penyaluran Kredit UK'],
                ['efs_task_number' => '01.027', 'rekap_code' => '5020990005', 'account_name' => 'Beban Fee Avalist / Chanelling Pinjaman'],
                ['efs_task_number' => '01.028', 'rekap_code' => '5020990006', 'account_name' => 'Beban Fee Jasa Investigasi Eksternal'],
                ['efs_task_number' => '01.029', 'rekap_code' => '5020990007', 'account_name' => 'Beban Propisi/Komisi Bukan Dalam Rangka Mendapatkan Dana Lainnya'],
                ['efs_task_number' => '01.030', 'rekap_code' => '5020040001', 'account_name' => 'Beban Propisi/Komisi Pinjaman Pasar Uang'],
                ['efs_task_number' => '01.031', 'rekap_code' => '5020040002', 'account_name' => 'Beban Propisi/Komisi Pinjaman Pasar Modal'],
                ['efs_task_number' => '01.032', 'rekap_code' => '5020040003', 'account_name' => 'Beban Fee Komitmen Pinjaman Yang Diterima'],
                ['efs_task_number' => '01.033', 'rekap_code' => '5020990003', 'account_name' => 'Beban Propisi/Komisi Transaksi Lainnya Penduduk'],
                ['efs_task_number' => '01.035', 'rekap_code' => '5980990011', 'account_name' => 'Beban Estimasi Loyalty'],
                ['efs_task_number' => '01.036', 'rekap_code' => '5980120001', 'account_name' => 'DENDA YANG DIBAYAR PADA PEMERINTAH'],
                ['efs_task_number' => '01.037', 'rekap_code' => '5980120002', 'account_name' => 'DENDA YANG DIBAYAR PADA PIHAK III'],
                ['efs_task_number' => '01.038', 'rekap_code' => '5980040001', 'account_name' => 'Beban Pajak'],
                ['efs_task_number' => '01.039', 'rekap_code' => '5980040002', 'account_name' => 'Beban Pajak Lainnya'],
                ['efs_task_number' => '01.040', 'rekap_code' => '5980990012', 'account_name' => 'Beban Fee Kerjasama Dengan Pihak ke III - xxxxxx'],
                ['efs_task_number' => '01.041', 'rekap_code' => '5980990013', 'account_name' => 'Beban Fee Kerjasama dengan Paying Agen IR'],
                ['efs_task_number' => '01.042', 'rekap_code' => '5980990015', 'account_name' => 'Beban Ganti Rugi Non Resiko Operasional'],
                ['efs_task_number' => '01.043', 'rekap_code' => '5980990016', 'account_name' => 'Beban Iuran Organisasi Eksternal'],
                ['efs_task_number' => '01.044', 'rekap_code' => '5980990017', 'account_name' => 'Alokasi Overhead Cost KB ke Cabang LN'],
                ['efs_task_number' => '01.045', 'rekap_code' => '5980990018', 'account_name' => 'Beban Penggunaan Blank Card'],
                ['efs_task_number' => '01.046', 'rekap_code' => '5980990019', 'account_name' => 'Beban Operasional Pengelolaan Kas Titipan BI'],
                ['efs_task_number' => '01.047', 'rekap_code' => '5980990020', 'account_name' => 'Beban Transaksi Pelaksanaan Bursa Effek'],
                ['efs_task_number' => '01.048', 'rekap_code' => '5980990021', 'account_name' => 'Beban Pengadaan Banknotes Tresuri'],
                ['efs_task_number' => '01.049', 'rekap_code' => '5980990024', 'account_name' => 'Beban Operasional Lain-lain'],
                ['efs_task_number' => '01.050', 'rekap_code' => '5980010001', 'account_name' => 'Beban Zakat'],
                ['efs_task_number' => '01.051', 'rekap_code' => '5980990022', 'account_name' => 'Beban Operasional Program Bansos'],
                ['efs_task_number' => '01.052', 'rekap_code' => '5980990023', 'account_name' => 'Beban Operasional Program Kartu Tani'],
                ['efs_task_number' => '01.053', 'rekap_code' => '5980990014', 'account_name' => 'Beban Penyimpanan Efek - IDR'],
            ],
        ];

        $groups = [
            'BK' => [
                'Beban ATK, Listrik, Air Pengepakan' => ['5060030001', '5060030002', '5060090001', '5060030003', '5060030004', '5060060001', '5060090002'],
                'Beban Rapat Kerja' => ['5060030005', '5060030006'],
                'Beban Bisnis Kartu & Merchant' => ['5060030007', '5060030008', '5060030009', '5060030010', '5060100002', '5060990003', '5060990004', '5060990005', '5060990006', '5060990007', '5060990008', '5060990009', '5060990010'],
                'Beban Tenaga Kerja Outsourcing' => ['5060010001', '5060010002', '5060990011'],
                'Beban Pengadaan Perabotan & Perlengkapan Kelp 1' => ['5060030011', '5060030012', '5060030013', '5060060002', '5060060003', '5060030014'],
                'Beban Perbaikan & Pemeliharaan' => ['5060040001', '5060040002', '5060040003', '5060040004', '5060040005', '5060040006', '5060040007', '5060040008', '5060040009', '5060040010', '5060040011', '5060040012', '5060040013'],
                'Beban Sewa Tanah & Gedung' => ['5060050001', '5060050002', '5060050003', '5060050004', '5060050005', '5060050006', '5060050007', '5060050008', '5060050009', '5060050010', '5060050011', '5060050012', '5060050013', '5060050014'],
                'Beban Perjalanan Dinas Umum' => ['5060070001', '5060070002', '5060070003', '5060070004', '5060070005'],
                'Beban Promosi Usaha' => ['5040010002', '5040010003', '5040010004', '5040010005', '5040010006', '5040010007', '5040010008', '5040010009', '5040010010', '5040010011', '5040010012', '5040010013', '5040010014', '5040010015', '5040010016', '5040010017', '5040010018', '5040010019', '5040010020', '5040010001'],
                'Beban Pengkajian & Pengembangan' => ['5060100001', '5060990002', '5060080001', '5060080002', '5060080003'],
            ],
            'BT' => [
                'Otomasi Pelayanan Bank' => ['5060990012', '5060030015'],
                'Beban Sewa Software /Hardware' => ['5060050018', '5060050020'],
                'Telekomunikasi' => ['5060020001', '5060020002', '5060020003'],
                'Beban Pengadaan Tek Kelp. 1' => ['5060110001'],
            ],
        ];

        $service = app(PublicationService::class);
        foreach ($byCategory as $category => $pairs) {
            if (empty($pairs)) {
                continue;
            }
            $mapping = $service->proposeMapping($admin, $category, $pairs);
            $service->activateMapping($admin, $mapping);
        }

        foreach ($groups as $category => $items) {
            foreach ($items as $name => $codes) {
                if (empty($codes)) {
                    continue;
                }
                BudgetGroup::updateOrCreate(
                    ['category' => $category, 'name' => $name],
                    ['rekap_codes' => $codes, 'created_by' => $admin->id]
                );
            }
        }
    }
}
