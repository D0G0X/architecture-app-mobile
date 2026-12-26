<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('site_notices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('projectId');
            $table->foreign('projectId')->references('id')->on('projects')->cascadeOnDelete();
            $table->string('tab');
            $table->string('event');
            $table->text('message');
            $table->timestampTz('createdAt');
            $table->unique(['projectId', 'event']);
        });
        Schema::create('push_devices', function (Blueprint $table) {
            $table->string('token')->primary();
            $table->uuid('ownerId');
            $table->foreign('ownerId')->references('id')->on('users')->cascadeOnDelete();
            $table->string('sessionId')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_devices');
        Schema::dropIfExists('site_notices');
    }
};
