<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── treatments ────────────────────────────────────────────
        // Base migration does NOT create treatments table
        Schema::create('treatments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('description')->nullable(false);
            $table->integer('totalSessions')->nullable(false);
            $table->uuid('patientId')->nullable();
            $table->uuid('prescribingProfessionalId')->nullable();
            $table->uuid('clinicId')->nullable();
            $table->enum('status', ['ACTIVE', 'COMPLETED', 'ABANDONED'])->default('ACTIVE');
            $table->date('startDate')->nullable();
            $table->date('endDate')->nullable();
            $table->timestamp('createdAt')->useCurrent();
            $table->timestamp('updatedAt')->useCurrent();

            $table->index('patientId', 'IDX_treatments_patientId_status');
            $table->index(['prescribingProfessionalId', 'status'], 'IDX_treatments_professionalId_status');
            $table->index(['prescribingProfessionalId', 'patientId'], 'IDX_treatments_professionalId_patientId');

            $table->foreign('patientId', 'FK_treatments_patientId')
                ->references('id')->on('patients')
                ->onDelete('no action');
            $table->foreign('prescribingProfessionalId', 'FK_treatments_prescribingProfessionalId')
                ->references('id')->on('professionals')
                ->onDelete('no action');
            $table->foreign('clinicId', 'FK_treatments_clinicId')
                ->references('id')->on('clinics')
                ->onDelete('no action');
        });

        // ── appointments ────────────────────────────────────────────
                // ── time_slots ──────────────────────────────────────────────
        Schema::create('time_slots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('professional_id')->nullable();
            $table->uuid('clinic_id')->nullable();
            $table->date('date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->enum('status', ['AVAILABLE', 'BOOKED', 'BLOCKED'])->default('AVAILABLE');
            $table->integer('capacity')->default(1);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();

            $table->index('professional_id', 'IDX_time_slots_professional_id');
            $table->index('clinic_id', 'IDX_time_slots_clinic_id');
            $table->index('date', 'IDX_time_slots_date');
        });


    // Base migration does NOT create appointments table
        Schema::create('appointments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('patientId')->nullable();
            $table->uuid('professionalId')->nullable();
            $table->uuid('resourceId')->nullable();
            $table->uuid('timeSlotId')->nullable();
            $table->uuid('treatmentId')->nullable();
            $table->string('status')->default('SCHEDULED')->nullable(false);
            $table->timestamp('confirmedAt')->nullable();
            $table->timestamp('completedAt')->nullable();
            $table->timestamp('cancelledAt')->nullable();
            $table->uuid('cancelledByUserId')->nullable();
            $table->text('cancellationReason')->nullable();
            $table->timestamp('noShowAt')->nullable();
            $table->timestamp('rescheduledAt')->nullable();
            $table->uuid('rescheduledByUserId')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('reminderSentAt')->nullable();
            $table->timestamp('createdAt')->useCurrent();
            $table->timestamp('updatedAt')->useCurrent();

            $table->index('patientId', 'IDX_appointments_patientId');
            $table->index('professionalId', 'IDX_appointments_professionalId');
            $table->index('timeSlotId', 'IDX_appointments_timeSlotId');
            $table->index('status', 'IDX_appointments_status');
            $table->index(['professionalId', 'patientId'], 'IDX_appointments_professionalId_patientId');
            $table->index(['timeSlotId', 'status'], 'IDX_appointments_timeSlotId_status');
            $table->index(['patientId', 'status'], 'IDX_appointments_patientId_status');

            $table->foreign('patientId', 'FK_appointments_patientId')
                ->references('id')->on('patients')
                ->onDelete('no action');
            $table->foreign('professionalId', 'FK_appointments_professionalId')
                ->references('id')->on('professionals')
                ->onDelete('no action');
            $table->foreign('timeSlotId', 'FK_appointments_timeSlotId')
                ->references('id')->on('time_slots')
                ->onDelete('no action');
            $table->foreign('treatmentId', 'FK_appointments_treatmentId')
                ->references('id')->on('treatments')
                ->onDelete('no action');
        });

        // ── clinical_notes ──────────────────────────────────────────
        // Base migration does NOT create clinical_notes table
        Schema::create('clinical_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('patientId');
            $table->uuid('professionalId');
            $table->uuid('appointmentId')->nullable();
            $table->uuid('treatmentId')->nullable();
            $table->text('content')->nullable(false);
            $table->timestamp('signedAt')->nullable();
            $table->uuid('signedByProfessionalId')->nullable();
            $table->timestamp('createdAt')->useCurrent();
            $table->timestamp('updatedAt')->useCurrent();

            $table->index('patientId', 'IDX_clinical_notes_patientId');
            $table->index('professionalId', 'IDX_clinical_notes_professionalId');
            $table->index('signedAt', 'IDX_clinical_notes_signedAt');

            $table->foreign('patientId', 'FK_clinical_notes_patientId')
                ->references('id')->on('patients')
                ->onDelete('cascade');
            $table->foreign('professionalId', 'FK_clinical_notes_professionalId')
                ->references('id')->on('professionals')
                ->onDelete('restrict');
            $table->foreign('treatmentId', 'FK_clinical_notes_treatmentId')
                ->references('id')->on('treatments')
                ->onDelete('cascade');
            $table->foreign('appointmentId', 'FK_clinical_notes_appointmentId')
                ->references('id')->on('appointments')
                ->onDelete('cascade');
        });

        // ── treatment_sessions ──────────────────────────────────────
        // Base migration does NOT create treatment_sessions table
        Schema::create('treatment_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('treatmentId');
            $table->uuid('appointmentId');
            $table->integer('sessionNumber')->nullable(false);
            $table->string('status')->default('COMPLETED')->nullable(false);
            $table->text('notes')->nullable();
            $table->timestamp('completedAt')->nullable();
            $table->timestamp('createdAt')->useCurrent();
            $table->timestamp('updatedAt')->useCurrent();

            $table->index('status', 'IDX_treatment_sessions_status');

            $table->unique(['appointmentId'], 'IDX_treatment_sessions_appointmentId');
            $table->unique(['treatmentId', 'sessionNumber'], 'IDX_treatment_sessions_treatmentId_sessionNumber');
        });
    }

    public function down(): void
    {
        // Drop treatment_sessions table and indexes
        Schema::dropIndex('IDX_treatment_sessions_treatmentId_sessionNumber', 'treatment_sessions');
        Schema::dropIndex('IDX_treatment_sessions_appointmentId', 'treatment_sessions');
        Schema::dropIndex('IDX_treatment_sessions_status', 'treatment_sessions');
        Schema::dropTable('treatment_sessions');

        // Drop clinical_notes table and indexes
        Schema::dropIndex('IDX_clinical_notes_patientId', 'clinical_notes');
        Schema::dropIndex('IDX_clinical_notes_professionalId', 'clinical_notes');
        Schema::dropIndex('IDX_clinical_notes_signedAt', 'clinical_notes');
        Schema::dropTable('clinical_notes');

        // Drop appointments table and indexes
        Schema::dropIndex('IDX_appointments_professionalId_patientId', 'appointments');
        Schema::dropIndex('IDX_appointments_timeSlotId_status', 'appointments');
        Schema::dropIndex('IDX_appointments_patientId_status', 'appointments');
        Schema::dropIndex('IDX_appointments_professionalId_status', 'appointments');
        Schema::dropIndex('IDX_appointments_status', 'appointments');
        Schema::dropTable('appointments');

        // Drop treatments table and indexes
        Schema::dropIndex('IDX_treatments_patientId_status', 'treatments');
        Schema::dropIndex('IDX_treatments_professionalId_status', 'treatments');
        Schema::dropIndex('IDX_treatments_professionalId_patientId', 'treatments');
        Schema::dropTable('treatments');
    }
};