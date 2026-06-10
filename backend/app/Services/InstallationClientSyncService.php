<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientActionLog;
use App\Models\Installation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class InstallationClientSyncService
{
    public function __construct(
        private readonly ProspectService $prospectService,
    ) {}
    /**
     * Filtro reutilizable: instalaciones que habilitan al cliente en Clientes activos.
     */
    public static function scopeElegibleClienteActivo(Builder $query): Builder
    {
        return $query->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO);
    }

    /**
     * Sincroniza el cliente cuando el técnico finaliza la instalación en campo.
     * Idempotente: no duplica cliente ni baja un estado ya activo.
     */
    public function onTechnicianFinalized(Installation $installation, User $technician): void
    {
        $installation->loadMissing('client');
        $client = $installation->client;

        if (! $client) {
            Log::warning('Instalación finalizada sin cliente asociado.', [
                'installation_id' => $installation->id,
                'technician_id'   => $technician->id,
            ]);

            return;
        }

        $estadoAnterior = $client->estado;
        $fechaInstalacion = $installation->finalized_at
            ?? $installation->instalado_at
            ?? now();

        $updates = [];

        if (! in_array($client->estado, ['activo', 'suspendido', 'moroso'], true)) {
            $updates['estado'] = 'activo';
        }

        if ($client->service_status !== 'activo') {
            $updates['service_status'] = 'activo';
        }

        if (! $client->fecha_instalacion) {
            $updates['fecha_instalacion'] = $fechaInstalacion->toDateString();
        }

        if ($updates !== []) {
            $client->update($updates);
        }

        $this->prospectService->markAsFinalizedForClient($client);

        $this->logFinalization($client, $installation, $technician, $estadoAnterior, $client->fresh()->estado);
    }

    private function logFinalization(
        Client $client,
        Installation $installation,
        User $technician,
        string $estadoAnterior,
        string $estadoNuevo,
    ): void {
        try {
            ClientActionLog::create([
                'client_id' => $client->id,
                'user_id'   => $technician->id,
                'action'    => 'instalacion_finalizada_tecnico',
                'result'    => 'ok',
                'message'   => 'Instalación finalizada por técnico. Cliente activado en el flujo central.',
                'payload'   => [
                    'installation_id'        => $installation->id,
                    'installation_estado'    => $installation->estado,
                    'cliente_estado_anterior' => $estadoAnterior,
                    'cliente_estado_nuevo'   => $estadoNuevo,
                    'finalized_at'           => $installation->finalized_at?->toIso8601String(),
                    'finalized_by_id'        => $installation->finalized_by_id,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar client_action_log en finalización técnica.', [
                'client_id'       => $client->id,
                'installation_id' => $installation->id,
                'error'           => $e->getMessage(),
            ]);
        }
    }
}
