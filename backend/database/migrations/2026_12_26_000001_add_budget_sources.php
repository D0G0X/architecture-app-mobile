<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('budget_sources', function (Blueprint $table) {
            $table->uuid('projectId')->primary();
            $table->foreign('projectId')->references('id')->on('projects')->cascadeOnDelete();
            $table->uuid('budgetId')->nullable();
            $table->foreign('budgetId')->references('id')->on('budgets')->cascadeOnDelete();
            $table->uuid('token');
            $table->string('filename');
            $table->longText('content');
            $table->json('mapping');
            $table->timestamp('createdAt');
        });
        Schema::table('budget_items', function (Blueprint $table) {
            $table->integer('sourceRow')->nullable();
            $table->integer('planRow')->nullable();
            $table->json('plan')->nullable();
            $table->text('material')->nullable();
            $table->index('categoryId');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_sources');
        Schema::table('budget_items', function (Blueprint $table) {
            $table->dropIndex(['categoryId']);
            $table->dropColumn(['sourceRow', 'planRow', 'plan', 'material']);
        });
    }
};
