<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContract;
use App\Services\ClientActivityLogService;
use App\Services\ClientContractFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class ClientContractController extends Controller
{
    public function __construct(
        private readonly ClientContractFileService $files,
        private readonly ClientActivityLogService $activityLog,
    ) {}

    public function indexGlobal(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'estado' => ['nullable', Rule::in(ClientContract::STATES)],
            'tipo'   => ['nullable', Rule::in(ClientContract::TYPES)],
            'page'   => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 24);

        $query = ClientContract::query()
            ->with([
                'client:id,dni,nombres,apellidos',
                'creator:id,name',
            ])
            ->orderByDesc('created_at');

        if (! empty($validated['estado'])) {
            $query->where('estado', $validated['estado']);
        }

        if (! empty($validated['tipo'])) {
            $query->where('tipo', $validated['tipo']);
        }

        if (! empty($validated['search'])) {
            $q = '%' . trim($validated['search']) . '%';
            $query->where(function ($sub) use ($q) {
                $sub->where('titulo', 'ilike', $q)
                    ->orWhere('numero_contrato', 'ilike', $q)
                    ->orWhereHas('client', function ($c) use ($q) {
                        $c->where('nombres', 'ilike', $q)
                            ->orWhere('apellidos', 'ilike', $q)
                            ->orWhere('dni', 'ilike', $q);
                    });
            });
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (ClientContract $c) => $this->format($c))->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function index(Client $client): JsonResponse
    {
        $items = ClientContract::query()
            ->where('client_id', $client->id)
            ->with('creator:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ClientContract $c) => $this->format($c));

        return response()->json(['data' => $items]);
    }

    public function store(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'file'             => ['required', 'file', 'max:10240'],
            'tipo'             => ['required', Rule::in(ClientContract::TYPES)],
            'titulo'           => ['nullable', 'string', 'max:150'],
            'numero_contrato'  => ['nullable', 'string', 'max:80'],
            'estado'           => ['nullable', Rule::in(ClientContract::STATES)],
            'fecha_inicio'     => ['nullable', 'date'],
            'fecha_fin'        => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'firmado_at'       => ['nullable', 'date'],
        ]);

        try {
            $stored = $this->files->store($request->file('file'), $client);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $contract = ClientContract::create([
            'client_id'        => $client->id,
            'tipo'             => $validated['tipo'],
            'titulo'           => $validated['titulo'] ?? ClientContract::typeLabel($validated['tipo']),
            'numero_contrato'  => $validated['numero_contrato'] ?? null,
            'file_url'         => $stored['file_url'],
            'file_name'        => $stored['file_name'],
            'mime_type'        => $stored['mime_type'],
            'size_bytes'       => $stored['size_bytes'],
            'estado'           => $validated['estado'] ?? 'vigente',
            'fecha_inicio'     => $validated['fecha_inicio'] ?? null,
            'fecha_fin'        => $validated['fecha_fin'] ?? null,
            'firmado_at'       => isset($validated['firmado_at']) ? $validated['firmado_at'] : null,
            'created_by_id'    => $request->user()?->id,
        ]);

        $contract->load('creator:id,name');

        $this->activityLog->record(
            $client,
            'contrato_subido',
            $request->user(),
            'ok',
            $contract->titulo,
            ['contract_id' => $contract->id, 'tipo' => $contract->tipo],
        );

        return response()->json([
            'success' => true,
            'message' => 'Documento guardado correctamente.',
            'data'    => $this->format($contract),
        ], 201);
    }

    public function update(Request $request, Client $client, ClientContract $contract): JsonResponse
    {
        if ($contract->client_id !== $client->id) {
            return response()->json(['message' => 'Documento no encontrado.'], 404);
        }

        $validated = $request->validate([
            'titulo'          => ['sometimes', 'string', 'max:150'],
            'numero_contrato' => ['nullable', 'string', 'max:80'],
            'estado'          => ['sometimes', Rule::in(ClientContract::STATES)],
            'fecha_inicio'    => ['nullable', 'date'],
            'fecha_fin'       => ['nullable', 'date'],
            'firmado_at'      => ['nullable', 'date'],
        ]);

        $contract->update($validated);
        $contract->load('creator:id,name');

        return response()->json([
            'success' => true,
            'message' => 'Documento actualizado.',
            'data'    => $this->format($contract),
        ]);
    }

    public function destroy(Request $request, Client $client, ClientContract $contract): JsonResponse
    {
        if ($contract->client_id !== $client->id) {
            return response()->json(['message' => 'Documento no encontrado.'], 404);
        }

        $title = $contract->titulo;
        $this->files->deleteFiles($contract);
        $contract->delete();

        $this->activityLog->record(
            $client,
            'contrato_eliminado',
            $request->user(),
            'ok',
            $title,
        );

        return response()->json([
            'success' => true,
            'message' => 'Documento eliminado.',
        ]);
    }

    private function format(ClientContract $contract): array
    {
        $client = $contract->relationLoaded('client') ? $contract->client : null;

        return [
            'id'               => $contract->id,
            'client_id'        => $contract->client_id,
            'client_codigo'    => $client ? 'CLI-' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT) : null,
            'client_nombre'    => $client?->nombre_completo,
            'client_documento' => $client?->dni,
            'tipo'             => $contract->tipo,
            'tipo_label'       => ClientContract::typeLabel($contract->tipo),
            'titulo'           => $contract->titulo,
            'numero_contrato'  => $contract->numero_contrato,
            'file_url'         => $contract->file_url,
            'file_name'        => $contract->file_name,
            'mime_type'        => $contract->mime_type,
            'size_bytes'       => $contract->size_bytes,
            'estado'           => $contract->estado,
            'estado_label'     => ClientContract::stateLabel($contract->estado),
            'fecha_inicio'     => $contract->fecha_inicio?->format('d/m/Y'),
            'fecha_fin'        => $contract->fecha_fin?->format('d/m/Y'),
            'firmado_at'       => $contract->firmado_at?->format('d/m/Y H:i'),
            'created_by'       => $contract->creator?->name,
            'created_at'       => $contract->created_at?->format('d/m/Y H:i'),
            'created_at_iso'   => $contract->created_at?->toIso8601String(),
        ];
    }
}
