<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('patientId');
            $table->uuid('clinicId');
            $table->uuid('appointmentId')->nullable();
            $table->uuid('treatmentId')->nullable();
            $table->string('fileName', 255);
            $table->string('mimeType', 128);
            $table->integer('sizeBytes');
            $table->string('checksum', 64)->nullable();
            $table->string('storageKey', 512)->nullable();
            $table->string('storagePath', 512);
            $table->uuid('uploadedByUserId')->nullable();
            $table->timestampTz('createdAt')->useCurrent();
            $table->timestampTz('deletedAt')->nullable();

            $table->index('patientId', 'IDX_clinical_attachments_patientId');
            $table->index('clinicId', 'IDX_clinical_attachments_clinicId');
            $table->index('deletedAt', 'IDX_clinical_attachments_deletedAt');

            $table->foreign('patientId', 'FK_clinical_attachments_patientId')
                ->references('id')->on('patients')
                ->onDelete('no action');
            $table->foreign('clinicId', 'FK_clinical_attachments_clinicId')
                ->references('id')->on('clinics')
                ->onDelete('no action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_attachments');
    }
};
