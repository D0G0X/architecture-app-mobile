<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_worker_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('versionId')->constrained('progress_report_versions')->cascadeOnDelete();
            $table->foreignUuid('assignmentId')->constrained('crew_assignments')->restrictOnDelete();
            $table->foreignUuid('taskId')->nullable()->constrained('crew_tasks')->restrictOnDelete();
            $table->decimal('quantity', 14, 4);
            $table->unique(['versionId', 'assignmentId'], 'progress_worker_once_per_version');
            $table->index(['assignmentId', 'taskId']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_worker_allocations');
    }
};
