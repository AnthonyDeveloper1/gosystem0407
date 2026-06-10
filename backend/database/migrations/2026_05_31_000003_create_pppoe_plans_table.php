<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pppoe_plans', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('perfil_mikrotik', 150)->unique();
            $table->decimal('precio_mensual', 10, 2)->default(0);
            $table->string('moneda', 3)->default('PEN');
            $table->unsignedInteger('velocidad_bajada')->nullable();
            $table->unsignedInteger('velocidad_subida')->nullable();
            $table->string('rate_limit', 100)->nullable();
            $table->text('descripcion')->nullable();
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->timestamps();

            $table->index('estado');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pppoe_plans');
    }
};
