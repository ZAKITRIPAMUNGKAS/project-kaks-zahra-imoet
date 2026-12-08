<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_visitor_and_admin_roles_can_be_created(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        $account = ['name' => 'Akun uji', 'npp' => '900010', 'password' => 'serap-local-test'];
        foreach (['reader', 'operator'] as $legacyRole) {
            $this->post(route('users.store'), $account + ['role' => $legacyRole])->assertSessionHasErrors('role');
            $this->assertDatabaseMissing('users', ['npp' => $account['npp']]);
        }

        $this->post(route('users.store'), $account + ['role' => 'visitor'])->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['npp' => $account['npp'], 'role' => 'visitor']);
        $this->post(route('users.store'), ['npp' => '900011', 'role' => 'admin'] + $account)->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['npp' => '900011', 'role' => 'admin']);
    }

    public function test_role_based_access_control_and_excel_export(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $visitor = User::factory()->create(['role' => User::ROLE_VISITOR, 'is_active' => true]);

        $this->actingAs($visitor)->get('/')->assertOk()->assertDontSee('Impor data');
        $this->get('/data-saldo')->assertOk();
        $this->get('/riwayat')->assertOk();
        foreach (['/impor', '/pemetaan', '/akun', '/log-aktivitas'] as $url) {
            $this->get($url)->assertForbidden();
        }
        foreach (['/impor', '/pemetaan', '/akun'] as $url) {
            $this->post($url)->assertForbidden();
        }

        $this->actingAs($admin)->get('/akun')->assertOk();
        $this->get('/impor')->assertOk();
        $this->get('/pemetaan')->assertOk();

        $service = app(PublicationService::class);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Kode', 'Nama', 'Saldo'],
            ['007', 'Akun Nol Depan', 1234.56],
        ], null, 'A1');
        $tmp = tempnam(sys_get_temp_dir(), 'exp_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        try {
            $draft = $service->stageRekap($admin, 'BK', $tmp, 'rekap.xlsx', [
                'sheet' => 'Worksheet',
                'header_row' => 1,
                'code_col' => 'A',
                'name_col' => 'B',
                'balance_col' => 'C',
                'subtotal_rows' => [],
            ]);
            $snapshot = $service->publish($admin, $draft);

            $response = $this->actingAs($visitor)->get(route('export', $snapshot));
            $response->assertOk();
            $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        } finally {
            @unlink($tmp);
        }
    }
}
