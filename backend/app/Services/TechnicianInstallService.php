<?php

namespace App\Services;

use App\Exceptions\TechnicianInstallException;
use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use App\Support\OnuSerialNormalizer;
use RuntimeException;
use Throwable;

class TechnicianInstallService
{
    public function __construct(
        private readonly InstallationService $installations,
        private readonly InstallationSmartoltService $smartolt,
        private readonly SmartoltPortalService $smartoltPortal,
        private readonly SmartoltSettingsService $smartoltSettings,
        private readonly SmartoltOnuProvisioningService $provisioning,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function previewOnu(Client $client, User $technician, string $rawSn): array
    {
        $this->installations->assertCanAccessClient($client, $technician);

        $scanned = OnuSerialNormalizer::extractFromScan($rawSn);
        if ($scanned === '') {
            throw new RuntimeException('Ingrese o escanee el número de serie de la ONU.');
        }

        $onu = $this->smartoltPortal->findOnuBySn($scanned, true);
        if ($onu === null) {
            return [
                'found'         => false,
                'scanned_sn'    => $scanned,
                'normalized_sn' => OnuSerialNormalizer::primary($scanned),
                'candidates'    => OnuSerialNormalizer::candidates($scanned),
                'message'       => 'ONU no encontrada en SmartOLT. Verifique que esté pendiente en la OLT o que el SN sea correcto.',
            ];
        }

        $canonicalSn = strtoupper(trim((string) ($onu['sn'] ?? OnuSerialNormalizer::primary($scanned))));
        $linkedSn = strtoupper(trim((string) ($client->installations()->latest('id')->first()?->smartolt_sn ?? '')));
        $matchesLinked = $linkedSn !== '' && OnuSerialNormalizer::matches($linkedSn, $canonicalSn);

        return [
            'found'              => true,
            'scanned_sn'         => $scanned,
            'normalized_sn'      => $canonicalSn,
            'candidates'         => OnuSerialNormalizer::candidates($scanned),
            'matches_linked'     => $matchesLinked,
            'already_authorized' => ($onu['already_authorized'] ?? false) === true,
            'lookup_source'      => $onu['lookup_source'] ?? null,
            'onu'                => [
                'sn'       => $canonicalSn,
                'onu_type' => $onu['onu_type'] ?? null,
                'olt_id'   => $onu['olt_id'] ?? null,
                'olt'      => $onu['olt'] ?? $onu['olt_name'] ?? null,
                'board'    => $onu['board'] ?? null,
                'port'     => $onu['port'] ?? null,
                'pon_type' => $onu['pon_type'] ?? null,
                'status'   => ($onu['already_authorized'] ?? false) ? 'autorizada' : 'pendiente',
            ],
            'message'            => ($onu['already_authorized'] ?? false)
                ? 'ONU registrada en la red. Confirme el serial y pulse Instalar.'
                : 'ONU detectada en la fibra. Confirme el serial y pulse Instalar.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function instalar(Client $client, User $technician, string $rawSn): array
    {
        $summary = $this->initialProgressSummary();

        try {
            return $this->runInstall($client, $technician, $rawSn, $summary);
        } catch (TechnicianInstallException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new TechnicianInstallException(
                $e->getMessage(),
                failedStep: $this->guessFailedStep($summary),
                summary: $summary,
                context: ['exception' => class_basename($e)],
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $summary
     * @return array<string, mixed>
     */
    private function runInstall(Client $client, User $technician, string $rawSn, array &$summary): array
    {
        $this->installations->assertCanAccessClient($client, $technician);
        $client->load(['router', 'pppoePlan', 'ipPoolAddress']);

        $installation = $client->installations()->latest('id')->first();
        if (! $installation) {
            $this->fail($summary, 'validar', 'No hay registro de instalación para este cliente.');
        }

        if ($installation->estado === 'completado') {
            $this->fail($summary, 'validar', 'Esta instalación ya está completada.');
        }

        $this->markStep($summary, 'validar', true, 'Datos del cliente listos.');
        $this->assertPreAltaReady($client);

        $scanned = OnuSerialNormalizer::extractFromScan($rawSn);
        if ($scanned === '') {
            $this->fail($summary, 'validar', 'Ingrese o escanee el número de serie de la ONU.');
        }

        $preview = $this->previewOnu($client, $technician, $scanned);
        if (! ($preview['found'] ?? false)) {
            $this->fail($summary, 'vincular_onu', $preview['message'] ?? 'ONU no encontrada en SmartOLT.');
        }

        $onu = $this->smartoltPortal->findOnuBySn($scanned, true);
        if ($onu === null) {
            $this->fail($summary, 'vincular_onu', 'ONU no encontrada en SmartOLT.');
        }

        $this->ensureInstallationStarted($client, $installation, $technician);
        $installation = $installation->fresh();

        try {
            $this->ensureOnuLinked($installation, $onu, $scanned);
        } catch (RuntimeException $e) {
            $this->fail($summary, 'vincular_onu', $e->getMessage());
        }

        $installation = $installation->fresh(['client']);
        $this->markStep($summary, 'vincular_onu', true, 'ONU vinculada al cliente.');

        if ($this->needsSmartoltAuthorization($installation)) {
            try {
                $oltId = (string) ($installation->smartolt_olt_id ?? $onu['olt_id'] ?? '');
                $onuType = (string) ($onu['onu_type'] ?? $installation->smartolt_onu_type ?? '');
                $preset = $this->smartoltSettings->resolveAuthorizationPresetForOlt($oltId, $onuType);

                $authorizeResult = $this->smartolt->authorizeOnu($installation, [
                    'authorization_preset_id' => $preset['id'],
                ]);

                if (! ($authorizeResult['success'] ?? false)) {
                    $this->fail(
                        $summary,
                        'autorizar',
                        $authorizeResult['message'] ?? 'No se pudo autorizar la ONU en SmartOLT.',
                        ['smartolt' => $authorizeResult['data']['smartolt'] ?? null],
                    );
                }
            } catch (RuntimeException $e) {
                $this->fail($summary, 'autorizar', $e->getMessage());
            }

            $this->markStep($summary, 'autorizar', true, 'ONU registrada en SmartOLT.');
        } else {
            $this->markStep($summary, 'autorizar', true, 'ONU ya estaba registrada en SmartOLT.');
        }

        $installation = $installation->fresh(['client.router', 'client.pppoePlan']);

        $provisionResult = $this->provisioning->provisionInstallation($installation, $technician, true);
        $provisionSummary = $provisionResult['data']['steps_summary'] ?? [];

        if ($provisionSummary !== []) {
            foreach ($provisionSummary as $subStep) {
                $summary[] = [
                    'key'      => 'provision_' . ($subStep['key'] ?? 'paso'),
                    'label'    => $subStep['label'] ?? 'Configuración ONU',
                    'ok'       => (bool) ($subStep['ok'] ?? false),
                    'optional' => (bool) ($subStep['optional'] ?? false),
                    'detail'   => $subStep['detail'] ?? '',
                ];
            }
        }

        if (! ($provisionResult['success'] ?? false)) {
            $this->fail(
                $summary,
                'aprovisionar',
                $provisionResult['message'] ?? 'No se pudo configurar la ONU ni el router.',
                ['provision' => $provisionResult['data'] ?? null],
            );
        }

        $this->markStep($summary, 'aprovisionar', true, 'ONU y router configurados.');

        $this->saveMobileWizardMeta($installation, $technician, $scanned, $preview);

        $installation = $installation->fresh();
        if (trim((string) $installation->comentario_final) === '') {
            $installation->update([
                'comentario_final' => 'Instalación móvil ONU ' . ($preview['normalized_sn'] ?? $scanned),
            ]);
        }

        if ($installation->estado === 'finalizado') {
            $installation->update(['estado' => 'en_proceso']);
            if (! in_array($client->estado, ['activo', 'suspendido', 'moroso'], true)) {
                $client->update(['estado' => 'en_proceso']);
            }
        }

        try {
            $detail = $this->installations->completar($client->fresh(['router', 'pppoePlan', 'ipPoolAddress']), $technician);
        } catch (RuntimeException $e) {
            $this->fail($summary, 'activar', $e->getMessage());
        }

        $this->markStep($summary, 'activar', true, 'Cliente activo con servicio.');

        return [
            'success' => true,
            'message' => 'Instalación completada. El cliente ya tiene servicio activo.',
            'data'    => $detail,
            'summary' => $summary,
            'steps'   => [
                'onu_preview' => $preview,
                'provision'   => $provisionResult,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function initialProgressSummary(): array
    {
        return [
            ['key' => 'validar', 'label' => 'Validar cliente', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
            ['key' => 'vincular_onu', 'label' => 'Vincular ONU', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
            ['key' => 'autorizar', 'label' => 'Registrar en SmartOLT', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
            ['key' => 'aprovisionar', 'label' => 'Configurar ONU y router', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
            ['key' => 'activar', 'label' => 'Activar cliente', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $summary
     * @param  array<string, mixed>  $context
     */
    private function fail(array $summary, string $stepKey, string $message, array $context = []): never
    {
        foreach ($summary as &$row) {
            if (($row['key'] ?? '') === $stepKey) {
                $row['ok'] = false;
                $row['detail'] = $message;
            }
        }
        unset($row);

        throw new TechnicianInstallException($message, $stepKey, $summary, $context);
    }

    /**
     * @param  array<int, array<string, mixed>>  $summary
     */
    private function markStep(array &$summary, string $stepKey, bool $ok, string $detail): void
    {
        foreach ($summary as &$row) {
            if (($row['key'] ?? '') !== $stepKey) {
                continue;
            }

            $row['ok'] = $ok;
            $row['detail'] = $detail;
        }
        unset($row);
    }

    /**
     * @param  array<int, array<string, mixed>>  $summary
     */
    private function guessFailedStep(array $summary): ?string
    {
        foreach ($summary as $row) {
            if (! ($row['ok'] ?? false) && ($row['detail'] ?? '') !== 'Pendiente') {
                return (string) ($row['key'] ?? null);
            }
        }

        foreach ($summary as $row) {
            if (! ($row['ok'] ?? false)) {
                return (string) ($row['key'] ?? null);
            }
        }

        return null;
    }

    private function assertPreAltaReady(Client $client): void
    {
        if ($client->tecnologia !== 'pppoe') {
            return;
        }

        if (empty($client->mikrotik_user) || empty($client->mikrotik_password)) {
            throw new RuntimeException('Faltan credenciales PPPoE. Complete la pre-alta en oficina.');
        }

        $profile = trim((string) ($client->mikrotik_profile ?? $client->pppoePlan?->perfil_mikrotik ?? ''));
        if ($profile === '') {
            throw new RuntimeException('Falta perfil PPPoE. Complete la pre-alta en oficina.');
        }
    }

    private function ensureInstallationStarted(Client $client, Installation $installation, User $technician): void
    {
        if (in_array($installation->estado, ['en_proceso', 'finalizado'], true)) {
            return;
        }

        if (in_array($installation->estado, ['pendiente', 'en_camino'], true)
            && ! in_array($client->estado, ['activo', 'rechazada', 'cancelada'], true)
        ) {
            $this->installations->iniciar($client, $technician);
        }
    }

    /**
     * @param  array<string, mixed>  $onu
     */
    private function ensureOnuLinked(Installation $installation, array $onu, string $scannedSn): void
    {
        $canonicalSn = strtoupper(trim((string) ($onu['sn'] ?? OnuSerialNormalizer::primary($scannedSn))));
        $currentSn = strtoupper(trim((string) ($installation->smartolt_sn ?? '')));

        if ($currentSn !== '' && OnuSerialNormalizer::matches($currentSn, $canonicalSn)) {
            if ($installation->smartolt_authorized_at === null) {
                $this->smartolt->retryNetworkAssignment($installation);
            }

            return;
        }

        if ($installation->smartolt_authorized_at !== null) {
            throw new RuntimeException('La instalación ya tiene otra ONU autorizada. Contacte a oficina.');
        }

        $result = $this->smartolt->linkOnu($installation, [
            'sn'       => $scannedSn,
            'olt_id'   => (string) ($onu['olt_id'] ?? ''),
            'olt_name' => $onu['olt'] ?? $onu['olt_name'] ?? null,
            'board'    => (string) ($onu['board'] ?? ''),
            'port'     => (string) ($onu['port'] ?? ''),
            'pon_type' => (string) ($onu['pon_type'] ?? 'gpon'),
            'onu_type' => $onu['onu_type'] ?? null,
        ]);

        if (! ($result['success'] ?? true)) {
            throw new RuntimeException($result['message'] ?? 'No se pudo vincular la ONU.');
        }
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    private function saveMobileWizardMeta(Installation $installation, User $technician, string $scannedSn, array $preview): void
    {
        $wizard = $installation->wizard_data ?? [];
        $wizard['instalacion_movil'] = [
            'scanned_sn'    => $scannedSn,
            'normalized_sn' => $preview['normalized_sn'] ?? OnuSerialNormalizer::primary($scannedSn),
            'scanned_at'    => now()->toIso8601String(),
            'actor_id'      => $technician->id,
            'actor_name'    => $technician->name,
        ];

        $installation->update(['wizard_data' => $wizard]);
    }

    private function needsSmartoltAuthorization(Installation $installation): bool
    {
        if ($installation->smartolt_authorized_at === null) {
            return true;
        }

        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        if ($sn === '') {
            return false;
        }

        return $this->smartoltPortal->findPendingOnuBySn($sn, true) !== null;
    }
}
