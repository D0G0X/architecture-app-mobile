<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('progress_photos', function (Blueprint $table) {
            $table->uuid('originId')->nullable();
            $table->index('versionId');
        });
        Schema::table('project_incidents', function (Blueprint $table) {
            $table->string('kind', 24)->default('extra');
            $table->integer('delayDays')->default(0);
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->json('items')->nullable();
            $table->index(['projectId', 'status']);
        });
        DB::statement('CREATE INDEX arsiden_email_idx ON users (LOWER(email))');
        DB::statement('CREATE INDEX arsiden_item_idx ON progress_reports ("budgetItemId", "projectId")');
        DB::statement('CREATE INDEX arsiden_version_idx ON progress_report_versions ("reportId", "versionNumber" DESC)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX arsiden_email_idx');
        DB::statement('DROP INDEX arsiden_item_idx');
        DB::statement('DROP INDEX arsiden_version_idx');
        Schema::table('progress_photos', function (Blueprint $table) {
            $table->dropIndex(['versionId']);
            $table->dropColumn('originId');
        });
        Schema::table('project_incidents', fn (Blueprint $table) => $table->dropColumn(['kind', 'delayDays']));
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['projectId', 'status']);
            $table->dropColumn('items');
        });
    }
};
