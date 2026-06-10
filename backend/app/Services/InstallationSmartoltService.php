<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use App\Support\InstallationPresenter;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class InstallationSmartoltService
{
    public function __construct(
        private readonly SmartoltPortalService $smartoltPortal,
        private readonly InstallationService $installations,
        private readonly PonNetworkAssignmentService $networkAssignment,
    ) {}

    public function assertCanAuthorizeOnu(Installation $installation, User $user): void
    {
        $this->installations->assertCanAccessInstallation($installation, $user);

        if (trim((string) ($installation->smartolt_sn ?? '')) === '') {
            throw new RuntimeException('La instalación no tiene una ONU SmartOLT vinculada.');
        }

        if ($installation->smartolt_authorized_at !== null) {
            throw new RuntimeException('La ONU ya fue autorizada en SmartOLT para esta instalación.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function pendingOnus(): array
    {
        return $this->smartoltPortal->getPendingOnus(true);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function linkOnu(Installation $installation, array $input): array
    {
        $this->assertInstallationAllowsSmartolt($installation);

        if ($installation->smartolt_authorized_at !== null) {
            throw new RuntimeException('La ONU ya fue autorizada en SmartOLT. No se puede cambiar la vinculación.');
        }

        $sn = strtoupper(trim((string) ($input['sn'] ?? '')));
        if ($sn === '') {
            throw new RuntimeException('Debe indicar el SN/MAC de la ONU.');
        }

        $pending = $this->smartoltPortal->findPendingOnuBySn($sn, true);
        if ($pending === null) {
            throw new RuntimeException("La ONU {$sn} no está pendiente de autorización en SmartOLT.");
        }

        $installation->update([
            'smartolt_sn'          => $sn,
            'smartolt_olt_id'      => (string) ($input['olt_id'] ?? $pending['olt_id'] ?? ''),
            'smartolt_olt_name'    => $input['olt_name'] ?? $pending['olt'] ?? null,
            'smartolt_board'       => (string) ($input['board'] ?? $pending['board'] ?? ''),
            'smartolt_port'        => (string) ($input['port'] ?? $pending['port'] ?? ''),
            'smartolt_pon_type'    => strtolower((string) ($input['pon_type'] ?? $pending['pon_type'] ?? 'gpon')),
            'smartolt_onu_type'    => $input['onu_type'] ?? $pending['onu_type'] ?? null,
            'smartolt_status'      => 'pendiente',
            'smartolt_authorized_at' => null,
            'smartolt_authorization_response' => null,
        ]);

        $fresh = $installation->fresh();
        $assignment = $this->networkAssignment->assignFromInstallation($fresh);

        $message = 'ONU vinculada a la instalación.';
        if (! ($assignment['success'] ?? false)) {
            $message .= ' ' . ($assignment['message'] ?? 'Pendiente de asignación de red.');
        } else {
            $message .= ' ' . ($assignment['message'] ?? 'Red asignada automáticamente.');
        }

        return $this->formatResponse($fresh, $message, $assignment);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function authorizeOnu(Installation $installation, array $input): array
    {
        $this->assertInstallationAllowsSmartolt($installation);

        $sn = strtoupper(trim((string) ($installation->smartolt_sn ?? '')));
        if ($sn === '') {
            throw new RuntimeException('La instalación no tiene una ONU SmartOLT vinculada.');
        }

        if ($installation->smartolt_authorized_at !== null) {
            throw new RuntimeException('La ONU ya fue autorizada en SmartOLT para esta instalación.');
        }

        $installation->loadMissing('client:id,nombres,apellidos,direccion');

        $clientName = $this->resolveClientFullName($installation->client);
        $defaultName = $clientName !== '' ? $clientName : "ONU-{$sn}";

        $authorizeInput = [
            'authorization_preset_id' => $input['authorization_preset_id'],
            'name'                    => trim((string) ($input['name'] ?? '')) ?: $defaultName,
            'address_or_comment'      => $input['address_or_comment']
                ?? $installation->client?->direccion,
            'external_id'             => $input['external_id'] ?? $sn,
        ];

        $result = $this->smartoltPortal->authorizePendingOnu($sn, $authorizeInput);

        if (! ($result['success'] ?? false)) {
            return [
                'success' => false,
                'message' => $result['message'] ?? 'SmartOLT rechazó la autorización.',
                'data'    => array_merge($this->smartoltPayload($installation), [
                    'diagnostics' => $result['data']['diagnostics'] ?? null,
                ]),
            ];
        }

        $responseSummary = $result['data']['smartolt_response']
            ?? $result['data']['diagnostics']['response_summary']
            ?? null;

        $installation->update([
            'smartolt_status'                  => 'authorized',
            'smartolt_authorized_at'           => now(),
            'smartolt_authorization_response'  => [
                'message'   => $result['message'] ?? null,
                'preset_id' => $result['data']['preset_id'] ?? null,
                'response'  => $responseSummary,
                'diagnostics' => $result['data']['diagnostics'] ?? null,
            ],
        ]);

        Cache::forget('smartolt.portal.pending_onus.v1');

        return [
            'success' => true,
            'message' => $result['message'] ?? 'ONU autorizada correctamente en SmartOLT.',
            'data'    => $this->formatResponseData($installation->fresh()),
        ];
    }

    private function assertInstallationAllowsSmartolt(Installation $installation): void
    {
        if (in_array($installation->estado, ['finalizado', 'completado'], true)) {
            throw new RuntimeException('La instalación ya está finalizada. No se puede modificar SmartOLT.');
        }
    }

    private function resolveClientFullName(?Client $client): string
    {
        if ($client === null) {
            return '';
        }

        return trim(trim((string) ($client->nombres ?? '')) . ' ' . trim((string) ($client->apellidos ?? '')));
    }

    /**
     * @return array<string, mixed>
     */
    public function smartoltPayload(?Installation $installation): array
    {
        if (! $installation) {
            return [
                'linked'        => false,
                'authorized'    => false,
                'sn'            => null,
                'olt_id'        => null,
                'olt_name'      => null,
                'board'         => null,
                'port'          => null,
                'pon_type'      => null,
                'onu_type'      => null,
                'status'        => null,
                'authorized_at' => null,
            ];
        }

        return [
            'linked'        => ! empty($installation->smartolt_sn),
            'authorized'    => $installation->smartolt_authorized_at !== null,
            'sn'            => $installation->smartolt_sn,
            'olt_id'        => $installation->smartolt_olt_id,
            'olt_name'      => $installation->smartolt_olt_name,
            'board'         => $installation->smartolt_board,
            'port'          => $installation->smartolt_port,
            'pon_type'      => $installation->smartolt_pon_type,
            'onu_type'      => $installation->smartolt_onu_type,
            'status'        => $installation->smartolt_status,
            'authorized_at' => $installation->smartolt_authorized_at?->toIso8601String(),
            'authorization_response' => $installation->smartolt_authorization_response,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>|null  $assignment
     * @return array<string, mixed>
     */
    private function formatResponse(Installation $installation, string $message, ?array $assignment = null): array
    {
        return [
            'success' => true,
            'message' => $message,
            'data'    => $this->formatResponseData($installation, $assignment),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $assignment
     * @return array<string, mixed>
     */
    private function formatResponseData(Installation $installation, ?array $assignment = null): array
    {
        return [
            'installation_id'    => $installation->id,
            'client_id'          => $installation->client_id,
            'installation'       => InstallationPresenter::embed($installation),
            'smartolt'           => $this->smartoltPayload($installation),
            'network_assignment' => $assignment['data'] ?? $this->networkAssignment->payloadForInstallation($installation),
            'network_message'    => $assignment['message'] ?? null,
        ];
    }
}
