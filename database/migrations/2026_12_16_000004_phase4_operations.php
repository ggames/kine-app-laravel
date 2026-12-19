<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No-op: base migration already creates rate_limit_buckets, cron_locks, etc.
    }

    public function down(): void
    {
        // No-op
    }
};