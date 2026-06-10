<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('message_templates')) {
            return;
        }

        $content = "Hola {CLIENTE_NOMBRE}, tu instalación está programada en {EMPRESA}.\n\n"
            . "📅 Fecha: {FECHA_INSTALACION}\n"
            . "🕐 Turno: {TURNO_INSTALACION}\n\n"
            . "El técnico se comunicará contigo antes de ir.\n"
            . "Soporte: {SOPORTE_WA}";

        $variables = json_encode([
            '{CLIENTE_NOMBRE}',
            '{EMPRESA}',
            '{FECHA_INSTALACION}',
            '{TURNO_INSTALACION}',
            '{SOPORTE_WA}',
        ]);

        DB::table('message_templates')
            ->where('code', 'instalacion_creada')
            ->update([
                'content'             => $content,
                'available_variables' => $variables,
                'updated_at'          => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('message_templates')) {
            return;
        }

        $content = "Hola {CLIENTE_NOMBRE}, tu instalación fue registrada correctamente en {EMPRESA}.\n\n"
            . "📍 Dirección: {DIRECCION}\n"
            . "📅 Fecha programada: {FECHA_INSTALACION}\n\n"
            . "Nuestro equipo se comunicará contigo para coordinar la visita.\n"
            . "Soporte: {SOPORTE_WA}";

        $variables = json_encode([
            '{CLIENTE_NOMBRE}',
            '{DIRECCION}',
            '{EMPRESA}',
            '{FECHA_INSTALACION}',
            '{SOPORTE_WA}',
        ]);

        DB::table('message_templates')
            ->where('code', 'instalacion_creada')
            ->update([
                'content'             => $content,
                'available_variables' => $variables,
                'updated_at'          => now(),
            ]);
    }
};
