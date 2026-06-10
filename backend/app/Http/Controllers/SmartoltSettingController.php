<?php

namespace App\Http\Controllers;

use App\Services\SmartoltService;
use App\Services\SmartoltSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SmartoltSettingController extends Controller
{
    public function __construct(
        private readonly SmartoltSettingsService $settingsService,
        private readonly SmartoltService $smartoltService,
    ) {}

    public function show(): JsonResponse
    {
        $setting = $this->settingsService->get();

        return response()->json([
            'data' => $this->settingsService->formatForAdmin($setting),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'api_key'                 => ['sometimes', 'nullable', 'string', 'max:2000'],
            'base_url'                => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_enabled'              => ['sometimes', 'boolean'],
            'test_endpoint'           => ['sometimes', 'nullable', 'string', 'max:80'],
            'authorization_presets'   => ['sometimes', 'array'],
            'authorization_presets.*.id'       => ['required_with:authorization_presets', 'string', 'max:120'],
            'authorization_presets.*.name'     => ['required_with:authorization_presets', 'string', 'max:255'],
            'authorization_presets.*.olt_id'   => ['required_with:authorization_presets', 'string', 'max:40'],
            'authorization_presets.*.vlan'     => ['required_with:authorization_presets'],
            'authorization_presets.*.zone'     => ['required_with:authorization_presets', 'string', 'max:120'],
            'authorization_presets.*.onu_mode' => ['required_with:authorization_presets', 'string', 'max:40'],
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
            'message' => 'Configuración SmartOLT guardada correctamente.',
            'data'    => $this->settingsService->formatForAdmin($setting),
        ]);
    }

    public function testConnection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'test_endpoint' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);

        $result = $this->smartoltService->testConnection(
            testEndpointKey: $validated['test_endpoint'] ?? null,
        );

        return response()->json($result, $result['success'] ? 200 : 422);
    }
}
