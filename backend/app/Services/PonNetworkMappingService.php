<?php

namespace App\Services;

use App\Models\PonNetworkMapping;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class PonNetworkMappingService
{
    public function list(): Collection
    {
        return PonNetworkMapping::query()
            ->with(['router:id,name,host', 'ipPool:id,nombre,estado'])
            ->orderBy('smartolt_olt_name')
            ->orderBy('board')
            ->orderBy('port')
            ->get();
    }

    public function findActiveMatch(
        ?string $oltId,
        ?string $board,
        ?string $port,
        ?string $ponType,
    ): ?PonNetworkMapping {
        $oltId = trim((string) $oltId);
        $board = trim((string) $board);
        $port = trim((string) $port);

        if ($oltId === '' || $board === '' || $port === '') {
            return null;
        }

        return PonNetworkMapping::query()
            ->with(['router:id,name,host', 'ipPool:id,nombre,estado'])
            ->where('estado', 'activo')
            ->where('smartolt_olt_id', $oltId)
            ->where('board', $board)
            ->where('port', $port)
            ->where('pon_type', PonNetworkMapping::normalizePonType($ponType))
            ->first();
    }

    public function create(array $data): PonNetworkMapping
    {
        $this->assertUnique($data);

        $mapping = PonNetworkMapping::create($this->normalizePayload($data));

        return $mapping->fresh(['router:id,name,host', 'ipPool:id,nombre,estado']);
    }

    public function update(PonNetworkMapping $mapping, array $data): PonNetworkMapping
    {
        $this->assertUnique($data, $mapping->id);

        $mapping->update($this->normalizePayload($data));

        return $mapping->fresh(['router:id,name,host', 'ipPool:id,nombre,estado']);
    }

    public function format(PonNetworkMapping $mapping): array
    {
        return [
            'id'                 => $mapping->id,
            'smartolt_olt_id'    => $mapping->smartolt_olt_id,
            'smartolt_olt_name'  => $mapping->smartolt_olt_name,
            'board'              => $mapping->board,
            'port'               => $mapping->port,
            'pon_type'           => $mapping->pon_type,
            'client_vlan_id'     => $mapping->client_vlan_id,
            'vlan_id'            => $mapping->vlan_id,
            'network_vlan_id'    => $mapping->vlan_id,
            'mikrotik_router_id' => $mapping->mikrotik_router_id,
            'ip_pool_id'         => $mapping->ip_pool_id,
            'zona'               => $mapping->zona,
            'estado'             => $mapping->estado,
            'observacion'        => $mapping->observacion,
            'router'             => $mapping->router ? [
                'id'   => $mapping->router->id,
                'name' => $mapping->router->name,
                'host' => $mapping->router->host,
            ] : null,
            'ip_pool'            => $mapping->ipPool ? [
                'id'     => $mapping->ipPool->id,
                'nombre' => $mapping->ipPool->nombre,
                'estado' => $mapping->ipPool->estado,
            ] : null,
            'updated_at'         => $mapping->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(array $data): array
    {
        return [
            'smartolt_olt_id'    => trim((string) ($data['smartolt_olt_id'] ?? '')),
            'smartolt_olt_name'  => trim((string) ($data['smartolt_olt_name'] ?? '')) ?: null,
            'board'              => trim((string) ($data['board'] ?? '')),
            'port'               => trim((string) ($data['port'] ?? '')),
            'pon_type'           => PonNetworkMapping::normalizePonType($data['pon_type'] ?? null),
            'client_vlan_id'     => isset($data['client_vlan_id']) && $data['client_vlan_id'] !== ''
                ? (int) $data['client_vlan_id']
                : null,
            'vlan_id'            => (int) ($data['vlan_id'] ?? 0),
            'mikrotik_router_id' => (int) ($data['mikrotik_router_id'] ?? 0),
            'ip_pool_id'         => (int) ($data['ip_pool_id'] ?? 0),
            'zona'               => trim((string) ($data['zona'] ?? '')) ?: null,
            'estado'             => in_array(($data['estado'] ?? 'activo'), PonNetworkMapping::ESTADOS, true)
                ? $data['estado']
                : 'activo',
            'observacion'        => trim((string) ($data['observacion'] ?? '')) ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertUnique(array $data, ?int $ignoreId = null): void
    {
        $query = PonNetworkMapping::query()
            ->where('smartolt_olt_id', trim((string) ($data['smartolt_olt_id'] ?? '')))
            ->where('board', trim((string) ($data['board'] ?? '')))
            ->where('port', trim((string) ($data['port'] ?? '')))
            ->where('pon_type', PonNetworkMapping::normalizePonType($data['pon_type'] ?? null));

        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'port' => ['Ya existe un mapeo para esta combinación OLT + Board + Port + Tipo PON.'],
            ]);
        }
    }
}
