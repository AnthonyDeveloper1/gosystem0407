<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('message_templates')) {
            return;
        }

        $content = "Hola {CLIENTE_NOMBRE}, tu pre-registro en GO! Fibra Óptica fue recibido correctamente 🩷\n\nTu solicitud está en proceso de validación.\n\n👩‍💼 Asesora: {VENDEDORA_NOMBRE}\n📲 Celular: {VENDEDORA_CELULAR}";

        $variables = json_encode([
            '{CLIENTE_NOMBRE}',
            '{CLIENTE_DNI}',
            '{CLIENTE_CELULAR}',
            '{DIRECCION}',
            '{EMPRESA}',
            '{SOPORTE_WA}',
            '{VENDEDORA_NOMBRE}',
            '{VENDEDORA_CELULAR}',
        ]);

        DB::table('message_templates')
            ->where('code', 'preregistro_recibido')
            ->update([
                'content'             => $content,
                'available_variables' => $variables,
                'updated_at'          => now(),
            ]);
    }

    public function down(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('message_templates')) {
            return;
        }

        $content = "Hola {CLIENTE_NOMBRE}, te saludamos de GO! Fibra Óptica 🩷\n\nHemos recibido tu pre-registro para el servicio de internet.\n\n📍 Dirección registrada: {DIRECCION}\n\nNuestro equipo revisará la información y se comunicará contigo si necesitamos confirmar algún dato.\n\n📲 Soporte: {SOPORTE_WA}\n\nGracias por tu interés en GO! Fibra Óptica.";

        $variables = json_encode([
            '{CLIENTE_NOMBRE}',
            '{CLIENTE_DNI}',
            '{CLIENTE_CELULAR}',
            '{DIRECCION}',
            '{EMPRESA}',
            '{SOPORTE_WA}',
            '{VENDEDORA_NOMBRE}',
        ]);

        DB::table('message_templates')
            ->where('code', 'preregistro_recibido')
            ->update([
                'content'             => $content,
                'available_variables' => $variables,
                'updated_at'          => now(),
            ]);
    }
};
