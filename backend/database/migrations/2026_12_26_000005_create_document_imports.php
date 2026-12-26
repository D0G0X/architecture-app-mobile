<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('document_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('projectId')->constrained('projects')->cascadeOnDelete();
            $table->foreignUuid('userId')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('expenseId')->nullable()->index()->constrained('expenses')->nullOnDelete();
            $table->string('kind', 12);
            $table->string('filename');
            $table->string('mimeType', 128);
            $table->json('options');
            $table->string('state', 12)->default('pending');
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('createdAt')->index();
            $table->index(['projectId', 'kind', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_imports');
    }
};
