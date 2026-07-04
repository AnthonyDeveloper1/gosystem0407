<?php

namespace App\Http\Controllers;

use App\Exceptions\TechnicianInstallException;
use App\Models\Client;
use App\Models\Installation;
use App\Models\SupportTicket;
use App\Services\InstallationClaimService;
use App\Services\InstallationFieldEvidenceService;
use App\Services\InstallationService;
use App\Services\TechnicianInstallService;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class TechnicianPortalController extends Controller
{
    public function __construct(
        private readonly InstallationService $service,
        private readonly InstallationClaimService $claimService,
        private readonly TicketService $ticketService,
        private readonly TechnicianInstallService $installService,
        private readonly InstallationFieldEvidenceService $fieldEvidence,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->service->summaryForTechnician($request->user()),
        ]);
    }

    public function listInstalaciones(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'q'      => ['nullable', 'string', 'max:120'],
        ]);

        $items = $this->service->listForTechnician($request->user(), $validated);

        return response()->json([
            'data' => $items,
            'meta' => [
                'total' => count($items),
            ],
        ]);
    }

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user()->fresh();

        return response()->json([
            'data' => [
                'user' => [
                    'id'         => $user->id,
                    'name'       => $user->name,
                    'email'      => $user->email,
                    'dni'        => $user->dni,
                    'phone'      => $user->phone,
                    'role'       => $user->role,
                    'active'     => $user->active,
                    'avatar_url' => $user->avatar_path ? url('/storage/' . ltrim($user->avatar_path, '/')) : null,
                    'created_at' => $user->created_at?->toIso8601String(),
                ],
                'stats' => array_merge(
                    $this->service->profileStatsForTechnician($user),
                    ['tickets' => $this->ticketService->summaryForTechnician($user)],
                ),
                'instalaciones_historial' => $this->service->recentCompletedForTechnician($user),
            ],
        ]);
    }

    public function ticketsSummary(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->ticketService->summaryForTechnician($request->user()),
        ]);
    }

    public function ticketsDisponibles(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $items = $this->ticketService->listAvailableForTechnician($validated);
        $summary = $this->ticketService->summaryForTechnician($request->user());

        return response()->json([
            'data' => [
                'summary' => $summary,
                'items'   => $items,
                'total'   => count($items),
            ],
        ]);
    }

    public function ticketsActivos(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $items = $this->ticketService->listActiveForTechnician($request->user(), $validated);
        $summary = $this->ticketService->summaryForTechnician($request->user());

        return response()->json([
            'data' => [
                'summary' => $summary,
                'items'   => $items,
                'total'   => count($items),
            ],
        ]);
    }

    public function ticketsHistorial(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $items = $this->ticketService->listHistoryForTechnician($request->user(), $validated);

        return response()->json([
            'data' => [
                'items' => $items,
                'total' => count($items),
            ],
        ]);
    }

    public function ticketShow(Request $request, SupportTicket $ticket): JsonResponse
    {
        try {
            $data = $this->ticketService->showForTechnician($ticket, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function ticketAceptar(Request $request, SupportTicket $ticket): JsonResponse
    {
        try {
            $data = $this->ticketService->acceptForTechnician($ticket, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Ticket aceptado. Ya está en Mis activos.',
            'data'    => $data,
        ]);
    }

    public function ticketEnCamino(Request $request, SupportTicket $ticket): JsonResponse
    {
        try {
            $data = $this->ticketService->enCaminoForTechnician($ticket, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cliente notificado: técnico en camino.',
            'data'    => $data,
        ]);
    }

    public function ticketEnSitio(Request $request, SupportTicket $ticket): JsonResponse
    {
        try {
            $data = $this->ticketService->enSitioForTechnician($ticket, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Llegada registrada.',
            'data'    => $data,
        ]);
    }

    public function ticketFinalizar(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'resolucion' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        try {
            $result = $this->ticketService->finalizarForTechnician(
                $ticket,
                $request->user(),
                $validated['resolucion'],
            );
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success'  => true,
            'message'  => 'Ticket finalizado correctamente.',
            'data'     => $result['ticket'],
            'whatsapp' => $result['whatsapp'] ?? null,
        ]);
    }

    public function availableAltas(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $data = $this->claimService->listAvailableForTechnician(
                $request->user(),
                $validated,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function myAltaClaims(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $data = $this->claimService->listMyRequestsForTechnician(
                $request->user(),
                $validated,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function solicitarAlta(Request $request, Installation $installation): JsonResponse
    {
        $validated = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $data = $this->claimService->requestAltaForTechnician(
                $installation,
                $request->user(),
                $validated['motivo'],
            );
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Solicitud enviada. Pendiente de aprobación.',
            'data'    => $data,
        ]);
    }

    public function evidenciasStatus(Request $request, Client $client): JsonResponse
    {
        try {
            $this->service->assertCanAccessClient($client, $request->user());
            $data = $this->fieldEvidence->statusForClient($client);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function completarEvidencias(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'latitud'  => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ]);

        try {
            $data = $this->fieldEvidence->complete($client, $request->user(), $validated);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Evidencias de campo registradas. Puede continuar con la ONU.',
            'data'    => $data,
        ]);
    }

    public function onuPreview(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'sn' => ['required', 'string', 'max:120'],
        ]);

        try {
            $data = $this->installService->previewOnu(
                $client,
                $request->user(),
                $validated['sn'],
            );
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    public function faseMovil(Request $request, Client $client): JsonResponse
    {
        try {
            $data = $this->installService->faseMovil($client, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function preinstalar(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'sn' => ['required', 'string', 'max:120'],
        ]);

        try {
            $result = $this->installService->preinstalar(
                $client,
                $request->user(),
                $validated['sn'],
            );
        } catch (TechnicianInstallException $e) {
            return response()->json($e->toArray(), 422);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function verificarPreinstalacion(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'sn' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $result = $this->installService->verificarPreinstalacion(
                $client,
                $request->user(),
                $validated['sn'] ?? null,
                $request->boolean('poll_rx'),
            );
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function desvincularOnu(Request $request, Client $client): JsonResponse
    {
        try {
            $result = $this->installService->desvincularOnuPreinstalacion($client, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function estadoPreinstalacion(Request $request, Client $client): JsonResponse
    {
        try {
            $result = $this->installService->estadoPreinstalacion(
                $client,
                $request->user(),
                $request->boolean('poll') || $request->boolean('poll_rx'),
            );
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function finalizar(Request $request, Client $client): JsonResponse
    {
        try {
            $result = $this->installService->finalizar($client, $request->user());
        } catch (TechnicianInstallException $e) {
            return response()->json($e->toArray(), 422);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function instalar(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'sn' => ['required', 'string', 'max:120'],
        ]);

        try {
            $result = $this->installService->instalar(
                $client,
                $request->user(),
                $validated['sn'],
            );
        } catch (TechnicianInstallException $e) {
            return response()->json($e->toArray(), 422);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }
}
