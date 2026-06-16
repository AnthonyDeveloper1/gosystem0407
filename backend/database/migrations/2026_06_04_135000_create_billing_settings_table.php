<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_settings', function (Blueprint $table) {
            $table->id();
            $table->string('modo_facturacion', 20)->default('prepago');
            $table->unsignedTinyInteger('dia_generacion_factura')->default(30);
            $table->boolean('usar_ultimo_dia_si_no_existe')->default(true);
            $table->unsignedTinyInteger('dia_inicio_periodo')->default(1);
            $table->unsignedTinyInteger('dia_limite_pago')->default(5);
            $table->unsignedTinyInteger('dia_corte')->default(6);
            $table->unsignedTinyInteger('dias_gracia')->default(5);
            $table->string('hora_generacion', 5)->default('09:00');
            $table->string('hora_corte', 5)->default('13:00');
            $table->string('moneda', 3)->default('PEN');
            $table->decimal('igv_porcentaje', 5, 2)->default(18.00);
            $table->boolean('facturacion_automatica')->default(false);
            $table->boolean('corte_automatico')->default(false);
            $table->string('estado', 20)->default('activo');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_settings');
    }
};
