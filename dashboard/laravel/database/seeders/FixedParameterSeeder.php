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
            ['efs_task_number' => '01.001', 'rekap_code' => '5060990012', 'account_name' => '5060990012'],
            ['efs_task_number' => '01.002', 'rekap_code' => '5060990013', 'account_name' => '5060990013'],
            ['efs_task_number' => '01.003', 'rekap_code' => '5060040015', 'account_name' => '5060040015'],
            ['efs_task_number' => '01.004', 'rekap_code' => '5060040016', 'account_name' => '5060040016'],
            ['efs_task_number' => '01.005', 'rekap_code' => '5060040017', 'account_name' => '5060040017'],
            ['efs_task_number' => '01.006', 'rekap_code' => '5060030015', 'account_name' => '5060030015'],
            ['efs_task_number' => '01.007', 'rekap_code' => '5060040018', 'account_name' => '5060040018'],
            ['efs_task_number' => '01.008', 'rekap_code' => '5060050018', 'account_name' => '5060050018'],
            ['efs_task_number' => '01.009', 'rekap_code' => '5060050020', 'account_name' => '5060050020'],
            ['efs_task_number' => '01.010', 'rekap_code' => '5060040019', 'account_name' => '5060040019'],
            ['efs_task_number' => '01.011', 'rekap_code' => '5060040020', 'account_name' => '5060040020'],
            ['efs_task_number' => '01.012', 'rekap_code' => '5060050022', 'account_name' => '5060050022'],
            ['efs_task_number' => '01.013', 'rekap_code' => '5060050024', 'account_name' => '5060050024'],
            ['efs_task_number' => '01.014', 'rekap_code' => '5060020001', 'account_name' => '5060020001'],
            ['efs_task_number' => '01.015', 'rekap_code' => '5060020002', 'account_name' => '5060020002'],
            ['efs_task_number' => '01.016', 'rekap_code' => '5060020003', 'account_name' => '5060020003'],
            ['efs_task_number' => '01.017', 'rekap_code' => '5060020004', 'account_name' => '5060020004'],
            ['efs_task_number' => '01.018', 'rekap_code' => '5060020005', 'account_name' => '5060020005'],
            ['efs_task_number' => '01.019', 'rekap_code' => '5060020006', 'account_name' => '5060020006'],
            ['efs_task_number' => '01.020', 'rekap_code' => '5060020007', 'account_name' => '5060020007'],
            ['efs_task_number' => '01.021', 'rekap_code' => '5060020008', 'account_name' => '5060020008'],
            ['efs_task_number' => '01.022', 'rekap_code' => '5060110001', 'account_name' => '5060110001'],
            ['efs_task_number' => '01.023', 'rekap_code' => '5060110002', 'account_name' => '5060110002'],
        ];

        $service = app(PublicationService::class);
        $mapping = $service->proposeMapping($admin, 'BK', $pairs);
        $service->activateMapping($admin, $mapping);
    }
}
