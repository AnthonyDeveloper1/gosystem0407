<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation_technician_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installation_id')
                ->constrained('installations')
                ->cascadeOnDelete();
            $table->foreignId('technician_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->text('motivo');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['technician_id', 'status']);
            $table->index('installation_id');
        });

        DB::statement(
            "CREATE UNIQUE INDEX installation_technician_requests_one_pending_per_installation
             ON installation_technician_requests (installation_id)
             WHERE status = 'pending'"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS installation_technician_requests_one_pending_per_installation');
        Schema::dropIfExists('installation_technician_requests');
    }
};
