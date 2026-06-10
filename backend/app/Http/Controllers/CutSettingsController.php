<?php

namespace App\Http\Controllers;

use App\Services\CutSettingsService;
use App\Services\MikrotikCutScriptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CutSettingsController extends Controller
{
    public function __construct(
        private readonly CutSettingsService $settingsService,
        private readonly MikrotikCutScriptService $scriptService,
    ) {}

    public function show(): JsonResponse
    {
        $setting = $this->settingsService->get();

        return response()->json(['data' => $this->settingsService->format($setting)]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre_empresa'         => ['sometimes', 'string', 'max:120'],
            'codigo_empresa'         => ['sometimes', 'string', 'max:60'],
            'address_list_morosos'   => ['sometimes', 'string', 'max:100'],
            'modo_corte'             => ['sometimes', 'in:bloquear_navegacion,solo_marcar,redirigir_portal'],
            'interfaz_lan'           => ['nullable', 'string', 'max:80'],
            'comentario_script'      => ['nullable', 'string', 'max:500'],
            'corte_automatico'       => ['sometimes', 'boolean'],
            'cantidad_por_lote'      => ['sometimes', 'integer', 'min:1', 'max:500'],
            'minutos_entre_lotes'    => ['sometimes', 'integer', 'min:1', 'max:1440'],
        ]);

        $setting = $this->settingsService->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Configuración de corte guardada.',
            'data'    => $this->settingsService->format($setting),
        ]);
    }

    public function generateScript(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre_empresa'       => ['nullable', 'string', 'max:120'],
            'codigo_empresa'       => ['nullable', 'string', 'max:60'],
            'address_list_morosos' => ['nullable', 'string', 'max:100'],
            'modo_corte'           => ['nullable', 'in:bloquear_navegacion,solo_marcar,redirigir_portal'],
            'interfaz_lan'         => ['nullable', 'string', 'max:80'],
            'comentario'           => ['nullable', 'string', 'max:500'],
        ]);

        $defaults = $this->settingsService->format($this->settingsService->get());
        $payload = array_merge($defaults, array_filter($validated, fn ($v) => $v !== null && $v !== ''));

        if (! empty($defaults['comentario_script']) && empty($payload['comentario'])) {
            $payload['comentario'] = $defaults['comentario_script'];
        }

        $result = $this->scriptService->generate($payload);

        return response()->json(['data' => $result]);
    }

    public function testCommands(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ip'                   => ['required', 'string', 'max:45'],
            'address_list_morosos' => ['nullable', 'string', 'max:100'],
        ]);

        $list = $validated['address_list_morosos']
            ?? $this->settingsService->addressListName();

        try {
            $commands = $this->scriptService->testCommands($list, $validated['ip']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $commands]);
    }
}
