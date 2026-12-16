<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farm_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 30);
            $table->string('status', 20)->default('active');
            $table->dateTime('joined_at')->nullable();
            $table->unique(['farm_id', 'user_id']);
        });

        DB::statement("ALTER TABLE farm_user ADD CONSTRAINT chk_farm_user_role CHECK (role IN ('manager', 'agent'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('farm_user');
    }
};
