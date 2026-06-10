<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cut_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empresa_id')->nullable()->comment('Reservado multiempresa / SaaS futuro');
            $table->string('nombre_empresa', 120)->default('GO Systems');
            $table->string('codigo_empresa', 60)->default('tenant_default');
            $table->string('address_list_morosos', 100)->default('MOROSOS_GO_SYSTEMS_V3');
            $table->string('modo_corte', 40)->default('bloquear_navegacion');
            $table->string('interfaz_lan', 80)->nullable();
            $table->text('comentario_script')->nullable();
            $table->boolean('corte_automatico')->default(false);
            $table->unsignedSmallInteger('cantidad_por_lote')->default(50);
            $table->unsignedSmallInteger('minutos_entre_lotes')->default(5);
            $table->timestamps();

            $table->index('empresa_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cut_settings');
    }
};
