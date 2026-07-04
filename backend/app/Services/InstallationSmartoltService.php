<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use App\Support\InstallationPresenter;
use App\Support\OnuSerialNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use RuntimeException;

class InstallationSmartoltService
{
    public function __construct(
        private readonly SmartoltPortalService $smartoltPortal,
        private readonly InstallationService $installations,
        private readonly PonNetworkAssignmentService $networkAssignment,
        private readonly SmartoltOnuProvisioningService $provisioning,
        private readonly SmartoltSettingsService $settingsService,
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
    public function linkOnu(Installation $installation, array $input, ?array $resolvedOnu = null): array
    {
        $this->assertInstallationAllowsSmartolt($installation);

        if ($installation->smartolt_authorized_at !== null) {
            throw new RuntimeException('La ONU ya fue autorizada en SmartOLT. No se puede cambiar la vinculación.');
        }

        $sn = strtoupper(trim((string) ($input['sn'] ?? '')));
        if ($sn === '') {
            throw new RuntimeException('Debe indicar el SN/MAC de la ONU.');
        }

        $onu = $resolvedOnu;
        if ($onu === null) {
            $onu = $this->smartoltPortal->findOnuBySnForInstall($sn, false)
                ?? $this->smartoltPortal->findOnuBySnForInstall($sn, true);
        }
        if ($onu === null) {
            throw new RuntimeException(
                "La ONU {$sn} no está pendiente ni autorizada en SmartOLT. Verifique el SN o autorícela en el portal SmartOLT."
            );
        }

        $canonicalSn = strtoupper(trim((string) ($onu['sn'] ?? $sn)));
        if ($canonicalSn === '') {
            $canonicalSn = OnuSerialNormalizer::primary($sn);
        }

        $stillPending = ($onu['lookup_source'] ?? '') === 'pending'
            || (($onu['already_authorized'] ?? false) !== true
                && $this->smartoltPortal->findPendingOnuBySn($canonicalSn, false) !== null);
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

    public function canUnlinkOnuPreinstalacion(Installation $installation): bool
    {
        if ($installation->estado === 'completado') {
            return false;
        }

        if (in_array($installation->estado, ['finalizado'], true)) {
            return false;
        }

        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        if ($sn === '' && $installation->smartolt_authorized_at === null) {
            return false;
        }

        if ($installation->smartolt_tr069_provisioned_at !== null
            || strtolower((string) ($installation->smartolt_wan_pppoe_status ?? '')) === 'ok') {
            return false;
        }

        $client = $installation->relationLoaded('client')
            ? $installation->client
            : $installation->client()->first();

        return ! ($client && in_array($client->estado, ['activo', 'suspendido', 'moroso'], true));
    }

    /**
     * Quita el vínculo SmartOLT de la preinstalación en GO Systems (no elimina la ONU en la OLT).
     *
     * @return array<string, mixed>
     */
    public function unlinkOnuPreinstalacion(Installation $installation, User $user): array
    {
        $this->installations->assertCanAccessInstallation($installation, $user);
        $this->assertInstallationAllowsSmartolt($installation);

        if (! $this->canUnlinkOnuPreinstalacion($installation)) {
            if ($installation->estado === 'completado') {
                throw new RuntimeException('La instalación ya está completada. No se puede cambiar la ONU.');
            }

            if (in_array($installation->estado, ['finalizado'], true)) {
                throw new RuntimeException('La instalación está finalizada. No se puede cambiar la ONU.');
            }

            if ($installation->smartolt_tr069_provisioned_at !== null
                || strtolower((string) ($installation->smartolt_wan_pppoe_status ?? '')) === 'ok') {
                throw new RuntimeException(
                    'La ONU ya fue aprovisionada (TR069/WAN). No se puede cambiar desde el portal móvil.'
                );
            }

            $client = $installation->relationLoaded('client')
                ? $installation->client
                : $installation->client()->first();

            if ($client && in_array($client->estado, ['activo', 'suspendido', 'moroso'], true)) {
                throw new RuntimeException('El cliente ya tiene servicio activo. No se puede cambiar la ONU.');
            }

            throw new RuntimeException('No hay ONU vinculada que se pueda desvincular.');
        }

        $previousSn = trim((string) ($installation->smartolt_sn ?? ''));
        $wasAuthorized = $installation->smartolt_authorized_at !== null
            || strtolower((string) ($installation->smartolt_status ?? '')) === 'authorized';
        $externalId = preg_replace(
            '/[^A-Za-z0-9]/',
            '',
            trim((string) ($installation->smartolt_onu_external_id ?? '')),
        ) ?? '';

        $smartoltDelete = null;
        if ($wasAuthorized && $previousSn !== '') {
            $smartoltDelete = $this->smartoltPortal->deleteAuthorizedOnu(
                $previousSn,
                $externalId,
                (string) ($installation->smartolt_olt_id ?? ''),
                (string) ($installation->smartolt_board ?? ''),
                (string) ($installation->smartolt_port ?? ''),
            );
        } else {
            $this->smartoltPortal->clearCache();
        }

        $installation->forceFill([
            'smartolt_sn'                     => null,
            'smartolt_olt_id'                 => null,
            'smartolt_olt_name'               => null,
            'smartolt_board'                  => null,
            'smartolt_port'                   => null,
            'smartolt_pon_type'               => null,
            'smartolt_onu_type'               => null,
            'smartolt_status'                 => null,
            'smartolt_authorized_at'          => null,
            'smartolt_authorization_response' => null,
            'smartolt_onu_external_id'        => null,
            'smartolt_tr069_status'           => null,
            'smartolt_tr069_provisioned_at'   => null,
            'smartolt_wan_pppoe_status'       => null,
            'smartolt_provisioning_response'  => null,
            'rx_onu_dbm'                      => null,
            'rx_olt_dbm'                      => null,
        ])->save();

        $message = 'ONU desvinculada en GO Systems.';
        if ($smartoltDelete !== null) {
            if ($smartoltDelete['success'] ?? false) {
                $message .= ' Eliminada en SmartOLT. Espere 1–3 min (o reinicie la ONU) hasta que vuelva como pendiente en la fibra.';
            } else {
                $message .= ' No se pudo eliminar en SmartOLT: '
                    . ($smartoltDelete['message'] ?? 'revise en el portal SmartOLT.')
                    . ' Si ya la borró manualmente, reconecte fibra o reinicie la ONU para que aparezca pendiente.';
            }
        } else {
            $message .= ' Puede escanear otra ONU.';
        }

        return [
            'success'          => true,
            'message'          => $message,
            'previous_sn'      => $previousSn !== '' ? $previousSn : null,
            'smartolt_deleted' => $smartoltDelete['success'] ?? null,
        ];
    }

    /**
     * Limpia vínculo local cuando SmartOLT en vivo ya no tiene la ONU (estado fantasma por caché desactualizada).
     */
    public function clearGhostSmartoltLink(Installation $installation, string $reason): bool
    {
        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        if ($sn === '' && $installation->smartolt_authorized_at === null) {
            return false;
        }

        $installation->forceFill([
            'smartolt_sn'                     => null,
            'smartolt_olt_id'                 => null,
            'smartolt_olt_name'               => null,
            'smartolt_board'                  => null,
            'smartolt_port'                   => null,
            'smartolt_pon_type'               => null,
            'smartolt_onu_type'               => null,
            'smartolt_status'                 => null,
            'smartolt_authorized_at'          => null,
            'smartolt_authorization_response' => null,
            'smartolt_onu_external_id'        => null,
            'smartolt_tr069_status'           => null,
            'smartolt_tr069_provisioned_at'   => null,
            'smartolt_wan_pppoe_status'       => null,
            'smartolt_provisioning_response'  => null,
            'rx_onu_dbm'                      => null,
            'rx_olt_dbm'                      => null,
        ])->save();

        Log::info('SmartOLT ghost link cleared from installation', [
            'installation_id' => $installation->id,
            'client_id'       => $installation->client_id,
            'sn'              => $sn,
            'reason'          => $reason,
        ]);

        return true;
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

        $oltId = (string) ($installation->smartolt_olt_id ?? '');
        $board = (string) ($installation->smartolt_board ?? '');
        $port = (string) ($installation->smartolt_port ?? '');
        $knownPending = is_array($input['known_pending'] ?? null) ? $input['known_pending'] : null;

        $configured = null;
        if ($knownPending === null) {
            if ($oltId !== '' && $board !== '' && $port !== '') {
                $configured = $this->smartoltPortal->findAuthorizedOnuLiveByPon($sn, $oltId, $board, $port);
            }

            if ($configured === null) {
                $configured = $this->smartoltPortal->findConfiguredOnuBySn($sn, false);
            }
        }

        if ($configured !== null) {
            if ($installation->smartolt_authorized_at === null) {
                $installation->update([
                    'smartolt_status'                 => 'authorized',
                    'smartolt_authorized_at'          => $this->resolveAuthorizationTimestamp($configured),
                    'smartolt_onu_external_id'        => preg_replace('/[^A-Za-z0-9]/', '', $sn),
                    'smartolt_authorization_response' => [
                        'message'   => 'ONU ya autorizada en SmartOLT. Estado sincronizado sin nueva autorización.',
                        'source'    => $configured['lookup_source'] ?? 'configured_live',
                        'synced_at' => now()->toIso8601String(),
                    ],
                ]);
            }

            $fresh = $skipSideEffects
                ? $installation->fresh()
                : $this->maybeAutoRegisterMikrotik($installation->fresh());

            return [
                'success' => true,
                'message' => 'ONU ya estaba autorizada en SmartOLT. Estado sincronizado en la instalación.',
                'data'    => $this->formatResponseData($this->maybeAutoProvision($fresh)),
            ];
        }

        $pending = $knownPending ?? $this->smartoltPortal->findPendingOnuBySn($sn, false);
        if ($pending === null) {
            $pending = $this->smartoltPortal->findPendingOnuBySn($sn, true);
        }

        if ($pending !== null) {
            if ($installation->smartolt_authorized_at !== null) {
                $installation->update([
                    'smartolt_status'                 => 'pendiente',
                    'smartolt_authorized_at'          => null,
                    'smartolt_authorization_response' => null,
                ]);
                $installation = $installation->fresh();
            }

            return $this->performPendingOnuAuthorization($installation, $sn, $input, $skipSideEffects, $pending);
        }

        if ($installation->smartolt_authorized_at !== null) {
            throw new RuntimeException('La ONU ya fue autorizada en SmartOLT para esta instalación.');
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
        ?array $pending = null,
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
            'known_pending'           => $pending,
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
            'external_id'   => $installation->smartolt_onu_external_id,
            'authorization_response' => $installation->smartolt_authorization_response,
            'provisioning' => $this->provisioning->provisioningPayload($installation),
            'wifi'         => $this->wifiPayload($installation),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function wifiPayload(?Installation $installation): array
    {
        if (! $installation) {
            return [
                'ssid'            => null,
                'applied'         => false,
                'applied_at'      => null,
                'status'          => null,
                'can_apply'       => false,
            ];
        }

        $wizardEquipos = is_array($installation->wizard_data['equipos'] ?? null)
            ? $installation->wizard_data['equipos']
            : [];

        return [
            'ssid'            => $installation->ssid_wifi ?? ($wizardEquipos['ssid_wifi'] ?? null),
            'applied'         => $installation->wifi_applied_at !== null,
            'applied_at'      => $installation->wifi_applied_at?->toIso8601String(),
            'status'          => $installation->wifi_status,
            'can_apply'       => $installation->smartolt_authorized_at !== null
                && trim((string) ($installation->smartolt_sn ?? '')) !== '',
            'tr069_ready'     => ($installation->smartolt_tr069_status ?? '') === SmartoltOnuProvisioningService::STATUS_OK,
            'mode'            => is_array($installation->wizard_data['wifi'] ?? null)
                ? ($installation->wizard_data['wifi']['mode'] ?? null)
                : null,
            'kept_default'    => $installation->wifi_status === 'omitido',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detailForClient(Client $client, bool $refreshLive = false): array
    {
        $client->load(['installations' => fn ($q) => $q->latest('id')->limit(1)]);
        $installation = $client->installations->first();

        if (! $installation || trim((string) ($installation->smartolt_sn ?? '')) === '') {
            return [
                'linked'    => false,
                'message'   => 'Este cliente no tiene una ONU SmartOLT vinculada.',
                'smartolt'  => $this->smartoltPayload($installation),
                'live'      => null,
            ];
        }

        $externalId = $this->resolveExternalId($installation);
        $live = null;

        if ($refreshLive && $externalId !== '') {
            try {
                $this->smartoltPortal->wakeOnuAndFetchSignals($externalId);
                $body = $this->smartoltPortal->getOnuFullStatusInfo($externalId);
                $wifi = $this->smartoltPortal->extractWifiFromStatus($body);
                $live = [
                    'body'        => $body,
                    'wifi'        => $wifi,
                    'tr069_ready' => $this->smartoltPortal->isTr069SessionReady($body),
                ];
            } catch (\Throwable $e) {
                $live = ['error' => $e->getMessage()];
            }
        }

        $fullStatusBody = is_array($live['body'] ?? null) ? $live['body'] : null;
        $wifiContext = $this->fetchWifiContext($installation, $refreshLive);
        $syncContext = $this->fetchSyncContext($installation, $refreshLive, $fullStatusBody);

        return [
            'linked'   => true,
            'smartolt' => $this->smartoltPayload($installation->fresh()),
            'live'     => $live,
            'wifi_context' => $wifiContext,
            'sync_context' => $syncContext,
            'rx'       => [
                'onu_dbm' => $installation->rx_onu_dbm,
                'olt_dbm' => $installation->rx_olt_dbm,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchSyncContext(Installation $installation, bool $refreshLive = false, ?array $fullStatusBody = null): array
    {
        $externalId = $this->resolveExternalId($installation);
        if ($externalId === '') {
            return ['needs_resync' => false, 'can_resync' => false];
        }

        if (! $refreshLive && $fullStatusBody === null) {
            return [
                'needs_resync' => null,
                'can_resync'   => $installation->smartolt_authorized_at !== null,
                'cached'       => true,
                'message'      => null,
            ];
        }

        $configuredRow = null;
        $fullStatus = $fullStatusBody;

        try {
            if ($refreshLive) {
                $configured = $this->smartoltPortal->findOnuBySn((string) ($installation->smartolt_sn ?? ''), true, false);
                $configuredRow = is_array($configured) ? ($configured['raw'] ?? $configured) : null;
            }
            if ($fullStatus === null) {
                $fullStatus = $this->smartoltPortal->getOnuFullStatusInfo($externalId);
            }
        } catch (\Throwable) {
            // continuar con lo disponible
        }

        return $this->smartoltPortal->extractOnuSyncStatus($fullStatus, $configuredRow);
    }

    /**
     * @return array<string, mixed>
     */
    public function resyncForInstallation(Installation $installation): array
    {
        $installation->loadMissing(['client']);
        $externalId = $this->resolveExternalId($installation);

        if ($externalId === '') {
            throw new RuntimeException('No se pudo resolver el ID externo de la ONU.');
        }

        if ($installation->smartolt_authorized_at === null) {
            throw new RuntimeException('La ONU debe estar autorizada en SmartOLT.');
        }

        $response = $this->smartoltPortal->resyncOnuConfig($externalId, 2);
        $installation->loadMissing(['client']);
        $syncContext = $this->fetchSyncContext($installation->fresh(), true);

        return [
            'success'      => true,
            'message'      => $response['message'] ?? 'Configuración resincronizada con la OLT.',
            'sync_context' => $syncContext,
            'data'         => $this->detailForClient($installation->client, false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchWifiContext(Installation $installation, bool $refreshLive = false): array
    {
        $installation->loadMissing(['client']);
        $externalId = $this->resolveExternalId($installation);
        $onuType = (string) ($installation->smartolt_onu_type ?? '');

        $discovered = ['ports' => [], 'discovered' => false, 'external_id' => $externalId, 'raw' => null, 'source' => null];
        $syncContext = [];
        $tr069Ready = ($installation->smartolt_tr069_status ?? '') === SmartoltOnuProvisioningService::STATUS_OK;

        if ($externalId !== '') {
            $config = $this->settingsService->getProvisioningConfig();

            if ($refreshLive) {
                $syncContext = $this->fetchSyncContext($installation, true);
            }

            if ($tr069Ready || $refreshLive) {
                $routerWifi = $this->smartoltPortal->fetchRouterWifiLanPorts(
                    $externalId,
                    $onuType,
                    $refreshLive ? max(3, (int) ($config['wifi_poll_attempts'] ?? 4)) : 1,
                );
                $discovered = [
                    'ports'       => $routerWifi['ports'] ?? [],
                    'discovered'  => (bool) ($routerWifi['discovered'] ?? false),
                    'external_id' => $externalId,
                    'raw'         => $routerWifi['raw'] ?? null,
                    'source'      => $routerWifi['source'] ?? 'get_onu_wifi_ports',
                ];
            }
        }

        $ports = $discovered['ports'] ?? [];

        if ($ports === [] && $tr069Ready) {
            $ports = $this->smartoltPortal->inferTr069WifiPorts($onuType);
        } elseif ($ports === []) {
            $ports = $this->smartoltPortal->inferExpectedWifiPorts($onuType);
        } else {
            $ports = $this->smartoltPortal->filterPrimaryWifiPorts($ports, $onuType);
        }

        $ports = $this->enrichWifiPortsForDisplay($installation, $ports);

        $wizardWifi = is_array($installation->wizard_data['wifi'] ?? null)
            ? $installation->wizard_data['wifi']
            : [];

        $tr069Health = ($tr069Ready && $externalId !== '')
            ? $this->fetchTr069HealthContext($installation)
            : [];

        $phoneReady = ($tr069Health['phone_ready'] ?? true) && ! ($tr069Health['wifi_risky'] ?? false);
        $canApplyCustom = $tr069Ready
            && (bool) ($discovered['discovered'] ?? false)
            && $this->hasDiscoveredWifiPorts($ports);

        return [
            'external_id'      => $externalId,
            'onu_type'         => $onuType,
            'tr069_ready'      => $tr069Ready,
            'discovered_live'  => (bool) ($discovered['discovered'] ?? false),
            'router_source'    => $discovered['source'] ?? null,
            'data_layer'       => ($discovered['discovered'] ?? false) ? 'omci' : null,
            'verification_layer' => ($discovered['discovered'] ?? false) ? 'omci' : null,
            'phone_ready'      => $phoneReady,
            'ports'            => $ports,
            'wifi_mode'        => $wizardWifi['mode'] ?? ($installation->wifi_status === 'omitido' ? 'default' : null),
            'can_apply_custom' => $canApplyCustom,
            'can_save_default' => $installation->smartolt_authorized_at !== null,
            'wifi_vlan'        => $this->resolveWifiVlan($installation),
            'wifi'             => $this->wifiPayload($installation),
            'smartolt'         => $this->smartoltPayload($installation),
            'tr069_health'     => $tr069Health,
            'form_defaults'    => $canApplyCustom
                ? $this->resolveCurrentWifiFormDefaults($installation, $ports)
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function applyWifiFromRequest(Installation $installation, array $input, ?User $actor = null): array
    {
        $mode = strtolower(trim((string) ($input['modo'] ?? $input['mode'] ?? 'custom')));

        if ($mode === 'default' || $mode === 'omitir' || $mode === 'factory') {
            return $this->applyWifiKeepDefault($installation, $actor);
        }

        return $this->applyWifiCredentials(
            $installation,
            (string) ($input['ssid_wifi'] ?? ''),
            (string) ($input['clave_wifi'] ?? ''),
            is_array($input['wifi_ports'] ?? null) ? $input['wifi_ports'] : [],
            $actor,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function applyWifiKeepDefault(Installation $installation, ?User $actor = null): array
    {
        $installation->loadMissing(['client']);

        if ($installation->smartolt_authorized_at === null) {
            throw new RuntimeException('La ONU debe estar autorizada en SmartOLT.');
        }

        $wizard = $installation->wizard_data ?? [];
        $wizard['wifi'] = array_merge(is_array($wizard['wifi'] ?? null) ? $wizard['wifi'] : [], [
            'mode'       => 'default',
            'applied_at' => now()->toIso8601String(),
            'actor_id'   => $actor?->id,
        ]);

        $installation->update([
            'wifi_status'     => 'omitido',
            'wifi_applied_at' => now(),
            'wizard_data'     => $wizard,
        ]);

        return [
            'success' => true,
            'message' => 'Se mantendrán las credenciales WiFi por defecto del router.',
            'data'    => $this->formatResponseData($installation->fresh()),
        ];
    }

    /**
     * @param  array<int, string>  $wifiPorts
     * @return array<string, mixed>
     */
    public function applyWifiCredentials(
        Installation $installation,
        string $ssid,
        string $password,
        array $wifiPorts = [],
        ?User $actor = null,
    ): array {
        $installation->loadMissing(['client']);

        if ($installation->smartolt_authorized_at === null) {
            throw new RuntimeException('La ONU debe estar autorizada en SmartOLT antes de configurar el WiFi.');
        }

        $externalId = $this->resolveExternalId($installation);
        if ($externalId === '') {
            throw new RuntimeException('No se pudo resolver el ID externo de la ONU en SmartOLT.');
        }

        if (($installation->smartolt_tr069_status ?? '') !== SmartoltOnuProvisioningService::STATUS_OK) {
            throw new RuntimeException('TR069 no está listo en la ONU. Espere a que termine el aprovisionamiento o revise la VPN de gestión.');
        }

        $config = $this->settingsService->getProvisioningConfig();
        $config['wifi_vlan'] = $this->resolveWifiVlan($installation, $config);
        $ssid = trim($ssid);
        $password = trim($password);

        if ($ssid === '') {
            throw new RuntimeException('El nombre de red WiFi (SSID) es obligatorio.');
        }

        if (strlen($password) < 8) {
            throw new RuntimeException('La contraseña WiFi debe tener al menos 8 caracteres.');
        }

        $livePorts = $this->discoverWifiPortsForApply(
            $installation,
            $externalId,
            $config,
            $ssid,
            $password,
        );

        $availablePorts = $this->smartoltPortal->filterPrimaryWifiPorts(
            $livePorts,
            (string) ($installation->smartolt_onu_type ?? ''),
        );

        if ($availablePorts === []) {
            $sync = $this->fetchSyncContext($installation, true);
            $match = $sync['match_state'] ?? null;
            $onuType = (string) ($installation->smartolt_onu_type ?? 'ONU');

            throw new RuntimeException(
                'SmartOLT no registró puertos WiFi OMCI para '.$onuType
                .($match ? " (Match state: {$match})" : '')
                .'. Resincronice la ONU en SmartOLT. En modelos F6600P el WiFi puede requerir TR069 Stat en el panel SmartOLT. Use «Dejar por defecto» para continuar.'
            );
        }

        $selectedPorts = $this->resolveSelectedWifiPorts($wifiPorts, $availablePorts);
        $onuType = (string) ($installation->smartolt_onu_type ?? '');
        $ssidByPort = $this->smartoltPortal->buildBandSsidMap($ssid, $selectedPorts, $onuType);
        $responses = [];

        $applyPorts = function () use ($externalId, $config, $password, $selectedPorts, $ssidByPort, $ssid, &$responses): void {
            foreach ($selectedPorts as $portId) {
                $portSsid = $ssidByPort[$portId] ?? $ssid;
                $portConfig = array_merge($config, ['wifi_port' => $portId]);
                $responses[] = $this->smartoltPortal->setOnuWifiPortAccess($externalId, $portSsid, $password, $portConfig);
            }
        };

        try {
            $applyPorts();
        } catch (RuntimeException $e) {
            if (
                $this->smartoltPortal->isOnuSyncErrorMessage($e->getMessage())
                || $this->smartoltPortal->isOnuWifiPortErrorMessage($e->getMessage())
            ) {
                $this->smartoltPortal->resyncOnuConfig($externalId, 2);
                sleep(5);
                $responses = [];
                $applyPorts();
            } else {
                $installation->update([
                    'ssid_wifi'   => $ssid,
                    'wifi_status' => 'error',
                ]);

                throw $e;
            }
        }

        if (($config['wifi_resync_after'] ?? false)) {
            try {
                $this->smartoltPortal->resyncOnuConfig($externalId);
            } catch (\Throwable $e) {
                Log::warning('SmartOLT resync after WiFi failed', [
                    'installation_id' => $installation->id,
                    'error'           => $e->getMessage(),
                ]);
            }
        }

        $onuType = (string) ($installation->smartolt_onu_type ?? '');
        $shouldReboot = ($config['wifi_reboot_after'] ?? false)
            && $this->smartoltPortal->isZteF660OnuType($onuType);

        if ($shouldReboot) {
            try {
                $this->smartoltPortal->rebootOnu($externalId);
                sleep(max(15, (int) ($config['wifi_reboot_wait_seconds'] ?? 50)));
            } catch (\Throwable $e) {
                Log::warning('SmartOLT reboot after WiFi failed', [
                    'installation_id' => $installation->id,
                    'error'           => $e->getMessage(),
                ]);
            }
        }

        $wizard = $installation->wizard_data ?? [];
        $wizard['equipos'] = array_merge(is_array($wizard['equipos'] ?? null) ? $wizard['equipos'] : [], [
            'ssid_wifi'  => $ssid,
            'clave_wifi' => $password,
        ]);
        $wizard['wifi'] = [
            'mode'         => 'custom',
            'ssid'         => $ssid,
            'ssid_base'    => $this->smartoltPortal->normalizeWifiBaseSsid($ssid),
            'ssid_by_port' => $ssidByPort,
            'ports'        => $selectedPorts,
            'applied_at'   => now()->toIso8601String(),
            'actor_id'     => $actor?->id,
        ];

        $verified = $this->verifyRouterWifiCredentials(
            $externalId,
            $ssidByPort,
            $password,
            $onuType,
        );

        if (! ($verified['ok'] ?? false)) {
            $installation->update([
                'ssid_wifi'   => $ssid,
                'wifi_status' => 'error',
            ]);

            $reported = $verified['reported_passwords'] ?? [];
            $hint = $reported !== []
                ? ' SmartOLT reporta clave «'.implode('», «', array_unique($reported)).'».'
                : '';

            throw new RuntimeException(
                'La contraseña WiFi no quedó aplicada en el router.'
                .$hint
                .' Revise Pending actions (WebUI/LAN/VoIP) en SmartOLT, corrija el service profile F6600P y vuelva a intentar.'
            );
        }

        $installation->update([
            'ssid_wifi'       => $this->smartoltPortal->normalizeWifiBaseSsid($ssid),
            'clave_wifi'      => $password,
            'wifi_status'     => SmartoltOnuProvisioningService::STATUS_OK,
            'wifi_applied_at' => now(),
            'wizard_data'     => $wizard,
        ]);

        $fresh = $installation->fresh();
        $wifiContext = $this->fetchWifiContext($fresh, false);
        $tr069Health = $this->fetchTr069HealthContext($fresh);

        $phoneReady = ! ($tr069Health['wifi_risky'] ?? false);

        $message = count($selectedPorts) > 1
            ? 'WiFi actualizado: '.implode(', ', array_values($ssidByPort)).'.'
            : 'WiFi actualizado correctamente.';
        if ($shouldReboot) {
            $message .= ' La ONU se reinició para aplicar el cambio.';
        }

        return [
            'success' => true,
            'message' => $message,
            'phone_ready' => $phoneReady,
            'verification_layer' => $verified['verification_layer'] ?? 'omci',
            'verified' => $verified,
            'tr069_health' => $tr069Health,
            'ssid_by_port' => $ssidByPort,
            'wifi_context' => $wifiContext,
            'data'    => $this->formatResponseData($fresh),
            'smartolt_response' => $responses,
            'actor_id' => $actor?->id,
        ];
    }

    private function attemptOnuResyncIfNeeded(Installation $installation, string $externalId): void
    {
        try {
            $sync = $this->fetchSyncContext($installation, false);
            if (! ($sync['needs_resync'] ?? false)) {
                return;
            }

            $this->smartoltPortal->resyncOnuConfig($externalId, 2);
        } catch (\Throwable $e) {
            Log::warning('SmartOLT pre-action resync skipped', [
                'installation_id' => $installation->id,
                'external_id'     => $externalId,
                'error'           => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<int, string>  $requested
     * @param  array<int, array<string, mixed>>  $availablePorts
     * @return array<int, string>
     */
    private function resolveSelectedWifiPorts(array $requested, array $availablePorts): array
    {
        $valid = [];
        foreach ($availablePorts as $row) {
            $port = trim((string) ($row['port'] ?? ''));
            if ($port !== '') {
                $valid[$port] = true;
            }
        }

        if ($valid === []) {
            throw new RuntimeException('No hay puertos WiFi válidos disponibles en SmartOLT.');
        }

        $selected = [];
        foreach ($requested as $port) {
            $port = trim((string) $port);
            if ($port !== '' && isset($valid[$port])) {
                $selected[] = $port;
            }
        }

        $selected = array_values(array_unique($selected));
        if ($selected !== []) {
            return $selected;
        }

        return array_keys($valid);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function discoverWifiPortsForApply(
        Installation $installation,
        string $externalId,
        array $config,
        string $ssid,
        string $password,
    ): array {
        $sync = $this->fetchSyncContext($installation, true);
        if (($sync['needs_resync'] ?? false) || ($sync['match_state'] ?? '') === 'mismatch') {
            try {
                $this->smartoltPortal->resyncOnuConfig($externalId, 2);
                sleep(5);
            } catch (\Throwable) {
                // continuar con lectura WiFi
            }
        }

        $pollAttempts = max(3, (int) ($config['wifi_poll_attempts'] ?? 4));
        $pollDelay = max(2, (int) ($config['wifi_poll_delay_seconds'] ?? 4));

        for ($attempt = 0; $attempt < $pollAttempts; $attempt++) {
            $live = $this->smartoltPortal->getOnuWifiPorts($externalId, 1, 1);
            $ports = $live['ports'] ?? [];
            if ($ports !== []) {
                return $ports;
            }

            if ($attempt === 0) {
                $this->bootstrapWifiPorts(
                    $externalId,
                    $config,
                    $ssid,
                    $password,
                    (string) ($installation->smartolt_onu_type ?? ''),
                );
            }

            if ($attempt < $pollAttempts - 1) {
                sleep($pollDelay);
            }
        }

        $live = $this->smartoltPortal->getOnuWifiPorts($externalId, 1, 1);

        return $live['ports'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function bootstrapWifiPorts(string $externalId, array $config, string $ssid, string $password, ?string $onuType = null): void
    {
        foreach (['wifi_0/1', 'wifi_0/2'] as $portId) {
            try {
                $portSsid = $this->smartoltPortal->resolveBandSsidForPort($ssid, $portId, $onuType);
                $this->smartoltPortal->setOnuWifiPortAccess(
                    $externalId,
                    $portSsid,
                    $password,
                    array_merge($config, ['wifi_port' => $portId]),
                );
            } catch (RuntimeException $e) {
                if (! $this->smartoltPortal->isOnuWifiPortErrorMessage($e->getMessage())) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $ports
     */
    private function hasDiscoveredWifiPorts(array $ports): bool
    {
        foreach ($ports as $port) {
            if (! is_array($port)) {
                continue;
            }

            if (($port['discovered'] ?? false) && trim((string) ($port['port'] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $livePorts
     * @return array<int, array<string, mixed>>
     */
    private function resolveAvailableWifiPorts(Installation $installation, array $livePorts): array
    {
        if ($livePorts === []) {
            return [];
        }

        return $this->smartoltPortal->filterPrimaryWifiPorts(
            $livePorts,
            (string) ($installation->smartolt_onu_type ?? ''),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $ports
     * @deprecated Use hasDiscoveredWifiPorts()
     */
    private function hasSelectableWifiPorts(array $ports): bool
    {
        return $this->hasDiscoveredWifiPorts($ports);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function resolveWifiVlan(Installation $installation, array $config = []): string
    {
        $auth = $installation->smartolt_authorization_response;
        if (is_array($auth)) {
            $fromPayload = trim((string) (
                $auth['diagnostics']['payload_sent']['vlan']
                ?? $auth['payload_sent']['vlan']
                ?? $auth['vlan']
                ?? ''
            ));
            if ($fromPayload !== '') {
                return $fromPayload;
            }
        }

        $fromConfig = trim((string) ($config['wifi_vlan'] ?? ''));
        if ($fromConfig !== '') {
            return $fromConfig;
        }

        return '10';
    }

    /**
     * @param  array<int, array<string, mixed>>  $ports
     * @return array{modo: string, ssid_wifi: string|null, clave_wifi: string|null, selected_ports: array<int, string>}
     */
    private function resolveCurrentWifiFormDefaults(Installation $installation, array $ports): array
    {
        $ssidBase = trim((string) ($installation->ssid_wifi ?? ''));
        $password = trim((string) ($installation->clave_wifi ?? ''));
        $selectedPorts = [];

        foreach ($ports as $port) {
            if (! is_array($port) || ! ($port['discovered'] ?? false)) {
                continue;
            }

            $portId = trim((string) ($port['port'] ?? ''));
            if ($portId !== '') {
                $selectedPorts[] = $portId;
            }

            $liveSsid = trim((string) ($port['ssid'] ?? ''));
            if ($liveSsid !== '') {
                $ssidBase = $this->smartoltPortal->normalizeWifiBaseSsid($liveSsid);
            }

            $livePassword = trim((string) ($port['password'] ?? ''));
            if ($livePassword !== '') {
                $password = $livePassword;
            }
        }

        if ($ssidBase !== '') {
            $ssidBase = $this->smartoltPortal->normalizeWifiBaseSsid($ssidBase);
        }

        return [
            'modo'            => 'custom',
            'ssid_wifi'       => $ssidBase !== '' ? $ssidBase : null,
            'clave_wifi'      => $password !== '' ? $password : null,
            'selected_ports'  => $selectedPorts,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $ports
     * @return array<int, array<string, mixed>>
     */
    private function enrichWifiPortsForDisplay(Installation $installation, array $ports): array
    {
        $storedSsid = trim((string) ($installation->ssid_wifi ?? ''));
        $storedPass = trim((string) ($installation->clave_wifi ?? ''));
        $stickerHint = 'En etiqueta del router';

        foreach ($ports as $index => $port) {
            if (! is_array($port)) {
                continue;
            }

            $ssid = trim((string) ($port['ssid'] ?? ''));
            $password = trim((string) ($port['password'] ?? ''));

            if ($ssid === '' && $storedSsid !== '' && count($ports) === 1) {
                $ssid = $storedSsid;
            }

            if ($ssid !== '' && (($port['omci_source'] ?? false) || ($port['router_source'] ?? false))) {
                $port['ssid_display'] = $ssid;
            } elseif ($ssid === '' && ! ($port['discovered'] ?? false)) {
                $port['ssid_display'] = $stickerHint;
            } else {
                $port['ssid_display'] = $ssid !== '' ? $ssid : null;
            }

            if ($password === '' && $storedPass !== '' && count($ports) === 1) {
                $password = $storedPass;
            }

            if ($password !== '') {
                $port['password'] = $password;
                $len = strlen($password);
                $port['password_masked'] = $len <= 2
                    ? str_repeat('•', $len)
                    : substr($password, 0, 1) . str_repeat('•', max(1, $len - 2)) . substr($password, -1);
                $port['password_display'] = $port['password_masked'];
            } elseif (! ($port['discovered'] ?? false)) {
                $port['password_display'] = $stickerHint;
            }

            $ports[$index] = $port;
        }

        return $ports;
    }

    /**
     * @param  array<string, string>  $expectedSsidByPort
     * @return array{ok: bool, ssids: array<int, string>, reported_passwords: array<int, string>, ports: array<int, array<string, mixed>>}
     */
    private function verifyRouterWifiCredentials(
        string $externalId,
        array $expectedSsidByPort,
        string $expectedPassword,
        string $onuType,
    ): array {
        $expectedPassword = trim($expectedPassword);
        $ports = [];
        $ssids = [];
        $passwords = [];

        for ($attempt = 0; $attempt < 4; $attempt++) {
            if ($attempt > 0) {
                sleep(3);
            }

            $routerWifi = $this->smartoltPortal->fetchRouterWifiLanPorts($externalId, $onuType, 1);
            $ports = $routerWifi['ports'] ?? [];
            $ssids = [];
            $passwords = [];
            $allMatch = $expectedSsidByPort !== [];

            foreach ($expectedSsidByPort as $portId => $expectedSsid) {
                $expectedSsid = trim((string) $expectedSsid);
                $found = false;

                foreach ($ports as $port) {
                    if (trim((string) ($port['port'] ?? '')) !== $portId) {
                        continue;
                    }

                    $ssid = trim((string) ($port['ssid'] ?? ''));
                    $pass = trim((string) ($port['password'] ?? ''));
                    if ($ssid !== '') {
                        $ssids[] = $ssid;
                    }
                    if ($pass !== '') {
                        $passwords[] = $pass;
                    }

                    if ($ssid === $expectedSsid && $pass === $expectedPassword) {
                        $found = true;
                    }

                    break;
                }

                if (! $found) {
                    $allMatch = false;
                    break;
                }
            }

            if ($allMatch) {
                return [
                    'ok'                 => true,
                    'ssids'              => array_values(array_unique($ssids)),
                    'reported_passwords' => array_values(array_unique($passwords)),
                    'ports'              => $ports,
                    'verification_layer' => 'omci',
                ];
            }
        }

        return [
            'ok'                 => false,
            'ssids'              => array_values(array_unique($ssids)),
            'reported_passwords' => array_values(array_unique($passwords)),
            'ports'              => $ports,
            'verification_layer' => 'omci',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchTr069HealthContext(Installation $installation): array
    {
        $externalId = $this->resolveExternalId($installation);
        if ($externalId === '') {
            return [];
        }

        $details = $this->smartoltPortal->getOnuDetails($externalId);

        return $this->smartoltPortal->extractTr069HealthContext(
            $details,
            (string) ($installation->smartolt_onu_type ?? ''),
        );
    }

    /**
     * @deprecated Use verifyRouterWifiCredentials()
     * @return array{ok: bool, ssids: array<int, string>, ports: array<int, array<string, mixed>>}
     */
    private function verifyRouterWifiSsid(string $externalId, string $expectedSsid, string $onuType): array
    {
        $result = $this->verifyRouterWifiCredentials(
            $externalId,
            ['wifi_0/1' => $expectedSsid],
            '',
            $onuType,
        );

        return [
            'ok'    => in_array($expectedSsid, $result['ssids'] ?? [], true),
            'ssids' => $result['ssids'] ?? [],
            'ports' => $result['ports'] ?? [],
        ];
    }

    /**
     * Prueba manual de descubrimiento WiFi (sin aplicar credenciales al cliente).
     *
     * @return array<string, mixed>
     */
    public function probeWifiForInstallation(Installation $installation, bool $applyBootstrap = true): array
    {
        $installation->loadMissing(['client']);
        $externalId = $this->resolveExternalId($installation);

        if ($externalId === '') {
            throw new RuntimeException('No se pudo resolver el ID externo de la ONU.');
        }

        $config = $this->settingsService->getProvisioningConfig();
        $config['wifi_vlan'] = $this->resolveWifiVlan($installation, $config);
        $sync = $this->fetchSyncContext($installation, true);
        $before = $this->smartoltPortal->getOnuWifiPorts($externalId, 1, 1);

        $after = $before;
        $bootstrap = [];

        if ($applyBootstrap && ($before['ports'] ?? []) === []) {
            foreach (['wifi_0/1', 'wifi_0/2'] as $portId) {
                try {
                    $bootstrap[$portId] = $this->smartoltPortal->setOnuWifiPortAccess(
                        $externalId,
                        'GO-TEST-WIFI',
                        'TestWifi123',
                        array_merge($config, ['wifi_port' => $portId]),
                    );
                } catch (RuntimeException $e) {
                    $bootstrap[$portId] = ['error' => $e->getMessage()];
                }
            }

            sleep(3);
            $after = $this->smartoltPortal->getOnuWifiPorts(
                $externalId,
                max(3, (int) ($config['wifi_poll_attempts'] ?? 4)),
                max(2, (int) ($config['wifi_poll_delay_seconds'] ?? 4)),
            );
        }

        return [
            'installation_id' => $installation->id,
            'client_id'       => $installation->client_id,
            'external_id'     => $externalId,
            'onu_type'        => $installation->smartolt_onu_type,
            'wifi_vlan'       => $config['wifi_vlan'],
            'sync_context'    => $sync,
            'ports_before'    => $before['ports'] ?? [],
            'bootstrap'       => $bootstrap,
            'ports_after'     => $after['ports'] ?? [],
            'discovered'      => (bool) ($after['discovered'] ?? false),
        ];
    }

    private function resolveExternalId(Installation $installation): string
    {
        $stored = preg_replace('/[^A-Za-z0-9]/', '', trim((string) ($installation->smartolt_onu_external_id ?? ''))) ?? '';

        if ($stored !== '') {
            return strtoupper($stored);
        }

        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string) ($installation->smartolt_sn ?? ''))) ?? '');
    }

    /**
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
