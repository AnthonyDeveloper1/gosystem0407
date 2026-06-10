<?php

namespace App\Http\Controllers;

use App\Models\BillingCycle;
use App\Services\BillingAutoProcessService;
use App\Services\BillingCycleCatalogService;
use App\Services\BillingCycleService;
use App\Services\BillingSettingsService;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class BillingController extends Controller
{
    public function __construct(
        private readonly BillingSettingsService $settingsService,
        private readonly BillingCycleService $cycleService,
        private readonly BillingCycleCatalogService $catalogService,
        private readonly InvoiceService $invoiceService,
        private readonly BillingAutoProcessService $autoProcessService,
    ) {}

    public function getConfig(): JsonResponse
    {
        $setting = $this->settingsService->get();
        $cycle = $this->cycleService->currentBillingCycle($setting);

        return response()->json([
            'data' => [
                'configuracion' => $this->settingsService->format($setting),
                'proximo_ciclo' => $cycle,
            ],
        ]);
    }

    public function updateConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'modo_facturacion'             => ['sometimes', 'in:prepago,postpago'],
            'dia_generacion_factura'       => ['sometimes', 'integer', 'min:1', 'max:31'],
            'usar_ultimo_dia_si_no_existe'  => ['sometimes', 'boolean'],
            'dia_inicio_periodo'           => ['sometimes', 'integer', 'min:1', 'max:31'],
            'dia_limite_pago'              => ['sometimes', 'integer', 'min:1', 'max:31'],
            'dia_corte'                    => ['sometimes', 'integer', 'min:1', 'max:31'],
            'dias_gracia'                  => ['sometimes', 'integer', 'min:0', 'max:31'],
            'hora_generacion'              => ['sometimes', 'string', 'max:5'],
            'hora_corte'                   => ['sometimes', 'string', 'max:5'],
            'moneda'                       => ['sometimes', 'string', 'max:3'],
            'igv_porcentaje'               => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'facturacion_automatica'       => ['sometimes', 'boolean'],
            'corte_automatico'             => ['sometimes', 'boolean'],
            'estado'                       => ['sometimes', 'in:activo,inactivo'],
            'max_servicios_por_abonado'    => ['sometimes', 'integer', 'min:1', 'max:10'],
            'max_services_per_subscriber'  => ['sometimes', 'integer', 'min:1', 'max:10'],
        ]);

        if (isset($validated['max_services_per_subscriber']) && ! isset($validated['max_servicios_por_abonado'])) {
            $validated['max_servicios_por_abonado'] = $validated['max_services_per_subscriber'];
        }
        unset($validated['max_services_per_subscriber']);

        $setting = $this->settingsService->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Configuración de facturación guardada.',
            'data'    => $this->settingsService->format($setting),
        ]);
    }

    public function restoreConfig(): JsonResponse
    {
        $setting = $this->settingsService->restoreDefaults();

        return response()->json([
            'success' => true,
            'message' => 'Valores por defecto restaurados.',
            'data'    => $this->settingsService->format($setting),
        ]);
    }

    public function cycles(): JsonResponse
    {
        $activos = $this->catalogService->activeCount();

        return response()->json([
            'data' => [
                'ciclos'               => $this->catalogService->listWithStats(),
                'configuracion'        => $this->settingsService->format($this->settingsService->get()),
                'ciclos_activos'       => $activos,
                'sin_ciclos_activos'   => $activos === 0,
            ],
        ]);
    }

    public function destroyBillingCycle(BillingCycle $billingCycle): JsonResponse
    {
        try {
            $this->catalogService->delete($billingCycle);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Ciclo de facturación eliminado.',
        ]);
    }

    public function storeBillingCycle(Request $request): JsonResponse
    {
        $validated = $request->validate($this->cycleRules(required: true));

        try {
            $cycle = $this->catalogService->create($validated);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Ciclo de facturación creado.',
            'data'    => $this->catalogService->format($cycle),
        ], 201);
    }

    public function updateBillingCycle(Request $request, BillingCycle $billingCycle): JsonResponse
    {
        $validated = $request->validate($this->cycleRules(required: false));

        try {
            $cycle = $this->catalogService->update($billingCycle, $validated);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Ciclo de facturación actualizado.',
            'data'    => $this->catalogService->format($cycle),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function cycleRules(bool $required): array
    {
        $req = $required ? 'required' : 'sometimes';

        return [
            'nombre'                         => [$req, 'string', 'max:80'],
            'codigo'                         => [$required ? 'required' : 'sometimes', 'string', 'max:30'],
            'tipo_facturacion'               => ['sometimes', 'in:prepago,postpago'],
            'dia_pago'                       => [$req, 'integer', 'min:1', 'max:31'],
            'usar_ultimo_dia_si_no_existe'   => ['sometimes', 'boolean'],
            'crear_factura_modo'             => ['sometimes', 'in:mismo_dia,1_dia,3_dias,5_dias,7_dias,personalizado,dias_antes'],
            'crear_factura_dias_antes'       => ['sometimes', 'integer', 'min:0', 'max:60'],
            'crear_factura_dias_personalizado'=> ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            'dias_gracia'                    => ['sometimes', 'integer', 'min:0', 'max:31'],
            'aplicar_corte'                  => ['sometimes', 'in:al_vencer,despues_gracia,un_mes_vencido,manual,no_aplicar'],
            'bajar_velocidad'                => ['sometimes', 'boolean'],
            'tipo_impuesto'                  => ['sometimes', 'in:incluido,adicional,sin_impuesto'],
            'hora_generacion'                => ['sometimes', 'string', 'max:8', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
            'hora_corte'                     => ['sometimes', 'string', 'max:8', 'regex:/^\d{1,2}:\d{2}(:\d{2})?$/'],
            'moneda'                         => ['sometimes', 'string', 'max:3'],
            'igv_porcentaje'                 => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'impuesto_1'                     => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'impuesto_2'                     => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'impuesto_3'                     => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'estado'                         => ['sometimes', 'in:activo,inactivo'],
        ];
    }

    public function simulateCycle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mes'         => ['required', 'integer', 'min:1', 'max:12'],
            'anio'        => ['required', 'integer', 'min:2020', 'max:2100'],
            'ciclo_id'    => ['nullable', 'integer', 'exists:billing_cycles,id'],
            'ciclo_codigo'=> ['nullable', 'string', 'max:30'],
        ]);

        $cycle = isset($validated['ciclo_id'])
            ? BillingCycle::findOrFail($validated['ciclo_id'])
            : (isset($validated['ciclo_codigo'])
                ? $this->catalogService->findActiveByCode($validated['ciclo_codigo'])
                : $this->catalogService->fallbackCycle());

        $this->catalogService->assertCycleActive($cycle);

        $cycleData = $this->cycleService->calculateForCycle(
            $cycle,
            (int) $validated['anio'],
            (int) $validated['mes'],
        );

        return response()->json(['data' => $cycleData]);
    }

    public function generatePeriod(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mes'   => ['nullable', 'integer', 'min:1', 'max:12'],
            'anio'  => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'ciclo' => ['nullable', 'string', 'max:30'],
        ]);

        $ciclo = $validated['ciclo'] ?? 'all';
        if ($ciclo !== 'all' && ! BillingCycle::query()->where('codigo', $ciclo)->where('estado', 'activo')->exists()) {
            return response()->json([
                'message' => "El ciclo «{$ciclo}» no está activo o no existe.",
            ], 422);
        }

        try {
            $result = $this->invoiceService->generatePeriod(
                isset($validated['anio']) ? (int) $validated['anio'] : null,
                isset($validated['mes']) ? (int) $validated['mes'] : null,
                $ciclo,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data'    => $result,
        ]);
    }

    public function processNow(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ciclo' => ['nullable', 'string', 'max:30'],
        ]);

        $ciclo = $validated['ciclo'] ?? 'all';
        if ($ciclo !== 'all') {
            $cycle = BillingCycle::query()->where('codigo', $ciclo)->first();
            if (! $cycle || $cycle->estado !== 'activo') {
                return response()->json([
                    'message' => "El ciclo «{$ciclo}» no está activo o no existe.",
                ], 422);
            }
        }

        try {
            $result = $this->autoProcessService->process(
                force: true,
                cicloFilter: $validated['ciclo'] ?? 'all',
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'] ?? 'Proceso de facturación ejecutado.',
            'data'    => $result,
        ]);
    }
}
