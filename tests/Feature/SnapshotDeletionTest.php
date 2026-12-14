<?php

namespace Tests\Feature;

use App\Models\CategoryState;
use App\Models\Snapshot;
use App\Models\SnapshotRow;
use App\Models\User;
use App\Services\PublicationService;
use App\Services\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SnapshotDeletionTest extends TestCase
{
    use RefreshDatabase;

    private PublicationService $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(PublicationService::class);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $mapping = $this->service->proposeMapping($this->admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => '5060030001', 'account_name' => 'Beban Kertas'],
        ]);
        $this->service->activateMapping($this->admin, $mapping);
    }

    public function test_deleting_the_active_version_restores_the_previous_version_of_the_period(): void
    {
        $v1 = $this->publish('2026-12', '2026-12-10', '100.00');
        $v2 = $this->publish('2026-12', '2026-12-14', '200.00');

        $this->actingAs($this->admin)
            ->delete(route('history.destroy', $v2))
            ->assertRedirect(route('history', ['category' => 'BK']))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'v01 kini aktif'));

        $this->assertModelMissing($v2);
        $this->assertSame(0, SnapshotRow::where('snapshot_id', $v2->id)->count());
        $this->assertTrue($v1->fresh()->is_active);
        $this->assertSame($v1->id, CategoryState::where('category', 'BK')->value('active_snapshot_id'));
        $this->get(route('dashboard', ['category' => 'BK']))->assertOk()->assertSee('Rp 100');
    }

    public function test_deleting_the_only_version_leaves_the_category_without_an_active_version(): void
    {
        $only = $this->publish('2026-12', '2026-12-10', '100.00');

        $this->actingAs($this->admin)
            ->delete(route('history.destroy', $only))
            ->assertRedirect(route('history', ['category' => 'BK']));

        $this->assertModelMissing($only);
        $this->assertNull(CategoryState::where('category', 'BK')->value('active_snapshot_id'));
        $this->get(route('dashboard', ['category' => 'BK']))->assertOk();
    }

    public function test_deleting_the_latest_period_falls_back_to_the_previous_active_period(): void
    {
        $november = $this->publish('2026-11', '2026-11-30', '100.00');
        $december = $this->publish('2026-12', '2026-12-10', '200.00');

        $this->actingAs($this->admin)->delete(route('history.destroy', $december))->assertRedirect();

        $this->assertTrue($november->fresh()->is_active);
        $this->assertSame($november->id, CategoryState::where('category', 'BK')->value('active_snapshot_id'));
    }

    public function test_deleting_an_archived_version_keeps_the_active_version(): void
    {
        $v1 = $this->publish('2026-12', '2026-12-10', '100.00');
        $v2 = $this->publish('2026-12', '2026-12-14', '200.00');

        $this->actingAs($this->admin)->delete(route('history.destroy', $v1))->assertRedirect();

        $this->assertModelMissing($v1);
        $this->assertTrue($v2->fresh()->is_active);
        $this->assertSame($v2->id, CategoryState::where('category', 'BK')->value('active_snapshot_id'));
    }

    public function test_visitor_cannot_delete_a_version(): void
    {
        $active = $this->publish('2026-12', '2026-12-10', '100.00');
        $visitor = User::factory()->create(['role' => User::ROLE_VISITOR, 'is_active' => true]);

        $this->actingAs($visitor)->delete(route('history.destroy', $active))->assertForbidden();

        $this->assertModelExists($active);
    }

    public function test_history_page_offers_delete_for_the_active_version(): void
    {
        $active = $this->publish('2026-12', '2026-12-10', '100.00');

        $this->actingAs($this->admin)
            ->get(route('history', ['category' => 'BK']))
            ->assertOk()
            ->assertSee(route('history.destroy', $active), false)
            ->assertSee('sedang aktif');
    }

    private function publish(string $period, string $effectiveOn, string $balance): Snapshot
    {
        $efs = implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS)."\n"
            .implode("\t", ['01.001', '5060030001', $balance, '0', '0', '0', '0', '0', $balance, '0', $balance]);
        $draft = $this->service->stageEfs($this->admin, 'BK', $period, $effectiveOn, $efs, "efs-{$effectiveOn}.tsv");

        return $this->service->publish($this->admin, $draft, true);
    }
}
