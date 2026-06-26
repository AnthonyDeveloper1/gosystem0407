<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use App\Support\InstallationPresenter;
use App\Support\OnuSerialNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;
use RuntimeException;

class InstallationSmartoltService
{
    public function __construct(
        private readonly SmartoltPortalService $smartoltPortal,
        private readonly InstallationService $installations,
        private readonly PonNetworkAssignmentService $networkAssignment,
        private readonly SmartoltOnuProvisioningService $provisioning,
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

        $onu = $this->smartoltPortal->findOnuBySnForInstall($sn, true);
        if ($onu === null) {
            throw new RuntimeException(
                "La ONU {$sn} no está pendiente ni autorizada en SmartOLT. Verifique el SN o autorícela en el portal SmartOLT."
            );
        }

        $canonicalSn = strtoupper(trim((string) ($onu['sn'] ?? $sn)));
        if ($canonicalSn === '') {
            $canonicalSn = OnuSerialNormalizer::primary($sn);
        }

        $stillPending = $this->smartoltPortal->findPendingOnuBySn($canonicalSn, true) !== null;
        $alreadyAuthorized = ! $stillPending && ($onu['already_authorized'] ?? false) === true;
        $authorizedAt = $alreadyAuthorized ? $this->resolveAuthorizationTimestamp($onu) : null;

        $installation->update([
            'smartolt_sn'          => $canonicalSn,
            'smartolt_onu_external_id' => preg_replace('/[^A-Za-z0-9]/', '', $canonicalSn),
            'smartolt_olt_id'      => (string) ($input['olt_id'] ?? $onu['olt_id'] ?? ''),
            'smartolt_olt_name'    => $input['olt_name'] ?? $onu['olt'] ?? null,
            'smartolt_board'       => (string) ($input['board'] ?? $onu['board'] ?? ''),
            'smartolt_port'        => (string) ($input['port'] ?? $onu['port'] ?? ''),
            'smartolt_pon_type'    => strtolower((string) ($input['pon_type'] ?? $onu['pon_type'] ?? 'gpon')),
            'smartolt_onu_type'    => $input['onu_type'] ?? $onu['onu_type'] ?? null,
            'smartolt_status'      => $alreadyAuthorized ? 'authorized' : 'pendiente',
            'smartolt_authorized_at' => $authorizedAt,
            'smartolt_authorization_response' => $alreadyAuthorized ? [
                'message'  => 'ONU ya autorizada en SmartOLT. Sincronizada desde GO Systems.',
                'source'   => $onu['lookup_source'] ?? 'configured',
                'synced_at'=> now()->toIso8601String(),
            ] : null,
        ]);

        $fresh = $installation->fresh();
        $assignment = $this->networkAssignment->assignFromInstallation($fresh);

        $skipSideEffects = (bool) ($input['skip_side_effects'] ?? false);
        if ($alreadyAuthorized && ! $skipSideEffects) {
            $fresh = $this->maybeAutoRegisterMikrotik($fresh);
        }

        $message = $alreadyAuthorized
            ? 'ONU ya autorizada en SmartOLT. Vinculada y sincronizada en la instalación.'
            : 'ONU vinculada a la instalación.';
        if (! ($assignment['success'] ?? false)) {
            $message .= ' ' . ($assignment['message'] ?? 'Pendiente de asignación de red.');
        } else {
            $message .= ' ' . ($assignment['message'] ?? 'Red asignada automáticamente.');
        }

        return $this->formatResponse($fresh, $message, $assignment);
    }

