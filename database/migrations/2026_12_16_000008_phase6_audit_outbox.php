<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No-op: base migration already has clinicId on audit_logs and email_outbox
    }

    public function down(): void
    {
        // No-op
    }
};