<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dateTime('annulled_at')->nullable()->after('cost');
            $table->foreignId('annulled_by')->nullable()->after('annulled_at')->constrained('users')->restrictOnDelete();
            $table->string('annul_reason', 300)->nullable()->after('annulled_by');
        });

        Schema::table('production_outputs', function (Blueprint $table) {
            $table->dateTime('annulled_at')->nullable()->after('produced_at');
            $table->foreignId('annulled_by')->nullable()->after('annulled_at')->constrained('users')->restrictOnDelete();
            $table->string('annul_reason', 300)->nullable()->after('annulled_by');
        });

        // Cohérence : une annulation a toujours une date ET un motif (jamais l'un sans l'autre).
        // Pas de CHECK sur annulled_by : MySQL l'interdit sur une colonne de clé étrangère.
        DB::statement('ALTER TABLE activities ADD CONSTRAINT chk_activities_annul CHECK ((annulled_at IS NULL AND annul_reason IS NULL) OR (annulled_at IS NOT NULL AND annul_reason IS NOT NULL))');
        DB::statement('ALTER TABLE production_outputs ADD CONSTRAINT chk_outputs_annul CHECK ((annulled_at IS NULL AND annul_reason IS NULL) OR (annulled_at IS NOT NULL AND annul_reason IS NOT NULL))');
    }

    public function down(): void
    {
        foreach (['activities' => 'chk_activities_annul', 'production_outputs' => 'chk_outputs_annul'] as $table => $check) {
            DB::statement("ALTER TABLE {$table} DROP CHECK {$check}");

            Schema::table($table, function (Blueprint $t) {
                $t->dropForeign(['annulled_by']);
                $t->dropColumn(['annulled_at', 'annulled_by', 'annul_reason']);
            });
        }
    }
};