    /**
     * Reintenta la asignación de red según mapeo PON (sin cambiar la ONU vinculada).
     *
     * @return array<string, mixed>
     */
    public function retryNetworkAssignment(Installation $installation): array
    {
        $this->assertInstallationAllowsSmartolt($installation);

        if (trim((string) ($installation->smartolt_sn ?? '')) === '') {
            throw new RuntimeException('La instalación no tiene una ONU SmartOLT vinculada.');
        }

        $assignment = $this->networkAssignment->assignFromInstallation($installation->fresh());

        $message = ($assignment['success'] ?? false)
            ? ($assignment['message'] ?? 'Red asignada automáticamente.')
            : ($assignment['message'] ?? 'No se pudo asignar la red.');

        return $this->formatResponse($installation->fresh(), $message, $assignment);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function authorizeOnu(Installation $installation, array $input): array
    {
        $this->assertInstallationAllowsSmartolt($installation);
        $skipSideEffects = (bool) ($input['skip_side_effects'] ?? false);

        $sn = strtoupper(trim((string) ($installation->smartolt_sn ?? '')));
        if ($sn === '') {
            throw new RuntimeException('La instalación no tiene una ONU SmartOLT vinculada.');
        }

        $pending = $this->smartoltPortal->findPendingOnuBySn($sn, true);

        if ($pending !== null) {
            if ($installation->smartolt_authorized_at !== null) {
                $installation->update([
                    'smartolt_status'                 => 'pendiente',
                    'smartolt_authorized_at'          => null,
                    'smartolt_authorization_response' => null,
                ]);
                $installation = $installation->fresh();
            }

            return $this->performPendingOnuAuthorization($installation, $sn, $input, $skipSideEffects);
        }

        if ($installation->smartolt_authorized_at !== null) {
            throw new RuntimeException('La ONU ya fue autorizada en SmartOLT para esta instalación.');
        }

        $configured = $this->smartoltPortal->findConfiguredOnuBySn($sn, true);
        if ($configured !== null) {
            $installation->update([
                'smartolt_status'                 => 'authorized',
                'smartolt_authorized_at'          => $this->resolveAuthorizationTimestamp($configured),
                'smartolt_onu_external_id'         => preg_replace('/[^A-Za-z0-9]/', '', $sn),
                'smartolt_authorization_response' => [
                    'message'  => 'ONU ya autorizada en SmartOLT. Estado sincronizado sin nueva autorización.',
                    'source'   => 'configured',
                    'synced_at'=> now()->toIso8601String(),
                ],
            ]);

            $fresh = $skipSideEffects
                ? $installation->fresh()
                : $this->maybeAutoRegisterMikrotik($installation->fresh());

            return [
                'success' => true,
                'message' => 'ONU ya estaba autorizada en SmartOLT. Estado sincronizado en la instalación.',
                'data'    => $this->formatResponseData($this->maybeAutoProvision($fresh)),
            ];
        }

        throw new RuntimeException("La ONU {$sn} no está pendiente ni autorizada en SmartOLT.");
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function performPendingOnuAuthorization(
        Installation $installation,
        string $sn,
        array $input,
        bool $skipSideEffects = false,
    ): array {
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
            'smartolt_onu_external_id'         => preg_replace('/[^A-Za-z0-9]/', '', (string) ($authorizeInput['external_id'] ?? $sn)),
            'smartolt_authorization_response'  => [
                'message'     => $result['message'] ?? null,
                'preset_id'   => $result['data']['preset_id'] ?? null,
                'response'    => $responseSummary,
                'diagnostics' => $result['data']['diagnostics'] ?? null,
                'source'      => 'authorize_onu_api',
            ],
        ]);

        Cache::forget('smartolt.portal.pending_onus.v1');

        $installation = $skipSideEffects
            ? $installation->fresh()
            : $this->maybeAutoRegisterMikrotik($installation->fresh());

        if (! $skipSideEffects) {
            $config = app(SmartoltSettingsService::class)->getProvisioningConfig();

            if ($config['auto_provision_after_authorize'] ?? false) {
                try {
                    $this->provisioning->provisionInstallation($installation, null, false);
                } catch (\Throwable) {
                    // El estado queda registrado en smartolt_provisioning_response.
                }
            }
        }

        $message = $result['message'] ?? 'ONU autorizada correctamente en SmartOLT.';
        $fresh = $installation->fresh();
        $provisionPayload = app(SmartoltOnuProvisioningService::class)->provisioningPayload($fresh);
        if (($provisionPayload['tr069_status'] ?? null) === SmartoltOnuProvisioningService::STATUS_ERROR) {
            $message .= ' Aprovisionamiento TR069/PPPoE completado con errores.';
        } elseif (($provisionPayload['tr069_status'] ?? null) === SmartoltOnuProvisioningService::STATUS_OK) {
            $message .= ' Aprovisionamiento TR069/PPPoE completado.';
        }

        return [
            'success' => true,
            'message' => trim($message),
            'data'    => $this->formatResponseData($fresh),
        ];
    }

    private function maybeAutoRegisterMikrotik(Installation $installation): Installation
    {
        $config = app(SmartoltSettingsService::class)->getProvisioningConfig();
        if (! ($config['auto_mikrotik_after_link'] ?? true)) {
            return $installation;
        }

        try {
            $this->provisioning->provisionMikrotikRb($installation, null);
        } catch (\Throwable) {
            // El estado queda en smartolt_provisioning_response si aplica.
        }

        return $installation->fresh();
    }

    private function maybeAutoProvision(Installation $installation): Installation
    {
        $config = app(SmartoltSettingsService::class)->getProvisioningConfig();
        if (! ($config['auto_provision_after_authorize'] ?? false)) {
            return $installation;
        }

        try {
            $this->provisioning->provisionInstallation($installation, null, false);
        } catch (\Throwable) {
            // El estado queda registrado en smartolt_provisioning_response.
        }

        return $installation->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function provisionPppoe(Installation $installation, User $user): array
    {
        $this->installations->assertCanAccessInstallation($installation, $user);
        $this->assertInstallationAllowsSmartolt($installation);

        $result = $this->provisioning->provisionInstallation($installation->fresh(), $user, true);

        return [
            'success' => $result['success'] ?? false,
            'message' => $result['message'] ?? 'Aprovisionamiento completado.',
            'data'    => $this->formatResponseData($installation->fresh()),
        ];
    }

    /**
     * Registra usuario y contraseña PPPoE del cliente en el MikroTik RB asignado (sin SmartOLT).
     *
     * @return array<string, mixed>
     */
    public function registerMikrotikPppoe(Installation $installation, User $user): array
    {
        $this->installations->assertCanAccessInstallation($installation, $user);
        $this->assertInstallationAllowsSmartolt($installation);

        $result = $this->provisioning->provisionMikrotikRb($installation->fresh(), $user);

        return [
            'success' => $result['success'] ?? false,
            'message' => $result['message'] ?? 'Registro PPPoE en MikroTik completado.',
            'data'    => $this->formatResponseData($installation->fresh()),
        ];
    }

    private function assertInstallationAllowsSmartolt(Installation $installation): void
    {
        if ($installation->estado === 'completado') {
            throw new RuntimeException('La instalación ya está completada. No se puede modificar SmartOLT.');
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
            'provisioning' => app(SmartoltOnuProvisioningService::class)->provisioningPayload($installation),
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

    /**
     * @param  array<string, mixed>  $onu
     */
    private function resolveAuthorizationTimestamp(array $onu): Carbon
    {
        $raw = $onu['authorization_date'] ?? null;

        if ($raw !== null && $raw !== '') {
            try {
                return Carbon::parse((string) $raw);
            } catch (\Throwable) {
                // fallback below
            }
        }

        return now();
    }
}
