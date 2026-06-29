<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registered_by_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('nombre', 200);
            $table->string('celular', 15);
            $table->string('dni', 8)->nullable();
            $table->string('zona', 120)->nullable();
            $table->string('direccion', 255)->nullable();
            $table->string('referencia', 255)->nullable();
            $table->foreignId('pppoe_plan_id')->nullable()->constrained('pppoe_plans')->nullOnDelete();
            $table->string('plan_interes_nota', 120)->nullable();

            $table->string('origen', 40);
            $table->string('estado', 40)->default('nuevo');
            $table->date('fecha_proximo_contacto')->nullable();
            $table->text('comentario')->nullable();
            $table->timestamp('ultimo_contacto_at')->nullable();

            $table->foreignId('prospect_id')->nullable()->unique()->constrained('prospects')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->foreignId('converted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('reassigned_at')->nullable();
            $table->foreignId('reassigned_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['assigned_to_id', 'estado']);
            $table->index(['registered_by_id', 'estado']);
            $table->index(['estado', 'fecha_proximo_contacto']);
            $table->index('origen');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_leads');
    }
};
