<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_notes', function (Blueprint $table): void {
            $table->uuid('clinicId')->nullable()->after('professionalId');
            $table->index('clinicId', 'IDX_clinical_notes_clinicId');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement(
                "CREATE TRIGGER chk_clinical_notes_content_insert BEFORE INSERT ON clinical_notes "
                ."WHEN length(trim(NEW.content)) = 0 "
                ."BEGIN SELECT RAISE(ABORT, 'CHK_clinical_notes_content'); END"
            );
            DB::statement(
                "CREATE TRIGGER chk_clinical_notes_content_update BEFORE UPDATE OF content ON clinical_notes "
                ."WHEN length(trim(NEW.content)) = 0 "
                ."BEGIN SELECT RAISE(ABORT, 'CHK_clinical_notes_content'); END"
            );
        } else {
            DB::statement(
                'ALTER TABLE clinical_notes ADD CONSTRAINT "CHK_clinical_notes_content" '
                .'CHECK (length(trim("content")) > 0)'
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS chk_clinical_notes_content_insert');
            DB::statement('DROP TRIGGER IF EXISTS chk_clinical_notes_content_update');
        } else {
            DB::statement('ALTER TABLE clinical_notes DROP CONSTRAINT IF EXISTS "CHK_clinical_notes_content"');
        }

        Schema::table('clinical_notes', function (Blueprint $table): void {
            $table->dropIndex('IDX_clinical_notes_clinicId');
            $table->dropColumn('clinicId');
        });
    }
};
