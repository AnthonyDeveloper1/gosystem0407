<?php

namespace App\Services;

use App\Models\IpPool;
use App\Models\IpPoolAddress;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class IpPoolService
{
    private const MAX_IPS = 4096;

    /**
     * @return string[]
     */
    public function expandRange(string $start, string $end): array
    {
        if (! filter_var($start, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new InvalidArgumentException('Rango inicio no es una IPv4 válida.');
        }

        if (! filter_var($end, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new InvalidArgumentException('Rango fin no es una IPv4 válida.');
        }

        $startLong = ip2long($start);
        $endLong = ip2long($end);

        if ($startLong === false || $endLong === false) {
            throw new InvalidArgumentException('No se pudo interpretar el rango de IPs.');
        }

        if ($endLong <= $startLong) {
            throw new InvalidArgumentException('El rango fin debe ser mayor que el rango inicio.');
        }

        $count = ($endLong - $startLong) + 1;

        if ($count > self::MAX_IPS) {
            throw new InvalidArgumentException('El rango excede el máximo permitido de ' . self::MAX_IPS . ' IPs.');
        }

        $ips = [];
        for ($i = $startLong; $i <= $endLong; $i++) {
            $ips[] = long2ip($i);
        }

        return $ips;
    }

    public function createPool(array $data): IpPool
    {
        $ips = $this->expandRange($data['rango_inicio'], $data['rango_fin']);

        return DB::transaction(function () use ($data, $ips) {
            $pool = IpPool::create([
                'nombre'       => $data['nombre'],
                'rango_inicio' => $data['rango_inicio'],
                'rango_fin'    => $data['rango_fin'],
                'uso'          => $data['uso'] ?? 'pppoe',
                'descripcion'  => $data['descripcion'] ?? null,
                'estado'       => $data['estado'] ?? 'activo',
            ]);

            $now = now();
            $rows = array_map(fn (string $ip) => [
                'ip_pool_id' => $pool->id,
                'ip'         => $ip,
                'estado'     => 'disponible',
                'created_at' => $now,
                'updated_at' => $now,
            ], $ips);

            foreach (array_chunk($rows, 500) as $chunk) {
                IpPoolAddress::insert($chunk);
            }

            return $pool->loadCount([
                'addresses as total_ips',
                'addresses as disponibles_count' => fn ($q) => $q->where('estado', 'disponible'),
                'addresses as ocupadas_count' => fn ($q) => $q->where('estado', 'ocupado'),
                'addresses as reservadas_count' => fn ($q) => $q->where('estado', 'reservado'),
            ]);
        });
    }

    public function poolWithStats(IpPool $pool): IpPool
    {
        return $pool->loadCount([
            'addresses as total_ips',
            'addresses as disponibles_count' => fn ($q) => $q->where('estado', 'disponible'),
            'addresses as ocupadas_count' => fn ($q) => $q->where('estado', 'ocupado'),
            'addresses as reservadas_count' => fn ($q) => $q->where('estado', 'reservado'),
        ]);
    }

    public function listPoolsWithStats()
    {
        return IpPool::query()
            ->withCount([
                'addresses as total_ips',
                'addresses as disponibles_count' => fn ($q) => $q->where('estado', 'disponible'),
                'addresses as ocupadas_count' => fn ($q) => $q->where('estado', 'ocupado'),
                'addresses as reservadas_count' => fn ($q) => $q->where('estado', 'reservado'),
            ])
            ->orderBy('nombre')
            ->get();
    }

    public function siguienteIpDisponible(IpPool $pool): ?IpPoolAddress
    {
        return $pool->addresses()
            ->where('estado', 'disponible')
            ->orderByRaw('ip::inet ASC')
            ->first();
    }

    public function reservar(IpPoolAddress $address, array $data = []): IpPoolAddress
    {
        if ($address->estado === 'ocupado') {
            throw new RuntimeException('No se puede reservar una IP ocupada.');
        }

        if ($address->estado === 'reservado'
            && ! empty($address->cliente_id)
            && isset($data['cliente_id'])
            && (int) $address->cliente_id !== (int) $data['cliente_id']) {
            throw new RuntimeException('La IP ya está reservada para otro cliente.');
        }

        $address->update([
            'estado'        => 'reservado',
            'cliente_id'    => $data['cliente_id'] ?? $address->cliente_id,
            'usuario_pppoe' => $data['usuario_pppoe'] ?? $address->usuario_pppoe,
            'ocupado_por'   => $data['ocupado_por'] ?? $address->ocupado_por,
            'notas'         => $data['notas'] ?? $address->notas,
        ]);

        return $address->fresh(['pool']);
    }

    public function liberar(IpPoolAddress $address): IpPoolAddress
    {
        $address->update([
            'estado'        => 'disponible',
            'ocupado_por'   => null,
            'cliente_id'    => null,
            'usuario_pppoe' => null,
        ]);

        return $address->fresh(['pool']);
    }

    public function ocupar(IpPoolAddress $address, array $data = []): IpPoolAddress
    {
        if ($address->estado === 'ocupado') {
            throw new RuntimeException('La IP ya está ocupada.');
        }

        $address->update([
            'estado'        => 'ocupado',
            'ocupado_por'   => $data['ocupado_por'] ?? $address->ocupado_por,
            'cliente_id'    => $data['cliente_id'] ?? $address->cliente_id,
            'usuario_pppoe' => $data['usuario_pppoe'] ?? $address->usuario_pppoe,
            'notas'         => $data['notas'] ?? $address->notas,
        ]);

        return $address->fresh(['pool']);
    }
}
