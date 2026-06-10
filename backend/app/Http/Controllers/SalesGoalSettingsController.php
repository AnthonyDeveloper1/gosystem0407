<?php

namespace App\Http\Controllers;

use App\Services\SalesGoalSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SalesGoalSettingsController extends Controller
{
    public function __construct(
        private readonly SalesGoalSettingsService $settingsService,
    ) {}

    public function show(): JsonResponse
    {
        $setting = $this->settingsService->get();

        return response()->json([
            'data' => $this->settingsService->format($setting),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'meta_minima_clientes'   => ['required', 'integer', 'min:1'],
            'pago_meta_minima'       => ['required', 'numeric', 'min:0'],
            'meta_bono_clientes'     => ['required', 'integer', 'min:1'],
            'pago_meta_bono'         => ['required', 'numeric', 'min:0'],
            'fecha_inicio_periodo'   => ['nullable', 'date'],
            'fecha_fin_periodo'      => ['nullable', 'date'],
        ]);

        if (
            ! empty($validated['fecha_inicio_periodo'])
            && ! empty($validated['fecha_fin_periodo'])
            && $validated['fecha_fin_periodo'] < $validated['fecha_inicio_periodo']
        ) {
            return response()->json([
                'success' => false,
                'message' => 'La fecha fin del periodo no puede ser anterior a la fecha inicio.',
            ], 422);
        }

        if ((int) $validated['meta_bono_clientes'] < (int) $validated['meta_minima_clientes']) {
            return response()->json([
                'success' => false,
                'message' => 'La meta bono debe ser mayor o igual a la meta mínima.',
            ], 422);
        }

        try {
            $setting = $this->settingsService->update($validated);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Metas de ventas guardadas correctamente.',
            'data'    => $this->settingsService->format($setting),
        ]);
    }

    public function progress(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->settingsService->progressForUser($request->user()),
        ]);
    }
}
