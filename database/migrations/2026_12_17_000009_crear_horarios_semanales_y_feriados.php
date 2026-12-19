<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('weekly_schedules')) {
            Schema::create('weekly_schedules', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->unsignedSmallInteger('dayOfWeek');
                $table->time('startTime');
                $table->time('endTime');
                $table->integer('slotDurationMinutes')->default(60);
                $table->integer('maxCapacityPerSlot')->default(1);
                $table->uuid('clinicId')->nullable();
                $table->timestampTz('createdAt')->useCurrent();
                $table->timestampTz('updatedAt')->useCurrent();

                $table->index('clinicId', 'IDX_weekly_schedules_clinicId');
            });
        }

        if (! Schema::hasTable('holidays')) {
            Schema::create('holidays', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->date('date')->unique();
                $table->string('name', 255)->nullable();
                $table->string('type', 20)->default('TOTAL');
                $table->time('partialStartTime')->nullable();
                $table->time('partialEndTime')->nullable();
                $table->uuid('clinicId')->nullable();
                $table->timestampTz('createdAt')->useCurrent();
                $table->timestampTz('updatedAt')->useCurrent();

                $table->index('clinicId', 'IDX_holidays_clinicId');
            });
        }

        // Compatibilidad con DTO de NestJS (time-slot puede recibir weeklyScheduleId).
        if (Schema::hasTable('time_slots') && ! Schema::hasColumn('time_slots', 'weeklyScheduleId')) {
            Schema::table('time_slots', function (Blueprint $table): void {
                $table->uuid('weeklyScheduleId')->nullable()->after('agendaId');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('time_slots') && Schema::hasColumn('time_slots', 'weeklyScheduleId')) {
            Schema::table('time_slots', function (Blueprint $table): void {
                $table->dropColumn('weeklyScheduleId');
            });
        }
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('weekly_schedules');
    }
};
