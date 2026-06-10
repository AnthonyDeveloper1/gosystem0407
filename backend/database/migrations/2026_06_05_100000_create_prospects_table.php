<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registered_by_id')->constrained('users')->restrictOnDelete();
            $table->string('dni', 8);
            $table->string('nombres', 100);
            $table->string('apellidos', 100);
            $table->string('celular', 15);
            $table->string('direccion', 255);
            $table->string('referencia', 255)->nullable();
            $table->string('zona', 120)->nullable();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->foreignId('pppoe_plan_id')->nullable()->constrained('pppoe_plans')->nullOnDelete();
            $table->string('estado', 40)->default('pendiente_validacion');
            $table->text('observacion_motivo')->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index('registered_by_id');
            $table->index('estado');
            $table->index('dni');
            $table->index(['registered_by_id', 'estado']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospects');
    }
};
