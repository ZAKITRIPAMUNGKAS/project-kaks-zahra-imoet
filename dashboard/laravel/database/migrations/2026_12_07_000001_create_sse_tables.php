<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('reader')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
        });

        Schema::create('mapping_versions', function (Blueprint $table) {
            $table->id();
            $table->string('category', 4)->index();
            $table->unsignedInteger('version_number');
            $table->string('status', 20)->default('proposed')->index();
            $table->json('pairs');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['category', 'version_number']);
        });

        Schema::create('import_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16); // rekap | efs
            $table->string('category', 4)->index();
            $table->string('period', 32)->index();
            $table->date('effective_on')->nullable();
            $table->string('source_filename');
            $table->string('file_hash', 64)->index();
            $table->foreignId('mapping_version_id')->nullable()->constrained('mapping_versions');
            $table->unsignedBigInteger('basis_snapshot_id')->nullable();
            $table->string('status', 24)->default('pending_review')->index();
            $table->json('blocking_errors');
            $table->json('reconciliation');
            $table->json('preview_rows');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('category', 4)->index();
            $table->string('period', 32)->index();
            $table->date('effective_on')->nullable();
            $table->unsignedInteger('version_number');
            $table->boolean('is_active')->default(false)->index();
            $table->string('kind', 16);
            $table->string('source_filename');
            $table->string('file_hash', 64);
            $table->unsignedBigInteger('basis_snapshot_id')->nullable();
            $table->foreignId('mapping_version_id')->nullable()->constrained('mapping_versions');
            $table->foreignId('draft_id')->nullable()->constrained('import_drafts');
            $table->decimal('total_balance', 20, 2);
            $table->decimal('parent_total', 20, 2)->nullable();
            $table->decimal('difference_amount', 20, 2)->nullable();
            $table->boolean('difference_acknowledged')->default(false);
            $table->foreignId('acknowledged_by')->nullable()->constrained('users');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('published_by')->constrained('users');
            $table->timestamp('published_at')->useCurrent();
            $table->timestamps();

            $table->unique(['category', 'period', 'version_number']);
            $table->index(['category', 'period', 'is_active']);
        });

        Schema::create('snapshot_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('snapshot_id')->constrained('snapshots')->cascadeOnDelete();
            $table->string('rekap_code', 120)->index();
            $table->string('efs_task_number', 120)->nullable();
            $table->string('account_name', 255);
            $table->decimal('balance_before_journal', 20, 2)->nullable();
            $table->decimal('balance_after_journal', 20, 2);
            $table->string('source', 24); // rekap | efs | carried_forward
            $table->boolean('is_subtotal')->default(false);
            $table->unsignedInteger('source_row')->nullable();
            $table->timestamps();
        });

        Schema::create('category_states', function (Blueprint $table) {
            $table->id();
            $table->string('category', 4)->unique();
            $table->foreignId('active_snapshot_id')->nullable()->constrained('snapshots')->nullOnDelete();
            $table->foreignId('active_mapping_version_id')->nullable()->constrained('mapping_versions')->nullOnDelete();
            $table->json('rekap_column_config')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_states');
        Schema::dropIfExists('snapshot_rows');
        Schema::dropIfExists('snapshots');
        Schema::dropIfExists('import_drafts');
        Schema::dropIfExists('mapping_versions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
