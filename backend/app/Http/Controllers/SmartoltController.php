<?php

namespace App\Http\Controllers;

use App\Services\SmartoltPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class SmartoltController extends Controller
{
    public function __construct(
        private readonly SmartoltPortalService $portal,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        return $this->respond(fn () => $this->portal->getDashboard($request->boolean('refresh')));
    }

    public function summary(Request $request): JsonResponse
    {
        return $this->respond(fn () => $this->portal->getSummary($request->boolean('refresh')));
    }

    public function configuredOnus(Request $request): JsonResponse
    {
        return $this->respond(fn () => $this->portal->getConfiguredOnus($request->boolean('refresh')));
    }

    public function pendingOnus(Request $request): JsonResponse
    {
        $force = $request->boolean('force') || $request->boolean('refresh');

        return $this->respond(fn () => $this->portal->getPendingOnus($force));
    }

    public function unauthorizedOnus(Request $request): JsonResponse
    {
        $force = $request->boolean('force') || $request->boolean('refresh');

        return $this->respond(fn () => $this->portal->getUnauthorizedOnus($force));
    }

    public function authorizationPresets(): JsonResponse
    {
        return $this->respond(fn () => $this->portal->getAuthorizationPresets());
    }

    public function authorizePendingOnu(Request $request, string $sn): JsonResponse
    {
        $validated = $request->validate([
            'authorization_preset_id' => ['required', 'string', 'max:120'],
            'name'                    => ['required', 'string', 'max:255'],
            'address_or_comment'      => ['sometimes', 'nullable', 'string', 'max:500'],
            'external_id'             => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        try {
            $result = $this->portal->authorizePendingOnu($sn, $validated);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    /**
     * @param  callable(): array<string, mixed>  $callback
     */
    private function respond(callable $callback): JsonResponse
    {
        try {
            $data = $callback();
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $data]);
    }
}
