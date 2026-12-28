<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crew_payments', function (Blueprint $table) {
            $table->date('scheduledOn')->nullable();
        });
        DB::statement('UPDATE crew_payments SET "scheduledOn" = DATE("createdAt" AT TIME ZONE \'America/Guayaquil\')');
        DB::statement('ALTER TABLE crew_payments ALTER COLUMN "scheduledOn" SET NOT NULL');
        DB::statement("CREATE UNIQUE INDEX crew_one_open_payment ON crew_payments (\"assignmentId\") WHERE status IN ('prepared', 'reported')");

        Schema::create('crew_payment_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('projectId')->constrained('projects');
            $table->foreignUuid('actorId')->constrained('users');
            $table->string('action', 12);
            $table->char('payloadHash', 64);
            $table->timestampTz('createdAt');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crew_payment_batches');
        DB::statement('DROP INDEX IF EXISTS crew_one_open_payment');
        Schema::table('crew_payments', fn (Blueprint $table) => $table->dropColumn('scheduledOn'));
    }
};
