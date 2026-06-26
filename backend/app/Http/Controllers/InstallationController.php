<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Installation;
use App\Models\InstallationTechnicianRequest;
use App\Services\ClientOperationalCleanupService;
use App\Services\InstallationClaimService;
use App\Services\InstallationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class InstallationController extends Controller
{
    private const DELETE_ALL_PHRASE = 'ELIMINAR TODO';

    public function __construct(
        private readonly InstallationService $service,
        private readonly InstallationClaimService $claimService,
        private readonly ClientOperationalCleanupService $cleanup,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service->summary($request->user())]);
    }

    public function technicianRequestsPending(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $data = $this->claimService->listPendingForOffice($validated);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function approveTechnicianRequest(
        Request $request,
        InstallationTechnicianRequest $installationTechnicianRequest,
    ): JsonResponse {
        try {
            $data = $this->claimService->approveRequest(
                $installationTechnicianRequest,
                $request->user(),
            );
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Solicitud aprobada. La OT quedó asignada al técnico.',
            'data'    => $data,
        ]);
    }

    public function rejectTechnicianRequest(
        Request $request,
        InstallationTechnicianRequest $installationTechnicianRequest,
    ): JsonResponse {
        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $data = $this->claimService->rejectRequest(
                $installationTechnicianRequest,
                $request->user(),
                $validated['review_note'] ?? null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Solicitud rechazada.',
            'data'    => $data,
        ]);
    }

    public function show(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->showForUser($client, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json(['data' => $data]);
    }

    public function programar(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'factibilidad'                 => ['nullable', 'string', 'in:pendiente,factible,no_factible'],
            'cobertura_verificada'         => ['nullable', 'boolean'],
            'tecnico_id'                   => ['nullable', 'integer', 'exists:users,id'],
            'fecha_programada_instalacion' => ['nullable', 'date'],
            'hora_inicio'                  => ['nullable', 'string', 'max:8'],
            'hora_fin'                     => ['nullable', 'string', 'max:8'],
            'turno_instalacion'            => ['nullable', 'string'],
            'notas'                        => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $data = $this->service->programar($client, $request->user(), $validated);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pre-instalación registrada.',
            'data'    => $data,
        ]);
    }

    public function reprogramar(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'fecha_programada_instalacion' => ['required', 'date'],
            'hora_inicio'                  => ['nullable', 'string', 'max:8'],
            'hora_fin'                     => ['nullable', 'string', 'max:8'],
            'motivo'                       => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $data = $this->service->reprogramar($client, $request->user(), $validated);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Instalación reprogramada.',
            'data'    => $data,
        ]);
    }

    public function rechazar(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'motivo' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $data = $this->service->rechazar($client, $request->user(), $validated['motivo']);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Solicitud rechazada.',
            'data'    => $data,
        ]);
    }

    public function cancelarInstalacion(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'motivo'     => ['nullable', 'string', 'max:1000'],
            'confirmado' => ['required', 'accepted'],
        ]);

        try {
            $data = $this->service->cancelar(
                $client,
                $request->user(),
                $validated['motivo'] ?? null,
            );
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Solicitud cancelada.',
            'data'    => $data,
        ]);
    }

    public function iniciar(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->iniciar($client, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Instalación iniciada.',
            'data'    => $data,
        ]);
    }

    public function paso1(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'mufa'            => ['nullable', 'string', 'max:100'],
            'caja_nap'        => ['nullable', 'string', 'max:100'],
            'puerto'          => ['nullable', 'string', 'max:50'],
            'etiqueta_cliente'=> ['nullable', 'string', 'max:100'],
        ]);

        try {
            $data = $this->service->savePaso1($client, $validated, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function paso2(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'tipo_cliente'   => ['nullable', 'string', 'max:50'],
            'ip_fija'        => ['nullable', 'string', 'max:45'],
            'router_id'      => ['nullable', 'integer', 'exists:mikrotik_routers,id'],
            'usuario_pppoe'  => ['nullable', 'string', 'max:100'],
            'password_pppoe' => ['nullable', 'string', 'max:100'],
            'perfil_pppoe'   => ['nullable', 'string', 'max:100'],
            'servicio_pppoe' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $data = $this->service->savePaso2($client, $validated, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function paso3(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'equipo_principal' => ['nullable', 'string', 'max:100'],
            'categoria'          => ['nullable', 'string', 'max:100'],
            'propiedad'          => ['nullable', 'string', 'max:100'],
            'modelo_onu'         => ['nullable', 'string', 'max:100'],
            'potencia_rx'        => ['nullable', 'string', 'max:20'],
            'modelo_router'      => ['nullable', 'string', 'max:100'],
            'ip_router'          => ['nullable', 'string', 'max:45'],
            'usuario_router'     => ['nullable', 'string', 'max:100'],
            'password_router'    => ['nullable', 'string', 'max:100'],
            'ssid_wifi'          => ['nullable', 'string', 'max:100'],
            'clave_wifi'         => ['nullable', 'string', 'max:100'],
            'canal_wifi'         => ['nullable', 'string', 'max:20'],
            'observaciones'      => ['nullable', 'string'],
            'materiales'         => ['nullable', 'array'],
        ]);

        try {
            $data = $this->service->savePaso3($client, $validated, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function paso4(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'comentario_final'   => ['required', 'string'],
            'fecha_instalacion'  => ['nullable', 'date'],
            'hora_instalacion'   => ['nullable', 'string', 'max:8'],
            'latitud'            => ['nullable', 'numeric'],
            'longitud'           => ['nullable', 'numeric'],
            'codigo_informado'   => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $data = $this->service->savePaso4($client, $validated, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function enCamino(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->markEnCamino($client, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Instalación marcada en camino.',
            'data'    => $data,
        ]);
    }

    public function observar(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'motivo_observacion_tecnica' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $data = $this->service->markObservado(
                $client,
                $request->user(),
                $validated['motivo_observacion_tecnica'],
            );
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Instalación marcada como observada.',
            'data'    => $data,
        ]);
    }

    public function finalizarCampo(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'comentario_final' => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $data = $this->service->finalizarCampo($client, $request->user(), $validated);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Instalación finalizada correctamente.',
            'data'    => $data,
        ]);
    }

    public function completar(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->service->completar($client, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Instalación completada y servicio creado en MikroTik.',
            'data'    => $data,
        ]);
    }

    public function destroy(Request $request, Client $client): JsonResponse
    {
        try {
            $this->service->eliminar($client);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Instalación eliminada correctamente.',
        ]);
    }

    public function deleteWithClient(Installation $installation): JsonResponse
    {
        try {
            $summary = $this->cleanup->purgeFromInstallation($installation);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Instalación, cliente y datos relacionados eliminados correctamente.',
            'summary' => $summary,
        ]);
    }

    public function deleteWithClientByClient(Client $client): JsonResponse
    {
        try {
            $summary = $this->cleanup->purgeClient($client->id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cliente y datos relacionados eliminados correctamente.',
            'summary' => $summary,
        ]);
    }

    public function deleteAllWithClients(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'confirmation' => ['required', 'string'],
        ]);

        if (trim($validated['confirmation']) !== self::DELETE_ALL_PHRASE) {
            return response()->json([
                'message' => 'Frase de confirmación incorrecta. No se modificó la base de datos.',
            ], 422);
        }

        try {
            $summary = $this->cleanup->purgeAllInstallationClients();
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Todas las instalaciones, clientes y prospectos relacionados fueron eliminados.',
            'summary' => $summary,
        ]);
    }
}
