<?php

namespace Database\Seeders;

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

        $pairs = [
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
            ['efs_task_number' => '01.022', 'rekap_code' => '5060110001', 'account_name' => 'Beban Pengadaan Teknologi &  Teknologi Kelp. 1'],
            ['efs_task_number' => '01.023', 'rekap_code' => '5060110002', 'account_name' => 'Beban Pengadaan Teknologi &  Teknologi Kelp. 2'],
        ];

        $service = app(PublicationService::class);
        $mapping = $service->proposeMapping($admin, 'BK', $pairs);
        $service->activateMapping($admin, $mapping);
    }
}
