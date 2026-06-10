<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_pool_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ip_pool_id')->constrained('ip_pools')->cascadeOnDelete();
            $table->string('ip', 45);
            $table->enum('estado', ['disponible', 'ocupado', 'reservado'])->default('disponible');
            $table->string('ocupado_por', 255)->nullable();
            $table->foreignId('cliente_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('usuario_pppoe', 100)->nullable();
            $table->text('notas')->nullable();
            $table->timestamps();

            $table->unique(['ip_pool_id', 'ip']);
            $table->index(['ip_pool_id', 'estado']);
            $table->index('ip');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_pool_addresses');
    }
};
