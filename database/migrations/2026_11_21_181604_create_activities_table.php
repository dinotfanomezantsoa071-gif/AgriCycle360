<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->string('activity_type', 80);
            $table->text('description')->nullable();
            $table->dateTime('activity_date');
            $table->decimal('cost', 14, 2)->default(0);
            $table->timestamps();

            $table->foreign(['farm_id', 'campaign_id'])
                ->references(['farm_id', 'id'])->on('campaigns')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE activities ADD CONSTRAINT chk_activities_cost CHECK (cost >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
