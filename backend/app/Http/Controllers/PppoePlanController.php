<?php

namespace App\Http\Controllers;

use App\Models\MikrotikRouter;
use App\Models\PppoePlan;
use App\Services\PppoePlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use RouterOS\Client;
use RouterOS\Query;

class PppoePlanController extends Controller
{
    public function __construct(private readonly PppoePlanService $service) {}

    public function index(): JsonResponse
    {
        $plans = PppoePlan::query()
            ->with('router:id,name,host')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PppoePlan $p) => $this->formatPlan($p));

        return response()->json(['data' => $plans]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePlan($request);

        $validated['precio_total'] = $this->service->calculateTotal(
            (float) $validated['precio_base'],
            (float) $validated['igv_porcentaje']
        );
        $validated['moneda'] = 'PEN';

        $plan = PppoePlan::create($validated);
        $plan->load('router:id,name,host');

        return response()->json([
            'success' => true,
            'message' => 'Plan registrado correctamente.',
            'data'    => $this->formatPlan($plan),
        ], 201);
    }

    public function show(PppoePlan $pppoePlan): JsonResponse
    {
        $pppoePlan->load('router:id,name,host');

        return response()->json(['data' => $this->formatPlan($pppoePlan)]);
    }

    public function update(Request $request, PppoePlan $pppoePlan): JsonResponse
    {
        $validated = $this->validatePlan($request, $pppoePlan->id, partial: true);

        $precioBase = (float) ($validated['precio_base'] ?? $pppoePlan->precio_base);
        $igv = (float) ($validated['igv_porcentaje'] ?? $pppoePlan->igv_porcentaje);
        $validated['precio_total'] = $this->service->calculateTotal($precioBase, $igv);

        $pppoePlan->update($validated);
        $pppoePlan->load('router:id,name,host');

        return response()->json([
            'success' => true,
            'message' => 'Plan actualizado correctamente.',
            'data'    => $this->formatPlan($pppoePlan),
        ]);
    }

    public function destroy(PppoePlan $pppoePlan): JsonResponse
    {
        if (Schema::hasTable('clients') && (
            (Schema::hasColumn('clients', 'pppoe_plan_id')
                && DB::table('clients')->where('pppoe_plan_id', $pppoePlan->id)->exists())
            || (Schema::hasColumn('clients', 'plan_id')
                && DB::table('clients')->where('plan_id', $pppoePlan->id)->exists())
        )) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede eliminar: el plan tiene clientes asociados.',
            ], 409);
        }

        $pppoePlan->delete();

        return response()->json([
            'success' => true,
            'message' => 'Plan eliminado correctamente.',
        ]);
    }

    public function pppProfiles(MikrotikRouter $router): JsonResponse
    {
        try {
            $client = new Client([
                'host' => $router->host,
                'user' => $router->username,
                'pass' => $router->decrypted_password,
                'port' => (int) $router->port,
                'ssl'  => (bool) $router->use_tls,
            ]);

            $response = $client->query(new Query('/ppp/profile/print'))->read();

            $profiles = collect($response)
                ->map(fn ($row) => $row['name'] ?? null)
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all();

            return response()->json([
                'success' => true,
                'data'    => $profiles,
            ]);
        } catch (\Throwable $e) {
            Log::warning('MikroTik PPP profiles fetch failed.', [
                'router_id' => $router->id,
                'error'     => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudieron cargar perfiles: ' . $e->getMessage(),
            ], 422);
        }
    }

    private function validatePlan(Request $request, ?int $ignoreId = null, bool $partial = false): array
    {
        $rules = [
            'router_id'       => ['nullable', 'integer', 'exists:mikrotik_routers,id'],
            'tecnologia'      => [$partial ? 'sometimes' : 'required', Rule::in(['pppoe', 'simple_queue'])],
            'nombre'          => [$partial ? 'sometimes' : 'required', 'string', 'max:150', Rule::unique('pppoe_plans', 'nombre')->ignore($ignoreId)],
            'perfil_mikrotik' => [$partial ? 'sometimes' : 'required', 'string', 'max:150'],
            'precio_base'     => [$partial ? 'sometimes' : 'required', 'numeric', 'min:0'],
            'igv_porcentaje'  => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'notas'           => ['nullable', 'string'],
            'estado'          => ['sometimes', Rule::in(['activo', 'inactivo'])],
        ];

        $validated = $request->validate($rules);

        if (! $partial && ! isset($validated['igv_porcentaje'])) {
            $validated['igv_porcentaje'] = 18.00;
        }

        return $validated;
    }

    private function formatPlan(PppoePlan $plan): array
    {
        return [
            'id'              => $plan->id,
            'router_id'       => $plan->router_id,
            'router'          => $plan->router ? [
                'id'   => $plan->router->id,
                'name' => $plan->router->name,
                'host' => $plan->router->host,
            ] : null,
            'tecnologia'      => $plan->tecnologia,
            'nombre'          => $plan->nombre,
            'perfil_mikrotik' => $plan->perfil_mikrotik,
            'precio_base'     => (float) $plan->precio_base,
            'igv_porcentaje'  => (float) $plan->igv_porcentaje,
            'precio_total'    => (float) $plan->precio_total,
            'moneda'          => $plan->moneda,
            'notas'           => $plan->notas,
            'estado'          => $plan->estado,
            'created_at'      => $plan->created_at?->toIso8601String(),
            'updated_at'      => $plan->updated_at?->toIso8601String(),
        ];
    }
}
