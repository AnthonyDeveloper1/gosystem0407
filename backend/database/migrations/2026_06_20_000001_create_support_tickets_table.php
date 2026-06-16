<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 40);
            $table->string('prioridad', 20)->default('normal');
            $table->string('estado', 30)->default('abierto');
            $table->string('asunto', 200);
            $table->text('descripcion');
            $table->string('canal_origen', 30)->default('telefono');
            $table->string('telefono_contacto', 30)->nullable();
            $table->timestamp('cerrado_at')->nullable();
            $table->foreignId('cerrado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolucion')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
            $table->index(['client_id', 'estado']);
            $table->index('tipo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
    }
};
