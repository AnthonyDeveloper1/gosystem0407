<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\IpPoolAddress;
use App\Models\MikrotikRouter;
use App\Models\PppoePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClientPreAltaService
{
    public function __construct(
        private readonly IpPoolService $ipPoolService,
        private readonly ClientDocumentLookupService $documentLookup,
    ) {}

    /**
     * Registra pre-alta interna. NO interactúa con MikroTik.
     */
    public function register(array $data, User $user): Client
    {
        $this->documentLookup->assertCanAddService(
            $data['tipo_documento'],
            $data['documento']
        );

        $plan = PppoePlan::query()->findOrFail($data['pppoe_plan_id']);
        MikrotikRouter::query()->findOrFail($data['mikrotik_router_id']);

        return DB::transaction(function () use ($data, $user, $plan) {
            $nombreParts = $this->splitNombre($data['nombre_razon_social']);

            $client = Client::create([
                'tipo_documento'      => $data['tipo_documento'],
                'dni'                 => $data['documento'],
                'nombres'             => $nombreParts['nombres'],
                'apellidos'           => $nombreParts['apellidos'],
                'email'               => $data['email'] ?? null,
                'telefono_1'          => $data['telefono_1'],
                'telefono_2'          => $data['telefono_2'] ?? null,
                'telefono_3'          => $data['telefono_3'] ?? null,
                'direccion'           => $data['direccion'],
                'referencia'          => $data['referencia'] ?? null,
                'notas_tecnicas'      => $data['notas_tecnicas'] ?? null,
                'departamento'        => $data['departamento'] ?? null,
                'provincia'           => $data['provincia'] ?? null,
                'distrito'            => $data['distrito'] ?? null,
                'latitud'             => $data['latitud'] ?? null,
                'longitud'            => $data['longitud'] ?? null,
                'estado'              => 'pendiente_instalacion',
                'user_id'             => $user->id,
                'pppoe_plan_id'       => $plan->id,
                'modo_cobro'          => $data['modo_cobro'],
                'tecnologia'          => $data['tecnologia'],
                'precio_referencia'   => $plan->precio_total,
                'mikrotik_router_id'  => $data['mikrotik_router_id'],
                'mikrotik_user'       => $data['usuario_pppoe'] ?? null,
                'mikrotik_password'   => $data['password_pppoe'] ?? null,
                'mikrotik_profile'    => $plan->perfil_mikrotik,
                'service_status'      => 'suspendido',
                'network_assignment_status' => ! empty($data['ip_pool_address_id'])
                    ? PonNetworkAssignmentService::STATUS_ASIGNADO
                    : PonNetworkAssignmentService::STATUS_PENDIENTE_ASIGNACION,
                'network_assignment_origin' => ! empty($data['ip_pool_address_id']) ? 'manual_pre_alta' : null,
                'network_assigned_at'       => ! empty($data['ip_pool_address_id']) ? now() : null,
                'aviso_whatsapp'      => (bool) ($data['aviso_whatsapp'] ?? false),
                'aviso_email'         => (bool) ($data['aviso_email'] ?? false),
            ]);

            if (! empty($data['ip_pool_address_id'])) {
                $address = IpPoolAddress::query()->lockForUpdate()->findOrFail($data['ip_pool_address_id']);
                $this->ipPoolService->reservar($address, [
                    'cliente_id'    => $client->id,
                    'usuario_pppoe' => $data['usuario_pppoe'] ?? null,
                    'ocupado_por'   => $data['nombre_razon_social'],
                    'notas'         => 'Pre-alta pendiente instalación',
                ]);
                $client->update([
                    'ip_pool_address_id'        => $address->id,
                    'ip_address'                => $address->ip,
                    'network_assignment_status' => PonNetworkAssignmentService::STATUS_ASIGNADO,
                    'network_assignment_origin' => 'manual_pre_alta',
                    'network_assigned_at'       => now(),
                ]);
            }

            $tecnicoId = ! empty($data['tecnico_id']) ? (int) $data['tecnico_id'] : null;
            $fechaProgramada = $data['fecha_programada_instalacion'] ?? null;

            Installation::create([
                'client_id'                      => $client->id,
                'user_id'                        => $tecnicoId,
                'tecnico_id'                     => $tecnicoId,
                'fecha'                          => $fechaProgramada,
                'fecha_programada_instalacion'   => $fechaProgramada,
                'turno_instalacion'              => $data['turno_instalacion'] ?? 'coordinar',
                'prioridad_instalacion'          => $data['prioridad_instalacion'] ?? 'normal',
                'duracion_estimada_instalacion'  => $data['duracion_estimada_instalacion'] ?? null,
                'referencia_instalacion'         => $data['referencia_instalacion'] ?? null,
                'observacion_instalacion'        => $data['observacion_instalacion'] ?? null,
                'estado'                         => 'pendiente',
                'notas'                          => 'Pre-alta registrada. Pendiente instalación técnica.',
            ]);

            return $client->fresh(['router', 'pppoePlan', 'ipPoolAddress']);
        });
    }

    /**
     * @return array{nombres: string, apellidos: string|null}
     */
    private function splitNombre(string $full): array
    {
        $full = trim(preg_replace('/\s+/', ' ', $full));
        if ($full === '') {
            return ['nombres' => '', 'apellidos' => null];
        }

        $parts = explode(' ', $full);
        if (count($parts) === 1) {
            return ['nombres' => $parts[0], 'apellidos' => null];
        }

        $apellidos = array_pop($parts);
        if (count($parts) > 1 && strlen($apellidos) <= 3) {
            $apellidos = array_pop($parts) . ' ' . $apellidos;
        }

        return [
            'nombres'   => implode(' ', $parts),
            'apellidos' => $apellidos,
        ];
    }
}
