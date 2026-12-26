<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const COLUMNS = [
        'budget_sources' => 'content',
        'progress_photos' => 'data',
        'project_incident_photos' => 'data',
    ];

    public function up(): void
    {
        Schema::create('private_evidence', function (Blueprint $table) {
            $table->string('objectKey', 64)->primary();
            $table->timestampTz('createdAt')->index();
        });

        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $schema) {
                $schema->string('objectKey', 64)->nullable()->index();
                $schema->foreign('objectKey')->references('objectKey')->on('private_evidence')->restrictOnDelete();
            });
            DB::statement("ALTER TABLE $table ALTER COLUMN $column DROP NOT NULL");
            DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_one_source CHECK (num_nonnulls($column, \"objectKey\") = 1)");
        }
    }

    public function down(): void
    {
        if (DB::table('private_evidence')->exists()) {
            throw new RuntimeException('Restaura los archivos en PostgreSQL antes de revertir la migración.');
        }
        foreach (self::COLUMNS as $table => $column) {
            DB::statement("ALTER TABLE $table DROP CONSTRAINT {$table}_one_source, ALTER COLUMN $column SET NOT NULL");
            Schema::table($table, fn (Blueprint $schema) => $schema->dropColumn('objectKey'));
        }
        Schema::drop('private_evidence');
    }
};
