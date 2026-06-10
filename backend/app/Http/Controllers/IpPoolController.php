<?php

namespace App\Http\Controllers;

use App\Models\IpPool;
use App\Services\IpPoolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class IpPoolController extends Controller
{
    public function __construct(private readonly IpPoolService $service) {}

    public function index(): JsonResponse
    {
        $pools = $this->service->listPoolsWithStats();

        return response()->json([
            'data' => $pools->map(fn (IpPool $p) => $this->formatPool($p)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre'       => ['required', 'string', 'max:100', 'unique:ip_pools,nombre'],
            'rango_inicio' => ['required', 'string', 'max:45'],
            'rango_fin'    => ['required', 'string', 'max:45'],
            'uso'          => ['sometimes', Rule::in(['pppoe', 'simple_queue'])],
            'descripcion'  => ['nullable', 'string'],
            'estado'       => ['sometimes', Rule::in(['activo', 'inactivo'])],
        ]);

        try {
            $pool = $this->service->createPool($validated);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pool creada e IPs generadas correctamente.',
            'data'    => $this->formatPool($pool),
        ], 201);
    }

    public function show(IpPool $ipPool): JsonResponse
    {
        return response()->json([
            'data' => $this->formatPool($this->service->poolWithStats($ipPool)),
        ]);
    }

    public function update(Request $request, IpPool $ipPool): JsonResponse
    {
        $validated = $request->validate([
            'nombre'      => ['sometimes', 'string', 'max:100', Rule::unique('ip_pools', 'nombre')->ignore($ipPool->id)],
            'uso'         => ['sometimes', Rule::in(['pppoe', 'simple_queue'])],
            'descripcion' => ['nullable', 'string'],
            'estado'      => ['sometimes', Rule::in(['activo', 'inactivo'])],
        ]);

        $ipPool->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Pool actualizada correctamente.',
            'data'    => $this->formatPool($this->service->poolWithStats($ipPool)),
        ]);
    }

    public function destroy(IpPool $ipPool): JsonResponse
    {
        $ipPool->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pool eliminada correctamente.',
        ]);
    }

    public function addresses(Request $request, IpPool $ipPool): JsonResponse
    {
        $query = $ipPool->addresses()->with('pool:id,nombre,uso,estado');

        if ($estado = $request->input('estado')) {
            if (in_array($estado, ['disponible', 'ocupado', 'reservado'], true)) {
                $query->where('estado', $estado);
            }
        }

        $addresses = $query
            ->orderByRaw('ip::inet ASC')
            ->paginate($request->input('per_page', 50));

        return response()->json($addresses);
    }

    public function addressesDisponibles(IpPool $ipPool): JsonResponse
    {
        $addresses = $ipPool->addresses()
            ->where('estado', 'disponible')
            ->orderByRaw('ip::inet ASC')
            ->get(['id', 'ip', 'estado']);

        return response()->json(['data' => $addresses]);
    }

    public function siguienteIp(IpPool $ipPool): JsonResponse
    {
        $address = $this->service->siguienteIpDisponible($ipPool);

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'No hay IPs disponibles en esta pool.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $address,
        ]);
    }

    private function formatPool(IpPool $pool): array
    {
        return [
            'id'          => $pool->id,
            'nombre'      => $pool->nombre,
            'rango_inicio'=> $pool->rango_inicio,
            'rango_fin'   => $pool->rango_fin,
            'uso'         => $pool->uso,
            'descripcion' => $pool->descripcion,
            'estado'      => $pool->estado,
            'total_ips'   => (int) ($pool->total_ips ?? 0),
            'disponibles' => (int) ($pool->disponibles_count ?? 0),
            'ocupadas'    => (int) ($pool->ocupadas_count ?? 0),
            'reservadas'  => (int) ($pool->reservadas_count ?? 0),
            'created_at'  => $pool->created_at?->toIso8601String(),
            'updated_at'  => $pool->updated_at?->toIso8601String(),
        ];
    }
}
