<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_groups', function (Blueprint $table) {
            $table->id();
            $table->string('category', 4)->index();
            $table->string('name', 160);
            $table->json('rekap_codes');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_groups');
    }
};
