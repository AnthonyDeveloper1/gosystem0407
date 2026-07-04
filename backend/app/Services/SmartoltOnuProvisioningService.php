<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

class SmartoltOnuProvisioningService
{
    public const STATUS_PENDING = 'pendiente';

    public const STATUS_OK = 'ok';

    public const STATUS_ERROR = 'error';

    public const STATUS_SKIPPED = 'omitido';

    public function __construct(
        private readonly SmartoltPortalService $smartoltPortal,
        private readonly SmartoltSettingsService $settingsService,
        private readonly MikrotikRouterPppoeService $mikrotikPppoe,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function provisionInstallation(
        Installation $installation,
        ?User $actor = null,
        bool $force = false,
        bool $skipMikrotik = false,
    ): array {
        $installation->loadMissing(['client.router']);

        if (trim((string) ($installation->smartolt_sn ?? '')) === '') {
            throw new RuntimeException('La instalación no tiene una ONU SmartOLT vinculada.');
        }

        if ($installation->smartolt_authorized_at === null) {
            throw new RuntimeException('La ONU debe estar autorizada en SmartOLT antes del aprovisionamiento PPPoE.');
        }

        $client = $installation->client;
        if (! $client) {
            throw new RuntimeException('La instalación no tiene cliente asociado.');
        }

        if ($client->tecnologia === 'pppoe') {
            if (empty($client->mikrotik_user) || empty($client->mikrotik_password)) {
                throw new RuntimeException('Complete usuario y contraseña PPPoE del cliente antes de aprovisionar.');
            }
        }

        $config = $this->settingsService->resolveProvisioningConfigForInstallation($installation);
        if (! ($config['enabled'] ?? false) && ! $force) {
            throw new RuntimeException('El aprovisionamiento TR069/PPPoE está desactivado en Configuración → SmartOLT.');
        }

        $externalId = $this->resolveExternalId($installation, $config);
        $onuType = (string) ($installation->smartolt_onu_type ?? '');
        $isZte = $this->isZteOnuType($onuType);
        $steps = [];
        $hasError = false;

        if ($config['provision_mgmt_ip'] ?? true) {
            $step = $this->runStep('mgmt_ip_dhcp', function () use ($externalId, $config) {
                return $this->smartoltPortal->setOnuMgmtIpDhcp($externalId, $config);
            });
            $step = $this->recoverStepIfAlreadyApplied($step);
            $steps[] = $step;
            $hasError = $hasError || ! ($step['success'] ?? false);
        }

        if (($config['provision_tr069'] ?? true) && ! $hasError) {
            $step = $this->runStep('enable_tr069', function () use ($externalId, $config) {
                return $this->smartoltPortal->enableOnuTr069($externalId, $config);
            });
            $step = $this->recoverStepIfAlreadyApplied($step);
            $steps[] = $step;
            $hasError = $hasError || ! ($step['success'] ?? false);

            if (($step['success'] ?? false) && ($config['wait_tr069_before_wan'] ?? true)) {
                $waitStep = $this->waitForTr069Ready($externalId, $config, $isZte);
                $steps[] = $waitStep;
                if ($isZte && ! ($waitStep['success'] ?? false)) {
                    $hasError = true;
                }
            }
        }

        if (($config['provision_wan_pppoe'] ?? true) && ! $hasError && $client->tecnologia === 'pppoe') {
            if ($isZte && ($config['zte_resync_before_wan'] ?? true)) {
                $preWan = $this->runStep('resync_pre_wan', function () use ($externalId) {
                    return $this->smartoltPortal->resyncOnuConfig($externalId);
                });
                $preWan['optional'] = true;
                $steps[] = $preWan;

                $extraWait = max(0, (int) ($config['zte_tr069_extra_wait_seconds'] ?? 12));
                if ($extraWait > 0) {
                    sleep($extraWait);
                }
            }

            $wanAttempts = max(1, (int) ($config['wan_pppoe_retry_attempts'] ?? ($isZte ? 3 : 2)));
            $wanDelay = max(1, (int) ($config['wan_pppoe_retry_delay_seconds'] ?? 8));
            $step = null;

            for ($attempt = 0; $attempt < $wanAttempts; $attempt++) {
                $step = $this->runStep('wan_pppoe', function () use ($externalId, $client) {
                    return $this->smartoltPortal->setOnuWanModePppoe(
                        $externalId,
                        (string) $client->mikrotik_user,
                        (string) $client->mikrotik_password,
                    );
                });
                $step = $this->recoverStepIfAlreadyApplied($step, allowWanRecovery: ! $isZte);

                if ($step['success'] ?? false) {
                    break;
                }

                if ($attempt < $wanAttempts - 1) {
                    sleep($wanDelay);
                    try {
                        $this->smartoltPortal->resyncOnuConfig($externalId);
                    } catch (\Throwable) {
                        // continuar con reintento WAN
                    }
                }
            }

            if ($step !== null) {
                $steps[] = $step;
                $hasError = $hasError || ! ($step['success'] ?? false);
            }
        }

        if (($config['resync_after_provision'] ?? true) && ! $hasError) {
            $step = $this->runStep('resync_config', function () use ($externalId) {
                return $this->smartoltPortal->resyncOnuConfig($externalId);
            });
            $step['optional'] = true;
            $steps[] = $step;
            // La sincronización puede tardar; no bloquea si el resto ya quedó bien.
        }

        $mikrotikStep = null;
        if (! $skipMikrotik
            && ($config['provision_mikrotik_rb'] ?? true)
            && $client->tecnologia === 'pppoe'
            && $client->router
        ) {
            $mikrotikStep = $this->runMikrotikStep($client);
            $steps[] = $mikrotikStep;
            $hasError = $hasError || ! ($mikrotikStep['success'] ?? false);
        }

        $tr069Status = $this->resolveStepStatus($steps, 'enable_tr069');
        $wanStatus = $this->resolveStepStatus($steps, 'wan_pppoe');
        if ($wanStatus === self::STATUS_PENDING && ($mikrotikStep['success'] ?? false)) {
            $wanStatus = self::STATUS_OK;
        }

        $installation->update([
            'smartolt_onu_external_id'        => $externalId,
            'smartolt_tr069_status'           => $tr069Status,
            'smartolt_tr069_provisioned_at'   => $tr069Status === self::STATUS_OK ? now() : $installation->smartolt_tr069_provisioned_at,
            'smartolt_wan_pppoe_status'       => $this->resolveWanStatus($steps, $mikrotikStep),
            'smartolt_provisioning_response'  => [
                'provisioned_at' => now()->toIso8601String(),
                'actor_id'       => $actor?->id,
                'external_id'    => $externalId,
                'steps'          => $steps,
            ],
        ]);

        $success = ! $hasError;
        $message = $success
            ? 'ONU y router configurados correctamente.'
            : $this->buildTechnicianErrorMessage($steps);

        return [
            'success' => $success,
            'message' => $message,
            'data'    => [
                'external_id'       => $externalId,
                'tr069_status'      => $tr069Status,
                'wan_pppoe_status'  => $installation->fresh()->smartolt_wan_pppoe_status,
                'steps'             => $steps,
                'steps_summary'     => $this->summarizeStepsForTechnician($steps),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     * @return array<int, array<string, mixed>>
     */
    public function summarizeStepsForTechnician(array $steps): array
    {
        return array_values(array_map(function (array $step) {
            $key = (string) ($step['key'] ?? '');
            $ok = (bool) ($step['success'] ?? false);
            $optional = (bool) ($step['optional'] ?? false);

            return [
                'key'      => $key,
                'label'    => $this->technicianStepLabel($key),
                'ok'       => $ok,
                'optional' => $optional,
                'detail'   => $this->technicianStepDetail($key, $step, $ok),
            ];
        }, $steps));
    }

    private function technicianStepLabel(string $key): string
    {
        return match ($key) {
            'mgmt_ip_dhcp'  => 'IP de gestión ONU',
            'enable_tr069'  => 'Control remoto',
            'wait_tr069'    => 'Esperar TR069',
            'wan_pppoe'     => 'Internet en ONU',
            'resync_config' => 'Sincronizar ONU',
            'mikrotik_rb'   => 'Usuario en router',
            default         => 'Paso de instalación',
        };
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function technicianStepDetail(string $key, array $step, bool $ok): string
    {
        if ($ok) {
            return match ($key) {
                'mgmt_ip_dhcp'  => 'Lista',
                'enable_tr069'  => ($step['recovered'] ?? false) ? 'Ya estaba activo' : 'Activado',
                'wait_tr069'    => ($step['recovered'] ?? false) ? 'TR069 ya estaba listo' : 'TR069 listo',
                'wan_pppoe'     => ($step['recovered'] ?? false) ? 'Ya estaba configurado' : 'PPPoE aplicado',
                'resync_config' => 'Sincronizada',
                'mikrotik_rb'   => 'Registrado',
                default         => 'Completado',
            };
        }

        if (($step['optional'] ?? false) === true) {
            return 'Demoró demasiado; puede ignorarse si el cliente ya navega.';
        }

        $raw = trim((string) ($step['message'] ?? ''));

        return match ($key) {
            'mgmt_ip_dhcp'  => 'No se pudo configurar la IP de gestión.',
            'enable_tr069'  => 'No se activó el control remoto.',
            'wait_tr069'    => 'TR069 no respondió a tiempo. Revise VPN y VLAN de gestión.',
            'wan_pppoe'     => 'No se aplicó PPPoE en la ONU.',
            'resync_config' => 'No se sincronizó; pruebe reconectar la ONU.',
            'mikrotik_rb'   => 'No se registró el usuario en el router.',
            default         => $raw !== '' ? $raw : 'No completado',
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function buildTechnicianErrorMessage(array $steps): string
    {
        foreach ($steps as $step) {
            if (($step['success'] ?? false) || ($step['optional'] ?? false)) {
                continue;
            }

            $label = $this->technicianStepLabel((string) ($step['key'] ?? ''));

            return "Instalación incompleta: {$label}. Avise a oficina si persiste.";
        }

        return 'Instalación incompleta. Avise a oficina.';
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private function recoverStepIfAlreadyApplied(array $step, bool $allowWanRecovery = true): array
    {
        if ($step['success'] ?? false) {
            return $step;
        }

        if (! $this->isRecoverableSmartoltStepFailure($step, $allowWanRecovery)) {
            return $step;
        }

        $step['success'] = true;
        $step['recovered'] = true;
        $step['message'] = 'Ya estaba configurado en la ONU.';

        return $step;
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function isRecoverableSmartoltStepFailure(array $step, bool $allowWanRecovery = true): bool
    {
        $message = strtolower((string) ($step['message'] ?? ''));

        if (str_contains($message, 'pending actions')) {
            return false;
        }

        if (($step['key'] ?? '') === 'wan_pppoe' && ! $allowWanRecovery) {
            return false;
        }

        foreach ([
            'olt_unable_to_process_command',
            "wasn't able to process",
            'already enabled',
            'already configured',
            'already in',
        ] as $needle) {
            if (str_contains($message, strtolower($needle))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function waitForTr069Ready(string $externalId, array $config, bool $isZte): array
    {
        $attempts = $isZte
            ? max(1, (int) ($config['zte_tr069_wait_attempts'] ?? 15))
            : max(1, (int) ($config['tr069_wait_attempts'] ?? 8));
        $delaySeconds = $isZte
            ? max(1, (int) ($config['zte_tr069_wait_delay_seconds'] ?? 5))
            : max(1, (int) ($config['tr069_wait_delay_seconds'] ?? 4));

        if ($isZte) {
            $extraWait = max(0, (int) ($config['zte_tr069_extra_wait_seconds'] ?? 12));
            if ($extraWait > 0) {
                sleep($extraWait);
            }
        }

        for ($i = 0; $i < $attempts; $i++) {
            $status = $this->smartoltPortal->getOnuFullStatusInfo($externalId);
            if ($this->smartoltPortal->isTr069SessionReady($status)) {
                return [
                    'key'      => 'wait_tr069',
                    'success'  => true,
                    'optional' => true,
                    'message'  => 'TR069 listo para configurar WAN.',
                ];
            }

            if ($i < $attempts - 1) {
                sleep($delaySeconds);
            }
        }

        return [
            'key'      => 'wait_tr069',
            'success'  => ! $isZte,
            'optional' => ! $isZte,
            'message'  => $isZte
                ? 'TR069 no respondió a tiempo en ONU ZTE. Revise VPN/VLAN 3002.'
                : 'TR069 aún sincronizando; se intentará WAN de todos modos.',
        ];
    }

    private function isZteOnuType(string $onuType): bool
    {
        $value = strtoupper(trim($onuType));

        if ($value === '') {
            return false;
        }

        foreach (['ZTE', 'F660', 'F680', 'F670', 'F601'] as $needle) {
            if (str_contains($value, $needle)) {
                return true;
            }
        }

        return str_starts_with($value, 'ZTEG');
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function resolveExternalId(Installation $installation, array $config): string
    {
        $stored = trim((string) ($installation->smartolt_onu_external_id ?? ''));
        if ($stored !== '') {
            return $this->sanitizeExternalId($stored);
        }

        $attempts = max(1, (int) ($config['resolve_external_id_attempts'] ?? 3));
        $delaySeconds = max(0, (int) ($config['resolve_external_id_delay_seconds'] ?? 5));

        for ($i = 0; $i < $attempts; $i++) {
            $resolved = $this->smartoltPortal->resolveOnuExternalIdBySn(
                (string) $installation->smartolt_sn,
                (string) ($installation->smartolt_olt_id ?? ''),
                (string) ($installation->smartolt_board ?? ''),
                (string) ($installation->smartolt_port ?? ''),
            );

            if ($resolved !== null && $resolved !== '') {
                return $this->sanitizeExternalId($resolved);
            }

            if ($i < $attempts - 1 && $delaySeconds > 0) {
                sleep($delaySeconds);
            }
        }

        $fallback = $this->sanitizeExternalId((string) $installation->smartolt_sn);

        if ($fallback === '') {
            throw new RuntimeException('No se pudo determinar el ONU external ID en SmartOLT.');
        }

        return $fallback;
    }

    private function sanitizeExternalId(string $value): string
    {
        return Str::upper(preg_replace('/[^A-Za-z0-9]/', '', trim($value)) ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    private function runStep(string $key, callable $callback): array
    {
        try {
            $result = $callback();

            return array_merge([
                'key'     => $key,
                'success' => (bool) ($result['success'] ?? false),
                'message' => $result['message'] ?? null,
            ], $result);
        } catch (\Throwable $e) {
            return [
                'key'     => $key,
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function runMikrotikStep(Client $client): array
    {
        try {
            $client->loadMissing(['router', 'pppoePlan']);
            $router = $client->router;
            if (! $router) {
                throw new RuntimeException('El cliente no tiene router MikroTik asignado.');
            }

            $profile = $this->resolveClientPppoeProfile($client);
            $comment = $this->resolvePppoeComment($client);

            if ($this->mikrotikPppoe->secretExists($router, (string) $client->mikrotik_user)) {
                $result = $this->mikrotikPppoe->updatePppoeSecret(
                    $router,
                    (string) $client->mikrotik_user,
                    (string) $client->mikrotik_password,
                    $profile,
                    $client->ip_address,
                    $comment,
                );
                $action = 'updated';
            } else {
                $result = $this->mikrotikPppoe->createPppoeSecret(
                    $router,
                    (string) $client->mikrotik_user,
                    (string) $client->mikrotik_password,
                    $profile,
                    $client->ip_address,
                    $comment,
                );
                $action = 'created';
            }

            return [
                'key'     => 'mikrotik_rb',
                'success' => true,
                'message' => "PPPoE {$action} en MikroTik RB.",
                'action'  => $action,
                'result'  => $result,
            ];
        } catch (\Throwable $e) {
            return [
                'key'     => 'mikrotik_rb',
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function resolveStepStatus(array $steps, string $key): string
    {
        foreach ($steps as $step) {
            if (($step['key'] ?? '') !== $key) {
                continue;
            }

            return ($step['success'] ?? false) ? self::STATUS_OK : self::STATUS_ERROR;
        }

        return self::STATUS_SKIPPED;
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     * @param  array<string, mixed>|null  $mikrotikStep
     */
    private function resolveWanStatus(array $steps, ?array $mikrotikStep): string
    {
        foreach ($steps as $step) {
            if (($step['key'] ?? '') === 'wan_pppoe') {
                return ($step['success'] ?? false) ? self::STATUS_OK : self::STATUS_ERROR;
            }
        }

        if ($mikrotikStep !== null) {
            return ($mikrotikStep['success'] ?? false) ? self::STATUS_OK : self::STATUS_ERROR;
        }

        return self::STATUS_SKIPPED;
    }

    private function resolveClientPppoeProfile(Client $client): string
    {
        $profile = trim((string) ($client->mikrotik_profile ?? ''));
        if ($profile !== '') {
            return $profile;
        }

        $profile = trim((string) ($client->pppoePlan?->perfil_mikrotik ?? '')) ?: 'default';
        $client->mikrotik_profile = $profile;
        $client->save();

        return $profile;
    }

    /**
     * Registra o actualiza el secret PPPoE en MikroTik RB (independiente de pasos SmartOLT).
     *
     * @return array<string, mixed>
     */
    public function provisionMikrotikRb(Installation $installation, ?User $actor = null): array
    {
        $installation->loadMissing(['client.router', 'client.pppoePlan']);
        $client = $installation->client;
        if (! $client) {
            throw new RuntimeException('La instalación no tiene cliente asociado.');
        }

        if ($client->tecnologia !== 'pppoe') {
            return [
                'success' => true,
                'message' => 'Cliente sin tecnología PPPoE.',
                'data'    => ['step' => null],
            ];
        }

        if (! $client->router) {
            throw new RuntimeException('El cliente no tiene router MikroTik asignado.');
        }

        if (empty($client->mikrotik_user) || empty($client->mikrotik_password)) {
            throw new RuntimeException('Faltan credenciales PPPoE del cliente.');
        }

        $step = $this->runMikrotikStep($client);
        $response = is_array($installation->smartolt_provisioning_response)
            ? $installation->smartolt_provisioning_response
            : [];
        $steps = is_array($response['steps'] ?? null) ? $response['steps'] : [];
        $steps = array_values(array_filter(
            $steps,
            fn ($row) => is_array($row) && ($row['key'] ?? '') !== 'mikrotik_rb',
        ));
        $steps[] = $step;

        $installation->update([
            'smartolt_provisioning_response' => array_merge($response, [
                'mikrotik_at' => now()->toIso8601String(),
                'actor_id'    => $actor?->id,
                'steps'       => $steps,
            ]),
            'error_mikrotik' => ($step['success'] ?? false) ? null : ($step['message'] ?? 'Error MikroTik'),
        ]);

        return [
            'success' => (bool) ($step['success'] ?? false),
            'message' => (string) ($step['message'] ?? ''),
            'data'    => ['step' => $step],
        ];
    }

    private function resolvePppoeComment(Client $client): string
    {
        return mb_strtoupper(trim($client->nombre_completo));
    }

    /**
     * @return array<string, mixed>
     */
    public function provisioningPayload(?Installation $installation): array
    {
        if (! $installation) {
            return [
                'external_id'      => null,
                'tr069_status'     => null,
                'wan_pppoe_status' => null,
                'provisioned_at'   => null,
                'steps'            => [],
            ];
        }

        $response = $installation->smartolt_provisioning_response ?? [];

        return [
            'external_id'      => $installation->smartolt_onu_external_id,
            'tr069_status'     => $installation->smartolt_tr069_status,
            'wan_pppoe_status' => $installation->smartolt_wan_pppoe_status,
            'provisioned_at'   => $installation->smartolt_tr069_provisioned_at instanceof Carbon
                ? $installation->smartolt_tr069_provisioned_at->toIso8601String()
                : null,
            'steps'            => $response['steps'] ?? [],
            'last_message'     => collect($response['steps'] ?? [])->last()['message'] ?? null,
        ];
    }
}
