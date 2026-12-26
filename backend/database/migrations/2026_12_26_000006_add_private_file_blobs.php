<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('private_file_blobs', function (Blueprint $table) {
            $table->string('objectKey', 64)->primary();
            $table->binary('data');
        });
    }

    public function down(): void
    {
        if (DB::table('private_file_blobs')->exists()) {
            throw new RuntimeException('Migra los archivos privados antes de revertir la migración.');
        }

        Schema::drop('private_file_blobs');
    }
};
