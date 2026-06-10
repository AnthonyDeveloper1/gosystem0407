<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->json('wizard_data')->nullable()->after('notas');
            $table->text('comentario_final')->nullable()->after('wizard_data');
            $table->decimal('latitud_instalacion', 10, 7)->nullable()->after('comentario_final');
            $table->decimal('longitud_instalacion', 10, 7)->nullable()->after('latitud_instalacion');
            $table->string('codigo_informado', 50)->nullable()->after('longitud_instalacion');
            $table->timestamp('instalado_at')->nullable()->after('codigo_informado');
            $table->text('error_mikrotik')->nullable()->after('instalado_at');
        });

        DB::statement('ALTER TABLE clients DROP CONSTRAINT IF EXISTS clients_estado_check');
        DB::statement("ALTER TABLE clients ADD CONSTRAINT clients_estado_check CHECK (estado IN (
            'pre_registro', 'en_proceso', 'finalizada', 'suspendido', 'baja', 'activo', 'moroso',
            'pendiente_instalacion', 'programada', 'instalada', 'rechazada', 'cancelada'
        ))");
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn([
                'wizard_data',
                'comentario_final',
                'latitud_instalacion',
                'longitud_instalacion',
                'codigo_informado',
                'instalado_at',
                'error_mikrotik',
            ]);
        });

        DB::statement('ALTER TABLE clients DROP CONSTRAINT IF EXISTS clients_estado_check');
        DB::statement("ALTER TABLE clients ADD CONSTRAINT clients_estado_check CHECK (estado IN (
            'pre_registro', 'en_proceso', 'finalizada', 'suspendido', 'baja', 'activo', 'moroso', 'pendiente_instalacion'
        ))");
    }
};
