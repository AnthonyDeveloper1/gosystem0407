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

        $defaults = [
            [
                'code'                => 'instalacion_creada',
                'name'                => 'Instalación creada',
                'event'               => 'installation_created',
                'channel'             => 'whatsapp',
                'content'             => "Hola {CLIENTE_NOMBRE}, tu instalación fue registrada correctamente en {EMPRESA}.\n\n📍 Dirección: {DIRECCION}\n📅 Fecha programada: {FECHA_INSTALACION}\n\nNuestro equipo se comunicará contigo para coordinar la visita.\nSoporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Notifica al cliente que su instalación fue registrada.',
                'available_variables' => json_encode([
                    '{CLIENTE_NOMBRE}',
                    '{DIRECCION}',
                    '{EMPRESA}',
                    '{FECHA_INSTALACION}',
                    '{SOPORTE_WA}',
                ]),
                'sort_order'          => 10,
            ],
            [
                'code'                => 'ticket_creado',
                'name'                => 'Ticket creado',
                'event'               => 'ticket_created',
                'channel'             => 'whatsapp',
                'content'             => "Hola {CLIENTE_NOMBRE}, hemos registrado tu ticket N.º {TICKET_ID} por: {TIPO_TICKET}.\n\nNuestro equipo revisará tu caso y te mantendremos informado.\nSoporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Confirma al cliente la creación de un ticket de atención.',
                'available_variables' => json_encode([
                    '{CLIENTE_NOMBRE}',
                    '{TICKET_ID}',
                    '{TIPO_TICKET}',
                    '{SOPORTE_WA}',
                ]),
                'sort_order'          => 20,
            ],
            [
                'code'                => 'factura_generada',
                'name'                => 'Factura generada',
                'event'               => 'invoice_created',
                'channel'             => 'whatsapp',
                'content'             => "Hola {CLIENTE_NOMBRE}, se generó tu recibo N.º {FACTURA_ID} por S/ {TOTAL}.\n\nFecha de vencimiento: {FECHA_VENCIMIENTO}\nPuedes revisar tus medios de pago en nuestra web.\nSoporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Informa al cliente sobre una nueva factura generada.',
                'available_variables' => json_encode([
                    '{CLIENTE_NOMBRE}',
                    '{FACTURA_ID}',
                    '{TOTAL}',
                    '{FECHA_VENCIMIENTO}',
                    '{SOPORTE_WA}',
                ]),
                'sort_order'          => 30,
            ],
        ];

        foreach ($defaults as $row) {
            $exists = DB::table('message_templates')->where('code', $row['code'])->exists();
            if ($exists) {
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

        DB::table('message_templates')->whereIn('code', [
            'instalacion_creada',
            'ticket_creado',
            'factura_generada',
        ])->delete();
    }
};
