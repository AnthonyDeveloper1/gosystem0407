<?php

namespace App\Http\Controllers;

use App\Models\PonNetworkMapping;
use App\Services\PonNetworkMappingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PonNetworkMappingController extends Controller
{
    public function __construct(private readonly PonNetworkMappingService $service) {}

    public function index(): JsonResponse
    {
        $items = $this->service->list();

        return response()->json([
            'data' => $items->map(fn (PonNetworkMapping $m) => $this->service->format($m)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        try {
            $mapping = $this->service->create($validated);
        } catch (ValidationException $e) {
            throw $e;
        }

        return response()->json([
            'success' => true,
            'message' => 'Mapeo PON creado.',
            'data'    => $this->service->format($mapping),
        ], 201);
    }

    public function show(PonNetworkMapping $ponNetworkMapping): JsonResponse
    {
        $ponNetworkMapping->load(['router:id,name,host', 'ipPool:id,nombre,estado']);

        return response()->json([
            'data' => $this->service->format($ponNetworkMapping),
        ]);
    }

    public function update(Request $request, PonNetworkMapping $ponNetworkMapping): JsonResponse
    {
        $validated = $this->validatePayload($request, $ponNetworkMapping->id);

        try {
            $mapping = $this->service->update($ponNetworkMapping, $validated);
        } catch (ValidationException $e) {
            throw $e;
        }

        return response()->json([
            'success' => true,
            'message' => 'Mapeo PON actualizado.',
            'data'    => $this->service->format($mapping),
        ]);
    }

    public function destroy(PonNetworkMapping $ponNetworkMapping): JsonResponse
    {
        $ponNetworkMapping->update(['estado' => 'inactivo']);

        return response()->json([
            'success' => true,
            'message' => 'Mapeo PON desactivado.',
            'data'    => $this->service->format($ponNetworkMapping->fresh(['router:id,name,host', 'ipPool:id,nombre,estado'])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'smartolt_olt_id'    => ['required', 'string', 'max:32'],
            'smartolt_olt_name'  => ['nullable', 'string', 'max:120'],
            'board'              => ['required', 'string', 'max:16'],
            'port'               => ['required', 'string', 'max:16'],
            'pon_type'           => ['required', Rule::in(PonNetworkMapping::PON_TYPES)],
            'client_vlan_id'     => ['nullable', 'integer', 'min:1', 'max:4094'],
            'vlan_id'            => ['required', 'integer', 'min:1', 'max:4094'],
            'mikrotik_router_id' => ['required', 'integer', 'exists:mikrotik_routers,id'],
            'ip_pool_id'         => ['required', 'integer', 'exists:ip_pools,id'],
            'zona'               => ['nullable', 'string', 'max:120'],
            'estado'             => ['sometimes', Rule::in(PonNetworkMapping::ESTADOS)],
            'observacion'        => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
