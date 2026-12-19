<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_histories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('medicalRecordNumber', 50)->nullable();
            $table->text('diagnosis')->nullable();
            $table->string('referringDoctor', 200)->nullable();
            $table->string('medicalReferralDocument', 255)->nullable();
            $table->text('medicalHistory')->nullable();
            $table->uuid('patientId');
            $table->timestamp('archivedAt')->nullable();
            $table->uuid('archivedByUserId')->nullable();
            $table->timestamp('createdAt')->useCurrent();
            $table->timestamp('updatedAt')->useCurrent();

            $table->index('patientId', 'IDX_medical_histories_patientId');
            $table->index('archivedAt', 'IDX_medical_histories_archivedAt');

            $table->foreign('patientId', 'FK_medical_histories_patientId')
                ->references('id')->on('patients')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_histories');
    }
};
