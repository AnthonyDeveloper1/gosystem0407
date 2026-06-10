<?php

namespace App\Http\Controllers;

use App\Models\IpPoolAddress;
use App\Services\IpPoolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class IpPoolAddressController extends Controller
{
    public function __construct(private readonly IpPoolService $service) {}

    public function update(Request $request, IpPoolAddress $ipPoolAddress): JsonResponse
    {
        $validated = $request->validate([
            'notas' => ['nullable', 'string', 'max:2000'],
        ]);

        $ipPoolAddress->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Notas actualizadas.',
            'data'    => $ipPoolAddress->fresh(['pool']),
        ]);
    }

    public function reservar(IpPoolAddress $ipPoolAddress): JsonResponse
    {
        try {
            $address = $this->service->reservar($ipPoolAddress);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'IP reservada.',
            'data'    => $address,
        ]);
    }

    public function liberar(IpPoolAddress $ipPoolAddress): JsonResponse
    {
        $address = $this->service->liberar($ipPoolAddress);

        return response()->json([
            'success' => true,
            'message' => 'IP liberada.',
            'data'    => $address,
        ]);
    }

    public function ocupar(Request $request, IpPoolAddress $ipPoolAddress): JsonResponse
    {
        $validated = $request->validate([
            'ocupado_por'   => ['nullable', 'string', 'max:255'],
            'cliente_id'    => ['nullable', 'integer'],
            'usuario_pppoe' => ['nullable', 'string', 'max:100'],
            'notas'         => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $address = $this->service->ocupar($ipPoolAddress, $validated);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'IP marcada como ocupada.',
            'data'    => $address,
        ]);
    }
}
