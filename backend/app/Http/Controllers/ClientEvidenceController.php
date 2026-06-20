<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientEvidence;
use App\Models\Prospect;
use App\Services\ClientActivityLogService;
use App\Services\ClientEvidenceImageService;
use App\Services\InstallationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ClientEvidenceController extends Controller
{
    public function __construct(
        private readonly ClientEvidenceImageService $imageService,
        private readonly InstallationService $installations,
        private readonly ClientActivityLogService $activityLog,
    ) {}

    public function indexGlobal(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search'    => ['nullable', 'string', 'max:120'],
            'type'      => ['nullable', Rule::in(ClientEvidence::TYPES)],
            'origin'    => ['nullable', Rule::in(ClientEvidence::ORIGINS)],
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date'],
            'page'      => ['nullable', 'integer', 'min:1'],
            'per_page'  => ['nullable', 'integer', 'min:6', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 24);

        $query = ClientEvidence::query()
            ->with([
                'creator:id,name',
                'client:id,dni,nombres,apellidos',
            ])
            ->orderByDesc('created_at');

        if (! empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (! empty($validated['origin'])) {
            $query->where('origin', $validated['origin']);
        }

        if (! empty($validated['date_from'])) {
            $query->whereDate('created_at', '>=', $validated['date_from']);
        }

        if (! empty($validated['date_to'])) {
            $query->whereDate('created_at', '<=', $validated['date_to']);
        }

        if (! empty($validated['search'])) {
            $q = '%' . trim($validated['search']) . '%';
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'ilike', $q)
                    ->orWhere('description', 'ilike', $q)
                    ->orWhereHas('client', function ($c) use ($q) {
                        $c->where('nombres', 'ilike', $q)
                            ->orWhere('apellidos', 'ilike', $q)
                            ->orWhere('dni', 'ilike', $q);
                    });
            });
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(function (ClientEvidence $e) {
                $item = $this->formatEvidence($e);
                $client = $e->client;
                $item['client_codigo'] = $client ? 'CLI-' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT) : null;
                $item['client_nombre'] = $client?->nombre_completo;
                $item['client_documento'] = $client?->dni;

                return $item;
            })->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function capabilities(): JsonResponse
    {
        return response()->json([
            'data' => [
                'gd'        => extension_loaded('gd'),
                'imagick'   => extension_loaded('imagick'),
                'available' => ClientEvidenceImageService::canProcessImages(),
            ],
        ]);
    }

    public function index(Request $request, Client $client): JsonResponse
    {
        try {
            $this->installations->assertCanAccessClient($client, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        $items = ClientEvidence::query()
            ->where('client_id', $client->id)
            ->with('creator:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ClientEvidence $e) => $this->formatEvidence($e));

        $prospect = Prospect::query()
            ->where('client_id', $client->id)
            ->with('registeredBy:id,name')
            ->orderByDesc('id')
            ->first();

        $installation = $client->installations()
            ->with(['tecnico:id,name', 'finalizedBy:id,name'])
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'data' => $items,
            'sales_context' => $prospect ? [
                'prospect_id'          => $prospect->id,
                'registered_by_name'   => $prospect->registeredBy?->name,
                'created_at'           => $prospect->created_at?->format('d/m/Y H:i'),
                'latitud'              => $prospect->latitud,
                'longitud'             => $prospect->longitud,
                'direccion'            => $prospect->direccion,
                'referencia'           => $prospect->referencia,
                'zona'                 => $prospect->zona,
            ] : null,
            'installation_context' => $installation ? [
                'id'                   => $installation->id,
                'estado'               => $installation->estado,
                'tecnico_name'         => $installation->tecnico?->name,
                'finalized_by_name'    => $installation->finalizedBy?->name,
                'latitud_instalacion'  => $installation->latitud_instalacion,
                'longitud_instalacion' => $installation->longitud_instalacion,
                'finalized_at'         => $installation->finalized_at?->format('d/m/Y H:i'),
                'instalado_at'         => $installation->instalado_at?->format('d/m/Y H:i'),
            ] : null,
        ]);
    }

    public function store(Request $request, Client $client): JsonResponse
    {
        try {
            $this->installations->assertCanAccessClient($client, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        $validated = $request->validate([
            'image'       => ['required', 'file', 'max:8192'],
            'type'        => ['required', Rule::in(ClientEvidence::TYPES)],
            'title'       => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'origin'      => ['required', Rule::in(ClientEvidence::ORIGINS)],
        ]);

        if (! ClientEvidenceImageService::canProcessImages()) {
            return response()->json([
                'success' => false,
                'message' => 'No se pudo procesar la imagen porque el servidor no tiene GD/Imagick habilitado.',
            ], 422);
        }

        try {
            $processed = $this->imageService->processAndStore($request->file('image'), $client);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $type = $validated['type'];
        $title = $validated['title'] ?? ClientEvidence::typeLabel($type);

        $evidence = ClientEvidence::create([
            'client_id'      => $client->id,
            'type'           => $type,
            'title'          => $title,
            'description'    => $validated['description'] ?? null,
            'file_url'       => $this->imageService->publicUrl($processed['main_path']),
            'thumbnail_url'  => $this->imageService->publicUrl($processed['thumb_path']),
            'file_name'      => $processed['file_name'],
            'mime_type'      => $processed['mime_type'],
            'size_bytes'     => $processed['size_bytes'],
            'width'          => $processed['width'],
            'height'         => $processed['height'],
            'origin'         => $validated['origin'],
            'created_by_id'  => $request->user()?->id,
        ]);

        $evidence->load('creator:id,name');

        $this->activityLog->record(
            $client,
            'evidencia_subida',
            $request->user(),
            'ok',
            $evidence->title,
            ['evidence_id' => $evidence->id, 'type' => $evidence->type],
        );

        return response()->json([
            'success' => true,
            'message' => 'Evidencia guardada correctamente.',
            'data'    => $this->formatEvidence($evidence),
        ], 201);
    }

    public function destroy(Request $request, Client $client, ClientEvidence $evidence): JsonResponse
    {
        if ($evidence->client_id !== $client->id) {
            return response()->json(['message' => 'Evidencia no encontrada.'], 404);
        }

        $title = $evidence->title;
        $this->imageService->deleteFiles($evidence);
        $evidence->delete();

        $this->activityLog->record(
            $client,
            'evidencia_eliminada',
            $request->user(),
            'ok',
            $title,
        );

        return response()->json([
            'success' => true,
            'message' => 'Evidencia eliminada.',
        ]);
    }

    private function formatEvidence(ClientEvidence $evidence): array
    {
        return [
            'id'             => $evidence->id,
            'client_id'      => $evidence->client_id,
            'type'           => $evidence->type,
            'type_label'     => ClientEvidence::typeLabel($evidence->type),
            'title'          => $evidence->title,
            'description'    => $evidence->description,
            'file_url'       => $evidence->file_url,
            'thumbnail_url'  => $evidence->thumbnail_url,
            'file_name'      => $evidence->file_name,
            'mime_type'      => $evidence->mime_type,
            'size_bytes'     => $evidence->size_bytes,
            'width'          => $evidence->width,
            'height'         => $evidence->height,
            'origin'         => $evidence->origin,
            'origin_label'   => ClientEvidence::originLabel($evidence->origin),
            'created_by'     => $evidence->creator?->name,
            'created_at'     => $evidence->created_at?->format('d/m/Y H:i'),
            'created_at_iso' => $evidence->created_at?->toIso8601String(),
        ];
    }
}
