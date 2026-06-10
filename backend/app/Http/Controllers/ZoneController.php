<?php

namespace App\Http\Controllers;

use App\Models\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ZoneController extends Controller
{
    public function index(): JsonResponse
    {
        $zones = Zone::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Zone $zone) => $this->formatZone($zone));

        return response()->json(['data' => $zones]);
    }

    public function select(): JsonResponse
    {
        $zones = Zone::query()
            ->where('status', 'activa')
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(['data' => $zones]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateZone($request);

        $zone = Zone::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Zona registrada correctamente.',
            'data'    => $this->formatZone($zone),
        ], 201);
    }

    public function show(Zone $zone): JsonResponse
    {
        return response()->json(['data' => $this->formatZone($zone)]);
    }

    public function update(Request $request, Zone $zone): JsonResponse
    {
        $validated = $this->validateZone($request, $zone->id, partial: true);

        $zone->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Zona actualizada correctamente.',
            'data'    => $this->formatZone($zone->fresh()),
        ]);
    }

    public function destroy(Zone $zone): JsonResponse
    {
        $zone->delete();

        return response()->json([
            'success' => true,
            'message' => 'Zona eliminada correctamente.',
        ]);
    }

    public function toggleStatus(Zone $zone): JsonResponse
    {
        $zone->update([
            'status' => $zone->status === 'activa' ? 'inactiva' : 'activa',
        ]);

        return response()->json([
            'success' => true,
            'message' => $zone->status === 'activa'
                ? 'Zona activada correctamente.'
                : 'Zona desactivada correctamente.',
            'data'    => $this->formatZone($zone->fresh()),
        ]);
    }

    private function validateZone(Request $request, ?int $ignoreId = null, bool $partial = false): array
    {
        $rules = [
            'name'                        => [
                $partial ? 'sometimes' : 'required',
                'string',
                'max:150',
                Rule::unique('zones', 'name')->whereNull('deleted_at')->ignore($ignoreId),
            ],
            'equipment_withdrawal_months' => [$partial ? 'sometimes' : 'required', 'integer', 'min:0'],
            'prorate'                     => ['sometimes', 'boolean'],
            'status'                      => ['sometimes', Rule::in(['activa', 'inactiva'])],
        ];

        $validated = $request->validate($rules);

        if (! $partial && ! isset($validated['prorate'])) {
            $validated['prorate'] = false;
        }

        if (! $partial && ! isset($validated['status'])) {
            $validated['status'] = 'activa';
        }

        if (! $partial && ! isset($validated['equipment_withdrawal_months'])) {
            $validated['equipment_withdrawal_months'] = 2;
        }

        return $validated;
    }

    private function formatZone(Zone $zone): array
    {
        return [
            'id'                          => $zone->id,
            'name'                        => $zone->name,
            'equipment_withdrawal_months' => (int) $zone->equipment_withdrawal_months,
            'prorate'                     => (bool) $zone->prorate,
            'status'                      => $zone->status,
            'created_at'                  => $zone->created_at?->toIso8601String(),
            'clients_count'               => 0,
            'nodes_count'                 => 0,
        ];
    }
}
