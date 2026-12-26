<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('crew_members', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('ownerId')->constrained('users');
            $t->string('name', 100);
            $t->string('trade', 80);
            $t->index(['ownerId', 'name']);
        });
        Schema::create('crew_assignments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('projectId')->constrained('projects');
            $t->foreignUuid('memberId')->constrained('crew_members');
            $t->unique(['projectId', 'memberId']);
            $t->index('memberId');
        });
        $this->tasks();
        $this->requests();
        $this->payments();
    }

    private function tasks(): void
    {
        Schema::create('crew_tasks', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('assignmentId')->constrained('crew_assignments');
            $t->foreignUuid('itemId')->constrained('budget_items');
            $t->string('label', 160);
            $t->decimal('target', 14, 4);
            $t->date('dueOn');
            $t->index(['assignmentId', 'dueOn']);
        });
        Schema::create('crew_entries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('taskId')->constrained('crew_tasks');
            $t->foreignUuid('actorId')->constrained('users');
            $t->decimal('quantity', 14, 4);
            $t->string('note', 360)->nullable();
            $t->timestampTz('createdAt');
            $t->index(['taskId', 'createdAt']);
        });
    }

    private function requests(): void
    {
        Schema::create('crew_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('assignmentId')->constrained('crew_assignments');
            $t->foreignUuid('actorId')->constrained('users');
            $t->string('kind', 16);
            $t->string('reason', 360);
            $t->date('startsOn');
            $t->date('endsOn')->nullable();
            $t->string('status', 16)->default('pending');
            $t->timestampTz('createdAt');
            $t->foreignUuid('reviewerId')->nullable()->constrained('users');
            $t->timestampTz('reviewedAt')->nullable();
            $t->index(['assignmentId', 'status']);
        });
    }

    private function payments(): void
    {
        Schema::create('crew_payments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('assignmentId')->constrained('crew_assignments');
            $t->foreignUuid('categoryId')->constrained('budget_categories');
            $t->decimal('amount', 14, 2);
            $t->string('status', 16)->default('prepared');
            $t->timestampTz('createdAt');
            $t->foreignUuid('deliveredBy')->nullable()->constrained('users');
            $t->date('deliveredOn')->nullable();
            $t->foreignUuid('expenseId')->nullable()->unique()->constrained('expenses');
            $t->index(['assignmentId', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['payments', 'requests', 'entries', 'tasks', 'assignments', 'members'] as $table) {
            Schema::dropIfExists('crew_'.$table);
        }
    }
};
