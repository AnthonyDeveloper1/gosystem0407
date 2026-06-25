<?php

namespace App\Http\Controllers;

use App\Models\Prospect;
use App\Models\ProspectEvidence;
use App\Services\ClientEvidenceImageService;
use App\Services\ProspectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class SalesProspectController extends Controller
{
    public function __construct(
        private readonly ProspectService $prospectService,
        private readonly ClientEvidenceImageService $imageService,
    ) {}

    public function catalog(): JsonResponse
    {
        return response()->json([
            'data' => [
                'plans' => $this->prospectService->catalogPlans(),
            ],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->prospectService->summaryForUser($request->user()),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'estado'       => ['sometimes', 'string', Rule::in(Prospect::ESTADOS)],
            'estados'      => ['sometimes', 'array'],
            'estados.*'    => ['string', Rule::in(Prospect::ESTADOS)],
            'q'            => ['sometimes', 'string', 'max:100'],
            'fecha_inicio' => ['sometimes', 'date'],
            'fecha_fin'    => ['sometimes', 'date'],
        ]);

        $filters = $validated;
        if (! empty($validated['estados'])) {
            $filters['estado'] = $validated['estados'];
        } elseif (! empty($validated['estado'])) {
            $filters['estado'] = $validated['estado'];
        }

        try {
            $this->prospectService->repairStaleConversions();
        } catch (\Throwable $e) {
            report($e);
        }

        $items = $this->prospectService
            ->queryForUser($request->user(), $filters)
            ->get()
            ->map(fn (Prospect $p) => $this->prospectService->formatListItem($p));

        return response()->json(['data' => $items]);
    }

    public function show(Request $request, Prospect $prospect): JsonResponse
    {
        if (! $this->prospectService->canAccess($prospect, $request->user())) {
            return response()->json(['message' => 'Prospecto no encontrado.'], 404);
        }

        return response()->json([
            'data' => $this->prospectService->format($prospect),
        ]);
    }

    public function showForAlta(Request $request, Prospect $prospect): JsonResponse
    {
        if (! $this->prospectService->canAccess($prospect, $request->user())) {
            return response()->json(['message' => 'Prospecto no encontrado.'], 404);
        }

        if (! $this->prospectService->canValidate($request->user())) {
            return response()->json(['message' => 'No tiene permiso para iniciar alta desde ventas.'], 403);
        }

        $this->prospectService->repairStaleConversions();
        $prospect->refresh();

        if ($this->prospectService->isLinkedToClient($prospect)) {
            $prospect->loadMissing('client:id,nombres,apellidos,dni');

            return response()->json([
                'message' => 'Este prospecto ya fue convertido en cliente.',
                'data'    => [
                    'client_id'     => $prospect->client_id,
                    'client_codigo' => $prospect->client_id
                        ? 'CLI-' . str_pad((string) $prospect->client_id, 5, '0', STR_PAD_LEFT)
                        : null,
                    'client_nombre' => $prospect->client?->nombre_completo,
                ],
            ], 422);
        }

        if (! in_array($prospect->estado, ['en_registro', 'aprobado'], true)) {
            return response()->json([
                'message' => 'Solo se puede iniciar alta desde prospectos en registro.',
            ], 422);
        }

        return response()->json([
            'data' => $this->prospectService->format($prospect),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dni'            => ['required', 'string', 'size:8', 'regex:/^\d{8}$/'],
            'nombres'        => ['required', 'string', 'max:100'],
            'apellidos'      => ['required', 'string', 'max:100'],
            'celular'                    => ['required', 'string', 'max:15'],
            'celular_adicional_1'        => ['nullable', 'string', 'max:15'],
            'celular_adicional_2'        => ['nullable', 'string', 'max:15'],
            'direccion'                  => ['required', 'string', 'max:255'],
            'referencia'                 => ['nullable', 'string', 'max:255'],
            'zona'                       => ['nullable', 'string', 'max:120'],
            'fecha_tentativa_instalacion'=> ['nullable', 'date', 'after_or_equal:today'],
            'turno_tentativo_instalacion'=> ['nullable', 'string', Rule::in(['manana', 'tarde'])],
            'latitud'        => ['required', 'numeric', 'between:-90,90'],
            'longitud'       => ['required', 'numeric', 'between:-180,180'],
            'pppoe_plan_id'  => ['nullable', 'integer', 'exists:pppoe_plans,id'],
        ], [
            'latitud.required'  => 'La latitud es obligatoria.',
            'latitud.numeric'   => 'La latitud debe ser un valor numérico válido.',
            'longitud.required' => 'La longitud es obligatoria.',
            'longitud.numeric'  => 'La longitud debe ser un valor numérico válido.',
        ]);

        try {
            $validated = $this->prospectService->prepareStoreContactFields($validated);
            $prospect = $this->prospectService->create($validated, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Prospecto registrado. Queda pendiente de validación.',
            'data'    => $this->prospectService->format($prospect),
        ], 201);
    }

    public function storeEvidence(Request $request, Prospect $prospect): JsonResponse
    {
        if (! $this->prospectService->canAccess($prospect, $request->user())) {
            return response()->json(['message' => 'Prospecto no encontrado.'], 404);
        }

        $validated = $request->validate([
            'image' => ['required', 'file', 'max:8192'],
            'type'  => ['required', Rule::in(ProspectEvidence::TYPES)],
            'title' => ['nullable', 'string', 'max:150'],
        ]);

        if (! ClientEvidenceImageService::canProcessImages()) {
            return response()->json([
                'success' => false,
                'message' => 'No se pudo procesar la imagen porque el servidor no tiene GD/Imagick habilitado.',
            ], 422);
        }

        try {
            $processed = $this->imageService->processAndStoreForProspect($request->file('image'), $prospect);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $type = $validated['type'];
        $title = $validated['title'] ?? ProspectEvidence::typeLabel($type);

        $evidence = ProspectEvidence::create([
            'prospect_id'     => $prospect->id,
            'type'            => $type,
            'title'           => $title,
            'file_url'        => $this->imageService->publicUrl($processed['main_path']),
            'thumbnail_url'   => $this->imageService->publicUrl($processed['thumb_path']),
            'file_name'       => $processed['file_name'],
            'mime_type'       => $processed['mime_type'],
            'size_bytes'      => $processed['size_bytes'],
            'width'           => $processed['width'],
            'height'          => $processed['height'],
            'created_by_id'   => $request->user()?->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Evidencia guardada correctamente.',
            'data'    => [
                'id'            => $evidence->id,
                'type'          => $evidence->type,
                'type_label'    => ProspectEvidence::typeLabel($evidence->type),
                'title'         => $evidence->title,
                'file_url'      => $evidence->file_url,
                'thumbnail_url' => $evidence->thumbnail_url,
            ],
        ], 201);
    }

    public function startRegistration(Request $request, Prospect $prospect): JsonResponse
    {
        if (! $this->prospectService->canAccess($prospect, $request->user())) {
            return response()->json(['message' => 'Prospecto no encontrado.'], 404);
        }

        $request->validate([
            'confirmo_fachada'           => ['sometimes', 'boolean'],
            'confirmo_recibo'            => ['sometimes', 'boolean'],
            'confirmo_gps'               => ['sometimes', 'boolean'],
            'confirmo_contacto_cliente'  => ['sometimes', 'boolean'],
            'medio_contacto'             => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        try {
            $prospect = $this->prospectService->startRegistration($prospect, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Registro de cliente iniciado. Complete el formulario para finalizar.',
            'data'    => $this->prospectService->format($prospect),
        ]);
    }

    public function cancelRegistration(Request $request, Prospect $prospect): JsonResponse
    {
        if (! $this->prospectService->canAccess($prospect, $request->user())) {
            return response()->json(['message' => 'Prospecto no encontrado.'], 404);
        }

        try {
            $prospect = $this->prospectService->cancelRegistration($prospect, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Registro cancelado. El prospecto volvió a pendientes.',
            'data'    => $this->prospectService->format($prospect),
        ]);
    }

    public function validateProspect(Request $request, Prospect $prospect): JsonResponse
    {
        if (! $this->prospectService->canAccess($prospect, $request->user())) {
            return response()->json(['message' => 'Prospecto no encontrado.'], 404);
        }

        if (! $this->prospectService->canValidate($request->user())) {
            return response()->json(['message' => 'No tiene permiso para validar prospectos.'], 403);
        }

        $validated = $request->validate([
            'accion' => ['required', Rule::in(['aprobar', 'observar', 'rechazar'])],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $prospect = $this->prospectService->validateProspect(
                $prospect,
                $request->user(),
                $validated['accion'],
                $validated['motivo'] ?? null
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $labels = [
            'aprobar'  => 'en registro',
            'observar' => 'observado',
            'rechazar' => 'rechazado',
        ];

        return response()->json([
            'success' => true,
            'message' => 'Prospecto ' . ($labels[$validated['accion']] ?? 'actualizado') . ' correctamente.',
            'data'    => $this->prospectService->format($prospect),
        ]);
    }

    public function destroy(Request $request, Prospect $prospect): JsonResponse
    {
        if (! $this->prospectService->canAccess($prospect, $request->user())) {
            return response()->json(['message' => 'Prospecto no encontrado.'], 404);
        }

        try {
            $this->prospectService->deleteProspect($prospect, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Prospecto eliminado correctamente.',
        ]);
    }

    public function destroyBulk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $deleted = [];
        $failed = [];

        foreach ($validated['ids'] as $id) {
            $prospect = Prospect::query()->find($id);

            if (! $prospect) {
                $failed[] = ['id' => $id, 'message' => 'Prospecto no encontrado.'];
                continue;
            }

            if (! $this->prospectService->canAccess($prospect, $request->user())) {
                $failed[] = ['id' => $id, 'message' => 'Prospecto no encontrado.'];
                continue;
            }

            try {
                $this->prospectService->deleteProspect($prospect, $request->user());
                $deleted[] = $id;
            } catch (RuntimeException $e) {
                $failed[] = ['id' => $id, 'message' => $e->getMessage()];
            }
        }

        if ($deleted === [] && $failed !== []) {
            return response()->json([
                'success' => false,
                'message' => 'No se pudo eliminar ningún prospecto.',
                'deleted' => $deleted,
                'failed'  => $failed,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $failed === []
                ? 'Prospecto(s) eliminado(s) correctamente.'
                : 'Algunos prospectos no pudieron eliminarse.',
            'deleted' => $deleted,
            'failed'  => $failed,
        ]);
    }

}
