<?php

namespace App\Http\Controllers;

use App\Services\CrmWhatsappService;
use App\Services\CrmWhatsappSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CrmWhatsappSettingsController extends Controller
{
    public function __construct(
        private readonly CrmWhatsappSettingsService $settingsService,
        private readonly CrmWhatsappService $whatsappService,
    ) {}

    public function show(): JsonResponse
    {
        $setting = $this->settingsService->get();

        return response()->json([
            'data' => $this->settingsService->formatForAdmin($setting),
        ]);
    }

    public function status(): JsonResponse
    {
        $setting = $this->settingsService->get();

        return response()->json([
            'data' => $this->settingsService->formatStatus($setting),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'activo'           => ['sometimes', 'boolean'],
            'nombre_proveedor' => ['sometimes', 'nullable', 'string', 'max:120'],
            'base_url'         => ['sometimes', 'nullable', 'string', 'max:500', 'url'],
            'api_token'        => ['sometimes', 'nullable', 'string', 'max:2000'],
            'modo_prueba'      => ['sometimes', 'boolean'],
            'telefono_prueba'  => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);

        try {
            $setting = $this->settingsService->update($validated);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Configuración CRM WhatsApp guardada correctamente.',
            'data'    => $this->settingsService->formatForAdmin($setting),
        ]);
    }

    public function test(): JsonResponse
    {
        $result = $this->whatsappService->sendTestConnection();

        $status = $result['success'] ? 200 : 422;

        return response()->json($result, $status);
    }
}
