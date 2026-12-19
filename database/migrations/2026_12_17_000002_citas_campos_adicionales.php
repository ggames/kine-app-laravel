<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->uuid('clinicId')->nullable()->after('treatmentId');
            $table->uuid('attendedByProfessionalId')->nullable()->after('completedAt');

            $table->index('clinicId', 'IDX_appointments_clinicId');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex('IDX_appointments_clinicId');
            $table->dropColumn(['clinicId', 'attendedByProfessionalId']);
        });
    }
};
