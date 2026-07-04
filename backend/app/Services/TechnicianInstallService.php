<?php

namespace App\Services;

use App\Exceptions\TechnicianInstallException;
use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use App\Support\OnuSerialNormalizer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TechnicianInstallService
{
    public const FASE_EVIDENCIAS = 'evidencias';

    public const FASE_ONU = 'onu';

    public const FASE_PREINSTALADA = 'preinstalada';

    public const FASE_ACTIVADA = 'activada';

    public const FASE_COMPLETADA = 'completada';

    public function __construct(
        private readonly InstallationService $installations,
        private readonly InstallationFieldEvidenceService $fieldEvidence,
        private readonly InstallationSmartoltService $smartolt,
        private readonly SmartoltPortalService $smartoltPortal,
        private readonly SmartoltSettingsService $smartoltSettings,
        private readonly SmartoltOnuProvisioningService $provisioning,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function faseMovil(Client $client, User $technician): array
    {
        $this->installations->assertCanAccessClient($client, $technician);
        $client->load(['installations' => fn ($q) => $q->latest('id')->limit(1)]);
        $installation = $client->installations->first();

        if ($installation && $this->isMobileInstallClosed($client, $installation)) {
            $installationFresh = $installation->fresh(['client']);

            return [
                'fase'           => self::FASE_COMPLETADA,
                'path'           => $this->pathForFase($client->id, self::FASE_COMPLETADA),
                'evidencias'     => $this->fieldEvidence->statusForClient($client),
                'can_cambiar_onu'=> false,
                'preinstalacion' => $this->buildPreinstalacionPayload($client, $installationFresh, fetchLiveRx: false),
            ];
        }

        if ($installation) {
            $sn = trim((string) ($installation->smartolt_sn ?? ''));
            if ($sn !== '' && $installation->smartolt_authorized_at !== null) {
                $this->syncSmartoltAuthorizationIfAlreadyDone($installation);
                $installation = $installation->fresh();

                if ($this->reconcileGhostSmartoltLink($installation)) {
                    $installation = $installation->fresh();
                }
            } elseif ($sn !== '' && $installation->smartolt_authorized_at === null) {
                $this->syncSmartoltAuthorizationIfAlreadyDone($installation);
                $installation = $installation->fresh();
            }
        }
        $fase = $this->resolveFaseMovil($client, $installation);

        $installationFresh = $installation?->fresh(['client']);

        return [
            'fase'           => $fase,
            'path'           => $this->pathForFase($client->id, $fase),
            'evidencias'     => $this->fieldEvidence->statusForClient($client),
            'can_cambiar_onu'=> $installationFresh
                ? $this->smartolt->canUnlinkOnuPreinstalacion($installationFresh)
                : false,
            'preinstalacion' => in_array($fase, [self::FASE_PREINSTALADA, self::FASE_COMPLETADA], true)
                ? $this->buildPreinstalacionPayload($client, $installationFresh, fetchLiveRx: false)
                : null,
        ];
    }

    /**
     * Fase 2/3: quitar vínculo de ONU preinstalada para escanear otra (solo antes de finalizar).
     *
     * @return array<string, mixed>
     */
    public function desvincularOnuPreinstalacion(Client $client, User $technician): array
    {
        $this->installations->assertCanAccessClient($client, $technician);
        $this->assertFieldEvidencesReady($client);

        $installation = $this->requireInstallation($client)->load('client');
        $result = $this->smartolt->unlinkOnuPreinstalacion($installation, $technician);
        $this->resetMobileWizardPreinstalacion($installation->fresh(), $technician);

        return [
            'success'     => true,
            'message'     => $result['message'],
            'previous_sn' => $result['previous_sn'] ?? null,
            'data'        => $this->faseMovil($client->fresh(), $technician),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function previewOnu(Client $client, User $technician, string $rawSn): array
    {
        $this->installations->assertCanAccessClient($client, $technician);

        $scanned = OnuSerialNormalizer::extractFromScan($rawSn);
        if ($scanned === '' || ! OnuSerialNormalizer::isLikelyOnuSerial($scanned)) {
            throw new RuntimeException('Ingrese o escanee el número de serie de la ONU.');
        }

        $scanned = OnuSerialNormalizer::primary($scanned);

        $onu = $this->resolveOnuLookupForInstall($scanned);
        if ($onu === null) {
            return [
                'found'         => false,
                'scanned_sn'    => $scanned,
                'normalized_sn' => OnuSerialNormalizer::primary($scanned),
                'candidates'    => OnuSerialNormalizer::candidates($scanned),
                'message'       => 'ONU no encontrada en SmartOLT. Verifique que esté pendiente en la OLT o que el SN sea correcto.',
            ];
        }

        return $this->buildInstallPreviewFromOnu($client, $scanned, $onu);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveOnuLookupForInstall(string $scanned): ?array
    {
        $onu = $this->smartoltPortal->findOnuBySnForInstall($scanned, false);

        return $onu ?? $this->smartoltPortal->findOnuBySnForInstall($scanned, true);
    }

    /**
     * @param  array<string, mixed>  $onu
     * @return array<string, mixed>
     */
    private function buildInstallPreviewFromOnu(Client $client, string $scanned, array $onu): array
    {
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
                ? 'ONU registrada en la red. Confirme el serial y pulse Preinstalar.'
                : 'ONU detectada en la fibra. Confirme el serial y pulse Preinstalar.',
        ];
    }

    /**
     * Fase 2 → 3: vincular ONU y autorizar en SmartOLT (sin MikroTik ni activación).
     *
     * @return array<string, mixed>
     */
    public function preinstalar(Client $client, User $technician, string $rawSn): array
    {
        try {
            return $this->runPreinstalar($client, $technician, $rawSn);
        } catch (TechnicianInstallException $e) {
            if ($recovery = $this->recoverPreinstalarIfAlreadyDone($client, $rawSn)) {
                return $recovery;
            }

            throw $e;
        } catch (Throwable $e) {
            if ($recovery = $this->recoverPreinstalarIfAlreadyDone($client, $rawSn)) {
                return $recovery;
            }

            throw new TechnicianInstallException($e->getMessage(), 'preinstalar', [], [
                'exception' => class_basename($e),
            ]);
        }
    }

    /**
     * Sincroniza preinstalación desde SmartOLT (útil tras timeout o corte de red).
     *
     * @return array<string, mixed>
     */
    public function verificarPreinstalacion(Client $client, User $technician, ?string $rawSn = null, bool $pollRx = false): array
    {
        $this->installations->assertCanAccessClient($client, $technician);

        $installation = $this->requireInstallation($client);
        if ($installation->estado === 'completado') {
            throw new RuntimeException('Esta instalación ya está completada.');
        }

        $sn = $this->resolveScannedSnForRecovery($installation, $rawSn);
        if ($sn === '') {
            throw new RuntimeException('Indique el serial de la ONU o escanéela antes de verificar.');
        }

        if ($installation->smartolt_authorized_at !== null && trim((string) $installation->smartolt_sn) !== '') {
            if ($pollRx) {
                $this->refreshRxReadings($installation, withPoll: true);
                $installation = $installation->fresh();
            }

            $payload = $this->buildPreinstalacionPayload($client, $installation, fetchLiveRx: $pollRx);

            return [
                'success'   => true,
                'message'   => 'ONU ya registrada. Puede continuar con la instalación.',
                'data'      => $payload,
                'recovered' => true,
            ];
        }

        $synced = $this->attemptSyncPreinstalacionFromSmartolt($client, $installation, $sn, $technician);
        $installation = $installation->fresh();

        if (! $synced || $installation->smartolt_authorized_at === null || trim((string) $installation->smartolt_sn) === '') {
            throw new RuntimeException(
                'La ONU aún no aparece autorizada en SmartOLT para esta instalación. Revise el serial y la señal en la OLT.'
            );
        }

        if ($pollRx) {
            $this->refreshRxReadings($installation, withPoll: true);
            $installation = $installation->fresh();
        }

        $preview = $this->previewOnu($client, $technician, $sn);
        $this->saveMobileWizardMeta(
            $installation,
            $technician,
            $sn,
            is_array($preview) ? $preview : ['normalized_sn' => OnuSerialNormalizer::primary($sn)],
            self::FASE_PREINSTALADA,
        );

        $payload = $this->buildPreinstalacionPayload($client, $installation->fresh(), fetchLiveRx: $pollRx);

        return [
            'success'   => true,
            'message'   => 'ONU verificada en SmartOLT. Puede continuar con la instalación.',
            'data'      => $payload,
            'recovered' => true,
        ];
    }

    /**
     * Fase 3: refrescar lectura de potencia y datos SmartOLT.
     *
     * @return array<string, mixed>
     */
    public function estadoPreinstalacion(Client $client, User $technician, bool $pollRx = false): array
    {
        $this->installations->assertCanAccessClient($client, $technician);
        $installation = $this->requireInstallation($client);

        if (trim((string) ($installation->smartolt_sn ?? '')) === '') {
            throw new RuntimeException('Aún no hay ONU vinculada. Escanee el serial primero.');
        }

        $this->refreshRxReadings($installation, withPoll: $pollRx);

        $payload = $this->buildPreinstalacionPayload($client, $installation->fresh(), fetchLiveRx: false);
        $payload['rx_source'] = ($payload['rx_signal']['has_both_readings'] ?? false)
            ? ($pollRx ? 'obtener_estado_poll' : 'obtener_estado_live')
            : 'obtener_estado_escalado';

        return [
            'success' => true,
            'message' => ($payload['rx_signal']['has_both_readings'] ?? false)
                ? 'Potencia actualizada desde SmartOLT (Obtener estado).'
                : 'Consulta enviada a SmartOLT. Si no hay lectura, espere unos segundos y pulse Actualizar de nuevo.',
            'data'    => $payload,
        ];
    }

    /**
     * Fase 3: MikroTik + aprovisionar + activar (requiere potencia en rango).
     *
     * @return array<string, mixed>
     */
    public function finalizar(Client $client, User $technician): array
    {
        $summary = $this->initialFinalizarSummary();

        try {
            return $this->runFinalizar($client, $technician, $summary);
        } catch (TechnicianInstallException $e) {
            if ($recovery = $this->recoverFinalizarIfAlreadyDone($client, $technician, $summary)) {
                return $recovery;
            }

            throw $e;
        } catch (Throwable $e) {
            if ($recovery = $this->recoverFinalizarIfAlreadyDone($client, $technician, $summary)) {
                return $recovery;
            }

            throw new TechnicianInstallException(
                $e->getMessage(),
                failedStep: $this->guessFailedStep($summary),
                summary: $summary,
                context: ['exception' => class_basename($e)],
            );
        }
    }

    /**
     * @deprecated Use preinstalar() + finalizar()
     *
     * @return array<string, mixed>
     */
    public function instalar(Client $client, User $technician, string $rawSn): array
    {
        $this->preinstalar($client, $technician, $rawSn);

        return $this->finalizar($client, $technician);
    }

    /**
     * @return array<string, mixed>
     */
    private function runPreinstalar(Client $client, User $technician, string $rawSn): array
    {
        $this->installations->assertCanAccessClient($client, $technician);
        $this->assertFieldEvidencesReady($client);

        $installation = $this->requireInstallation($client);
        if ($installation->estado === 'completado') {
            throw new RuntimeException('Esta instalación ya está completada.');
        }

        $scanned = OnuSerialNormalizer::extractFromScan($rawSn);
        if ($scanned === '') {
            throw new RuntimeException('Ingrese o escanee el número de serie de la ONU.');
        }

        $onu = $this->resolveOnuLookupForInstall(OnuSerialNormalizer::primary($scanned));
        if ($onu === null) {
            throw new RuntimeException('ONU no encontrada en SmartOLT.');
        }

        $preview = $this->buildInstallPreviewFromOnu($client, $scanned, $onu);
        if (! ($preview['found'] ?? false)) {
            throw new RuntimeException($preview['message'] ?? 'ONU no encontrada en SmartOLT.');
        }

        $this->ensureInstallationStarted($client, $installation, $technician);
        $installation = $installation->fresh();

        try {
            $this->ensureOnuLinked($installation, $onu, $scanned, trustResolvedOnu: true);
        } catch (RuntimeException $e) {
            throw new TechnicianInstallException($e->getMessage(), 'vincular_onu');
        }

        $installation = $installation->fresh(['client']);

        if ($this->needsSmartoltAuthorization($installation, $onu)) {
            try {
                $oltId = (string) ($installation->smartolt_olt_id ?? $onu['olt_id'] ?? '');
                $onuType = (string) ($onu['onu_type'] ?? $installation->smartolt_onu_type ?? '');
                $preset = $this->smartoltSettings->resolveAuthorizationPresetForOlt($oltId, $onuType);

                $authorizeResult = $this->smartolt->authorizeOnu($installation, [
                    'authorization_preset_id' => $preset['id'],
                    'skip_side_effects'       => true,
                    'known_pending'           => $this->extractKnownPendingOnu($onu),
                ]);

                if (! ($authorizeResult['success'] ?? false)
                    && ! $this->syncSmartoltAuthorizationIfAlreadyDone($installation->fresh())
                ) {
                    throw new RuntimeException(
                        $authorizeResult['message'] ?? 'No se pudo autorizar la ONU en SmartOLT.'
                    );
                }
            } catch (RuntimeException $e) {
                if ($this->syncSmartoltAuthorizationIfAlreadyDone($installation->fresh())) {
                    // SmartOLT autorizó pero la respuesta fue ambigua o tardó; estado sincronizado.
                } else {
                    throw new TechnicianInstallException($e->getMessage(), 'autorizar');
                }
            }
        } elseif ($installation->smartolt_authorized_at === null) {
            $this->syncSmartoltAuthorizationIfAlreadyDone($installation->fresh());
        }

        $installation = $installation->fresh();

        if ($installation->smartolt_authorized_at === null) {
            $this->syncSmartoltAuthorizationIfAlreadyDone($installation);
            $installation = $installation->fresh();
        }

        if ($installation->smartolt_authorized_at === null) {
            throw new TechnicianInstallException(
                'SmartOLT no devolvió confirmación de autorización. Pulse «Verificar estado» o espere unos segundos.',
                'autorizar',
            );
        }

        // Persistir fase en BD en cuanto SmartOLT autoriza (recuperación móvil si corta la red).
        $this->saveMobileWizardMeta(
            $installation->fresh(),
            $technician,
            $scanned,
            $preview,
            self::FASE_PREINSTALADA,
        );

        // La potencia óptica se lee en fase 3 (evita timeout en móvil con datos lentos).
        $payload = $this->buildPreinstalacionPayload(
            $client,
            $installation->fresh(),
            fetchLiveRx: false,
        );

        return [
            'success'  => true,
            'message'  => 'ONU registrada en SmartOLT. Continúe en la fase 3 para verificar potencia.',
            'data'     => $payload,
            'recovered'=> false,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $summary
     * @return array<string, mixed>
     */
    private function runFinalizar(Client $client, User $technician, array &$summary): array
    {
        $this->installations->assertCanAccessClient($client, $technician);
        $client->load(['router', 'pppoePlan', 'ipPoolAddress']);

        $installation = $this->requireInstallation($client);
        if ($installation->estado === 'completado') {
            $detail = $this->installations->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
            ]));

            if ($this->isServiceActivated($client, $installation)) {
                return [
                    'success' => true,
                    'message' => 'La instalación ya estaba completada.',
                    'data'    => $detail,
                    'summary' => $summary,
                    'fase'    => self::FASE_COMPLETADA,
                ];
            }

            return [
                'success' => true,
                'message' => 'La instalación ya estaba completada.',
                'data'    => $detail,
                'summary' => $summary,
            ];
        }

        if ($installation->smartolt_authorized_at === null || trim((string) $installation->smartolt_sn) === '') {
            $this->fail($summary, 'validar', 'Debe preinstalar la ONU en SmartOLT antes de terminar.');
        }

        $this->markStep($summary, 'validar', true, 'Preinstalación SmartOLT lista.');
        $this->ensurePppoeCredentials($client);
        $client = $client->fresh(['router', 'pppoePlan', 'ipPoolAddress']);

        $rxSignal = $this->buildRxPayloadFromInstallation($installation);
        if (! ($rxSignal['has_both_readings'] ?? false) || ! $this->installationRxFresh($installation)) {
            $this->refreshRxReadings($installation, withPoll: false);
            $installation = $installation->fresh();
            $rxSignal = $this->buildRxPayloadFromInstallation($installation);
        }

        if (! ($rxSignal['has_both_readings'] ?? false)) {
            $this->refreshRxReadings($installation, withPoll: true);
            $installation = $installation->fresh();
            $rxSignal = $this->buildRxPayloadFromInstallation($installation);
        }

        if (! ($rxSignal['has_both_readings'] ?? false)) {
            $this->fail(
                $summary,
                'rx_optica',
                'Sin lectura óptica completa (ONU y OLT). Espere unos segundos y pulse Actualizar lectura.',
            );
        }

        if (! ($rxSignal['ok'] ?? false)) {
            $threshold = $rxSignal['threshold_dbm'] ?? SmartoltPortalService::RX_THRESHOLD_DBM;
            $this->fail(
                $summary,
                'rx_optica',
                "Potencia fuera de rango. Revise empalmes y fibra. Ambas lecturas deben ser mejores que {$threshold} dBm.",
            );
        }

        $this->markStep($summary, 'rx_optica', true, $rxSignal['display'] ?? 'Potencia en rango.');

        $installation = $installation->fresh(['client.router', 'client.pppoePlan']);

        if ($client->tecnologia === 'pppoe' && $client->router) {
            try {
                $mikrotikResult = $this->provisioning->provisionMikrotikRb($installation, $technician);
            } catch (RuntimeException $e) {
                $this->fail($summary, 'mikrotik', $e->getMessage());
            }

            if (! ($mikrotikResult['success'] ?? false)) {
                $this->fail(
                    $summary,
                    'mikrotik',
                    $mikrotikResult['message'] ?? 'No se pudo crear el usuario PPPoE en MikroTik.',
                );
            }

            $this->markStep($summary, 'mikrotik', true, $mikrotikResult['message'] ?? 'PPPoE en MikroTik.');
        } else {
            $this->markStep($summary, 'mikrotik', true, 'Sin PPPoE o router asignado.');
        }

        $installation = $installation->fresh(['client.router', 'client.pppoePlan']);
        $provisionResult = $this->provisioning->provisionInstallation($installation, $technician, true, skipMikrotik: true);
        $provisionSummary = $provisionResult['data']['steps_summary'] ?? [];

        foreach ($provisionSummary as $subStep) {
            $summary[] = [
                'key'      => 'provision_' . ($subStep['key'] ?? 'paso'),
                'label'    => $subStep['label'] ?? 'Configuración ONU',
                'ok'       => (bool) ($subStep['ok'] ?? false),
                'optional' => (bool) ($subStep['optional'] ?? false),
                'detail'   => $subStep['detail'] ?? '',
            ];
        }

        if (! ($provisionResult['success'] ?? false)) {
            $this->fail(
                $summary,
                'aprovisionar',
                $this->humanizeProvisionError($provisionResult['message'] ?? 'No se pudo configurar la ONU.'),
                ['provision' => $provisionResult['data'] ?? null],
            );
        }

        $this->markStep($summary, 'aprovisionar', true, 'ONU configurada.');

        $installation = $installation->fresh();
        if (trim((string) $installation->comentario_final) === '') {
            $sn = trim((string) $installation->smartolt_sn);
            $installation->update([
                'comentario_final' => 'Instalación móvil ONU ' . ($sn !== '' ? $sn : 'campo'),
            ]);
        }

        if ($installation->estado === 'finalizado') {
            $installation->update(['estado' => 'en_proceso']);
            if (! in_array($client->estado, ['activo', 'suspendido', 'moroso'], true)) {
                $client->update(['estado' => 'en_proceso']);
            }
        }

        try {
            $detail = $this->installations->completar(
                $client->fresh(['router', 'pppoePlan', 'ipPoolAddress']),
                $technician,
            );
        } catch (RuntimeException $e) {
            $this->fail($summary, 'activar', $e->getMessage());
        }

        $this->markStep($summary, 'activar', true, 'Cliente activo con servicio.');
        $this->markMobileInstallCompleted($installation->fresh(), $technician);

        return [
            'success' => true,
            'message' => 'Instalación realizada correctamente. El servicio está activo.',
            'data'    => $detail,
            'summary' => $summary,
            'fase'    => self::FASE_COMPLETADA,
        ];
    }

    private function humanizeProvisionError(string $message): string
    {
        if (str_contains($message, 'Instalación incompleta')) {
            return 'No se pudo completar la configuración de la ONU. Verifique conexión y vuelva a intentar.';
        }

        return $message;
    }

    private function requireInstallation(Client $client): Installation
    {
        $installation = $client->installations()->latest('id')->first();
        if (! $installation) {
            throw new RuntimeException('No hay registro de instalación para este cliente.');
        }

        return $installation;
    }

    private function resolveFaseMovil(Client $client, ?Installation $installation): string
    {
        if ($this->isMobileInstallClosed($client, $installation)) {
            return self::FASE_COMPLETADA;
        }

        $evidencias = $this->fieldEvidence->statusForClient($client);
        if (! ($evidencias['ready_for_onu'] ?? false)) {
            return self::FASE_EVIDENCIAS;
        }

        if (! $installation
            || $installation->smartolt_authorized_at === null
            || trim((string) ($installation->smartolt_sn ?? '')) === ''
        ) {
            return self::FASE_ONU;
        }

        return self::FASE_PREINSTALADA;
    }

    private function isServiceActivated(Client $client, Installation $installation): bool
    {
        return $client->estado === 'activo' && $installation->estado === 'completado';
    }

    private function isMobileInstallClosed(Client $client, ?Installation $installation): bool
    {
        if (! $installation) {
            return true;
        }

        if ($installation->estado === 'completado') {
            return true;
        }

        if ($this->isServiceActivated($client, $installation)) {
            return true;
        }

        $wizard = $installation->wizard_data['instalacion_movil'] ?? [];
        if (! empty($wizard['cerrada_at'])) {
            return true;
        }

        if (! empty($wizard['activada_at'])
            && in_array($wizard['fase'] ?? '', [self::FASE_ACTIVADA, self::FASE_COMPLETADA], true)
        ) {
            return true;
        }

        if ($installation->estado === 'completado' && empty($wizard['fase'])) {
            return true;
        }

        return false;
    }

    private function pathForFase(int $clientId, string $fase): string
    {
        return match ($fase) {
            self::FASE_EVIDENCIAS   => "/tecnico/instalaciones/{$clientId}/evidencias",
            self::FASE_ONU          => "/tecnico/instalaciones/{$clientId}/atender",
            self::FASE_PREINSTALADA => "/tecnico/instalaciones/{$clientId}/instalar",
            default                 => "/tecnico/instalaciones/{$clientId}/instalar",
        };
    }

    private function markMobileInstallCompleted(Installation $installation, User $technician): void
    {
        $wizard = $installation->wizard_data ?? [];
        $wizard['instalacion_movil'] = array_merge($wizard['instalacion_movil'] ?? [], [
            'fase'           => self::FASE_COMPLETADA,
            'activada_at'    => $wizard['instalacion_movil']['activada_at'] ?? now()->toIso8601String(),
            'cerrada_at'     => now()->toIso8601String(),
            'cerrada_por_id' => $technician->id,
            'cerrada_por'    => $technician->name,
            'completada_at'  => now()->toIso8601String(),
        ]);

        $installation->update(['wizard_data' => $wizard]);
    }

    private function refreshRxReadings(Installation $installation, bool $withPoll = false): void
    {
        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        if ($sn === '' || $installation->smartolt_authorized_at === null) {
            return;
        }

        try {
            $config = $this->smartoltSettings->getProvisioningConfig();
            $externalId = $this->resolveOnuExternalId($installation);
            $oltId = (string) ($installation->smartolt_olt_id ?? '');
            $board = (string) ($installation->smartolt_board ?? '');
            $port = (string) ($installation->smartolt_port ?? '');
            $pollAttempts = max(2, min(6, (int) ($config['rx_poll_attempts'] ?? 4)));
            $pollDelaySeconds = max(2, (int) ($config['rx_poll_delay_seconds'] ?? 4));

            $onu = $this->smartoltPortal->fetchOnuRxForInstallation(
                $sn,
                $externalId,
                $oltId,
                $board,
                $port,
                usePoll: $withPoll,
                pollAttempts: $withPoll ? $pollAttempts : 2,
                pollDelaySeconds: $withPoll ? $pollDelaySeconds : 2,
            );

            if ($onu !== null) {
                $this->persistRxFromOnu($installation, $onu);
            }

            if ($withPoll) {
                return;
            }

            $rxSignal = $this->smartoltPortal->resolveDualRxForOnu($onu ?? []);
            if ($rxSignal['has_both_readings'] ?? false) {
                return;
            }

            $polled = $this->smartoltPortal->fetchOnuRxForInstallation(
                $sn,
                $externalId,
                $oltId,
                $board,
                $port,
                usePoll: true,
                pollAttempts: 2,
                pollDelaySeconds: 2,
            );

            if ($polled !== null) {
                $this->persistRxFromOnu($installation, $polled);
            }
        } catch (\Throwable $e) {
            Log::warning('SmartOLT RX refresh failed', [
                'installation_id' => $installation->id,
                'client_id'       => $installation->client_id,
                'sn'              => $sn,
                'message'         => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $onu
     */
    private function persistRxFromOnu(Installation $installation, array $onu): void
    {
        $rxSignal = $this->smartoltPortal->resolveDualRxForOnu($onu);
        $updates = [];
        if (($rxSignal['onu']['dbm'] ?? null) !== null) {
            $updates['rx_onu_dbm'] = $rxSignal['onu']['dbm'];
        }
        if (($rxSignal['olt']['dbm'] ?? null) !== null) {
            $updates['rx_olt_dbm'] = $rxSignal['olt']['dbm'];
        }
        if ($updates !== []) {
            $installation->update($updates);
        }
    }

    private function installationRxFresh(Installation $installation): bool
    {
        if ($installation->rx_onu_dbm === null || $installation->rx_olt_dbm === null) {
            return false;
        }

        $updatedAt = $installation->updated_at;
        if ($updatedAt === null) {
            return false;
        }

        return $updatedAt->greaterThan(now()->subMinutes(5));
    }

    /** @deprecated Use refreshRxReadings() */
    private function refreshRxReadingsQuick(Installation $installation): void
    {
        $this->refreshRxReadings($installation, withPoll: false);
    }

    private function resolveOnuExternalId(Installation $installation): string
    {
        $stored = preg_replace('/[^A-Za-z0-9]/', '', trim((string) ($installation->smartolt_onu_external_id ?? ''))) ?? '';

        if ($stored !== '') {
            return strtoupper($stored);
        }

        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string) ($installation->smartolt_sn ?? ''))) ?? '');
    }

    /**
     * @return array<string, mixed>|null
     * @deprecated Use SmartoltPortalService::fetchOnuRxForInstallation()
     */
    private function resolveOnuForRxReading(Installation $installation, bool $forceLive = false): ?array
    {
        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        if ($sn === '' || $installation->smartolt_authorized_at === null) {
            return null;
        }

        return $this->smartoltPortal->fetchOnuRxForInstallation(
            $sn,
            $this->resolveOnuExternalId($installation),
            (string) ($installation->smartolt_olt_id ?? ''),
            (string) ($installation->smartolt_board ?? ''),
            (string) ($installation->smartolt_port ?? ''),
            usePoll: $forceLive,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPreinstalacionPayload(Client $client, ?Installation $installation, bool $fetchLiveRx = true): array
    {
        if (! $installation) {
            return ['ready' => false];
        }

        $installation->loadMissing(['client']);
        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        $rxSignal = $this->emptyRxPayload();

        if ($fetchLiveRx && $sn !== '' && $installation->smartolt_authorized_at !== null) {
            try {
                $onu = $this->smartoltPortal->fetchOnuRxForInstallation(
                    $sn,
                    $this->resolveOnuExternalId($installation),
                    (string) ($installation->smartolt_olt_id ?? ''),
                    (string) ($installation->smartolt_board ?? ''),
                    (string) ($installation->smartolt_port ?? ''),
                    usePoll: false,
                );
                if ($onu !== null) {
                    $rxSignal = $this->smartoltPortal->resolveDualRxForOnu($onu);
                }
            } catch (\Throwable) {
                // usar lecturas guardadas en BD
            }
        }

        if ($installation->rx_onu_dbm !== null || $installation->rx_olt_dbm !== null) {
            $dbRx = $this->buildRxPayloadFromInstallation($installation);
            $rxSignal = $fetchLiveRx
                ? $this->mergeRxSignals($rxSignal, $dbRx)
                : $dbRx;
        }

        return [
            'ready'              => $installation->smartolt_authorized_at !== null && $sn !== '',
            'smartolt_sn'        => $sn,
            'smartolt_authorized'=> $installation->smartolt_authorized_at !== null,
            'smartolt_authorized_at' => $installation->smartolt_authorized_at?->toIso8601String(),
            'onu'                => [
                'sn'       => $sn,
                'onu_type' => $installation->smartolt_onu_type,
                'olt_id'   => $installation->smartolt_olt_id,
                'olt'      => $installation->smartolt_olt_name,
                'board'    => $installation->smartolt_board,
                'port'     => $installation->smartolt_port,
                'pon_type' => $installation->smartolt_pon_type,
                'status'   => $installation->smartolt_status,
            ],
            'rx_signal'          => $rxSignal,
            'can_finalize'       => ($rxSignal['has_both_readings'] ?? false) && ($rxSignal['ok'] ?? false),
            'can_cambiar_onu'    => $this->smartolt->canUnlinkOnuPreinstalacion($installation),
            'fase'               => $this->resolveFaseMovil($client, $installation),
        ];
    }

    /**
     * @param  array<string, mixed>  $primary
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function mergeRxSignals(array $primary, array $fallback): array
    {
        $onuDbm = ($primary['onu']['dbm'] ?? null) ?? ($fallback['onu']['dbm'] ?? null);
        $oltDbm = ($primary['olt']['dbm'] ?? null) ?? ($fallback['olt']['dbm'] ?? null);
        $threshold = SmartoltPortalService::RX_THRESHOLD_DBM;
        $hasOnu = $onuDbm !== null;
        $hasOlt = $oltDbm !== null;
        $hasBoth = $hasOnu && $hasOlt;
        $hasAny = $hasOnu || $hasOlt;
        $ok = $hasBoth && $onuDbm > $threshold && $oltDbm > $threshold;

        return [
            'has_reading'       => $hasAny,
            'has_both_readings' => $hasBoth,
            'ok'                => $ok,
            'threshold_dbm'     => $threshold,
            'onu'               => [
                'has_reading' => $hasOnu,
                'dbm'         => $onuDbm,
                'display'     => $onuDbm !== null ? sprintf('%.2f dBm', $onuDbm) : null,
            ],
            'olt'               => [
                'has_reading' => $hasOlt,
                'dbm'         => $oltDbm,
                'display'     => $oltDbm !== null ? sprintf('%.2f dBm', $oltDbm) : null,
            ],
            'display'           => match (true) {
                $hasBoth => sprintf(
                    'Señal Rx ONU/OLT: %s / %s',
                    sprintf('%.2f dBm', $onuDbm),
                    sprintf('%.2f dBm', $oltDbm),
                ),
                $hasOnu => sprintf('Señal Rx ONU: %.2f dBm (esperando lectura OLT)', $onuDbm),
                $hasOlt => sprintf('Señal Rx OLT: %.2f dBm (esperando lectura ONU)', $oltDbm),
                default => null,
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRxPayloadFromInstallation(Installation $installation): array
    {
        $onuDbm = $installation->rx_onu_dbm !== null ? (float) $installation->rx_onu_dbm : null;
        $oltDbm = $installation->rx_olt_dbm !== null ? (float) $installation->rx_olt_dbm : null;
        $threshold = SmartoltPortalService::RX_THRESHOLD_DBM;
        $hasOnu = $onuDbm !== null;
        $hasOlt = $oltDbm !== null;
        $hasBoth = $hasOnu && $hasOlt;
        $hasAny = $hasOnu || $hasOlt;
        $ok = $hasBoth && $onuDbm > $threshold && $oltDbm > $threshold;

        return [
            'has_reading'       => $hasAny,
            'has_both_readings' => $hasBoth,
            'ok'                => $ok,
            'threshold_dbm'     => $threshold,
            'onu'               => [
                'has_reading' => $hasOnu,
                'dbm'         => $onuDbm,
                'display'     => $onuDbm !== null ? sprintf('%.2f dBm', $onuDbm) : null,
            ],
            'olt'               => [
                'has_reading' => $hasOlt,
                'dbm'         => $oltDbm,
                'display'     => $oltDbm !== null ? sprintf('%.2f dBm', $oltDbm) : null,
            ],
            'display'           => match (true) {
                $hasBoth => sprintf(
                    'Señal Rx ONU/OLT: %s / %s',
                    sprintf('%.2f dBm', $onuDbm),
                    sprintf('%.2f dBm', $oltDbm),
                ),
                $hasOnu => sprintf('Señal Rx ONU: %.2f dBm (esperando lectura OLT)', $onuDbm),
                $hasOlt => sprintf('Señal Rx OLT: %.2f dBm (esperando lectura ONU)', $oltDbm),
                default => null,
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyRxPayload(): array
    {
        return [
            'has_reading'       => false,
            'has_both_readings' => false,
            'ok'                => false,
            'threshold_dbm'     => SmartoltPortalService::RX_THRESHOLD_DBM,
            'onu'               => ['has_reading' => false, 'dbm' => null, 'display' => null],
            'olt'               => ['has_reading' => false, 'dbm' => null, 'display' => null],
            'display'           => null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function initialFinalizarSummary(): array
    {
        return [
            ['key' => 'validar', 'label' => 'Validar preinstalación', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
            ['key' => 'rx_optica', 'label' => 'Potencia óptica', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
            ['key' => 'mikrotik', 'label' => 'Registrar en MikroTik', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
            ['key' => 'aprovisionar', 'label' => 'Configurar ONU', 'ok' => false, 'optional' => false, 'detail' => 'Pendiente'],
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

    private function assertFieldEvidencesReady(Client $client): void
    {
        $status = $this->fieldEvidence->statusForClient($client);
        if (! ($status['ready_for_onu'] ?? false)) {
            throw new RuntimeException('Complete las evidencias de campo (fachada, caja/CTO y GPS) antes de escanear la ONU.');
        }
    }

    private function ensurePppoeCredentials(Client $client): void
    {
        if ($client->tecnologia !== 'pppoe') {
            return;
        }

        $updates = [];
        if (empty(trim((string) $client->mikrotik_user))) {
            $updates['mikrotik_user'] = trim((string) ($client->dni ?: ('pend-' . $client->id)));
        }
        if (empty(trim((string) $client->mikrotik_password))) {
            $updates['mikrotik_password'] = trim((string) ($client->dni ?: Str::random(8)));
        }
        $profile = trim((string) ($client->mikrotik_profile ?? $client->pppoePlan?->perfil_mikrotik ?? ''));
        if ($profile === '') {
            throw new RuntimeException('Falta perfil PPPoE. Asigne un plan con perfil MikroTik en oficina.');
        }
        if (empty(trim((string) $client->mikrotik_profile))) {
            $updates['mikrotik_profile'] = $profile;
        }

        if ($updates !== []) {
            $client->update($updates);
            $client->refresh();
        }

        if (empty($client->mikrotik_user) || empty($client->mikrotik_password)) {
            throw new RuntimeException('No se pudieron generar credenciales PPPoE automáticamente.');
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
    private function ensureOnuLinked(
        Installation $installation,
        array $onu,
        string $scannedSn,
        bool $trustResolvedOnu = false,
    ): void {
        $canonicalSn = strtoupper(trim((string) ($onu['sn'] ?? OnuSerialNormalizer::primary($scannedSn))));
        $currentSn = strtoupper(trim((string) ($installation->smartolt_sn ?? '')));

        if ($currentSn !== '' && OnuSerialNormalizer::matches($currentSn, $canonicalSn)) {
            if ($trustResolvedOnu) {
                return;
            }

            if ($this->smartoltPortal->findConfiguredOnuBySn($canonicalSn, false) !== null) {
                if ($installation->smartolt_authorized_at === null) {
                    $this->syncSmartoltAuthorizationIfAlreadyDone($installation);
                }

                return;
            }

            if ($this->smartoltPortal->findPendingOnuBySn($canonicalSn, false) !== null) {
                if ($installation->smartolt_authorized_at === null) {
                    $installation->update([
                        'smartolt_status'                 => 'pendiente',
                        'smartolt_authorized_at'          => null,
                        'smartolt_authorization_response' => null,
                    ]);
                } elseif (! $this->syncSmartoltAuthorizationIfAlreadyDone($installation->fresh())) {
                    // Caché pendiente obsoleta: no borrar autorización local.
                }
            } elseif ($installation->smartolt_authorized_at === null) {
                $this->syncSmartoltAuthorizationIfAlreadyDone($installation);
                $this->smartolt->retryNetworkAssignment($installation->fresh());
            }

            return;
        }

        if ($installation->smartolt_authorized_at !== null
            && $currentSn !== ''
            && ! OnuSerialNormalizer::matches($currentSn, $canonicalSn)
        ) {
            throw new RuntimeException(
                'La instalación ya tiene otra ONU vinculada. Desvincúlela en fase 2 o 3 antes de escanear otra.'
            );
        }

        $result = $this->smartolt->linkOnu($installation, [
            'sn'                => $scannedSn,
            'olt_id'            => (string) ($onu['olt_id'] ?? ''),
            'olt_name'          => $onu['olt'] ?? $onu['olt_name'] ?? null,
            'board'             => (string) ($onu['board'] ?? ''),
            'port'              => (string) ($onu['port'] ?? ''),
            'pon_type'          => (string) ($onu['pon_type'] ?? 'gpon'),
            'onu_type'          => $onu['onu_type'] ?? null,
            'skip_side_effects' => true,
        ], $onu);

        if (! ($result['success'] ?? true)) {
            throw new RuntimeException($result['message'] ?? 'No se pudo vincular la ONU.');
        }
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    private function resetMobileWizardPreinstalacion(Installation $installation, User $technician): void
    {
        $wizard = $installation->wizard_data ?? [];
        $wizard['instalacion_movil'] = array_merge($wizard['instalacion_movil'] ?? [], [
            'fase'                => self::FASE_ONU,
            'scanned_sn'          => null,
            'normalized_sn'       => null,
            'preinstalada_at'     => null,
            'desvinculada_at'     => now()->toIso8601String(),
            'desvinculada_por_id' => $technician->id,
            'desvinculada_por'    => $technician->name,
        ]);

        $installation->update(['wizard_data' => $wizard]);
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    private function saveMobileWizardMeta(
        Installation $installation,
        User $technician,
        string $scannedSn,
        array $preview,
        string $fase,
    ): void {
        $wizard = $installation->wizard_data ?? [];
        $wizard['instalacion_movil'] = array_merge($wizard['instalacion_movil'] ?? [], [
            'fase'          => $fase,
            'scanned_sn'    => $scannedSn,
            'normalized_sn' => $preview['normalized_sn'] ?? OnuSerialNormalizer::primary($scannedSn),
            'scanned_at'    => now()->toIso8601String(),
            'actor_id'      => $technician->id,
            'actor_name'    => $technician->name,
            'preinstalada_at' => $fase === self::FASE_PREINSTALADA ? now()->toIso8601String() : ($wizard['instalacion_movil']['preinstalada_at'] ?? null),
            'activada_at'     => in_array($fase, [self::FASE_ACTIVADA, self::FASE_COMPLETADA], true)
                ? ($wizard['instalacion_movil']['activada_at'] ?? now()->toIso8601String())
                : ($wizard['instalacion_movil']['activada_at'] ?? null),
            'completada_at' => $fase === self::FASE_COMPLETADA ? now()->toIso8601String() : ($wizard['instalacion_movil']['completada_at'] ?? null),
        ]);

        $installation->update(['wizard_data' => $wizard]);
    }

    private function needsSmartoltAuthorization(Installation $installation, ?array $resolvedOnu = null): bool
    {
        if ($installation->smartolt_authorized_at === null) {
            return true;
        }

        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        if ($sn === '') {
            return false;
        }

        if ($resolvedOnu !== null && ($resolvedOnu['already_authorized'] ?? false) === true) {
            return false;
        }

        return $this->smartoltPortal->findPendingOnuBySn($sn, false) !== null;
    }

    /**
     * @param  array<string, mixed>  $onu
     * @return array<string, mixed>|null
     */
    private function extractKnownPendingOnu(array $onu): ?array
    {
        if (($onu['already_authorized'] ?? false) === true) {
            return null;
        }

        if (($onu['lookup_source'] ?? '') === 'pending') {
            return $onu;
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function recoverPreinstalarIfAlreadyDone(Client $client, ?string $rawSn = null): ?array
    {
        try {
            $installation = $this->requireInstallation($client)->fresh();
            $sn = $this->resolveScannedSnForRecovery($installation, $rawSn);

            if ($installation->smartolt_authorized_at === null || trim((string) $installation->smartolt_sn) === '') {
                if ($sn === '' || ! $this->attemptSyncPreinstalacionFromSmartolt($client, $installation, $sn)) {
                    return null;
                }
                $installation = $installation->fresh();
            } else {
                $this->syncSmartoltAuthorizationIfAlreadyDone($installation);
                $installation = $installation->fresh();
            }

            if ($installation->smartolt_authorized_at === null || trim((string) $installation->smartolt_sn) === '') {
                return null;
            }

            $payload = $this->buildPreinstalacionPayload(
                $client,
                $installation->fresh(),
                fetchLiveRx: false,
            );

            return [
                'success'   => true,
                'message'   => 'ONU registrada en SmartOLT (estado verificado en servidor).',
                'data'      => $payload,
                'recovered' => true,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveScannedSnForRecovery(Installation $installation, ?string $rawSn = null): string
    {
        $fromInput = OnuSerialNormalizer::extractFromScan((string) ($rawSn ?? ''));
        if ($fromInput !== '') {
            return $fromInput;
        }

        $fromInstallation = trim((string) ($installation->smartolt_sn ?? ''));
        if ($fromInstallation !== '') {
            return $fromInstallation;
        }

        $wizard = is_array($installation->wizard_data) ? $installation->wizard_data : [];
        $mobile = is_array($wizard['instalacion_movil'] ?? null) ? $wizard['instalacion_movil'] : [];

        foreach (['normalized_sn', 'scanned_sn'] as $key) {
            $candidate = OnuSerialNormalizer::extractFromScan((string) ($mobile[$key] ?? ''));
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    private function attemptSyncPreinstalacionFromSmartolt(
        Client $client,
        Installation $installation,
        string $rawSn,
        ?User $technician = null,
    ): bool {
        $scanned = OnuSerialNormalizer::extractFromScan($rawSn);
        if ($scanned === '') {
            return false;
        }

        $onu = $this->resolveOnuLookupForInstall(OnuSerialNormalizer::primary($scanned));
        if ($onu === null) {
            if ($installation->smartolt_authorized_at !== null) {
                $this->reconcileGhostSmartoltLink($installation->fresh());
            }

            return false;
        }

        if ($technician !== null) {
            $this->ensureInstallationStarted($client, $installation, $technician);
        }

        try {
            $this->ensureOnuLinked($installation->fresh(), $onu, $scanned, trustResolvedOnu: true);
        } catch (RuntimeException) {
            // Si ya está vinculada con otro estado, intentar solo sincronizar autorización.
        }

        return $this->syncSmartoltAuthorizationIfAlreadyDone($installation->fresh());
    }

    /**
     * @param  array<int, array<string, mixed>>  $summary
     * @return array<string, mixed>|null
     */
    private function recoverFinalizarIfAlreadyDone(Client $client, User $technician, array $summary): ?array
    {
        try {
            $installation = $client->installations()->latest('id')->first();
            if (! $installation || $installation->estado !== 'completado') {
                return null;
            }

            $this->ensureMobileWizardClosed($installation, $technician);

            $detail = $this->installations->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
            ]));

            foreach ($summary as &$row) {
                $row['ok'] = true;
                if (($row['detail'] ?? '') === 'Pendiente') {
                    $row['detail'] = 'Completado (verificado).';
                }
            }
            unset($row);

            return [
                'success' => true,
                'message' => 'La instalación ya estaba completada (verificado en servidor).',
                'data'    => $detail,
                'summary' => $summary,
                'fase'    => self::FASE_COMPLETADA,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function ensureMobileWizardClosed(Installation $installation, User $technician): void
    {
        $wizard = $installation->wizard_data['instalacion_movil'] ?? [];
        if (! empty($wizard['cerrada_at']) && ($wizard['fase'] ?? '') === self::FASE_COMPLETADA) {
            return;
        }

        $this->markMobileInstallCompleted($installation->fresh(), $technician);
    }

    private function syncSmartoltAuthorizationIfAlreadyDone(Installation $installation): bool
    {
        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        if ($sn === '') {
            return false;
        }

        $oltId = (string) ($installation->smartolt_olt_id ?? '');
        $board = (string) ($installation->smartolt_board ?? '');
        $port = (string) ($installation->smartolt_port ?? '');

        $configured = $this->smartoltPortal->findConfiguredOnuBySnLive($sn, $oltId, $board, $port);

        if ($configured === null) {
            if ($this->smartoltPortal->findPendingOnuBySn($sn, false) !== null) {
                return $installation->smartolt_authorized_at !== null;
            }

            if ($installation->smartolt_authorized_at !== null) {
                $this->reconcileGhostSmartoltLink($installation->fresh());

                return false;
            }

            $this->reconcileGhostSmartoltLink($installation->fresh());

            return false;
        }

        if ($installation->smartolt_authorized_at !== null) {
            return true;
        }

        $authorizedAt = now();
        $rawDate = $configured['authorization_date'] ?? null;
        if ($rawDate !== null && $rawDate !== '') {
            try {
                $authorizedAt = \Illuminate\Support\Carbon::parse((string) $rawDate);
            } catch (\Throwable) {
                // keep now()
            }
        }

        $installation->update([
            'smartolt_status'                 => 'authorized',
            'smartolt_authorized_at'          => $authorizedAt,
            'smartolt_onu_external_id'        => preg_replace(
                '/[^A-Za-z0-9]/',
                '',
                (string) ($configured['id'] ?? $configured['external_id'] ?? $sn)
            ),
            'smartolt_olt_id'                 => $installation->smartolt_olt_id ?: (string) ($configured['olt_id'] ?? ''),
            'smartolt_olt_name'               => $installation->smartolt_olt_name ?: ($configured['olt'] ?? $configured['olt_name'] ?? null),
            'smartolt_board'                  => $installation->smartolt_board ?: (string) ($configured['board'] ?? ''),
            'smartolt_port'                   => $installation->smartolt_port ?: (string) ($configured['port'] ?? ''),
            'smartolt_pon_type'               => $installation->smartolt_pon_type ?: strtolower((string) ($configured['pon_type'] ?? 'gpon')),
            'smartolt_onu_type'               => $installation->smartolt_onu_type ?: ($configured['onu_type'] ?? null),
            'smartolt_authorization_response' => array_merge(
                is_array($installation->smartolt_authorization_response) ? $installation->smartolt_authorization_response : [],
                [
                    'message'   => 'ONU autorizada en SmartOLT. Estado sincronizado tras verificación en vivo.',
                    'source'    => $configured['lookup_source'] ?? 'configured_live',
                    'synced_at' => now()->toIso8601String(),
                ],
            ),
        ]);

        return true;
    }

    /**
     * Si GO Systems cree que hay ONU autorizada pero SmartOLT en vivo no la tiene, limpia el vínculo local.
     */
    private function reconcileGhostSmartoltLink(Installation $installation): bool
    {
        $installation->loadMissing('client');
        if ($this->isMobileInstallClosed($installation->client, $installation)) {
            return false;
        }

        $sn = trim((string) ($installation->smartolt_sn ?? ''));
        if ($sn === '' && $installation->smartolt_authorized_at === null) {
            return false;
        }

        if ($this->smartoltPortal->findPendingOnuBySn($sn, false) !== null) {
            return false;
        }

        $present = $this->smartoltPortal->isOnuPresentInSmartoltLive(
            $sn,
            (string) ($installation->smartolt_olt_id ?? ''),
            (string) ($installation->smartolt_board ?? ''),
            (string) ($installation->smartolt_port ?? ''),
        );

        if ($present) {
            return false;
        }

        return $this->smartolt->clearGhostSmartoltLink(
            $installation->fresh(),
            'La ONU no aparece en SmartOLT en vivo. Se limpió el vínculo local en GO Systems.',
        );
    }
}
