<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeSqliteAmounts(asText: true);

        foreach (['import_drafts', 'snapshots'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->json('source_config')->nullable();
            });
        }

        Schema::table('snapshot_rows', function (Blueprint $table): void {
            $table->string('origin_period', 32)->nullable();
            $table->foreignId('origin_snapshot_id')->nullable()->constrained('snapshots')->restrictOnDelete();
            $table->json('metrics')->nullable();
            $table->string('efs_task_name', 255)->nullable();
        });

        DB::table('snapshot_rows')->where('source', '!=', 'carried_forward')->update([
            'origin_period' => DB::raw('(SELECT period FROM snapshots WHERE snapshots.id = snapshot_rows.snapshot_id)'),
            'origin_snapshot_id' => DB::raw('snapshot_id'),
        ]);

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX snapshots_one_active ON snapshots (category, period) WHERE is_active');
            DB::statement("CREATE UNIQUE INDEX mappings_one_active ON mapping_versions (category) WHERE status = 'active'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX mappings_one_active');
            DB::statement('DROP INDEX snapshots_one_active');
        }

        Schema::table('snapshot_rows', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('origin_snapshot_id');
            $table->dropColumn(['origin_period', 'metrics', 'efs_task_name']);
        });

        foreach (['import_drafts', 'snapshots'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('source_config');
            });
        }

        $this->changeSqliteAmounts(asText: false);
    }

    private function changeSqliteAmounts(bool $asText): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'snapshots' => ['total_balance' => false, 'parent_total' => true, 'difference_amount' => true],
            'snapshot_rows' => ['balance_before_journal' => true, 'balance_after_journal' => false],
        ] as $name => $fields) {
            Schema::table($name, function (Blueprint $table) use ($fields, $asText): void {
                foreach ($fields as $column => $nullable) {
                    $amount = $asText ? $table->text($column) : $table->decimal($column, 20, 2);
                    $amount->nullable($nullable)->change();
                }
            });
        }
    }
};
