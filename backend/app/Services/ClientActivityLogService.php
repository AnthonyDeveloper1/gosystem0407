<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientActionLog;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class ClientActivityLogService
{
    public function record(
        Client $client,
        string $action,
        ?User $user = null,
        string $result = 'ok',
        ?string $message = null,
        ?array $payload = null,
    ): void {
        try {
            ClientActionLog::create([
                'client_id' => $client->id,
                'user_id'   => $user?->id,
                'action'    => $action,
                'result'    => $result,
                'message'   => $message,
                'payload'   => $payload,
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar client_action_log', [
                'client_id' => $client->id,
                'action'    => $action,
                'error'     => $e->getMessage(),
            ]);
        }
    }

    public function listForClient(Client $client, int $perPage = 30): array
    {
        $paginator = ClientActionLog::query()
            ->where('client_id', $client->id)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return [
            'items' => collect($paginator->items())->map(fn (ClientActionLog $log) => $this->format($log))->values()->all(),
            'meta'  => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ];
    }

    public function format(ClientActionLog $log): array
    {
        return [
            'id'         => $log->id,
            'action'     => $log->action,
            'action_label' => $this->actionLabel($log->action),
            'result'     => $log->result,
            'message'    => $log->message,
            'payload'    => $log->payload,
            'user_name'  => $log->user?->name,
            'created_at' => $log->created_at?->format('d/m/Y H:i'),
            'created_at_iso' => $log->created_at?->toIso8601String(),
        ];
    }

    public function actionLabel(string $action): string
    {
        return match ($action) {
            'servicio_actualizado'   => 'Servicio actualizado',
            'servicio_suspendido'    => 'Servicio suspendido',
            'servicio_reactivado'    => 'Servicio reactivado',
            'ip_liberada'            => 'IP liberada',
            'cliente_cancelado'      => 'Cliente cancelado',
            'coordenadas_actualizadas' => 'Coordenadas actualizadas',
            'evidencia_subida'       => 'Evidencia subida',
            'evidencia_eliminada'    => 'Evidencia eliminada',
            'contrato_subido'        => 'Documento subido',
            'contrato_eliminado'     => 'Documento eliminado',
            'notificaciones_actualizadas' => 'Preferencias de aviso actualizadas',
            'instalacion_finalizada' => 'Instalación finalizada',
            default                  => ucfirst(str_replace('_', ' ', $action)),
        };
    }
}
