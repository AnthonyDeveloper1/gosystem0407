<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_goal_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('meta_minima_clientes')->default(9);
            $table->decimal('pago_meta_minima', 10, 2)->default(1130.00);
            $table->unsignedInteger('meta_bono_clientes')->default(14);
            $table->decimal('pago_meta_bono', 10, 2)->default(1650.00);
            $table->date('fecha_inicio_periodo')->nullable();
            $table->date('fecha_fin_periodo')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_goal_settings');
    }
};
