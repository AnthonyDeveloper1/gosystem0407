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

    public function configuredOnuDetail(Request $request, string $externalId): JsonResponse
    {
        return $this->respond(fn () => $this->portal->getConfiguredOnuDetail(
            $externalId,
            $request->boolean('refresh'),
        ));
    }

    public function configuredOnuTr069Admin(Request $request, string $externalId): JsonResponse
    {
        $validated = $request->validate([
            'tr069_profile'           => ['required', 'string', 'max:120'],
            'mgmt_ip_mode'            => ['required', 'string', 'in:inactive,static,dhcp'],
            'mgmt_vlan_id'            => ['nullable', 'string', 'max:10'],
            'allow_remote_wan'        => ['sometimes', 'boolean'],
            'enable_tr069'            => ['sometimes', 'boolean'],
            'mgmt_ip_address'         => ['nullable', 'string', 'max:45'],
            'mgmt_ip_subnet_mask'     => ['nullable', 'string', 'max:45'],
            'mgmt_ip_default_gateway' => ['nullable', 'string', 'max:45'],
            'mgmt_ip_dns1'            => ['nullable', 'string', 'max:45'],
            'mgmt_ip_dns2'            => ['nullable', 'string', 'max:45'],
        ]);

        return $this->respondAction(fn () => $this->portal->updateConfiguredOnuTr069Admin($externalId, $validated));
    }

    public function configuredOnuGraph(Request $request, string $externalId): JsonResponse
    {
        $validated = $request->validate([
            'kind'   => ['sometimes', 'string', 'in:traffic,signal'],
            'period' => ['sometimes', 'string', 'in:hourly,daily,weekly,monthly,yearly'],
        ]);

        return $this->respond(fn () => $this->portal->getConfiguredOnuGraph(
            $externalId,
            (string) ($validated['kind'] ?? 'traffic'),
            (string) ($validated['period'] ?? 'hourly'),
        ));
    }

    public function configuredOnuTr069Config(string $externalId): JsonResponse
    {
        return $this->respond(fn () => $this->portal->getConfiguredOnuTr069Config($externalId));
    }

    public function configuredOnuWifi(Request $request, string $externalId): JsonResponse
    {
        $validated = $request->validate([
            'wifi_port'             => ['required', 'string', 'max:40'],
            'ssid'                  => ['required', 'string', 'max:64'],
            'password'              => ['required', 'string', 'min:8', 'max:64'],
            'authentication_mode'   => ['sometimes', 'nullable', 'string', 'max:40'],
            'vlan'                  => ['sometimes', 'nullable', 'string', 'max:10'],
            'dhcp'                  => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        return $this->respondAction(fn () => $this->portal->updateConfiguredOnuWifi($externalId, $validated));
    }

    public function configuredOnuPppoe(Request $request, string $externalId): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'max:120'],
        ]);

        return $this->respondAction(fn () => $this->portal->updateConfiguredOnuPppoe($externalId, $validated));
    }

    public function configuredOnuReboot(string $externalId): JsonResponse
    {
        return $this->respondAction(fn () => $this->portal->rebootConfiguredOnu($externalId));
    }

    public function configuredOnuResync(string $externalId): JsonResponse
    {
        return $this->respondAction(fn () => $this->portal->resyncConfiguredOnu($externalId));
    }

    public function configuredOnuDisable(string $externalId): JsonResponse
    {
        return $this->respondAction(fn () => $this->portal->disableConfiguredOnu($externalId));
    }

    public function configuredOnuEnable(string $externalId): JsonResponse
    {
        return $this->respondAction(fn () => $this->portal->enableConfiguredOnu($externalId));
    }

    public function configuredOnuDelete(string $externalId): JsonResponse
    {
        return $this->respondAction(fn () => $this->portal->deleteConfiguredOnu($externalId));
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

    /**
     * @param  callable(): array<string, mixed>  $callback
     */
    private function respondAction(callable $callback): JsonResponse
    {
        try {
            $result = $callback();
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $success = (bool) ($result['success'] ?? true);

        return response()->json($result, $success ? 200 : 422);
    }
}
