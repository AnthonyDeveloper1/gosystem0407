<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientIpHistory;
use App\Models\Installation;
use App\Models\IpPool;
use App\Models\IpPoolAddress;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PonNetworkAssignmentService
{
    public const STATUS_PENDIENTE_ASIGNACION = 'pendiente_asignacion';

    public const STATUS_PENDIENTE_MAPEO = 'pendiente_mapeo';

    public const STATUS_ASIGNADO = 'asignado';

    public const ORIGIN_AUTO = 'auto_por_smartolt_pon';

    public function __construct(
        private readonly PonNetworkMappingService $mappingService,
        private readonly IpPoolService $ipPoolService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function assignFromInstallation(Installation $installation, ?User $actor = null): array
    {
        $installation->loadMissing(['client.ipPoolAddress']);

        $client = $installation->client;
        if (! $client) {
            throw new RuntimeException('La instalación no tiene cliente asociado.');
        }

        $mapping = $this->mappingService->findActiveMatch(
            $installation->smartolt_olt_id,
            $installation->smartolt_board,
            $installation->smartolt_port,
            $installation->smartolt_pon_type,
        );

        if (! $mapping) {
            $message = 'No existe mapeo de red para esta OLT/PON. Configure OLT + Board + Port en Mapeo PON.';

            $client->update([
                'network_assignment_status'  => self::STATUS_PENDIENTE_MAPEO,
                'network_assignment_message' => $message,
                'network_assignment_origin'  => null,
                'network_assigned_at'        => null,
                'pon_network_mapping_id'     => null,
            ]);

            return [
                'success' => false,
                'status'  => self::STATUS_PENDIENTE_MAPEO,
                'message' => $message,
                'data'    => $this->payloadForClient($client->fresh(['router', 'ipPoolAddress.pool', 'ponNetworkMapping'])),
            ];
        }

        return DB::transaction(function () use ($installation, $client, $mapping, $actor) {
            $pool = IpPool::query()->findOrFail($mapping->ip_pool_id);
            if ($pool->estado !== 'activo') {
                throw new RuntimeException('El pool asociado al mapeo PON no está activo.');
            }

            $address = $this->ipPoolService->siguienteIpDisponible($pool);
            if (! $address) {
                $message = "No hay IPs disponibles en el pool {$pool->nombre} para esta PON.";

                $client->update([
                    'network_assignment_status'  => self::STATUS_PENDIENTE_MAPEO,
                    'network_assignment_message' => $message,
                    'network_vlan_id'            => $mapping->vlan_id,
                    'pon_network_mapping_id'     => $mapping->id,
                    'network_assignment_origin'  => null,
                    'network_assigned_at'        => null,
                ]);

                return [
                    'success' => false,
                    'status'  => self::STATUS_PENDIENTE_MAPEO,
                    'message' => $message,
                    'data'    => $this->payloadForClient($client->fresh(['router', 'ipPoolAddress.pool', 'ponNetworkMapping'])),
                ];
            }

            $previousIp = $client->ip_address;
            $this->releaseCurrentAddress($client);

            $this->ipPoolService->reservar($address, [
                'cliente_id'    => $client->id,
                'usuario_pppoe' => $client->mikrotik_user,
                'ocupado_por'   => trim($client->nombres . ' ' . ($client->apellidos ?? '')),
                'notas'         => 'Asignado automáticamente por mapeo PON (instalación #' . $installation->id . ')',
            ]);

            $client->update([
                'mikrotik_router_id'         => $mapping->mikrotik_router_id,
                'ip_pool_address_id'         => $address->id,
                'ip_address'                 => $address->ip,
                'network_vlan_id'            => $mapping->vlan_id,
                'network_assignment_status'  => self::STATUS_ASIGNADO,
                'network_assignment_origin'  => self::ORIGIN_AUTO,
                'network_assigned_at'        => now(),
                'network_assignment_message' => null,
                'pon_network_mapping_id'     => $mapping->id,
            ]);

            ClientIpHistory::create([
                'client_id'    => $client->id,
                'previous_ip'  => $previousIp,
                'new_ip'       => $address->ip,
                'assigned_by'  => $actor?->id,
                'notes'        => 'origen=' . self::ORIGIN_AUTO
                    . ';installation_id=' . $installation->id
                    . ';mapping_id=' . $mapping->id
                    . ';network_vlan=' . $mapping->vlan_id
                    . ';client_vlan=' . ($mapping->client_vlan_id ?? 'null')
                    . ';pool_id=' . $mapping->ip_pool_id,
            ]);

            $freshClient = $client->fresh(['router', 'ipPoolAddress.pool', 'ponNetworkMapping']);

            return [
                'success' => true,
                'status'  => self::STATUS_ASIGNADO,
                'message' => 'Red asignada automáticamente según mapeo PON.',
                'data'    => $this->payloadForClient($freshClient),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadForInstallation(Installation $installation): array
    {
        $installation->loadMissing(['client.router', 'client.ipPoolAddress.pool', 'client.ponNetworkMapping']);

        return $this->payloadForClient($installation->client, $installation);
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadForClient(?Client $client, ?Installation $installation = null): array
    {
        if (! $client) {
            return $this->emptyPayload($installation);
        }

        $status = $client->network_assignment_status ?? self::STATUS_PENDIENTE_ASIGNACION;
        $mapping = $client->ponNetworkMapping;
        $isPendingMapping = $status === self::STATUS_PENDIENTE_MAPEO;
        $hasStaleData = $isPendingMapping && (
            $client->ip_address
            || $client->ipPoolAddress
            || $client->mikrotik_router_id
        );

        if ($isPendingMapping) {
            return [
                'status'           => $status,
                'status_label'     => $this->statusLabel($status),
                'client_vlan_id'   => null,
                'network_vlan_id'  => null,
                'vlan_id'          => null,
                'pool'             => ['nombre' => 'Pendiente de mapeo'],
                'ip_address'       => null,
                'ip_display'       => 'Pendiente de mapeo',
                'router'           => ['name' => 'Pendiente de mapeo'],
                'origin'           => null,
                'message'          => $client->network_assignment_message,
                'assigned_at'      => null,
                'stale_data_note'  => $hasStaleData
                    ? 'Datos anteriores no confirmados por mapeo PON.'
                    : null,
                'mapping'          => $mapping ? $this->formatMappingRef($mapping) : null,
                'smartolt'         => $installation ? $this->smartoltPhysical($installation) : null,
            ];
        }

        $clientVlan = $mapping?->client_vlan_id;
        $networkVlan = $client->network_vlan_id ?? $mapping?->vlan_id;

        return [
            'status'           => $status,
            'status_label'     => $this->statusLabel($status),
            'client_vlan_id'   => $clientVlan,
            'network_vlan_id'  => $networkVlan,
            'vlan_id'          => $networkVlan,
            'pool'             => $client->ipPoolAddress?->pool ? [
                'id'     => $client->ipPoolAddress->pool->id,
                'nombre' => $client->ipPoolAddress->pool->nombre,
            ] : null,
            'ip_address'       => $client->ip_address,
            'ip_display'       => $client->ip_address,
            'router'           => $client->router ? [
                'id'   => $client->router->id,
                'name' => $client->router->name,
            ] : null,
            'origin'           => $client->network_assignment_origin,
            'message'          => $client->network_assignment_message,
            'assigned_at'      => $client->network_assigned_at?->toIso8601String(),
            'stale_data_note'  => null,
            'mapping'          => $mapping ? $this->formatMappingRef($mapping) : null,
            'smartolt'         => $installation ? $this->smartoltPhysical($installation) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(?Installation $installation): array
    {
        return [
            'status'           => null,
            'status_label'     => '—',
            'client_vlan_id'   => null,
            'network_vlan_id'  => null,
            'vlan_id'          => null,
            'pool'             => null,
            'ip_address'       => null,
            'ip_display'       => null,
            'router'           => null,
            'origin'           => null,
            'message'          => null,
            'assigned_at'      => null,
            'stale_data_note'  => null,
            'mapping'          => null,
            'smartolt'         => $installation ? $this->smartoltPhysical($installation) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMappingRef($mapping): array
    {
        return [
            'id'              => $mapping->id,
            'smartolt_olt_id' => $mapping->smartolt_olt_id,
            'board'           => $mapping->board,
            'port'            => $mapping->port,
            'pon_type'        => $mapping->pon_type,
            'client_vlan_id'  => $mapping->client_vlan_id,
            'vlan_id'         => $mapping->vlan_id,
            'network_vlan_id' => $mapping->vlan_id,
        ];
    }

    public function statusLabel(?string $status): string
    {
        return match ($status) {
            self::STATUS_ASIGNADO            => 'Asignado',
            self::STATUS_PENDIENTE_MAPEO     => 'Pendiente de mapeo',
            self::STATUS_PENDIENTE_ASIGNACION => 'Pendiente de instalación',
            default                          => 'Pendiente',
        };
    }

    private function releaseCurrentAddress(Client $client): void
    {
        if (! $client->ip_pool_address_id) {
            return;
        }

        $current = IpPoolAddress::query()->lockForUpdate()->find($client->ip_pool_address_id);
        if ($current && (int) $current->cliente_id === (int) $client->id) {
            $this->ipPoolService->liberar($current);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function smartoltPhysical(Installation $installation): ?array
    {
        if (empty($installation->smartolt_sn)) {
            return null;
        }

        return [
            'sn'       => $installation->smartolt_sn,
            'olt_id'   => $installation->smartolt_olt_id,
            'olt_name' => $installation->smartolt_olt_name,
            'board'    => $installation->smartolt_board,
            'port'     => $installation->smartolt_port,
            'pon_type' => $installation->smartolt_pon_type,
            'onu_type' => $installation->smartolt_onu_type,
            'status'   => $installation->smartolt_status,
        ];
    }
}
