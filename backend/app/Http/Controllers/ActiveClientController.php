<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\IpPool;
use App\Services\ActiveClientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class ActiveClientController extends Controller
{
    public function __construct(private readonly ActiveClientService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'estado']);

        return response()->json([
            'data' => $this->service->index($filters),
        ]);
    }

    public function mapa(): JsonResponse
    {
        return response()->json(['data' => $this->service->mapa()]);
    }

    public function conexiones(): JsonResponse
    {
        return response()->json(['data' => $this->service->conexiones()]);
    }

    public function show(Client $client): JsonResponse
    {
        try {
            $data = $this->service->show($client);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function suspender(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->suspender($client, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Servicio suspendido.', 'data' => $data]);
    }

    public function reactivar(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->reactivar($client, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Servicio reactivado.', 'data' => $data]);
    }

    public function liberarIp(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->liberarIp($client, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'IP liberada.', 'data' => $data]);
    }

    public function cancelar(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'retirar_mikrotik' => ['nullable', 'boolean'],
        ]);

        try {
            $data = $this->service->cancelar($client, $request->user(), (bool) ($validated['retirar_mikrotik'] ?? false));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($data);
    }

    public function eliminarSistemaMikrotik(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->eliminarSistemaMikrotik(
                $client,
                $request->user(),
                $request->boolean('solo_sistema')
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'success'         => false,
                'mikrotikDeleted' => false,
                'systemDeleted'   => false,
                'message'         => $e->getMessage(),
            ], 422);
        }

        return response()->json($data);
    }

    public function testMikrotik(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->testMikrotik($client, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function actualizarPppoe(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->actualizarPppoe($client, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'PPPoE actualizado en MikroTik.', 'data' => $data]);
    }

    public function poolAddresses(Client $client, IpPool $ipPool): JsonResponse
    {
        try {
            $data = $this->service->poolAddressesForClient($client, $ipPool);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function updateServicio(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'pppoe_plan_id'       => ['required', 'integer', 'exists:pppoe_plans,id'],
            'mikrotik_router_id'  => ['required', 'integer', 'exists:mikrotik_routers,id'],
            'modo_cobro'          => ['required', Rule::in(['prepago', 'postpago'])],
            'tecnologia'          => ['required', Rule::in(['pppoe', 'simple_queue'])],
            'precio_referencia'   => ['nullable', 'numeric', 'min:0'],
            'mikrotik_user'       => ['nullable', 'string', 'max:64'],
            'mikrotik_password'   => ['nullable', 'string', 'max:64'],
            'mikrotik_profile'    => ['nullable', 'string', 'max:100'],
            'ip_pool_id'          => ['nullable', 'integer', 'exists:ip_pools,id'],
            'ip_pool_address_id'  => ['nullable', 'integer', 'exists:ip_pool_addresses,id'],
            'notas_tecnicas'      => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $result = $this->service->updateServicio($client, $request->user(), $validated);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success'          => true,
            'message'          => 'Servicio actualizado correctamente.',
            'mikrotik_pending' => $result['mikrotik_pending'],
            'data'             => $result['client'],
        ]);
    }

    public function updateCoordenadas(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'latitud'  => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ]);

        try {
            $data = $this->service->updateCoordenadas(
                $client,
                $request->user(),
                (float) $validated['latitud'],
                (float) $validated['longitud'],
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Coordenadas guardadas correctamente.',
            'data'    => $data,
        ]);
    }

    public function updateNotificaciones(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'email'          => ['nullable', 'email', 'max:150'],
            'telefono_1'     => ['nullable', 'string', 'max:20'],
            'telefono_2'     => ['nullable', 'string', 'max:20'],
            'aviso_whatsapp' => ['nullable', 'boolean'],
            'aviso_email'    => ['nullable', 'boolean'],
        ]);

        try {
            $data = $this->service->updateNotificaciones($client, $request->user(), $validated);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Preferencias de contacto actualizadas.',
            'data'    => $data,
        ]);
    }

    public function estadisticas(Client $client): JsonResponse
    {
        try {
            $data = $this->service->estadisticas($client);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function smartolt(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->smartoltDetail($client, (bool) $request->boolean('refresh'));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function aplicarWifi(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'modo'        => ['required', 'in:default,custom'],
            'ssid_wifi'   => ['required_if:modo,custom', 'nullable', 'string', 'min:1', 'max:100'],
            'clave_wifi'  => ['required_if:modo,custom', 'nullable', 'string', 'min:8', 'max:100'],
            'wifi_ports'  => ['nullable', 'array'],
            'wifi_ports.*'=> ['string', 'max:64'],
        ]);

        try {
            $result = $this->service->applyWifi($client, $request->user(), $validated);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function resyncSmartolt(Client $client): JsonResponse
    {
        try {
            $result = $this->service->resyncSmartolt($client);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }
}
