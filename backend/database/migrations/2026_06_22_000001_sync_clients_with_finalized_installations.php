<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('installations') || ! Schema::hasTable('clients')) {
            return;
        }

        $installations = DB::table('installations')
            ->where('estado', 'finalizado')
            ->whereNotNull('client_id')
            ->get(['id', 'client_id', 'finalized_at', 'instalado_at']);

        foreach ($installations as $installation) {
            $client = DB::table('clients')->where('id', $installation->client_id)->first();
            if (! $client) {
                continue;
            }

            if (! in_array($client->estado, ['pendiente_instalacion', 'programada', 'en_proceso'], true)) {
                continue;
            }

            $fecha = $installation->finalized_at ?? $installation->instalado_at;
            $updates = [
                'estado'     => 'instalada',
                'updated_at' => now(),
            ];

            if (! $client->fecha_instalacion && $fecha) {
                $updates['fecha_instalacion'] = date('Y-m-d', strtotime((string) $fecha));
            }

            DB::table('clients')->where('id', $client->id)->update($updates);
        }
    }

    public function down(): void
    {
        // Sin reversión automática: evitar perder estados corregidos.
    }
};
