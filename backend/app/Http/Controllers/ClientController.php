<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Installation;
use App\Models\IpPool;
use App\Models\MikrotikRouter;
use App\Models\PppoePlan;
use App\Models\Prospect;
use App\Models\User;
use App\Services\ClientDocumentLookupService;
use App\Services\ClientPreAltaService;
use App\Services\IpPoolService;
use App\Services\ProspectService;
use App\Support\InstallationBucket;
use App\Support\InstallationCode;
use App\Support\InstallationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

class ClientController extends Controller
{
    public function __construct(
        private readonly ClientPreAltaService $preAltaService,
        private readonly IpPoolService $ipPoolService,
        private readonly ClientDocumentLookupService $documentLookup,
        private readonly ProspectService $prospectService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $bucket = InstallationBucket::normalize($request->query('bucket'));

        $query = Client::query()
            ->with([
                'router:id,name',
                'pppoePlan:id,nombre,precio_total',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ]);

        InstallationBucket::scopeIndexQuery($query, $bucket);

        if ($request->user()->isTecnico()) {
            $query->whereHas('installations', function ($install) use ($request) {
                $install->where('tecnico_id', $request->user()->id);
            });
        }

        $clients = $query
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (Client $c) => InstallationBucket::matches(
                $c,
                $c->installations->first(),
                $bucket,
            ))
            ->map(fn (Client $c) => $this->formatInstallationListItem($c))
            ->values();

