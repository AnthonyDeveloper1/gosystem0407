<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_pools', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('rango_inicio', 45);
            $table->string('rango_fin', 45);
            $table->enum('uso', ['pppoe', 'simple_queue'])->default('pppoe');
            $table->text('descripcion')->nullable();
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->timestamps();

            $table->index('estado');
            $table->index('uso');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_pools');
    }
};
