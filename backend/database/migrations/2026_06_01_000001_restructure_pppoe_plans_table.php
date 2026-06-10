<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('pppoe_plans');

        Schema::create('pppoe_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained('mikrotik_routers')->nullOnDelete();
            $table->enum('tecnologia', ['pppoe', 'simple_queue'])->default('pppoe');
            $table->string('nombre', 150)->unique();
            $table->string('perfil_mikrotik', 150);
            $table->decimal('precio_base', 10, 2);
            $table->decimal('igv_porcentaje', 5, 2)->default(18.00);
            $table->decimal('precio_total', 10, 2);
            $table->string('moneda', 3)->default('PEN');
            $table->text('notas')->nullable();
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->timestamps();

            $table->index('estado');
            $table->index('tecnologia');
            $table->index('router_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pppoe_plans');
    }
};