        return response()->json(['data' => $clients]);
    }

    public function lookupByDocumento(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tipo_documento' => ['required', Rule::in(['dni', 'ruc'])],
            'documento'      => ['required', 'string', 'max:11'],
        ]);

        if ($validated['tipo_documento'] === 'dni' && strlen($validated['documento']) !== 8) {
            return response()->json(['message' => 'El DNI debe tener 8 dígitos.'], 422);
        }

        if ($validated['tipo_documento'] === 'ruc' && strlen($validated['documento']) !== 11) {
            return response()->json(['message' => 'El RUC debe tener 11 dígitos.'], 422);
        }

        return response()->json([
            'data' => $this->documentLookup->lookup(
                $validated['tipo_documento'],
                $validated['documento']
            ),
        ]);
    }

    public function serviciosPorDocumento(Request $request, string $documento): JsonResponse
    {
        $validated = $request->validate([
            'tipo_documento' => ['required', Rule::in(['dni', 'ruc'])],
        ]);

        $documento = preg_replace('/\D/', '', $documento) ?? '';

        if ($validated['tipo_documento'] === 'dni' && strlen($documento) !== 8) {
            return response()->json(['message' => 'El DNI debe tener 8 dígitos.'], 422);
        }

        if ($validated['tipo_documento'] === 'ruc' && strlen($documento) !== 11) {
            return response()->json(['message' => 'El RUC debe tener 11 dígitos.'], 422);
        }

        return response()->json(
            $this->documentLookup->lookupForApi($validated['tipo_documento'], $documento)
        );
    }

    public function catalog(): JsonResponse
    {
        $routers = MikrotikRouter::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'host']);

        $plans = PppoePlan::query()
            ->where('estado', 'activo')
            ->with('router:id,name')
            ->orderBy('nombre')
            ->get();

        $pools = $this->ipPoolService->listPoolsWithStats()
            ->where('estado', 'activo')
            ->values();

        $tecnicos = User::query()
            ->where('role', 'tecnico')
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        return response()->json([
            'routers'  => $routers,
            'tecnicos' => $tecnicos,
            'plans'    => $plans->map(fn (PppoePlan $p) => [
                'id'              => $p->id,
                'nombre'          => $p->nombre,
                'tecnologia'      => $p->tecnologia,
                'router_id'       => $p->router_id,
                'perfil_mikrotik' => $p->perfil_mikrotik,
                'precio_base'     => (float) $p->precio_base,
                'igv_porcentaje'  => (float) $p->igv_porcentaje,
                'precio_total'    => (float) $p->precio_total,
                'router'          => $p->router ? ['id' => $p->router->id, 'name' => $p->router->name] : null,
            ]),
            'pools' => $pools,
        ]);
    }

    public function poolAddressesDisponibles(IpPool $ipPool): JsonResponse
    {
        $addresses = $ipPool->addresses()
            ->where('estado', 'disponible')
            ->orderByRaw('ip::inet ASC')
            ->limit(200)
            ->get(['id', 'ip', 'estado']);

        return response()->json(['data' => $addresses]);
    }

    public function siguienteIp(IpPool $ipPool): JsonResponse
    {
        $address = $this->ipPoolService->siguienteIpDisponible($ipPool);

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'No hay IPs disponibles en esta pool.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $address->only(['id', 'ip', 'estado']),
        ]);
    }

    public function storePreAlta(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre_razon_social' => ['required', 'string', 'max:200'],
            'tipo_documento'      => ['required', Rule::in(['dni', 'ruc'])],
            'documento'           => ['required', 'string', 'max:11'],
            'email'               => ['nullable', 'email', 'max:150'],
            'telefono_1'          => ['required', 'string', 'max:15'],
            'telefono_2'          => ['nullable', 'string', 'max:15'],
            'telefono_3'          => ['nullable', 'string', 'max:15'],
            'direccion'           => ['required', 'string', 'max:255'],
            'referencia'          => ['nullable', 'string', 'max:255'],
            'departamento'        => ['nullable', 'string', 'max:100'],
            'provincia'           => ['nullable', 'string', 'max:100'],
            'distrito'            => ['nullable', 'string', 'max:100'],
            'latitud'             => ['nullable', 'numeric'],
            'longitud'            => ['nullable', 'numeric'],
            'tecnologia'          => ['required', Rule::in(['pppoe', 'simple_queue'])],
            'modo_cobro'          => ['required', Rule::in(['prepago', 'postpago'])],
            'mikrotik_router_id'  => ['required', 'integer', 'exists:mikrotik_routers,id'],
            'pppoe_plan_id'       => ['required', 'integer', 'exists:pppoe_plans,id'],
            'usuario_pppoe'       => ['nullable', 'string', 'max:100'],
            'password_pppoe'      => ['nullable', 'string', 'max:100'],
            'ip_pool_id'          => ['nullable', 'integer', 'exists:ip_pools,id'],
            'ip_pool_address_id'  => ['nullable', 'integer', 'exists:ip_pool_addresses,id'],
            'notas_tecnicas'      => ['nullable', 'string'],
            'aviso_whatsapp'                 => ['sometimes', 'boolean'],
            'aviso_email'                    => ['sometimes', 'boolean'],
            'prospect_id'                    => ['nullable', 'integer', 'exists:prospects,id'],
            'fecha_programada_instalacion'   => ['nullable', 'date'],
            'turno_instalacion'              => ['nullable', 'string', Rule::in(Installation::TURNOS)],
            'tecnico_id'                     => ['nullable', 'integer', 'exists:users,id'],
            'prioridad_instalacion'          => ['nullable', 'string', Rule::in(Installation::PRIORIDADES)],
            'duracion_estimada_instalacion'  => ['nullable', 'string', Rule::in(Installation::DURACIONES_ESTIMADAS)],
            'referencia_instalacion'         => ['nullable', 'string', 'max:500'],
            'observacion_instalacion'        => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validated['tecnologia'] === 'pppoe') {
            $request->validate([
                'usuario_pppoe'  => ['required', 'string', 'max:100'],
                'password_pppoe' => ['required', 'string', 'max:100'],
            ]);
            $validated['usuario_pppoe'] = $request->input('usuario_pppoe');
            $validated['password_pppoe'] = $request->input('password_pppoe');
        }

        if ($validated['tipo_documento'] === 'dni' && strlen($validated['documento']) !== 8) {
            return response()->json(['message' => 'El DNI debe tener 8 dígitos.'], 422);
        }

        if ($validated['tipo_documento'] === 'ruc' && strlen($validated['documento']) !== 11) {
            return response()->json(['message' => 'El RUC debe tener 11 dígitos.'], 422);
        }

        if (! empty($validated['ip_pool_address_id'])) {
            $address = \App\Models\IpPoolAddress::find($validated['ip_pool_address_id']);
            if (! $address || $address->estado !== 'disponible') {
                return response()->json(['message' => 'La IP seleccionada no está disponible.'], 422);
            }
        }

        if (! empty($validated['tecnico_id'])) {
            $tecnico = User::query()->find($validated['tecnico_id']);
            if (! $tecnico || ! $tecnico->isTecnico() || ! $tecnico->active) {
                return response()->json(['message' => 'El técnico seleccionado no es válido.'], 422);
            }
        }

        $prospectId = $validated['prospect_id'] ?? null;
        unset($validated['prospect_id']);

        if ($prospectId) {
            $prospect = Prospect::query()->find($prospectId);
            if ($prospect?->fecha_tentativa_instalacion && empty($validated['fecha_programada_instalacion'])) {
                $validated['fecha_programada_instalacion'] = $prospect->fecha_tentativa_instalacion->toDateString();
            }
            $turno = $validated['turno_instalacion'] ?? 'coordinar';
            if (in_array($turno, ['', 'coordinar'], true) && $prospect?->turno_tentativo_instalacion) {
                $validated['turno_instalacion'] = $prospect->turno_tentativo_instalacion;
            }
        }

        try {
            $client = DB::transaction(function () use ($validated, $request, $prospectId) {
                $client = $this->preAltaService->register($validated, $request->user());

                if ($prospectId) {
                    $prospect = Prospect::query()->findOrFail($prospectId);
                    if (! $this->prospectService->canAccess($prospect, $request->user())) {
                        throw new RuntimeException('Prospecto no encontrado.');
                    }
                    $this->prospectService->markAsConverted($prospect, $client, $request->user());
                } else {
                    $this->prospectService->tryAutoConvertFromDocument($client, $request->user());
                }

                return $client;
            });
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $prospectId
                ? 'Cliente registrado y prospecto marcado como en proceso.'
                : 'Pre-alta registrada correctamente. El cliente queda pendiente para instalación.',
            'data'    => $this->formatClient($client),
        ], 201);
    }

    private function formatInstallationListItem(Client $client): array
    {
        $installation = $client->installations->first();
        $prospect = Prospect::query()
            ->where('client_id', $client->id)
            ->whereNotNull('fecha_tentativa_instalacion')
            ->latest('id')
            ->first();

        $codes = InstallationCode::resolveForClient($installation, $client);

        return [
            'id'                  => $client->id,
            'codigo'              => $codes['codigo'],
            'ot_code'             => $codes['ot_code'],
            'nombre_razon_social' => trim($client->nombres . ' ' . ($client->apellidos ?? '')),
            'tipo_documento'      => $client->tipo_documento,
            'documento'           => $client->dni,
            'email'               => $client->email,
            'telefono_1'          => $client->telefono_1,
            'direccion'           => $client->direccion,
            'estado'              => $client->estado,
            'service_status'      => $client->service_status,
            'tecnologia'          => $client->tecnologia,
            'modo_cobro'          => $client->modo_cobro,
            'precio_referencia'   => $client->precio_referencia ? (float) $client->precio_referencia : null,
            'usuario_pppoe'       => $client->mikrotik_user,
            'ip_address'          => $client->ip_address,
            'router'              => $client->router ? ['id' => $client->router->id, 'name' => $client->router->name] : null,
            'plan'                => $client->pppoePlan ? [
                'id'     => $client->pppoePlan->id,
                'nombre' => $client->pppoePlan->nombre,
            ] : null,
            'installation'        => InstallationPresenter::embed($installation),
            'fecha_tentativa_ventas'     => $prospect?->fecha_tentativa_instalacion?->format('d/m/Y'),
            'fecha_tentativa_ventas_iso' => $prospect?->fecha_tentativa_instalacion?->toDateString(),
            'turno_tentativa_ventas'     => $prospect?->turno_tentativo_instalacion,
            'turno_tentativa_ventas_label' => Installation::turnoLabel($prospect?->turno_tentativo_instalacion),
            'created_at'          => $client->created_at?->toIso8601String(),
        ];
    }

    private function formatClient(Client $client): array
    {
        return [
            'id'                  => $client->id,
            'nombre_razon_social' => $client->nombre_completo,
            'tipo_documento'      => $client->tipo_documento,
            'documento'           => $client->dni,
            'email'               => $client->email,
            'telefono_1'          => $client->telefono_1,
            'direccion'           => $client->direccion,
            'estado'              => $client->estado,
            'tecnologia'          => $client->tecnologia,
            'modo_cobro'          => $client->modo_cobro,
            'precio_referencia'   => $client->precio_referencia ? (float) $client->precio_referencia : null,
            'usuario_pppoe'       => $client->mikrotik_user,
            'ip_address'          => $client->ip_address,
            'router'              => $client->router ? ['id' => $client->router->id, 'name' => $client->router->name] : null,
            'plan'                => $client->pppoePlan ? [
                'id'     => $client->pppoePlan->id,
                'nombre' => $client->pppoePlan->nombre,
            ] : null,
            'created_at'          => $client->created_at?->toIso8601String(),
        ];
    }
}
