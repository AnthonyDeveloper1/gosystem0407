<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Services\InstallationService;
use App\Services\InstallationSmartoltService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class InstallationSmartoltController extends Controller
{
    public function __construct(
        private readonly InstallationSmartoltService $service,
        private readonly InstallationService $installations,
    ) {}

    public function pendingOnus(Request $request, Installation $installation): JsonResponse
    {
        try {
            $this->installations->assertCanAccessInstallation($installation, $request->user());
            $data = $this->service->pendingOnus();
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function linkOnu(Request $request, Installation $installation): JsonResponse
    {
        try {
            $this->installations->assertCanAccessInstallation($installation, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        $validated = $request->validate([
            'sn'        => ['required', 'string', 'max:64'],
            'olt_id'    => ['required', 'string', 'max:40'],
            'olt_name'  => ['nullable', 'string', 'max:120'],
            'board'     => ['nullable', 'string', 'max:20'],
            'port'      => ['nullable', 'string', 'max:20'],
            'pon_type'  => ['nullable', 'string', 'max:20'],
            'onu_type'  => ['nullable', 'string', 'max:120'],
            'raw'       => ['nullable', 'array'],
        ]);

        try {
            $result = $this->service->linkOnu($installation, $validated);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function authorizeOnu(Request $request, Installation $installation): JsonResponse
    {
        try {
            $this->service->assertCanAuthorizeOnu($installation, $request->user());
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $validated = $request->validate([
            'authorization_preset_id' => ['required', 'string', 'max:120'],
            'name'                    => ['sometimes', 'nullable', 'string', 'max:255'],
            'address_or_comment'      => ['sometimes', 'nullable', 'string', 'max:500'],
            'external_id'             => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        try {
            $result = $this->service->authorizeOnu($installation, $validated);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }
}
