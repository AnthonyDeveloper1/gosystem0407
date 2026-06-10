<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->string('numero', 40)->unique();
            $table->date('periodo_inicio');
            $table->date('periodo_fin');
            $table->date('fecha_emision');
            $table->date('fecha_limite_pago');
            $table->date('fecha_corte');
            $table->decimal('subtotal', 10, 2);
            $table->decimal('igv', 10, 2);
            $table->decimal('total', 10, 2);
            $table->string('moneda', 3)->default('PEN');
            $table->string('estado', 20)->default('pendiente');
            $table->date('fecha_pago')->nullable();
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'periodo_inicio', 'periodo_fin']);
            $table->index(['estado', 'fecha_emision']);
            $table->index('fecha_limite_pago');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
