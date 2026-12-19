<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinics', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 255);
        });

        Schema::create('health_insurances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('coverageDetails')->nullable();
            $table->timestampTz('createdAt')->useCurrent();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email');
            $table->string('passwordHash')->default('');
            $table->string('role')->default('PATIENT');
            // TypeORM simple-array: valores separados por coma.
            $table->text('roles')->nullable();
            $table->string('status')->default('ACTIVE');
            $table->string('activationTokenHash', 64)->nullable();
            $table->timestampTz('activationTokenExpiresAt')->nullable();
            $table->integer('tokenVersion')->default(0);
            $table->uuid('clinicId')->nullable();
            $table->timestampTz('createdAt')->useCurrent();

            $table->unique('email', 'UQ_users_email');
            $table->index('activationTokenHash', 'IDX_users_activationTokenHash');
            $table->index('clinicId', 'IDX_users_clinicId');
            $table->foreign('clinicId', 'FK_users_clinicId')
                ->references('id')->on('clinics');
        });

        // Unicidad de email sin distinguir mayúsculas/minúsculas.
        DB::statement('CREATE UNIQUE INDEX "IDX_users_email_lower" ON "users" (lower("email"))');

        Schema::create('persons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('firstName', 100);
            $table->string('lastName', 100);
            $table->string('documentId', 20)->unique('UQ_persons_documentId');
            $table->date('birthDate')->nullable();
            $table->string('gender')->default('NOT_SPECIFIED');
            $table->string('phone', 20)->nullable();
            $table->string('email', 100)->nullable()->unique('UQ_persons_email');
            $table->string('address', 250)->nullable();
            $table->string('emergencyContactName', 200)->nullable();
            $table->string('emergencyContactPhone', 20)->nullable();
            $table->timestampTz('archivedAt')->nullable();
            $table->uuid('archivedByUserId')->nullable();
            $table->uuid('userId')->nullable()->unique('UQ_persons_userId');
            $table->timestampTz('createdAt')->useCurrent();
            $table->timestampTz('updatedAt')->useCurrent();

            $table->index('archivedAt', 'IDX_persons_archivedAt');
            $table->foreign('userId', 'FK_persons_userId')
                ->references('id')->on('users')
                ->onDelete('cascade');
        });

        Schema::create('patients', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('personId')->unique('UQ_patients_personId');
            $table->uuid('obraSocialId')->nullable();
            $table->uuid('prepagaId')->nullable();
            $table->uuid('healthInsuranceId')->nullable();
            $table->uuid('clinicId')->nullable();
            $table->string('nroAfiliado', 100)->nullable();
            $table->timestampTz('archivedAt')->nullable();
            $table->uuid('archivedByUserId')->nullable();
            $table->timestampTz('createdAt')->useCurrent();
            $table->timestampTz('updatedAt')->useCurrent();

            $table->index('archivedAt', 'IDX_patients_archivedAt');
            $table->foreign('personId', 'FK_patients_personId')
                ->references('id')->on('persons')
                ->onDelete('cascade');
            $table->foreign('clinicId', 'FK_patients_clinicId')
                ->references('id')->on('clinics');
            $table->foreign('healthInsuranceId', 'FK_patients_healthInsuranceId')
                ->references('id')->on('health_insurances');
        });

        Schema::create('professionals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('personId')->unique('UQ_professionals_personId');
            $table->string('specialty');
            $table->string('licenseNumber', 50)->nullable();
            $table->boolean('isActive')->default(true);
            $table->timestampTz('deactivatedAt')->nullable();
            $table->timestampTz('createdAt')->useCurrent();
            $table->timestampTz('updatedAt')->useCurrent();

            $table->unique('licenseNumber', 'IDX_professionals_licenseNumber');
            $table->index('isActive', 'IDX_professionals_isActive');
            $table->foreign('personId', 'FK_professionals_personId')
                ->references('id')->on('persons')
                ->onDelete('cascade');
        });

        Schema::create('refresh_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('userId');
            $table->string('tokenHash', 64);
            $table->uuid('familyId');
            $table->timestampTz('expiresAt');
            $table->timestampTz('revokedAt')->nullable();
            $table->uuid('replacedByTokenId')->nullable();
            $table->string('userAgent', 512)->nullable();
            $table->string('ip', 64)->nullable();
            $table->timestampTz('createdAt')->useCurrent();

            $table->index('familyId', 'IDX_refresh_tokens_familyId');
            $table->unique('tokenHash', 'IDX_refresh_tokens_tokenHash');
            $table->index('userId', 'IDX_refresh_tokens_userId');
        });

        Schema::create('token_blacklist', function (Blueprint $table): void {
            $table->string('token', 1024)->primary();
            $table->timestampTz('expiresAt');
            $table->index('expiresAt', 'IDX_token_blacklist_expiresAt');
        });

        Schema::create('login_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('emailHash', 64)->unique('IDX_login_attempts_emailHash');
            $table->integer('failedAttempts')->default(0);
            $table->timestampTz('firstFailedAt')->nullable();
            $table->timestampTz('lockedUntil')->nullable();
            $table->timestampTz('updatedAt')->useCurrent();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('userId');
            $table->string('tokenHash', 64)->unique('IDX_pw_reset_tokens_tokenHash');
            $table->timestampTz('expiresAt');
            $table->boolean('used')->default(false);
            $table->timestampTz('createdAt')->useCurrent();
            $table->index('userId', 'IDX_pw_reset_tokens_userId');
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('eventType', 64);
            $table->uuid('actorUserId')->nullable();
            $table->uuid('targetUserId')->nullable();
            $table->uuid('clinicId')->nullable();
            $table->string('ip', 64)->nullable();
            $table->string('userAgent', 512)->nullable();
            $table->string('requestId', 64)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('createdAt')->useCurrent();

            $table->index('actorUserId', 'IDX_audit_logs_actorUserId');
            $table->index(['eventType', 'createdAt'], 'IDX_audit_logs_eventType_createdAt');
            $table->index('clinicId', 'IDX_audit_logs_clinicId');
        });

        Schema::create('email_outbox', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('to', 320);
            $table->string('template', 64);
            $table->uuid('clinicId')->nullable();
            $table->jsonb('payload');
            $table->string('status', 16)->default('PENDING');
            $table->integer('attempts')->default(0);
            $table->timestampTz('nextAttemptAt')->useCurrent();
            $table->timestampTz('sentAt')->nullable();
            $table->text('lastError')->nullable();
            $table->timestampTz('createdAt')->useCurrent();
            $table->timestampTz('updatedAt')->useCurrent();

            $table->index(['status', 'nextAttemptAt'], 'IDX_email_outbox_status_nextAttemptAt');
            $table->index('sentAt', 'IDX_email_outbox_sentAt');
            $table->index('clinicId', 'IDX_email_outbox_clinicId');
        });

        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('userId');
            $table->string('key', 128);
            $table->string('scope', 128);
            $table->string('requestHash', 64);
            $table->integer('statusCode')->default(0);
            $table->jsonb('response')->nullable();
            $table->timestampTz('createdAt')->useCurrent();
            $table->timestampTz('expiresAt');

            $table->unique(['userId', 'key', 'scope'], 'UQ_idempotency_keys_user_key_scope');
            $table->index('expiresAt', 'IDX_idempotency_keys_expiresAt');
        });

        Schema::create('cron_locks', function (Blueprint $table): void {
            $table->string('name', 128)->primary();
            $table->timestampTz('lockedUntil');
            $table->string('lockedBy', 256);
            $table->timestampTz('updatedAt')->useCurrent();
        });

        Schema::create('rate_limit_buckets', function (Blueprint $table): void {
            $table->string('key', 256)->primary();
            $table->integer('count')->default(0);
            $table->timestampTz('resetAt');
            $table->timestampTz('updatedAt')->useCurrent();
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->uuid('userId')->primary();
            $table->boolean('emailEnabled')->default(true);
            $table->boolean('appointmentReminders')->default(true);
            $table->boolean('appointmentChanges')->default(true);
            $table->timestampTz('updatedAt')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('rate_limit_buckets');
        Schema::dropIfExists('cron_locks');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('email_outbox');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('login_attempts');
        Schema::dropIfExists('token_blacklist');
        Schema::dropIfExists('refresh_tokens');
        Schema::dropIfExists('professionals');
        Schema::dropIfExists('patients');
        Schema::dropIfExists('persons');
        Schema::dropIfExists('users');
        Schema::dropIfExists('health_insurances');
        Schema::dropIfExists('clinics');
    }
};
