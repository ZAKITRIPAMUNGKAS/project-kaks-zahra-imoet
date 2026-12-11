<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SecurityFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabling_an_account_blocks_an_existing_session_on_visitor_routes(): void
    {
        $user = User::factory()->create();
        $sessionKey = Auth::guard()->getName();

        $user->update(['is_active' => false]);

        $this->withSession([$sessionKey => $user->id])
            ->get(route('history'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing($sessionKey);
        $this->assertGuest();
    }

    public function test_admin_can_provision_an_npp_only_account_and_login_preserves_leading_zero(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->post(route('users.store'), [
                'name' => 'Visitor sintetis', 'npp' => '003218', 'password' => 'demo-test-password',
                'role' => User::ROLE_VISITOR,
            ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

        $this->post(route('logout'));
        $this->from(route('login'))->post(route('login.post'), ['npp' => '3218', 'password' => 'demo-test-password'])
            ->assertSessionHasErrors('npp');
        $this->assertGuest();
        $this->post(route('login.post'), ['npp' => '003218', 'password' => 'demo-test-password'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs(User::where('npp', '003218')->sole());
    }

    public function test_login_throttles_failed_attempts_and_recovers_after_the_wait(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('login'))->post(route('login.post'), [
                'npp' => $user->npp,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('npp');
        }

        $credentials = ['npp' => $user->npp, 'password' => 'password'];
        $this->postJson(route('login.post'), $credentials)
            ->assertTooManyRequests()
            ->assertJsonValidationErrors('npp');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post(route('login.post'), $credentials)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_limits_an_account_across_client_addresses(): void
    {
        $user = User::factory()->create();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($attempt + 1)])->postJson(route('login.post'), [
                'npp' => $user->npp, 'password' => 'wrong-password',
            ])->assertRedirect()->assertSessionHasErrors('npp');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])
            ->postJson(route('login.post'), ['npp' => $user->npp, 'password' => 'password'])
            ->assertTooManyRequests();
    }

    public function test_only_expired_private_uploads_are_removed(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('rekap-temp/expired.xls', 'synthetic');
        $disk->put('rekap-temp/current.xls', 'synthetic');
        config(['session.lifetime' => 120]);
        touch($disk->path('rekap-temp/expired.xls'), now()->subHours(3)->timestamp);

        $this->artisan('serap:bersihkan-unggahan')->assertSuccessful();

        $disk->assertMissing('rekap-temp/expired.xls');
        $disk->assertExists('rekap-temp/current.xls');
    }

    public function test_rekap_preview_can_inspect_columns_and_rows_outside_the_first_window(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->setTitle('Saldo')->setCellValue('AA32', 'Kolom saldo');
        $file = tempnam(sys_get_temp_dir(), 'serap-wide-');
        try {
            (new Xlsx($workbook))->save($file);
            $this->actingAs($admin)->post(route('import.rekap.upload'), [
                'category' => 'BK', 'rekap_file' => UploadedFile::fake()->createWithContent('wide.xlsx', file_get_contents($file)),
            ])->assertRedirect();
            $this->post(route('import.rekap.sheet'), ['sheet' => 'Saldo', 'preview_row' => '30', 'preview_col' => 'AA'])
                ->assertRedirect()->assertSessionHas('rekap_upload', fn (array $upload): bool => $upload['preview']['columns'] === ['AA']
                    && $upload['preview']['rows'][0]['row_number'] === 30
                    && $upload['preview']['rows'][2]['cells']['AA'] === 'Kolom saldo');
        } finally {
            unlink($file);
            $workbook->disconnectWorksheets();
        }
    }

    public function test_published_pages_ignore_array_filters_and_disallow_framing(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/?category[]=x&snapshot[]=1&period[]=2026-11&q[]=x&source[]=efs')
            ->assertOk()->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_seeding_provisions_categories_without_demo_accounts_even_in_local(): void
    {
        $this->app->instance('env', 'local');
        $this->app->make(DatabaseSeeder::class)->run();

        $this->assertDatabaseCount('category_states', 3);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_rekap_remains_private_and_explicitly_requires_a_sheet_preview(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]));
        $this->post(route('import.rekap.upload'), [
            'category' => 'BT',
            'rekap_file' => $this->makeRekapWorkbook(),
        ])->assertRedirect(route('import.rekap', ['category' => 'BT']))
            ->assertSessionHas('rekap_upload', fn (array $upload) => $upload['sheets'] === ['First', 'Requested']
                && $upload['selected_sheet'] === null
                && $upload['preview'] === null);

        $this->assertCount(1, Storage::disk('local')->allFiles('rekap-temp'));
        $this->assertSame([], Storage::disk('public')->allFiles('rekap-temp'));

        $mapping = ['sheet' => 'Requested', 'header_row' => 1, 'code_col' => 'A', 'name_col' => 'B', 'balance_col' => 'C'];
        $this->post(route('import.rekap.stage'), $mapping)->assertSessionHasErrors('sheet');
        $this->postJson(route('import.rekap.sheet'), ['sheet' => ['Requested']])
            ->assertUnprocessable()->assertJsonValidationErrors('sheet');
        $this->post(route('import.rekap.sheet'), ['sheet' => 'Not in workbook'])
            ->assertSessionHasErrors('sheet');
        $this->post(route('import.rekap.sheet'), ['sheet' => 'Requested'])
            ->assertRedirect(route('import.rekap', ['category' => 'BT']))
            ->assertSessionHas('rekap_upload', fn (array $upload) => $upload['selected_sheet'] === 'Requested'
                && $upload['preview']['columns'] === ['A', 'B', 'C']
                && $upload['preview']['rows'][1]['row_number'] === 2
                && $upload['preview']['rows'][1]['cells']['A'] === 'REQUESTED');

        $this->post(route('import.rekap.stage'), array_replace($mapping, ['sheet' => 'First']))
            ->assertSessionHasErrors('sheet');
        $this->post(route('import.rekap.stage'), array_replace($mapping, ['balance_col' => 'D']))
            ->assertSessionHasErrors('balance_col');
        $this->post(route('import.rekap.stage'), $mapping + ['subtotal_rows' => '2suffix'])
            ->assertSessionHasErrors('subtotal_rows');
        $this->assertDatabaseCount('import_drafts', 0);

        $this->post(route('import.rekap.stage'), $mapping)
            ->assertRedirectToRoute('import.review', 1)
            ->assertSessionMissing('rekap_upload');
        $this->assertSame([], Storage::disk('local')->allFiles('rekap-temp'));

        $this->delete(route('import.destroy', 1))
            ->assertRedirect(route('import.rekap', ['category' => 'BT']));
        $this->assertDatabaseCount('import_drafts', 0);
    }

    public function test_mapping_proposal_does_not_silently_drop_a_malformed_pair(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]))
            ->post(route('mapping.store'), ['category' => 'BK', 'pairs_text' => "001,001\n002,"])
            ->assertSessionHasErrors('pairs_text');

        $this->assertDatabaseCount('mapping_versions', 0);
    }

    public function test_mapping_proposal_rejects_pasted_spreadsheet_total_row(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]))
            ->post(route('mapping.store'), ['category' => 'BK', 'pairs_text' => "01.001\t3709367291\t=SUM(AR3:AR90)\n01.002\t5060030001\tBeban Kertas"])
            ->assertSessionHasErrors('pairs');

        $this->assertDatabaseCount('mapping_versions', 0);
    }

    public function test_account_password_cannot_exceed_bcrypt_limit_in_bytes(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]))
            ->post(route('users.store'), [
                'name' => 'Visitor baru',
                'npp' => '004183',
                'password' => str_repeat('é', 37),
                'role' => User::ROLE_VISITOR,
            ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['npp' => '004183']);
    }

    private function makeRekapWorkbook(): UploadedFile
    {
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->setTitle('First')->fromArray([
            ['Code', 'Name', 'Balance'],
            ['FIRST', 'First account', 11],
        ]);
        $workbook->createSheet()->setTitle('Requested')->fromArray([
            ['Code', 'Name', 'Balance'],
            ['REQUESTED', 'Requested account', 22],
        ]);

        $path = tempnam(sys_get_temp_dir(), 'serap-security-');
        try {
            (new Xlsx($workbook))->save($path);

            return UploadedFile::fake()->createWithContent('workbook.xlsx', file_get_contents($path));
        } finally {
            $workbook->disconnectWorksheets();
            unlink($path);
        }
    }
}
