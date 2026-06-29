<?php

namespace App\Http\Controllers;

use App\Models\SalesLead;
use App\Services\SalesLeadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class SalesLeadController extends Controller
{
    public function __construct(
        private readonly SalesLeadService $leadService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->leadService->canManage($request->user())) {
            return response()->json(['message' => 'No tiene permiso para gestionar leads.'], 403);
        }

        $validated = $request->validate([
            'estado'            => ['sometimes', 'string', Rule::in(SalesLead::ESTADOS)],
            'origen'            => ['sometimes', 'string', Rule::in(SalesLead::ORIGENES)],
            'zona'              => ['sometimes', 'string', 'max:120'],
            'q'                 => ['sometimes', 'string', 'max:100'],
            'registered_by_id'  => ['sometimes', 'integer', 'exists:users,id'],
            'solo_convertibles' => ['sometimes', 'boolean'],
        ]);

        $items = $this->leadService
            ->queryForUser($request->user(), $validated)
            ->get()
            ->map(fn (SalesLead $lead) => $this->leadService->formatListItem($lead));

        return response()->json(['data' => $items]);
    }

    public function show(Request $request, SalesLead $salesLead): JsonResponse
    {
        if (! $this->leadService->canAccess($salesLead, $request->user())) {
            return response()->json(['message' => 'Lead no encontrado.'], 404);
        }

        return response()->json([
            'data' => $this->leadService->format($salesLead),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->leadService->canManage($request->user())) {
            return response()->json(['message' => 'No tiene permiso para crear leads.'], 403);
        }

        $validated = $request->validate([
            'nombre'                   => ['required', 'string', 'max:200'],
            'celular'                  => ['required', 'string', 'max:15'],
            'dni'                      => ['nullable', 'string', 'size:8', 'regex:/^\d{8}$/'],
            'zona'                     => ['nullable', 'string', 'max:120'],
            'direccion'                => ['nullable', 'string', 'max:255'],
            'referencia'               => ['nullable', 'string', 'max:255'],
            'pppoe_plan_id'            => ['nullable', 'integer', 'exists:pppoe_plans,id'],
            'plan_interes_nota'        => ['nullable', 'string', 'max:120'],
            'origen'                   => ['required', 'string', Rule::in(SalesLead::ORIGENES)],
            'estado'                   => ['sometimes', 'string', Rule::in(SalesLead::ESTADOS_ABIERTOS)],
            'fecha_proximo_contacto'   => ['nullable', 'date'],
            'comentario'               => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $lead = $this->leadService->create($validated, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead registrado correctamente.',
            'data'    => $this->leadService->format($lead),
        ], 201);
    }

    public function update(Request $request, SalesLead $salesLead): JsonResponse
    {
        if (! $this->leadService->canAccess($salesLead, $request->user())) {
            return response()->json(['message' => 'Lead no encontrado.'], 404);
        }

        $validated = $request->validate([
            'nombre'                   => ['sometimes', 'string', 'max:200'],
            'celular'                  => ['sometimes', 'string', 'max:15'],
            'dni'                      => ['nullable', 'string', 'size:8', 'regex:/^\d{8}$/'],
            'zona'                     => ['nullable', 'string', 'max:120'],
            'direccion'                => ['nullable', 'string', 'max:255'],
            'referencia'               => ['nullable', 'string', 'max:255'],
            'pppoe_plan_id'            => ['nullable', 'integer', 'exists:pppoe_plans,id'],
            'plan_interes_nota'        => ['nullable', 'string', 'max:120'],
            'origen'                   => ['sometimes', 'string', Rule::in(SalesLead::ORIGENES)],
            'fecha_proximo_contacto'   => ['nullable', 'date'],
            'comentario'               => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $lead = $this->leadService->update($salesLead, $validated, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead actualizado correctamente.',
            'data'    => $this->leadService->format($lead),
        ]);
    }

    public function updateEstado(Request $request, SalesLead $salesLead): JsonResponse
    {
        if (! $this->leadService->canAccess($salesLead, $request->user())) {
            return response()->json(['message' => 'Lead no encontrado.'], 404);
        }

        $validated = $request->validate([
            'estado' => ['required', 'string', Rule::in(SalesLead::ESTADOS)],
        ]);

        try {
            $lead = $this->leadService->updateEstado($salesLead, $validated['estado'], $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Estado actualizado.',
            'data'    => $this->leadService->format($lead),
        ]);
    }

    public function convertPrefill(Request $request, SalesLead $salesLead): JsonResponse
    {
        if (! $this->leadService->canAccess($salesLead, $request->user())) {
            return response()->json(['message' => 'Lead no encontrado.'], 404);
        }

        try {
            $prefill = $this->leadService->prefillForProspect($salesLead);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => $prefill,
        ]);
    }

    public function destroy(Request $request, SalesLead $salesLead): JsonResponse
    {
        if (! $this->leadService->canDelete($request->user())) {
            return response()->json(['message' => 'No tiene permiso para eliminar leads.'], 403);
        }

        try {
            $this->leadService->delete($salesLead, $request->user());
        } catch (RuntimeException $e) {
            $status = str_contains($e->getMessage(), 'convertido') ? 422 : 403;

            return response()->json(['message' => $e->getMessage()], $status);
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead eliminado correctamente.',
        ]);
    }
}
