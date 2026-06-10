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

        $exists = DB::table('message_templates')->where('code', 'preregistro_recibido')->exists();
        if ($exists) {
            return;
        }

        DB::table('message_templates')->insert([
            'code'                => 'preregistro_recibido',
            'name'                => 'Pre-registro recibido',
            'event'               => 'sales_prospect_created',
            'channel'             => 'whatsapp',
            'content'             => "Hola {CLIENTE_NOMBRE}, tu pre-registro en GO! Fibra Óptica fue recibido correctamente 🩷\n\nTu solicitud está en proceso de validación.\n\n👩‍💼 Asesora: {VENDEDORA_NOMBRE}\n📲 Celular: {VENDEDORA_CELULAR}",
            'active'              => true,
            'description'         => 'Confirma al cliente que su pre-registro fue recibido y está en validación.',
            'available_variables' => json_encode([
                '{CLIENTE_NOMBRE}',
                '{CLIENTE_DNI}',
                '{CLIENTE_CELULAR}',
                '{DIRECCION}',
                '{EMPRESA}',
                '{SOPORTE_WA}',
                '{VENDEDORA_NOMBRE}',
                '{VENDEDORA_CELULAR}',
            ]),
            'sort_order'          => 5,
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);
    }

    public function down(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('message_templates')) {
            return;
        }

        DB::table('message_templates')->where('code', 'preregistro_recibido')->delete();
    }
};
