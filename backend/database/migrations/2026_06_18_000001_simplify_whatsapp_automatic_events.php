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

        DB::table('message_templates')
            ->whereIn('code', ['preregistro_recibido', 'instalacion_creada'])
            ->update([
                'active'     => false,
                'updated_at' => now(),
            ]);

        $templates = [
            [
                'code'                => 'tecnico_en_camino',
                'name'                => 'Técnico en camino',
                'event'               => 'technician_on_way',
                'channel'             => 'whatsapp',
                'content'             => "Hola {CLIENTE_NOMBRE}, te saludamos de GO! Fibra Óptica 🩷\n\nNuestro técnico {TECNICO_NOMBRE} está en camino para realizar tu instalación.\n\n📍 Dirección: {DIRECCION}\n\nPor favor, mantente atento a su llamada o mensaje.\n\n📲 Soporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Notifica al cliente que el técnico va en camino a la instalación.',
                'available_variables' => json_encode([
                    '{CLIENTE_NOMBRE}',
                    '{DIRECCION}',
                    '{TECNICO_NOMBRE}',
                    '{SOPORTE_WA}',
                    '{EMPRESA}',
                ]),
                'sort_order'          => 15,
            ],
            [
                'code'                => 'instalacion_finalizada',
                'name'                => 'Instalación finalizada',
                'event'               => 'installation_completed',
                'channel'             => 'whatsapp',
                'content'             => "Hola {CLIENTE_NOMBRE}, tu instalación de GO! Fibra Óptica fue finalizada correctamente 🩷\n\nGracias por confiar en nosotros.\n\n📲 Soporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Confirma al cliente que la instalación fue finalizada.',
                'available_variables' => json_encode([
                    '{CLIENTE_NOMBRE}',
                    '{SOPORTE_WA}',
                    '{EMPRESA}',
                    '{TECNICO_NOMBRE}',
                ]),
                'sort_order'          => 16,
            ],
        ];

        foreach ($templates as $row) {
            if (DB::table('message_templates')->where('code', $row['code'])->exists()) {
                continue;
            }

            DB::table('message_templates')->insert(array_merge($row, [
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }
    }

    public function down(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('message_templates')) {
            return;
        }

        DB::table('message_templates')
            ->whereIn('code', ['preregistro_recibido', 'instalacion_creada'])
            ->update([
                'active'     => true,
                'updated_at' => now(),
            ]);

        DB::table('message_templates')->whereIn('code', [
            'tecnico_en_camino',
            'instalacion_finalizada',
        ])->delete();
    }
};
