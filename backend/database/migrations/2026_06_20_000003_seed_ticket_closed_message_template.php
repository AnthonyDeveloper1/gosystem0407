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

        $exists = DB::table('message_templates')->where('code', 'ticket_cerrado')->exists();
        if ($exists) {
            return;
        }

        DB::table('message_templates')->insert([
            'code'                => 'ticket_cerrado',
            'name'                => 'Ticket cerrado',
            'event'               => 'ticket_closed',
            'channel'             => 'whatsapp',
            'content'             => "Hola {CLIENTE_NOMBRE}, tu ticket N.º {TICKET_ID} ({TIPO_TICKET}) fue cerrado.\n\nEstado: {ESTADO_TICKET}\n\nGracias por contactarnos.\nSoporte: {SOPORTE_WA}",
            'active'              => true,
            'description'         => 'Notifica al cliente que su ticket de soporte fue cerrado.',
            'available_variables' => json_encode([
                '{CLIENTE_NOMBRE}',
                '{TICKET_ID}',
                '{TIPO_TICKET}',
                '{ESTADO_TICKET}',
                '{SOPORTE_WA}',
            ]),
            'sort_order'          => 21,
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('message_templates')) {
            return;
        }

        DB::table('message_templates')->where('code', 'ticket_cerrado')->delete();
    }
};
