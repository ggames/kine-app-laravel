<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_agendas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('professionalId');
            $table->date('date');
            $table->uuid('clinicId')->nullable();
            $table->timestamp('createdAt')->useCurrent();
            $table->timestamp('updatedAt')->useCurrent();

            $table->index(['professionalId', 'date'], 'IDX_daily_agendas_professionalId_date');
        });

        Schema::table('time_slots', function (Blueprint $table): void {
            $table->uuid('agendaId')->nullable()->after('clinic_id');
            $table->index('agendaId', 'IDX_time_slots_agendaId');
        });
    }

    public function down(): void
    {
        Schema::table('time_slots', function (Blueprint $table): void {
            $table->dropIndex('IDX_time_slots_agendaId');
            $table->dropColumn('agendaId');
        });

        Schema::dropIfExists('daily_agendas');
    }
};
