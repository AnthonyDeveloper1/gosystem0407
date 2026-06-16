<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\SupportTicket;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $service,
    ) {}

    public function summary(): JsonResponse
    {
        return response()->json(['data' => $this->service->summary()]);
    }

    public function openByDay(): JsonResponse
    {
        return response()->json(['data' => $this->service->openByDay()]);
    }

    public function searchClients(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        return response()->json([
            'data' => $this->service->searchClients($validated['q']),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'estado'       => ['sometimes', 'string', Rule::in(SupportTicket::ESTADOS)],
            'tipo'         => ['sometimes', 'string', Rule::in(SupportTicket::TIPOS)],
            'prioridad'    => ['sometimes', 'string', Rule::in(SupportTicket::PRIORIDADES)],
            'client_id'    => ['sometimes', 'integer', 'exists:clients,id'],
            'q'            => ['sometimes', 'string', 'max:100'],
            'fecha_desde'  => ['sometimes', 'date'],
            'fecha_hasta'  => ['sometimes', 'date'],
            'fecha_atencion' => ['sometimes', 'date'],
            'solo_abiertos'  => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'data' => $this->service->list($validated),
        ]);
    }

    public function forClient(Client $client): JsonResponse
    {
        try {
            $items = $this->service->forClient($client);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_id'          => ['nullable', 'integer', 'exists:clients,id', 'required_without:contacto_nombre'],
            'contacto_nombre'    => ['nullable', 'string', 'max:200', 'required_without:client_id'],
            'contacto_documento' => ['required', 'string', 'min:8', 'max:20', 'regex:/^\d{8,20}$/'],
            'contacto_direccion' => ['nullable', 'string', 'max:500'],
            'tipo'               => ['required', 'string', Rule::in(SupportTicket::TIPOS)],
            'prioridad'          => ['sometimes', 'string', Rule::in(SupportTicket::PRIORIDADES)],
            'asunto'             => ['required', 'string', 'max:200'],
            'descripcion'        => ['nullable', 'string', 'max:5000'],
            'canal_origen'       => ['sometimes', 'string', Rule::in(SupportTicket::CANALES)],
            'telefono_contacto'  => ['required', 'string', 'min:7', 'max:30'],
            'fecha_atencion'     => ['nullable', 'date'],
            'hora_atencion'      => ['required', 'string', 'max:50'],
            'latitud'            => ['required', 'numeric', 'between:-90,90'],
            'longitud'           => ['required', 'numeric', 'between:-180,180'],
        ], [
            'contacto_documento.required' => 'El DNI es obligatorio.',
            'contacto_documento.regex'    => 'El DNI debe tener al menos 8 dígitos.',
            'telefono_contacto.required'  => 'El teléfono es obligatorio.',
            'telefono_contacto.min'       => 'El teléfono debe tener al menos 7 caracteres.',
            'hora_atencion.required'      => 'La hora de atención es obligatoria.',
            'latitud.required'            => 'La latitud es obligatoria.',
            'longitud.required'           => 'La longitud es obligatoria.',
        ]);

        try {
            $result = $this->service->create($validated, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success'  => true,
            'message'  => 'Ticket creado.',
            'data'     => $result['ticket'],
            'whatsapp' => $result['whatsapp'],
        ], 201);
    }

    public function show(SupportTicket $ticket): JsonResponse
    {
        return response()->json(['data' => $this->service->show($ticket)]);
    }

    public function update(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'tipo'               => ['sometimes', 'string', Rule::in(SupportTicket::TIPOS)],
            'prioridad'          => ['sometimes', 'string', Rule::in(SupportTicket::PRIORIDADES)],
            'asunto'             => ['sometimes', 'string', 'max:200'],
            'descripcion'        => ['sometimes', 'string', 'max:5000'],
            'canal_origen'       => ['sometimes', 'string', Rule::in(SupportTicket::CANALES)],
            'telefono_contacto'  => ['nullable', 'string', 'max:30'],
            'fecha_atencion'     => ['nullable', 'date'],
            'hora_atencion'      => ['nullable', 'string', 'max:50'],
            'contacto_nombre'    => ['nullable', 'string', 'max:200'],
            'contacto_documento' => ['nullable', 'string', 'max:20'],
            'contacto_direccion' => ['nullable', 'string', 'max:500'],
            'latitud'            => ['nullable', 'numeric', 'between:-90,90'],
            'longitud'           => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        try {
            $data = $this->service->update($ticket, $validated);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Ticket actualizado.',
            'data'    => $data,
        ]);
    }

    public function changeSeguimiento(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'limpiar' => ['sometimes', 'boolean'],
            'estado'  => ['required_unless:limpiar,true', 'nullable', 'string', Rule::in(SupportTicket::SEGUIMIENTO_ESTADOS)],
            'motivo'  => ['nullable', 'string', 'max:500'],
        ]);

        try {
            if (! empty($validated['limpiar'])) {
                $data = $this->service->clearSeguimiento(
                    $ticket,
                    $request->user(),
                    $validated['motivo'] ?? null,
                );
            } else {
                $data = $this->service->changeSeguimiento(
                    $ticket,
                    $validated['estado'],
                    $request->user(),
                    $validated['motivo'] ?? null,
                );
            }
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => ! empty($validated['limpiar']) ? 'Seguimiento quitado.' : 'Seguimiento actualizado.',
            'data'    => $data,
        ]);
    }

    public function changeEstado(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'estado'  => ['required', 'string', Rule::in(SupportTicket::ESTADOS)],
            'mensaje' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $data = $this->service->changeEstado(
                $ticket,
                $validated['estado'],
                $request->user(),
                $validated['mensaje'] ?? null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Estado actualizado.',
            'data'    => $data,
        ]);
    }

    public function comentario(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'mensaje' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $data = $this->service->addComentario($ticket, $request->user(), $validated['mensaje']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Comentario agregado.',
            'data'    => $data,
        ]);
    }

    public function cerrar(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'resolucion' => ['required', 'string', 'max:5000'],
        ]);

        try {
            $result = $this->service->cerrar($ticket, $request->user(), $validated['resolucion']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success'  => true,
            'message'  => 'Ticket cerrado.',
            'data'     => $result['ticket'],
            'whatsapp' => $result['whatsapp'],
        ]);
    }

    public function reabrir(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'mensaje' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $data = $this->service->reabrir($ticket, $request->user(), $validated['mensaje'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Ticket reabierto.',
            'data'    => $data,
        ]);
    }

    public function catalog(): JsonResponse
    {
        return response()->json([
            'data' => [
                'tipos' => collect(SupportTicket::TIPOS)->map(fn ($t) => [
                    'value' => $t,
                    'label' => SupportTicket::tipoLabel($t),
                ])->values(),
                'prioridades' => collect(SupportTicket::PRIORIDADES)->map(fn ($p) => [
                    'value' => $p,
                    'label' => SupportTicket::prioridadLabel($p),
                ])->values(),
                'estados' => collect(SupportTicket::ESTADOS)->map(fn ($e) => [
                    'value' => $e,
                    'label' => SupportTicket::estadoLabel($e),
                ])->values(),
                'estados_seguimiento' => collect(SupportTicket::SEGUIMIENTO_ESTADOS)->map(fn ($e) => [
                    'value' => $e,
                    'label' => SupportTicket::estadoLabel($e),
                ])->values(),
                'estados_comentario' => collect(SupportTicket::COMENTARIO_ESTADOS)->map(fn ($e) => [
                    'value' => $e,
                    'label' => SupportTicket::estadoLabel($e),
                ])->values(),
                'canales' => collect(SupportTicket::CANALES)->map(fn ($c) => [
                    'value' => $c,
                    'label' => ucfirst($c),
                ])->values(),
            ],
        ]);
    }
}
