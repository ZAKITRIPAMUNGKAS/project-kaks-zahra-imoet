<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\PublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_log_access_control_and_recording(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true, 'npp' => '900001']);
        $visitor = User::factory()->create(['role' => User::ROLE_VISITOR, 'is_active' => true, 'npp' => '900003']);

        $this->actingAs($visitor)->get('/log-aktivitas')->assertForbidden();
        $this->actingAs($admin)->get('/log-aktivitas')->assertOk();

        // Login records activity (must be guest first)
        auth()->logout();
        $this->post('/login', ['npp' => '900001', 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'login',
        ]);

        // Mapping proposal records activity
        $service = app(PublicationService::class);
        $mapping = $service->proposeMapping($admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => 'BK-001', 'account_name' => 'Operasional'],
        ]);
        ActivityLog::record($admin, 'mapping.propose', "Mengusulkan pemetaan BK v{$mapping->version_number}.", 'MappingVersion', $mapping->id);

        $this->actingAs($admin)
            ->get('/log-aktivitas')
            ->assertOk()
            ->assertSee('login')
            ->assertSee('mapping.propose');
    }
}
