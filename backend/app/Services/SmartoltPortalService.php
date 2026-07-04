<?php

namespace App\Services;

use App\Support\OnuSerialNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SmartoltPortalService
{
    private const CACHE_TTL_SECONDS = 600;

    private const MIN_REFRESH_INTERVAL_SECONDS = 600;

    private const STALE_TTL_SECONDS = 86400;

    private const MAX_GET_ALL_ONUS_PER_HOUR = 15;

    private const CACHE_CONFIGURED = 'smartolt.portal.configured_onus.v5';

    private const CACHE_STALE = 'smartolt.portal.configured_onus.stale.v5';

    private const CACHE_META = 'smartolt.portal.cache_meta';

    private const PENDING_CACHE_TTL_SECONDS = 180;

    private const CACHE_PENDING = 'smartolt.portal.pending_onus.v1';

    private const CACHE_PENDING_STALE = 'smartolt.portal.pending_onus.stale';

    private const CACHE_UNAUTHORIZED = 'smartolt.portal.pending_onus.v1';

    private const FETCH_LOCK = 'smartolt.portal.fetch_lock';

    private const PENDING_FETCH_LOCK = 'smartolt.portal.pending_fetch_lock';

    private const CONFIGURED_PATH = '/api/onu/get_all_onus_details';

    private const PENDING_PATH = '/api/onu/unconfigured_onus';

    private const PENDING_PATH_PER_OLT = '/api/onu/unconfigured_onus_for_olt';

    private const AUTHORIZE_PATH = '/api/onu/authorize_onu';

    private const ENABLE_TR069_PATH = '/api/onu/enable_tr069';

    private const SET_MGMT_IP_DHCP_PATH = '/api/onu/set_onu_mgmt_ip_dhcp';

    private const SET_MGMT_IP_INACTIVE_PATH = '/api/onu/set_onu_mgmt_ip_inactive';

    private const SET_MGMT_IP_STATIC_PATH = '/api/onu/set_onu_mgmt_ip_static';

    private const SET_WAN_PPPOE_PATH = '/api/onu/set_onu_wan_mode_pppoe';

    private const RESYNC_CONFIG_PATH = '/api/onu/resync_config';

    private const SET_WIFI_PORT_ACCESS_PATH = '/api/onu/set_wifi_port_access';

    private const GET_ONU_WIFI_PORTS_PATH = '/api/onu/get_onu_wifi_ports';

    private const GET_ONU_STATUS_PATH = '/api/onu/get_onu_status';

    private const GET_ONU_SPEED_PROFILES_PATH = '/api/onu/get_onu_speed_profiles';

    private const GET_ONU_TRAFFIC_GRAPH_PATH = '/api/onu/get_onu_traffic_graph';

    private const GET_ONU_SIGNAL_GRAPH_PATH = '/api/onu/get_onu_signal_graph';

    private const GET_ONU_ADMIN_STATUS_PATH = '/api/onu/get_onu_administrative_status';

    private const GET_FULL_STATUS_PATH = '/api/onu/get_onu_full_status_info';

    private const GET_ONU_DETAILS_PATH = '/api/onu/get_onu_details';

    private const REBOOT_ONU_PATH = '/api/onu/reboot';

    private const DISABLE_ONU_PATH = '/api/onu/disable';

    private const ENABLE_ONU_PATH = '/api/onu/enable';

    private const DELETE_ONU_PATH = '/api/onu/delete';

    private const PRESETS_CACHE_TTL_SECONDS = 600;

    private const CACHE_PRESETS = 'smartolt.portal.authorization_presets.v1';

    /** @var array<int, string> */
    private const PRESET_PROBE_PATHS = [
        '/api/onu/get_authorization_presets',
        '/api/onu/authorization_presets',
        '/api/onu/get_onu_authorization_presets',
        '/api/onu/onu_authorization_presets',
        '/api/system/get_authorization_presets',
        '/api/system/get_onu_authorization_presets',
    ];

    private const STATUS_FIELD = 'status';

    /** @var array<int, string> */
    private const SIGNAL_FIELDS = ['signal_1310', 'signal', 'signal_1490'];

    public const RX_THRESHOLD_DBM = -24.0;

    public function __construct(
        private readonly SmartoltService $smartoltService,
        private readonly SmartoltSettingsService $settingsService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getDashboard(bool $refresh = false): array
    {
        $this->assertIntegrationReady();

        $configured = $this->getConfiguredOnusPayload($refresh);
        $rawItems = $configured['raw_items'] ?? [];
        // Explicit refresh always reloads pending live; passive dashboard keeps pending cache.
        $unauthorized = $this->getPendingOnusPayload($refresh);

        $summary = $this->assembleSummaryFromConfigured($configured, $rawItems);
        $summary['waiting_authorization'] = $unauthorized['total'];
        $summary['gpon_waiting'] = $unauthorized['total'];
        $summary['diagnostics'] = $this->buildDiagnostics($rawItems, $summary);

        $configuredPublic = $configured;
        unset($configuredPublic['raw_items']);

        return [
            'summary'      => $summary,
            'configured'   => $configuredPublic,
            'unauthorized' => $unauthorized,
            'cache_meta'   => $configured['cache_meta'] ?? $this->buildCacheMetaResponse('cache'),
        ];
    }

    public function getSummary(bool $refresh = false): array
    {
        $this->assertIntegrationReady();

        $configured = $this->getConfiguredOnusPayload($refresh);

        return $this->assembleSummaryFromConfigured($configured, $configured['raw_items'] ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfiguredOnus(bool $refresh = false): array
    {
        $this->assertIntegrationReady();

        $payload = $this->getConfiguredOnusPayload($refresh);
        unset($payload['raw_items'], $payload['summary']);

        return $payload;
    }

    /**
     * Ficha operativa de una ONU configurada (panel SmartOLT).
     *
     * @return array<string, mixed>
     */
    public function getConfiguredOnuDetail(string $externalId, bool $refresh = false): array
    {
        $this->assertIntegrationReady();

        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            throw new RuntimeException('Identificador de ONU inválido.');
        }

        $listItem = $this->searchConfiguredItemInPayload(Cache::get(self::CACHE_CONFIGURED), $externalId)
            ?? $this->searchConfiguredItemInPayload(Cache::get(self::CACHE_STALE), $externalId);

        $resolvedId = $this->sanitizeOnuExternalId((string) (
            $listItem['id']
            ?? $listItem['sn']
            ?? $externalId
        ));

        $detailsBody = $this->getOnuDetails($resolvedId);
        $detailsRow = $this->extractOnuDetailsRow($detailsBody);

        $fullStatusBody = null;
        $notice = null;

        if ($detailsBody === null && $listItem === null) {
            throw new RuntimeException('ONU no encontrada en SmartOLT ni en la lista configurada.');
        }

        if ($detailsBody === null) {
            $notice = 'No se pudo consultar get_onu_details en SmartOLT. Mostrando datos de la lista.';
        }

        if ($refresh) {
            $fullStatusBody = $this->getOnuFullStatusInfo($resolvedId);
            if ($fullStatusBody === null) {
                $notice = $notice
                    ? $notice.' No se pudo obtener el estado en vivo.'
                    : 'No se pudo obtener el estado en vivo desde SmartOLT.';
            }
        }

        $onuStatusBody = $refresh ? $this->getOnuStatus($resolvedId) : null;
        $speedProfilesBody = $this->getOnuSpeedProfiles($resolvedId);
        $adminStatusBody = $refresh ? $this->getOnuAdministrativeStatus($resolvedId) : null;

        $sources = array_values(array_filter([
            is_array($listItem) ? $listItem : null,
            $detailsRow,
            is_array($detailsBody) ? $detailsBody : null,
        ]));

        $signalRaw = [];
        foreach ($sources as $source) {
            $signalRaw = array_merge($signalRaw, $source);
        }

        if (is_array($fullStatusBody)) {
            $liveOnu = $this->fullStatusBodyToLinkableOnu($fullStatusBody, $resolvedId);
            if (is_array($liveOnu)) {
                foreach (['signal_1310', 'signal_1490', 'signal'] as $field) {
                    if (($liveOnu[$field] ?? null) !== null && $liveOnu[$field] !== '') {
                        $signalRaw[$field] = $liveOnu[$field];
                    }
                }
            }
        }

        $dualRx = $this->resolveDualRxSignal($signalRaw);
        $operationalStatus = $this->resolveOperationalStatus($detailsRow !== [] ? $detailsRow : (is_array($listItem) ? $listItem : []));
        $hasSignal = (bool) ($dualRx['has_reading'] ?? false);
        $statusLabel = $this->normalizeOnuStatusLabel($operationalStatus, $hasSignal);
        $fullStatusText = is_array($fullStatusBody)
            ? trim((string) ($fullStatusBody['full_status_info'] ?? ''))
            : '';
        $parsedWan = $this->parseDetailFieldsFromFullStatus($fullStatusText);
        $tr069Context = $this->extractTr069HealthContext(
            $detailsBody,
            (string) $this->pickDetailValue($sources, ['onu_type', 'onu_type_name', 'onu_model']),
        );

        $onuDbm = $dualRx['onu']['dbm'] ?? null;
        $oltDbm = $dualRx['olt']['dbm'] ?? null;
        $onuTypeId = $this->pickDetailValue($sources, ['onu_type_id']);
        $onuTypeName = $this->pickDetailValue($sources, ['onu_type', 'onu_type_name', 'onu_model']);
        $vlanForMode = $this->pickDetailValue($sources, ['vlan', 'user_vlan']);
        $onuModeBase = $this->pickDetailValue($sources, ['onu_mode', 'mode', 'onu_operation_mode']);
        $onuModeDisplay = $onuModeBase;
        if ($onuModeBase !== null && $vlanForMode !== null) {
            $onuModeDisplay = "{$onuModeBase} - WAN vlan:{$vlanForMode}";
        }
        $wanStatus = $parsedWan['wan_status']
            ?? $this->pickDetailValue($sources, ['wan_status', 'wan_connection_status', 'connection_status']);
        $wanMode = $parsedWan['wan_mode']
            ?? $this->pickDetailValue($sources, ['wan_mode', 'wan_type', 'service_mode']);
        $ipAddress = $parsedWan['ip_address']
            ?? $this->pickDetailValue($sources, ['ip_address', 'ipv4', 'wan_ip', 'mgmt_ip', 'mgmt_ip_address', 'management_ip']);

        if ($wanStatus === null && $this->isTr069SessionReady($fullStatusBody)) {
            $wanStatus = 'Conectado';
        }

        $attachedVlans = $this->pickDetailValue($sources, [
            'attached_vlans',
            'service_vlans',
            'vlans',
            'vlan',
            'user_vlan',
            'service_vlan',
        ]);

        if ($attachedVlans === null && is_array($detailsRow['service_ports'] ?? null)) {
            $attachedVlans = $this->extractVlanFromServicePorts($detailsRow);
        }

        $board = $this->pickDetailValue($sources, ['board', 'slot']);
        $port = $this->pickDetailValue($sources, ['port', 'pon_port']);
        $onuIndex = $this->pickDetailValue($sources, ['onu', 'onu_id', 'onu_index', 'pon']);
        if ($onuIndex === null && $board !== null && $port !== null) {
            $onuIndex = "{$board}/{$port}";
        }

        $tr069 = $this->pickDetailValue($sources, ['tr069', 'tr069_status', 'is_tr069_enabled']);
        if ($tr069 === null && ($tr069Context['tr069_enabled'] ?? false)) {
            $tr069 = 'Enabled';
        }
        $tr069Enabled = $this->isTr069Enabled($tr069, $tr069Context);

        $wifiPortsPayload = null;
        if ($refresh && $tr069Enabled) {
            // ZTE/Huawei sometimes need a second TR069 poll before wifi_ports appear.
            $wifiPortsPayload = $this->getOnuWifiPorts($resolvedId, 2, 2);
        }

        $ethernetPorts = $this->normalizeEthernetPorts($detailsRow['ethernet_ports'] ?? []);
        $servicePorts = $this->normalizeServicePorts($detailsRow['service_ports'] ?? []);
        $wifiPorts = [];
        $wifiPortsInferred = false;
        if ($tr069Enabled) {
            $wifiPorts = $this->normalizeWifiPortsTable(
                is_array($wifiPortsPayload) && ($wifiPortsPayload['ports'] ?? []) !== []
                    ? $wifiPortsPayload['ports']
                    : ($detailsRow['wifi_ports'] ?? []),
            );
            // SmartOLT often returns [] for some ZTE models even with TR069 enabled.
            if ($wifiPorts === []) {
                $wifiPorts = $this->normalizeWifiPortsTable(
                    $this->inferTr069WifiPorts((string) ($onuTypeName ?? '')),
                );
                $wifiPortsInferred = $wifiPorts !== [];
            }
        }
        $voipPorts = $this->normalizeVoipPorts($detailsRow['voip_ports'] ?? []);

        $speedProfiles = $this->buildSpeedProfilesPayload(
            $speedProfilesBody,
            $detailsRow,
            $servicePorts,
        );
        $speedProfileRows = $this->buildSpeedProfileRows($servicePorts, $speedProfiles);

        $onuStatus = $this->pickDetailValue(
            [is_array($onuStatusBody) ? $onuStatusBody : null, $detailsRow],
            ['onu_status', 'status'],
        );
        $administrativeStatus = $this->pickDetailValue(
            [is_array($adminStatusBody) ? $adminStatusBody : null, $detailsRow],
            ['administrative_status'],
        );
        $catv = $this->pickDetailValue($sources, ['catv']);

        return [
            'external_id'       => $resolvedId,
            'title'             => $this->pickDetailValue($sources, ['customer_name', 'name', 'onu_name']) ?? $resolvedId,
            'loaded_at'         => now()->toIso8601String(),
            'live'              => $refresh,
            'notice'            => $notice,
            'full_status_info'  => $fullStatusText !== '' ? $fullStatusText : null,
            'list_item'         => $listItem,
            'left'              => [
                'customer_name'      => $this->pickDetailValue($sources, ['customer_name', 'name', 'onu_name']),
                'document_number'    => $this->pickDetailValue($sources, ['document_number', 'id_number', 'document', 'dni', 'customer_id']),
                'router'             => $this->pickDetailValue($sources, ['router', 'router_name', 'mikrotik_router']),
                'olt'                => $this->pickDetailValue($sources, ['olt', 'olt_name']),
                'board'              => $board,
                'port'               => $port,
                'onu'                => $onuIndex,
                'sn'                 => $this->pickDetailValue($sources, ['sn', 'serial', 'onu_sn', 'mac']),
                'onu_type'           => $onuTypeName,
                'onu_type_id'        => $onuTypeId,
                'zone'               => $this->pickDetailValue($sources, ['zone', 'zone_name']),
                'odb'                => $this->pickDetailValue($sources, ['odb', 'odb_name', 'splitter']),
                'name'               => $this->pickDetailValue($sources, ['name', 'onu_name']),
                'address_or_comment' => $this->pickDetailValue($sources, ['address_or_comment', 'address', 'comment', 'description']),
                'authorization_date' => $this->pickDetailValue($sources, ['authorization_date', 'authorized_at', 'auth_date']),
                'onu_external_id'  => $this->pickDetailValue($sources, ['unique_external_id', 'external_id', 'onu_external_id', 'id']) ?? $resolvedId,
            ],
            'right'             => [
                'status'          => $statusLabel,
                'status_tone'     => $this->resolveDetailStatusTone((string) ($operationalStatus['category'] ?? '')),
                'rx_signal'       => $this->formatDetailRxDisplay($dualRx)
                    ?? $this->pickDetailValue($sources, ['rx_signal', 'signal']),
                'rx_onu_dbm'      => $onuDbm,
                'rx_olt_dbm'      => $oltDbm,
                'rx_tone'         => $this->resolveDetailRxTone($onuDbm, $oltDbm),
                'attached_vlans'  => $attachedVlans,
                'onu_mode'        => $onuModeDisplay ?? $onuModeBase,
                'tr069'           => $tr069,
                'mgmt_ip'         => $this->pickDetailValue($sources, ['mgmt_ip', 'mgmt_ip_address', 'management_ip']),
                'wan_mode'        => $wanMode,
                'ip_address'      => $ipAddress,
                'wan_status'      => $wanStatus,
                'wan_status_tone' => $this->resolveDetailWanTone($wanStatus),
            ],
            'signal'            => $dualRx,
            'sync'              => $this->extractOnuSyncStatus($fullStatusBody, is_array($listItem) ? $listItem : null),
            'tr069_context'     => $tr069Context,
            'onu_status'        => $onuStatus,
            'administrative_status' => $administrativeStatus,
            'catv'              => $catv,
            'speed_profiles'    => $speedProfiles,
            'speed_profile_rows'=> $speedProfileRows,
            'ethernet_ports'    => $ethernetPorts,
            'service_ports'     => $servicePorts,
            'wifi_ports'        => $wifiPorts,
            'wifi_ports_inferred' => $wifiPortsInferred,
            'voip_ports'        => $voipPorts,
            'tr069_enabled'     => $tr069Enabled,
            'device'            => [
                'onu_type_id'   => $onuTypeId,
                'onu_type_name' => $onuTypeName,
            ],
            'tr069_admin'       => $this->buildTr069AdminForm($sources, $detailsRow, is_array($listItem) ? $listItem : null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function updateConfiguredOnuTr069Admin(string $externalId, array $input): array
    {
        $this->assertIntegrationReady();

        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            throw new RuntimeException('Identificador de ONU inválido.');
        }

        $profile = trim((string) ($input['tr069_profile'] ?? 'SmartOLT'));
        if ($profile === '') {
            throw new RuntimeException('Seleccione un perfil TR069.');
        }

        $mgmtMode = $this->normalizeMgmtIpMode((string) ($input['mgmt_ip_mode'] ?? 'dhcp'));
        $vlan = trim((string) ($input['mgmt_vlan_id'] ?? ''));
        $allowRemote = filter_var($input['allow_remote_wan'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $enableTr069 = filter_var($input['enable_tr069'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if (in_array($mgmtMode, ['dhcp', 'static'], true) && $vlan === '') {
            throw new RuntimeException('Seleccione una VLAN de gestión.');
        }

        $steps = [];

        if ($mgmtMode === 'inactive') {
            $steps[] = $this->setOnuMgmtIpInactive($externalId);
        } elseif ($mgmtMode === 'static') {
            $steps[] = $this->setOnuMgmtIpStatic($externalId, array_merge($input, [
                'mgmt_vlan_id'  => $vlan,
                'tr069_profile' => $profile,
                'allow_remote_wan' => $allowRemote,
            ]));
        } else {
            $steps[] = $this->setOnuMgmtIpDhcp($externalId, [
                'mgmt_vlan_id'     => $vlan,
                'tr069_profile'    => $profile,
                'allow_remote_wan' => $allowRemote,
            ]);
        }

        if ($enableTr069) {
            $steps[] = $this->enableOnuTr069($externalId, ['tr069_profile' => $profile]);
        }

        return [
            'success' => true,
            'message' => 'Administración TR069 actualizada en SmartOLT.',
            'steps'   => $steps,
        ];
    }

    /**
     * Gráfico de tráfico o señal de una ONU (imagen PNG desde SmartOLT).
     *
     * @return array<string, mixed>
     */
    public function getConfiguredOnuGraph(string $externalId, string $kind, string $period): array
    {
        $this->assertIntegrationReady();

        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            throw new RuntimeException('Identificador de ONU inválido.');
        }

        $kind = in_array($kind, ['traffic', 'signal'], true) ? $kind : 'traffic';
        $period = in_array($period, ['hourly', 'daily', 'weekly', 'monthly', 'yearly'], true)
            ? $period
            : 'hourly';

        $pathTemplate = $kind === 'signal'
            ? self::GET_ONU_SIGNAL_GRAPH_PATH
            : self::GET_ONU_TRAFFIC_GRAPH_PATH;

        $image = $this->requestOnuGraphImage($pathTemplate, $externalId, $period);
        if ($image === null) {
            throw new RuntimeException('No se pudo obtener el gráfico desde SmartOLT.');
        }

        return [
            'external_id'  => $externalId,
            'kind'         => $kind,
            'period'       => $period,
            'content_type' => $image['content_type'],
            'data_url'     => $image['data_url'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rebootConfiguredOnu(string $externalId): array
    {
        return $this->rebootOnu($this->sanitizeConfiguredActionId($externalId));
    }

    /**
     * @return array<string, mixed>
     */
    public function resyncConfiguredOnu(string $externalId): array
    {
        // Panel: one attempt. Retries made the UI hang (2×90s) and the browser timed out.
        return $this->resyncOnuConfig($this->sanitizeConfiguredActionId($externalId), 1);
    }

    /**
     * Live TR069 WiFi + PPPoE values from the ONU (as SmartOLT status UI shows).
     *
     * @return array<string, mixed>
     */
    public function getConfiguredOnuTr069Config(string $externalId): array
    {
        $this->assertIntegrationReady();

        $externalId = $this->sanitizeConfiguredActionId($externalId);
        $detailsBody = $this->getOnuDetails($externalId);
        $detailsRow = $this->extractOnuDetailsRow($detailsBody);
        if ($detailsRow === []) {
            throw new RuntimeException('No se pudo leer la configuración TR069 de la ONU en SmartOLT.');
        }

        $tr069Context = $this->extractTr069HealthContext($detailsBody, (string) ($detailsRow['onu_type_name'] ?? ''));
        $tr069Enabled = $this->isTr069Enabled($detailsRow['tr069'] ?? null, $tr069Context);
        if (! $tr069Enabled) {
            throw new RuntimeException('TR069 no está activo en esta ONU.');
        }

        $wifiLive = $this->getOnuWifiPorts($externalId, 2, 2);
        $wifiPorts = $wifiLive['ports'] !== []
            ? $this->normalizeWifiPortsTable($wifiLive['ports'])
            : $this->normalizeWifiPortsTable($detailsRow['wifi_ports'] ?? []);
        $wifiPortsInferred = false;
        if ($wifiPorts === []) {
            $wifiPorts = $this->normalizeWifiPortsTable(
                $this->inferTr069WifiPorts((string) ($detailsRow['onu_type_name'] ?? $detailsRow['onu_type'] ?? '')),
            );
            $wifiPortsInferred = $wifiPorts !== [];
        }

        $fullStatusBody = $this->getOnuFullStatusInfo($externalId);
        $wanInterfaces = $this->extractWanInterfacesFromFullStatus($fullStatusBody);
        $pppoeWan = $this->pickPppoeWanInterface($wanInterfaces);

        $username = trim((string) ($detailsRow['username'] ?? ''));
        $password = (string) ($detailsRow['password'] ?? '');

        return [
            'external_id'   => $externalId,
            'tr069_enabled' => true,
            'loaded_at'     => now()->toIso8601String(),
            'wifi_ports'    => $wifiPorts,
            'wifi_ports_inferred' => $wifiPortsInferred,
            'pppoe'         => [
                'connection_name'     => $pppoeWan['name'] ?? 'Internet_PPPoE',
                'connection_status'   => $pppoeWan['connection_status'] ?? null,
                'ip_address'          => $pppoeWan['ip_address']
                    ?? ($detailsRow['ip_address'] ?? null),
                'gateway'             => $pppoeWan['gateway']
                    ?? ($detailsRow['default_gateway'] ?? null),
                'subnet_mask'         => $pppoeWan['subnet_mask']
                    ?? ($detailsRow['subnet_mask'] ?? null),
                'vlan'                => $pppoeWan['vlan']
                    ?? ($detailsRow['vlan'] ?? null),
                'mac_address'         => $pppoeWan['mac_address'] ?? null,
                'wan_mode'            => $detailsRow['wan_mode'] ?? 'PPPoE',
                'dns_servers'         => $this->formatDnsServers(
                    $detailsRow['dns1'] ?? null,
                    $detailsRow['dns2'] ?? null,
                ),
                'username'            => $username !== '' ? $username : null,
                'password'            => $password !== '' ? $password : null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $fullStatusBody
     * @return array<int, array<string, mixed>>
     */
    private function extractWanInterfacesFromFullStatus(?array $fullStatusBody): array
    {
        if (! is_array($fullStatusBody)) {
            return [];
        }

        $json = $fullStatusBody['full_status_json'] ?? null;
        if (is_string($json)) {
            $decoded = json_decode($json, true);
            $json = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($json)) {
            return [];
        }

        $raw = $json['ONU WAN Interfaces'] ?? $json['ONU WAN interfaces'] ?? null;
        if (! is_array($raw)) {
            return [];
        }

        $interfaces = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $interfaces[] = [
                'name'               => $item['Name'] ?? $item['name'] ?? null,
                'service_type'       => $item['Service type'] ?? $item['service_type'] ?? null,
                'connection_type'    => $item['Connection type'] ?? null,
                'connection_status'  => $item['IPv4 Connection status'] ?? $item['connection_status'] ?? null,
                'access_type'        => $item['IPv4 access type'] ?? $item['access_type'] ?? null,
                'ip_address'         => $item['IPv4 address'] ?? $item['ip_address'] ?? null,
                'subnet_mask'        => $item['Subnet mask'] ?? $item['subnet_mask'] ?? null,
                'gateway'            => $item['Default gateway'] ?? $item['default_gateway'] ?? null,
                'vlan'               => $item['Manage VLAN'] ?? $item['vlan'] ?? null,
                'mac_address'        => $item['MAC address'] ?? $item['mac_address'] ?? null,
            ];
        }

        return $interfaces;
    }

    /**
     * @param  array<int, array<string, mixed>>  $interfaces
     * @return array<string, mixed>|null
     */
    private function pickPppoeWanInterface(array $interfaces): ?array
    {
        foreach ($interfaces as $iface) {
            $access = strtolower((string) ($iface['access_type'] ?? ''));
            $name = strtolower((string) ($iface['name'] ?? ''));
            $service = strtolower((string) ($iface['service_type'] ?? ''));
            if (str_contains($access, 'pppoe')
                || str_contains($name, 'pppoe')
                || str_contains($service, 'internet')
            ) {
                return $iface;
            }
        }

        return $interfaces[0] ?? null;
    }

    private function formatDnsServers(mixed $dns1, mixed $dns2): ?string
    {
        $parts = array_values(array_filter([
            is_scalar($dns1) ? trim((string) $dns1) : '',
            is_scalar($dns2) ? trim((string) $dns2) : '',
        ], fn (string $value) => $value !== ''));

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * Change WiFi SSID/password via SmartOLT TR069 (set_wifi_port_access).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateConfiguredOnuWifi(string $externalId, array $input): array
    {
        $externalId = $this->sanitizeConfiguredActionId($externalId);
        $this->assertConfiguredOnuTr069Enabled($externalId);

        $result = $this->setOnuWifiPortAccess(
            $externalId,
            (string) ($input['ssid'] ?? ''),
            (string) ($input['password'] ?? ''),
            [
                'wifi_port'                  => (string) ($input['wifi_port'] ?? $input['port'] ?? ''),
                'wifi_vlan'                  => (string) ($input['vlan'] ?? '1'),
                'wifi_dhcp'                  => (string) ($input['dhcp'] ?? 'From ONU'),
                'wifi_authentication_mode'   => (string) ($input['authentication_mode'] ?? 'WPA2'),
            ],
        );

        $result['message'] = $result['message'] ?? 'WiFi actualizado vía TR069 en SmartOLT.';

        return $result;
    }

    /**
     * Change WAN PPPoE credentials via SmartOLT TR069 (set_onu_wan_mode_pppoe).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateConfiguredOnuPppoe(string $externalId, array $input): array
    {
        $externalId = $this->sanitizeConfiguredActionId($externalId);
        $this->assertConfiguredOnuTr069Enabled($externalId);

        $username = trim((string) ($input['username'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($username === '') {
            throw new RuntimeException('El usuario PPPoE es obligatorio.');
        }
        if ($password === '') {
            throw new RuntimeException('La contraseña PPPoE es obligatoria.');
        }

        $result = $this->setOnuWanModePppoe($externalId, $username, $password);
        $result['message'] = $result['message'] ?? 'PPPoE actualizado vía TR069 en SmartOLT.';

        return $result;
    }

    private function assertConfiguredOnuTr069Enabled(string $externalId): void
    {
        $detail = $this->getConfiguredOnuDetail($externalId, false);
        if (! ($detail['tr069_enabled'] ?? false)) {
            throw new RuntimeException('TR069 debe estar activo en la ONU para cambiar WiFi o PPPoE desde GO Systems.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function disableConfiguredOnu(string $externalId): array
    {
        return $this->callOnuAction(self::DISABLE_ONU_PATH, $this->sanitizeConfiguredActionId($externalId), []);
    }

    /**
     * @return array<string, mixed>
     */
    public function enableConfiguredOnu(string $externalId): array
    {
        return $this->callOnuAction(self::ENABLE_ONU_PATH, $this->sanitizeConfiguredActionId($externalId), []);
    }

    /**
     * @return array{success: bool, message: string, external_id?: string|null}
     */
    public function deleteConfiguredOnu(string $externalId): array
    {
        $externalId = $this->sanitizeConfiguredActionId($externalId);
        $listItem = $this->searchConfiguredItemInPayload(Cache::get(self::CACHE_CONFIGURED), $externalId)
            ?? $this->searchConfiguredItemInPayload(Cache::get(self::CACHE_STALE), $externalId);

        return $this->deleteAuthorizedOnu(
            (string) ($listItem['sn'] ?? $externalId),
            $externalId,
            (string) ($listItem['olt_id'] ?? ''),
            (string) ($listItem['board'] ?? ''),
            (string) ($listItem['port'] ?? ''),
        );
    }

    private function sanitizeConfiguredActionId(string $externalId): string
    {
        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            throw new RuntimeException('Identificador de ONU inválido.');
        }

        return $externalId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOnuStatus(string $externalId): ?array
    {
        return $this->requestOnuJsonGet(self::GET_ONU_STATUS_PATH, $externalId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOnuSpeedProfiles(string $externalId): ?array
    {
        return $this->requestOnuJsonGet(self::GET_ONU_SPEED_PROFILES_PATH, $externalId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOnuAdministrativeStatus(string $externalId): ?array
    {
        return $this->requestOnuJsonGet(self::GET_ONU_ADMIN_STATUS_PATH, $externalId);
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeEthernetPorts(array $rows): array
    {
        return array_values(array_map(
            fn (array $row) => [
                'port'           => $row['port'] ?? null,
                'admin_state'    => $row['admin_state'] ?? null,
                'oper_state'     => $row['oper_state'] ?? $row['operational_state'] ?? null,
                'mode'           => $row['mode'] ?? null,
                'dhcp'           => $row['dhcp'] ?? null,
                'vlan'           => $row['vlan'] ?? null,
                'allowed_vlans'  => $row['allowed_vlans'] ?? null,
                'status'         => $row['admin_state'] ?? $row['oper_state'] ?? $row['operational_state'] ?? null,
            ],
            array_values(array_filter($rows, 'is_array')),
        ));
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeServicePorts(array $rows): array
    {
        return array_values(array_map(
            fn (array $row) => [
                'service_port'        => $row['service_port'] ?? null,
                'vlan'                => $row['vlan'] ?? null,
                'cvlan'               => $row['cvlan'] ?? null,
                'svlan'               => $row['svlan'] ?? null,
                'tag_transform_mode'  => $row['tag_transform_mode'] ?? null,
                'upload_speed'        => $row['upload_speed'] ?? null,
                'download_speed'      => $row['download_speed'] ?? null,
            ],
            array_values(array_filter($rows, 'is_array')),
        ));
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeWifiPortsTable(array $rows): array
    {
        $normalized = array_values(array_map(function (array $row) {
            $status = $row['status'] ?? $row['admin_state'] ?? $row['state'] ?? null;
            $inferred = (bool) ($row['tr069_inferred'] ?? false);
            if ($inferred && ($status === null || $status === '')) {
                $status = 'enabled';
            }

            return [
                'port'       => $row['port'] ?? $row['wifi_port'] ?? null,
                'ssid'       => $row['ssid'] ?? $row['wlan_ssid'] ?? null,
                'admin_state'=> $row['admin_state'] ?? $row['status'] ?? $row['state'] ?? ($inferred ? 'enabled' : null),
                'status'     => $status,
                'mode'       => $row['mode'] ?? ($inferred ? 'LAN' : null),
                'dhcp'       => $row['dhcp'] ?? null,
                'vlan'       => $row['vlan'] ?? null,
                'authentication' => $row['authentication_mode'] ?? $row['authentication'] ?? $row['auth_mode'] ?? ($inferred ? 'WPA2' : null),
                'password'   => $row['password'] ?? null,
                'label'      => $row['label'] ?? null,
                'band'       => $row['band'] ?? null,
                'tr069_inferred' => $inferred,
            ];
        }, array_values(array_filter($rows, 'is_array'))));

        // SmartOLT returns all WLAN slots (often 8). Only show active radios/SSIDs.
        return array_values(array_filter(
            $normalized,
            fn (array $row) => $this->isActiveWifiPort($row),
        ));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isActiveWifiPort(array $row): bool
    {
        if (! empty($row['tr069_inferred'])) {
            return true;
        }

        $ssid = trim((string) ($row['ssid'] ?? ''));
        if ($ssid !== '') {
            return true;
        }

        $status = strtolower(trim((string) ($row['status'] ?? $row['admin_state'] ?? '')));
        if ($status === '' || $status === '-' || $status === '—') {
            return false;
        }

        if (
            str_contains($status, 'disable')
            || str_contains($status, 'down')
            || str_contains($status, 'off')
            || str_contains($status, 'inactiv')
            || $status === '0'
            || $status === 'no'
        ) {
            return false;
        }

        return str_contains($status, 'enable')
            || str_contains($status, 'up')
            || str_contains($status, 'activ')
            || str_contains($status, 'on')
            || $status === '1'
            || $status === 'yes';
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeVoipPorts(array $rows): array
    {
        return array_values(array_map(
            fn (array $row) => [
                'port'        => $row['port'] ?? null,
                'admin_state' => $row['admin_state'] ?? null,
                'status'      => $row['admin_state'] ?? null,
                'mode'        => $row['mode'] ?? null,
            ],
            array_values(array_filter($rows, 'is_array')),
        ));
    }

    /**
     * @param  array<string, mixed>|null  $speedProfilesBody
     * @param  array<string, mixed>  $detailsRow
     * @param  array<int, array<string, mixed>>  $servicePorts
     * @return array<string, mixed>
     */
    private function buildSpeedProfilesPayload(?array $speedProfilesBody, array $detailsRow, array $servicePorts): array
    {
        $upload = $this->pickDetailValue(
            [is_array($speedProfilesBody) ? $speedProfilesBody : null, $detailsRow],
            ['upload_speed_profile_name', 'upload_speed'],
        );
        $download = $this->pickDetailValue(
            [is_array($speedProfilesBody) ? $speedProfilesBody : null, $detailsRow],
            ['download_speed_profile_name', 'download_speed'],
        );

        if (($upload === null || $download === null) && $servicePorts !== []) {
            $first = $servicePorts[0];
            $upload = $upload ?? ($first['upload_speed'] ?? null);
            $download = $download ?? ($first['download_speed'] ?? null);
        }

        return [
            'upload'   => $upload,
            'download' => $download,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $servicePorts
     * @param  array<string, mixed>  $speedProfiles
     * @return array<int, array<string, mixed>>
     */
    private function buildSpeedProfileRows(array $servicePorts, array $speedProfiles): array
    {
        $defaultUpload = $speedProfiles['upload'] ?? null;
        $defaultDownload = $speedProfiles['download'] ?? null;

        if ($servicePorts === []) {
            if ($defaultUpload === null && $defaultDownload === null) {
                return [];
            }

            return [[
                'service_port' => null,
                'vlan'         => null,
                'vlan_mode'    => null,
                'upload'       => $defaultUpload,
                'download'     => $defaultDownload,
            ]];
        }

        return array_values(array_map(
            fn (array $row) => [
                'service_port' => $row['service_port'] ?? null,
                'vlan'         => $row['vlan'] ?? null,
                'vlan_mode'    => $this->formatServicePortVlanMode($row['tag_transform_mode'] ?? null),
                'upload'       => $row['upload_speed'] ?? $defaultUpload,
                'download'     => $row['download_speed'] ?? $defaultDownload,
            ],
            $servicePorts,
        ));
    }

    private function formatServicePortVlanMode(?string $mode): ?string
    {
        $token = strtolower(trim((string) $mode));
        if ($token === '') {
            return null;
        }

        return match ($token) {
            'translate', 'user-vlan', 'user_vlan' => 'User-VLAN',
            'transparent' => 'Transparent',
            default => ucfirst($token),
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requestOnuJsonGet(string $pathTemplate, string $externalId): ?array
    {
        $this->assertIntegrationReady();

        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            return null;
        }

        try {
            $response = $this->requestOnuGet(rtrim($pathTemplate, '/') . '/' . $externalId);
            $body = $response['body'];

            if (($response['ok'] ?? false)
                && is_array($body)
                && ! $this->responseIndicatesSmartoltFailure($body)
            ) {
                return $body;
            }
        } catch (\Throwable $e) {
            Log::debug('SmartOLT ONU JSON fetch failed', [
                'path'  => $pathTemplate,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * @return array{content_type: string, data_url: string}|null
     */
    private function requestOnuGraphImage(string $pathTemplate, string $externalId, string $period): ?array
    {
        $setting = $this->settingsService->get();
        $apiKey = $setting->decrypted_api_key;
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);

        if (empty($apiKey) || $baseUrl === null) {
            throw new RuntimeException('SmartOLT no está configurado correctamente.');
        }

        $path = rtrim($pathTemplate, '/') . '/' . $externalId;
        $url = $this->smartoltService->buildApiUrl($baseUrl, $path);

        $http = Http::withHeaders($this->smartoltService->buildHeaders($apiKey))
            ->timeout(45);

        if (app()->environment('local')) {
            $http = $http->withoutVerifying();
        }

        try {
            $response = $http->get($url, ['graph_type' => $period]);
            if (! $response->successful()) {
                return null;
            }

            $binary = $response->body();
            if (! is_string($binary) || $binary === '') {
                return null;
            }

            $contentType = $response->header('Content-Type') ?: 'image/png';
            $contentType = trim(explode(';', $contentType)[0]);

            return [
                'content_type' => $contentType,
                'data_url'     => 'data:' . $contentType . ';base64,' . base64_encode($binary),
            ];
        } catch (\Throwable $e) {
            Log::debug('SmartOLT ONU graph fetch failed', [
                'path'  => $path,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getPendingOnus(bool $force = false): array
    {
        $this->assertIntegrationReady();

        return $this->getPendingOnusPayload($force);
    }

    public function getUnauthorizedOnus(bool $force = false): array
    {
        return $this->getPendingOnus($force);
    }

    /**
     * @return array<string, mixed>
     */
    public function getAuthorizationPresets(): array
    {
        $this->assertIntegrationReady();

        $cached = Cache::get(self::CACHE_PRESETS);
        if (is_array($cached)) {
            $cached['cached'] = true;

            return $cached;
        }

        $probeAttempts = [];
        foreach (self::PRESET_PROBE_PATHS as $path) {
            $attempt = $this->probeAuthorizationPresetsPath($path);
            $probeAttempts[] = $attempt;

            if (($attempt['ok'] ?? false) && ! empty($attempt['items'])) {
                $payload = $this->buildAuthorizationPresetsPayload(
                    $this->normalizeAuthorizationPresetsFromApi($attempt['items']),
                    'smartolt_api',
                    $path,
                    $probeAttempts,
                    null,
                );
                Cache::put(self::CACHE_PRESETS, $payload, self::PRESETS_CACHE_TTL_SECONDS);

                return $payload;
            }
        }

        $configured = $this->settingsService->getAuthorizationPresets($this->settingsService->get());
        $notice = $configured === []
            ? 'SmartOLT no expone un endpoint público para listar preajustes en esta instancia. Configure los preajustes en Configuración SmartOLT.'
            : 'Preajustes cargados desde configuración local de GO Systems.';

        $payload = $this->buildAuthorizationPresetsPayload(
            $configured,
            'configured',
            null,
            $probeAttempts,
            $notice,
        );

        Cache::put(self::CACHE_PRESETS, $payload, self::PRESETS_CACHE_TTL_SECONDS);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function authorizePendingOnu(string $sn, array $input): array
    {
        $this->assertIntegrationReady();

        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            throw new RuntimeException('Debe indicar el SN/MAC de la ONU pendiente.');
        }

        $presetId = trim((string) ($input['authorization_preset_id'] ?? ''));
        $name = trim((string) ($input['name'] ?? ''));
        if ($presetId === '' || $name === '') {
            throw new RuntimeException('El preajuste y el nombre de la ONU son obligatorios.');
        }

        $preset = $this->findAuthorizationPreset($presetId);
        if ($preset === null) {
            throw new RuntimeException('El preajuste seleccionado no existe o no está configurado.');
        }

        $knownPending = is_array($input['known_pending'] ?? null) ? $input['known_pending'] : null;
        $pending = $knownPending ?? $this->findPendingOnuBySn($sn, false);
        if ($pending === null) {
            $pending = $this->findPendingOnuBySn($sn, true);
        }
        if ($pending === null) {
            throw new RuntimeException("La ONU {$sn} no está pendiente de autorización en SmartOLT.");
        }

        $this->validatePendingMatchesPreset($pending, $preset);

        $onuTypeCandidates = $this->compatibleOnuTypeCandidates(
            trim((string) ($pending['onu_type'] ?? $preset['onu_type'] ?? '')),
            $this->settingsService->defaultAuthorizationFallbackOnuType(
                (string) ($pending['olt_id'] ?? $preset['olt_id'] ?? ''),
                (string) ($pending['onu_type'] ?? ''),
            ),
        );

        $lastFailure = null;
        foreach ($onuTypeCandidates as $onuTypeCandidate) {
            $attemptPending = array_merge($pending, ['onu_type' => $onuTypeCandidate]);
            $result = $this->attemptAuthorizePendingOnu($sn, $presetId, $preset, $attemptPending, $input);
            if ($result['success'] ?? false) {
                return $result;
            }

            $lastFailure = $result;
            $message = strtolower((string) ($result['message'] ?? ''));
            if (! str_contains($message, 'onu type') && ! str_contains($message, 'onu_type')) {
                break;
            }
        }

        return $lastFailure ?? [
            'success' => false,
            'message' => 'SmartOLT rechazó la autorización de la ONU.',
            'data'    => ['sn' => $sn, 'preset_id' => $presetId],
        ];
    }

    /**
     * @param  array<string, mixed>  $pending
     * @param  array<string, mixed>  $preset
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function attemptAuthorizePendingOnu(
        string $sn,
        string $presetId,
        array $preset,
        array $pending,
        array $input,
    ): array {
        $body = $this->buildAuthorizeOnuPayload($pending, $preset, $input);
        $setting = $this->settingsService->get();
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
        $urlCalled = $this->smartoltService->buildApiUrl((string) $baseUrl, self::AUTHORIZE_PATH);

        try {
            $response = $this->smartoltService->requestForm(
                'POST',
                self::AUTHORIZE_PATH,
                $body,
                timeoutSeconds: SmartoltService::AUTHORIZE_TIMEOUT_SECONDS,
            );
            $smartoltBody = $response['body'];
            $smartoltMessage = $this->extractSmartoltMessage($smartoltBody);
            $diagnostics = [
                'endpoint'         => self::AUTHORIZE_PATH,
                'method'           => 'POST',
                'content_type'     => 'application/x-www-form-urlencoded',
                'url_called'       => $urlCalled,
                'status_code'      => $response['status'],
                'required_fields'  => ['olt_id', 'pon_type', 'sn', 'onu_type', 'onu_mode', 'vlan', 'zone', 'name'],
                'optional_fields'  => ['board', 'port', 'custom_profile', 'address_or_comment', 'onu_external_id', 'upload_speed_profile_name', 'download_speed_profile_name'],
                'payload_sent'     => $body,
                'response_summary' => $this->summarizeAuthorizeResponse($smartoltBody, $response['raw_body']),
                'smartolt_message' => $smartoltMessage,
            ];

            if (! $response['ok'] || $this->responseIndicatesSmartoltFailure($smartoltBody)) {
                $recovered = $this->recoverAuthorizedOnuAfterError(
                    $sn,
                    $presetId,
                    $preset,
                    $smartoltMessage ?? "SmartOLT rechazó la autorización (HTTP {$response['status']}).",
                );
                if ($recovered !== null) {
                    $recovered['data']['diagnostics'] = $diagnostics;
                    $recovered['data']['smartolt_response'] = $this->summarizeAuthorizeResponse($smartoltBody, $response['raw_body']);

                    return $recovered;
                }

                $message = $smartoltMessage
                    ?? "SmartOLT rechazó la autorización (HTTP {$response['status']}).";

                Log::warning('SmartOLT authorize ONU failed', [
                    'sn'       => $sn,
                    'preset'   => $presetId,
                    'onu_type' => $body['onu_type'] ?? null,
                    'message'  => $message,
                ]);

                return [
                    'success' => false,
                    'message' => $message,
                    'data'    => [
                        'sn'          => $sn,
                        'preset_id'   => $presetId,
                        'diagnostics' => $diagnostics,
                    ],
                ];
            }

            $this->invalidateListCaches();

            Log::info('SmartOLT ONU authorized', [
                'sn'     => $sn,
                'preset' => $preset['name'] ?? $presetId,
            ]);

            return [
                'success' => true,
                'message' => $smartoltMessage ?? 'ONU autorizada correctamente en SmartOLT.',
                'data'    => [
                    'sn'               => $sn,
                    'preset_id'        => $presetId,
                    'preset_name'      => $preset['name'] ?? null,
                    'smartolt_response'=> $this->summarizeAuthorizeResponse($smartoltBody, $response['raw_body']),
                    'diagnostics'      => $diagnostics,
                ],
            ];
        } catch (\Throwable $e) {
            Log::error('SmartOLT authorize ONU unexpected error', [
                'sn'      => $sn,
                'preset'  => $presetId,
                'message' => $e->getMessage(),
            ]);

            $recovered = $this->recoverAuthorizedOnuAfterError(
                $sn,
                $presetId,
                $preset,
                $e->getMessage(),
                $this->isTransientSmartoltError($e),
            );
            if ($recovered !== null) {
                return $recovered;
            }

            throw new RuntimeException('No se pudo autorizar la ONU en SmartOLT: ' . $e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>|null  $preset
     * @return array<string, mixed>|null
     */
    private function recoverAuthorizedOnuAfterError(
        string $sn,
        string $presetId,
        ?array $preset,
        ?string $errorMessage = null,
        bool $retryWithDelays = false,
    ): ?array {
        $delays = $retryWithDelays ? [0, 3, 6] : [0];

        foreach ($delays as $delay) {
            if ($delay > 0) {
                sleep($delay);
            }

            $this->invalidateListCaches();

            $stillPending = $this->findPendingOnuBySn($sn, true) !== null;
            if ($stillPending) {
                continue;
            }

            if ($this->findConfiguredOnuBySnLive($sn) === null) {
                continue;
            }

            Log::info('SmartOLT authorize ONU recovered from configured check', [
                'sn'    => $sn,
                'error' => $errorMessage,
                'delay' => $delay,
            ]);

            return [
                'success' => true,
                'message' => 'ONU autorizada en SmartOLT. Estado verificado tras demora en la respuesta.',
                'data'    => [
                    'sn'          => $sn,
                    'preset_id'   => $presetId,
                    'preset_name' => $preset['name'] ?? null,
                    'recovered'   => true,
                ],
            ];
        }

        return null;
    }

    private function isTransientSmartoltError(\Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'timed out')
            || str_contains($msg, 'curl error 28')
            || str_contains($msg, 'connection timed out')
            || str_contains($msg, 'could not resolve host')
            || str_contains($msg, 'connection refused');
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettingsSummary(): array
    {
        $setting = $this->settingsService->get();

        return [
            'is_enabled'        => (bool) $setting->is_enabled,
            'base_url'          => $setting->base_url,
            'integration_ready' => $this->settingsService->isIntegrationReady($setting),
            'last_test_status'  => $setting->last_test_status,
            'last_test_message' => $setting->last_test_message,
            'last_test_at'      => $setting->last_test_at?->toIso8601String(),
        ];
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_CONFIGURED);
        Cache::forget(self::CACHE_STALE);
        Cache::forget(self::CACHE_META);
        Cache::forget(self::CACHE_PENDING);
        Cache::forget(self::CACHE_PENDING_STALE);
        Cache::forget(self::CACHE_PRESETS);
    }

    /**
     * Drop list snapshots after mutations (authorize/delete/etc).
     * Keeps CACHE_META so the SmartOLT hourly rate limit is preserved.
     */
    public function invalidateListCaches(): void
    {
        Cache::forget(self::CACHE_CONFIGURED);
        Cache::forget(self::CACHE_STALE);
        Cache::forget(self::CACHE_PENDING);
        Cache::forget(self::CACHE_PENDING_STALE);
    }

    /**
     * Elimina una ONU autorizada en SmartOLT/OLT (libera el puerto PON para redescubrirla como pendiente).
     *
     * @return array{success: bool, message: string, external_id?: string|null}
     */
    public function deleteAuthorizedOnu(
        string $sn,
        string $externalId = '',
        string $oltId = '',
        string $board = '',
        string $port = '',
    ): array {
        $this->assertIntegrationReady();

        $sn = strtoupper(trim($sn));
        $externalId = preg_replace('/[^A-Za-z0-9]/', '', trim($externalId)) ?? '';
        $candidates = array_values(array_unique(array_filter([
            $externalId,
            preg_replace('/[^A-Za-z0-9]/', '', $sn) ?: null,
        ])));

        $live = $this->findConfiguredOnuBySnLive(
            $sn,
            trim($oltId),
            trim($board),
            trim($port),
        );
        if ($live !== null) {
            $liveId = preg_replace(
                '/[^A-Za-z0-9]/',
                '',
                (string) ($live['id'] ?? $live['external_id'] ?? ''),
            );
            if ($liveId !== '') {
                array_unshift($candidates, $liveId);
                $candidates = array_values(array_unique($candidates));
            }
        }

        if ($candidates === []) {
            $this->clearCache();

            return [
                'success' => false,
                'message' => 'No hay ID externo para eliminar la ONU en SmartOLT.',
            ];
        }

        $lastMessage = 'No se pudo eliminar la ONU en SmartOLT.';

        foreach ($candidates as $candidateId) {
            try {
                $path = self::DELETE_ONU_PATH . '/' . $candidateId;
                $response = $this->smartoltService->request('POST', $path);
                $body = $response['body'];
                $message = $this->extractSmartoltMessage($body) ?? $lastMessage;

                if (($response['ok'] ?? false) && ! $this->responseIndicatesSmartoltFailure($body)) {
                    $this->clearCache();
                    Log::info('SmartOLT ONU deleted', [
                        'sn'          => $sn,
                        'external_id' => $candidateId,
                        'message'     => $message,
                    ]);

                    return [
                        'success'     => true,
                        'message'     => $message !== '' ? $message : 'ONU eliminada en SmartOLT.',
                        'external_id' => $candidateId,
                    ];
                }

                $lastMessage = $message;
                $notFound = ($response['status'] ?? 0) === 404
                    || str_contains(strtolower($message), 'not found')
                    || str_contains(strtolower($message), 'no onu');

                if ($notFound) {
                    continue;
                }
            } catch (\Throwable $e) {
                $lastMessage = $e->getMessage();
                Log::warning('SmartOLT delete ONU attempt failed', [
                    'sn'          => $sn,
                    'external_id' => $candidateId,
                    'message'     => $e->getMessage(),
                ]);
            }
        }

        $this->clearCache();

        return [
            'success' => false,
            'message' => $lastMessage,
        ];
    }

    private function assertIntegrationReady(): void
    {
        $setting = $this->settingsService->get();

        if (! $this->settingsService->isIntegrationReady($setting)) {
            throw new RuntimeException('Configure SmartOLT en Configuración antes de usar este módulo.');
        }

        if (! $setting->is_enabled) {
            throw new RuntimeException('La integración SmartOLT está desactivada. Actívela en Configuración.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getConfiguredOnusPayload(bool $refresh): array
    {
        $stale = $this->getStalePayload();
        $cached = Cache::get(self::CACHE_CONFIGURED);

        if (is_array($cached)) {
            if (! $refresh) {
                return $this->enrichConfiguredPayload($cached, 'cache');
            }

            $gate = $this->evaluateRefreshGate();
            if (! $gate['allowed']) {
                return $this->enrichConfiguredPayload(
                    $cached,
                    'cache',
                    refreshBlocked: true,
                    notice: $gate['message'],
                    nextRefreshAt: $gate['next_refresh_allowed_at'] ?? null,
                );
            }
        } elseif (! $refresh) {
            if ($stale !== null) {
                return $this->enrichConfiguredPayload($stale, 'stale');
            }
        } elseif ($refresh) {
            $gate = $this->evaluateRefreshGate();
            if (! $gate['allowed']) {
                $fallback = is_array($cached) ? $cached : $stale;
                if ($fallback !== null) {
                    return $this->enrichConfiguredPayload(
                        $fallback,
                        is_array($cached) ? 'cache' : 'stale',
                        refreshBlocked: true,
                        notice: $gate['message'],
                        nextRefreshAt: $gate['next_refresh_allowed_at'] ?? null,
                    );
                }
            }
        }

        return $this->fetchAndCacheConfiguredOnus($stale, is_array($cached) ? $cached : null);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchAndCacheConfiguredOnus(?array $stale, ?array $hotCache): array
    {
        $lock = Cache::lock(self::FETCH_LOCK, 120);
        $acquired = $lock->get();

        if (! $acquired) {
            $fallback = $this->resolveConfiguredFallback(Cache::get(self::CACHE_CONFIGURED), $stale, $hotCache);
            if ($fallback !== null) {
                return $this->enrichConfiguredPayload(
                    $fallback,
                    $this->resolveFallbackSource($fallback, Cache::get(self::CACHE_CONFIGURED), $stale),
                    notice: 'Ya hay una consulta a SmartOLT en curso. Mostrando datos cacheados.',
                );
            }

            return $this->enrichConfiguredPayload(
                $this->emptyConfiguredPayload(),
                'cache',
                notice: 'SmartOLT está cargando ONUs en segundo plano. Actualice en unos segundos.',
            );
        }

        try {
            $cached = Cache::get(self::CACHE_CONFIGURED);
            if (is_array($cached) && $this->isCacheStillValid($cached)) {
                return $this->enrichConfiguredPayload($cached, 'cache');
            }

            try {
                $payload = $this->pullConfiguredOnusFromApi();
                $this->recordConfiguredApiCall();

                Cache::put(self::CACHE_CONFIGURED, $payload, self::CACHE_TTL_SECONDS);
                Cache::put(self::CACHE_STALE, $payload, self::STALE_TTL_SECONDS);

                return $this->enrichConfiguredPayload($payload, 'live');
            } catch (\Throwable $e) {
                Log::warning('SmartOLT get_all_onus_details failed, using cached fallback', [
                    'message' => $e->getMessage(),
                ]);

                $fallback = $this->resolveConfiguredFallback($cached, $stale, $hotCache);
                if ($fallback !== null) {
                    $this->touchCacheMetaError($e->getMessage());

                    return $this->enrichConfiguredPayload(
                        $fallback,
                        $this->resolveFallbackSource($fallback, is_array($cached) ? $cached : null, $stale),
                        notice: $this->resolveFailureNotice($e),
                    );
                }

                $this->touchCacheMetaError($e->getMessage());

                return $this->enrichConfiguredPayload(
                    $this->emptyConfiguredPayload(),
                    'cache',
                    notice: $this->resolveFailureNotice($e),
                );
            }
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function pullConfiguredOnusFromApi(): array
    {
        $body = $this->fetchApiResponse(self::CONFIGURED_PATH);
        $rawItems = $this->extractResponseList($body);
        $items = array_values(array_map(fn (array $row) => $this->normalizeConfiguredOnu($row), $rawItems));
        $items = $this->sortConfiguredOnusNewestFirst($items);
        $fetchedAt = now()->toIso8601String();

        $summary = $this->buildSummaryFromRawOnus($rawItems);

        return [
            'items'          => $items,
            'raw_items'      => $rawItems,
            'summary'        => $summary,
            'total'          => count($items),
            'cached'         => false,
            'cached_at'      => $fetchedAt,
            'fetched_at'     => $fetchedAt,
            'endpoint'       => self::CONFIGURED_PATH,
            'filter_options' => $this->buildFilterOptions($items),
        ];
    }

    /**
     * Newest authorized ONUs first (matches SmartOLT authorized list order).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function sortConfiguredOnusNewestFirst(array $items): array
    {
        $indexed = [];
        foreach ($items as $index => $item) {
            $indexed[] = ['index' => $index, 'item' => $item];
        }

        usort($indexed, function (array $a, array $b): int {
            $aTs = $this->authorizationTimestamp($a['item']['authorization_date'] ?? null);
            $bTs = $this->authorizationTimestamp($b['item']['authorization_date'] ?? null);

            if ($aTs !== null && $bTs !== null && $aTs !== $bTs) {
                return $bTs <=> $aTs;
            }
            if ($aTs !== null && $bTs === null) {
                return -1;
            }
            if ($aTs === null && $bTs !== null) {
                return 1;
            }

            // API usually returns oldest-first; reverse that so last authorized is first.
            return $b['index'] <=> $a['index'];
        });

        return array_values(array_map(static fn (array $row) => $row['item'], $indexed));
    }

    private function authorizationTimestamp(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $numeric = (int) $value;

            return $numeric > 0 ? $numeric : null;
        }

        $ts = strtotime((string) $value);

        return $ts === false ? null : $ts;
    }

    /**
     * @param  array<string, mixed>  $configured
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<string, mixed>
     */
    private function assembleSummaryFromConfigured(array $configured, array $rawItems): array
    {
        $summary = is_array($configured['summary'] ?? null)
            ? $configured['summary']
            : $this->buildSummaryFromRawOnus($rawItems);

        $summary['cached'] = ($configured['cache_meta']['source'] ?? 'cache') !== 'live';
        $summary['cached_at'] = $configured['cache_meta']['last_successful_update'] ?? $configured['cached_at'] ?? null;
        $summary['integration_enabled'] = true;

        return $summary;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveConfiguredFallback(mixed $cached, ?array $stale, ?array $hotCache): ?array
    {
        if (is_array($cached)) {
            return $cached;
        }

        if (is_array($hotCache)) {
            return $hotCache;
        }

        return $stale;
    }

    private function resolveFallbackSource(array $fallback, ?array $hotCache, ?array $stale): string
    {
        if ($hotCache !== null && $fallback === $hotCache) {
            return 'cache';
        }

        if ($stale !== null && $fallback === $stale) {
            return 'stale';
        }

        return 'cache';
    }

    private function resolveFailureNotice(\Throwable $e): string
    {
        $message = strtolower($e->getMessage());

        if (str_contains($message, '429')
            || str_contains($message, 'limit')
            || str_contains($message, 'rate')
            || str_contains($message, 'blocked')
            || str_contains($message, 'limitó')) {
            return 'SmartOLT limitó temporalmente esta consulta. Espere antes de actualizar nuevamente.';
        }

        // Match real transport timeouts only (not class constant names like *_TIMEOUT_*).
        if (str_contains($message, 'timed out')
            || str_contains($message, 'curl error 28')
            || str_contains($message, 'operation timed out')
            || preg_match('/\bconnection timed out\b/', $message) === 1) {
            return 'SmartOLT tardó demasiado en responder. Mostrando últimos datos guardados o espere y actualice.';
        }

        return 'No se pudo actualizar desde SmartOLT. Mostrando últimos datos guardados.';
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyConfiguredPayload(): array
    {
        $fetchedAt = now()->toIso8601String();

        return [
            'items'          => [],
            'raw_items'      => [],
            'summary'        => [
                'total_configured'      => 0,
                'online'                => 0,
                'offline'               => 0,
                'waiting_authorization'   => 0,
                'low_signal'            => 0,
                'integration_enabled'   => true,
            ],
            'total'          => 0,
            'cached'         => true,
            'cached_at'      => $fetchedAt,
            'fetched_at'     => $fetchedAt,
            'endpoint'       => self::CONFIGURED_PATH,
            'filter_options' => [
                'olt'      => [],
                'board'    => [],
                'port'     => [],
                'zone'     => [],
                'onu_type' => [],
                'status'   => [],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPendingPayload(): array
    {
        return [
            'items'      => [],
            'total'      => 0,
            'message'    => 'Abra la pestaña ONUs no configuradas o pulse actualizar para consultar SmartOLT.',
            'cached'     => true,
            'cached_at'  => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function enrichConfiguredPayload(
        array $payload,
        string $source,
        bool $refreshBlocked = false,
        ?string $notice = null,
        ?string $nextRefreshAt = null,
    ): array {
        $payload['cached'] = $source !== 'live';
        $payload['cache_meta'] = $this->buildCacheMetaResponse(
            $source,
            refreshBlocked: $refreshBlocked,
            notice: $notice,
            nextRefreshAt: $nextRefreshAt,
        );

        return $payload;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getStalePayload(): ?array
    {
        $stale = Cache::get(self::CACHE_STALE);

        return is_array($stale) ? $stale : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isCacheStillValid(array $payload): bool
    {
        $cachedAt = $payload['cached_at'] ?? $payload['fetched_at'] ?? null;
        if ($cachedAt === null) {
            return false;
        }

        try {
            $expiresAt = \Carbon\Carbon::parse($cachedAt)->addSeconds(self::CACHE_TTL_SECONDS);
        } catch (\Throwable) {
            return false;
        }

        return now()->lt($expiresAt);
    }

    /**
     * @return array{allowed: bool, message: ?string, next_refresh_allowed_at: ?string}
     */
    private function evaluateRefreshGate(): array
    {
        $meta = $this->getCacheMeta();
        $calls = $this->pruneApiCalls($meta['api_calls'] ?? []);

        if (count($calls) >= self::MAX_GET_ALL_ONUS_PER_HOUR) {
            $oldest = \Carbon\Carbon::parse($calls[0])->addHour();

            return [
                'allowed'                 => false,
                'message'                 => 'SmartOLT limitó temporalmente esta consulta. Espere antes de actualizar nuevamente.',
                'next_refresh_allowed_at' => $oldest->toIso8601String(),
            ];
        }

        $lastSuccessful = $meta['last_successful_fetch_at'] ?? null;
        if ($lastSuccessful !== null) {
            try {
                $nextAllowed = \Carbon\Carbon::parse($lastSuccessful)->addSeconds(self::MIN_REFRESH_INTERVAL_SECONDS);
            } catch (\Throwable) {
                $nextAllowed = now();
            }

            if (now()->lt($nextAllowed)) {
                return [
                    'allowed'                 => false,
                    'message'                 => $this->buildCacheRecentMessage($nextAllowed),
                    'next_refresh_allowed_at' => $nextAllowed->toIso8601String(),
                ];
            }
        }

        return [
            'allowed'                 => true,
            'message'                 => null,
            'next_refresh_allowed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getCacheMeta(): array
    {
        $meta = Cache::get(self::CACHE_META);

        return is_array($meta) ? $meta : [
            'last_successful_fetch_at' => null,
            'api_calls'                => [],
            'last_error'               => null,
        ];
    }

    private function recordConfiguredApiCall(): void
    {
        $meta = $this->getCacheMeta();
        $calls = $this->pruneApiCalls($meta['api_calls'] ?? []);
        $now = now()->toIso8601String();
        $calls[] = $now;

        Cache::put(self::CACHE_META, [
            'last_successful_fetch_at' => $now,
            'api_calls'                => $calls,
            'last_error'               => null,
        ], self::STALE_TTL_SECONDS);
    }

    private function touchCacheMetaError(string $message): void
    {
        $meta = $this->getCacheMeta();
        $meta['last_error'] = $message;

        Cache::put(self::CACHE_META, $meta, self::STALE_TTL_SECONDS);
    }

    /**
     * @param  array<int, string>  $calls
     * @return array<int, string>
     */
    private function pruneApiCalls(array $calls): array
    {
        $cutoff = now()->subHour();

        return array_values(array_filter($calls, function (string $timestamp) use ($cutoff) {
            try {
                return \Carbon\Carbon::parse($timestamp)->gte($cutoff);
            } catch (\Throwable) {
                return false;
            }
        }));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCacheMetaResponse(
        string $source,
        bool $refreshBlocked = false,
        ?string $notice = null,
        ?string $nextRefreshAt = null,
    ): array {
        $meta = $this->getCacheMeta();
        $calls = $this->pruneApiCalls($meta['api_calls'] ?? []);
        $lastSuccessful = $meta['last_successful_fetch_at'] ?? null;

        if ($nextRefreshAt === null && $lastSuccessful !== null) {
            try {
                $nextRefreshAt = \Carbon\Carbon::parse($lastSuccessful)
                    ->addSeconds(self::MIN_REFRESH_INTERVAL_SECONDS)
                    ->toIso8601String();
            } catch (\Throwable) {
                $nextRefreshAt = null;
            }
        }

        $refreshAllowed = true;
        if ($nextRefreshAt !== null) {
            try {
                $refreshAllowed = now()->gte(\Carbon\Carbon::parse($nextRefreshAt));
            } catch (\Throwable) {
                $refreshAllowed = true;
            }
        }

        if (count($calls) >= self::MAX_GET_ALL_ONUS_PER_HOUR) {
            $refreshAllowed = false;
        }

        return [
            'source'                    => $source,
            'source_label'              => match ($source) {
                'live'   => 'SmartOLT en vivo',
                'stale'  => 'Caché de respaldo',
                default  => 'Caché',
            },
            'last_successful_update'    => $lastSuccessful,
            'next_refresh_allowed_at'   => $nextRefreshAt,
            'minutes_until_refresh'     => $this->minutesUntil($nextRefreshAt),
            'refresh_allowed'           => $refreshAllowed && ! $refreshBlocked,
            'refresh_blocked'           => $refreshBlocked,
            'notice'                    => $notice,
            'last_error'                => $meta['last_error'] ?? null,
            'cache_ttl_seconds'         => self::CACHE_TTL_SECONDS,
            'min_refresh_interval_seconds' => self::MIN_REFRESH_INTERVAL_SECONDS,
            'endpoint'                  => self::CONFIGURED_PATH,
            'endpoint_key'              => 'get_all_onus_details',
            'method_label'              => 'get_all_onus_details',
            'rate_limit_warning'        => 'Este método está limitado a 15 llamadas por hora.',
            'calls_last_hour'           => count($calls),
            'calls_limit_per_hour'      => self::MAX_GET_ALL_ONUS_PER_HOUR,
        ];
    }

    private function buildCacheRecentMessage(\Carbon\Carbon $nextAllowed): string
    {
        $minutes = $this->minutesUntil($nextAllowed->toIso8601String()) ?? 1;

        return "Datos recientes en caché. Próxima actualización permitida en {$minutes} minutos.";
    }

    private function minutesUntil(?string $isoDate): ?int
    {
        if ($isoDate === null) {
            return null;
        }

        try {
            $target = \Carbon\Carbon::parse($isoDate);
        } catch (\Throwable) {
            return null;
        }

        $seconds = $target->getTimestamp() - now()->getTimestamp();
        if ($seconds <= 0) {
            return 0;
        }

        return max(1, (int) ceil($seconds / 60));
    }

    /**
     * @return array<string, mixed>
     */
    private function getPendingOnusPayload(bool $force): array
    {
        $cached = Cache::get(self::CACHE_PENDING);
        $stale = $this->getPendingStalePayload();

        if ($force) {
            return $this->fetchAndCachePendingOnus(
                $stale,
                is_array($cached) ? $cached : null,
                force: true,
            );
        }

        if (is_array($cached)) {
            return $this->enrichPendingPayload($cached, 'cache');
        }

        if ($stale !== null) {
            return $this->enrichPendingPayload($stale, 'stale');
        }

        if (! $force) {
            return $this->enrichPendingPayload($this->emptyPendingPayload(), 'cache');
        }

        return $this->fetchAndCachePendingOnus(null, null, force: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchAndCachePendingOnus(?array $stale, ?array $hotCache, bool $force = false): array
    {
        $lock = Cache::lock(self::PENDING_FETCH_LOCK, 60);
        $acquired = $lock->get();

        if (! $acquired) {
            $fallback = $this->resolvePendingFallback(Cache::get(self::CACHE_PENDING), $stale, $hotCache);
            if ($fallback !== null) {
                return $this->enrichPendingPayload(
                    $fallback,
                    $force ? 'stale' : 'cache',
                    notice: 'Ya hay una consulta de ONUs pendientes en curso. Mostrando datos cacheados.',
                );
            }

            $lock->block(30);
            $acquired = true;
        }

        try {
            $cached = Cache::get(self::CACHE_PENDING);
            if (! $force && is_array($cached) && $this->isPendingCacheStillValid($cached)) {
                return $this->enrichPendingPayload($cached, 'cache');
            }

            try {
                $result = $this->pullPendingOnusFromApi();
                $items = $result['items'];
                $fetchedAt = now()->toIso8601String();

                $payload = [
                    'items'        => $items,
                    'total'        => count($items),
                    'cached'       => false,
                    'cached_at'    => $fetchedAt,
                    'fetched_at'   => $fetchedAt,
                    'endpoint'     => $result['endpoint'],
                    'endpoint_key' => $result['endpoint_key'],
                    'message'      => count($items) === 0
                        ? ($result['diagnostics']['smartolt_message'] ?? 'SmartOLT no devolvió ONUs pendientes.')
                        : null,
                    'diagnostics'  => $result['diagnostics'],
                ];

                Cache::put(self::CACHE_PENDING, $payload, self::PENDING_CACHE_TTL_SECONDS);
                Cache::put(self::CACHE_PENDING_STALE, $payload, self::STALE_TTL_SECONDS);

                return $this->enrichPendingPayload($payload, 'live');
            } catch (\Throwable $e) {
                Log::warning('SmartOLT pending ONUs fetch failed', ['message' => $e->getMessage()]);

                $fallback = $this->resolvePendingFallback($cached, $stale, $hotCache);
                if ($fallback !== null) {
                    return $this->enrichPendingPayload(
                        $fallback,
                        is_array($cached) || is_array($hotCache) ? 'cache' : 'stale',
                        notice: $this->resolvePendingFailureNotice($e),
                        diagnostics: $fallback['diagnostics'] ?? null,
                    );
                }

                throw new RuntimeException($e->getMessage());
            }
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, endpoint: string, endpoint_key: string, diagnostics: array<string, mixed>}
     */
    private function pullPendingOnusFromApi(): array
    {
        $attempts = [];
        $merged = [];

        $primary = $this->requestPendingPath(self::PENDING_PATH, 'unconfigured_onus');
        $attempts[] = $primary;

        if ($primary['ok']) {
            $merged = $this->mergePendingItems($merged, $primary['items']);
        }

        if (! $primary['ok'] || ($merged === [] && $this->shouldTryPerOltFallback($primary))) {
            foreach ($this->fetchOltIds() as $oltId) {
                $path = self::PENDING_PATH_PER_OLT . '/' . $oltId;
                $perOlt = $this->requestPendingPath($path, 'unconfigured_onus_for_olt');
                $attempts[] = $perOlt;

                if ($perOlt['ok']) {
                    $merged = $this->mergePendingItems($merged, $perOlt['items']);
                }
            }
        }

        $usedAttempt = $this->resolveBestPendingAttempt($attempts, $merged);
        $oltNames = $this->fetchOltNameMap();
        $items = array_values(array_map(
            fn (array $row) => $this->normalizePendingOnu($row, $oltNames),
            $merged,
        ));

        if (! $usedAttempt['ok'] && $merged === []) {
            throw new RuntimeException($usedAttempt['error_message'] ?? 'SmartOLT no devolvió ONUs pendientes.');
        }

        return [
            'items'        => $items,
            'endpoint'     => $usedAttempt['endpoint'],
            'endpoint_key' => $usedAttempt['endpoint_key'],
            'diagnostics'  => $this->buildPendingDiagnostics($usedAttempt, $attempts, count($items)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPendingPath(string $path, string $endpointKey): array
    {
        $setting = $this->settingsService->get();
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
        $urlCalled = $this->smartoltService->buildApiUrl((string) $baseUrl, $path);

        try {
            $response = $this->smartoltService->request(
                'GET',
                $path,
                timeoutSeconds: SmartoltService::PENDING_ONUS_TIMEOUT_SECONDS,
            );
            $body = $response['body'];
            $items = $this->extractPendingResponseList($body);
            $errorMessage = null;

            if (! $response['ok']) {
                $errorMessage = $this->extractSmartoltMessage($body)
                    ?? "SmartOLT respondió con HTTP {$response['status']}.";
            } elseif ($this->responseIndicatesSmartoltFailure($body)) {
                $errorMessage = $this->extractSmartoltMessage($body) ?? 'SmartOLT rechazó la solicitud.';
            }

            return [
                'ok'               => $errorMessage === null,
                'endpoint'         => $path,
                'endpoint_key'     => $endpointKey,
                'url_called'       => $urlCalled,
                'status_code'      => $response['status'],
                'items'            => $items,
                'body'             => $body,
                'error_message'    => $errorMessage,
                'smartolt_message' => $this->extractSmartoltMessage($body),
                'response_summary' => $this->summarizePendingBody($body, count($items)),
            ];
        } catch (\Throwable $e) {
            return [
                'ok'               => false,
                'endpoint'         => $path,
                'endpoint_key'     => $endpointKey,
                'url_called'       => $urlCalled,
                'status_code'      => null,
                'items'            => [],
                'body'             => null,
                'error_message'    => $e->getMessage(),
                'smartolt_message' => $e->getMessage(),
                'response_summary' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $attempts
     * @return array<string, mixed>
     */
    private function resolveBestPendingAttempt(array $attempts, array $merged): array
    {
        foreach ($attempts as $attempt) {
            if (($attempt['ok'] ?? false) && ! empty($attempt['items'])) {
                return $attempt;
            }
        }

        foreach ($attempts as $attempt) {
            if ($attempt['ok'] ?? false) {
                return $attempt;
            }
        }

        return $attempts[0] ?? [
            'ok'            => false,
            'endpoint'      => self::PENDING_PATH,
            'endpoint_key'  => 'unconfigured_onus',
            'error_message' => 'No se pudo consultar ONUs pendientes en SmartOLT.',
        ];
    }

    /**
     * @param  array<string, mixed>  $attempt
     * @param  array<int, array<string, mixed>>  $attempts
     * @return array<string, mixed>
     */
    private function buildPendingDiagnostics(array $attempt, array $attempts, int $total): array
    {
        return [
            'endpoint'          => $attempt['endpoint'] ?? self::PENDING_PATH,
            'endpoint_key'      => $attempt['endpoint_key'] ?? 'unconfigured_onus',
            'url_called'        => $attempt['url_called'] ?? null,
            'status_code'       => $attempt['status_code'] ?? null,
            'response_summary'  => $attempt['response_summary'] ?? null,
            'total_records'     => $total,
            'smartolt_message'  => $attempt['smartolt_message'] ?? null,
            'attempts'          => array_map(fn (array $row) => [
                'endpoint'         => $row['endpoint'] ?? null,
                'status_code'      => $row['status_code'] ?? null,
                'records'          => count($row['items'] ?? []),
                'ok'               => $row['ok'] ?? false,
                'response_summary' => $row['response_summary'] ?? null,
            ], $attempts),
            'authorizations_report_note' => 'get_onus_authorizations_report devuelve historial de autorizaciones, no ONUs pendientes.',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $current
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    private function mergePendingItems(array $current, array $incoming): array
    {
        $indexed = [];

        foreach (array_merge($current, $incoming) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = strtolower((string) ($row['sn'] ?? $row['serial'] ?? $row['mac'] ?? $row['unique_external_id'] ?? json_encode($row)));
            $indexed[$key] = $row;
        }

        return array_values($indexed);
    }

    private function shouldTryPerOltFallback(array $attempt): bool
    {
        $message = strtolower((string) ($attempt['error_message'] ?? $attempt['smartolt_message'] ?? ''));

        return ($attempt['status_code'] ?? null) === 405
            || str_contains($message, 'unknown method')
            || str_contains($message, 'not found');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchOltsList(): array
    {
        try {
            $response = $this->smartoltService->request('GET', '/api/system/get_olts');
            $body = $response['body'] ?? null;
            $list = $body['response'] ?? $body['olts'] ?? [];

            if (! is_array($list)) {
                return [];
            }

            return array_values(array_filter($list, fn ($row) => is_array($row) && isset($row['id'])));
        } catch (\Throwable $e) {
            Log::warning('SmartOLT get_olts failed while resolving pending ONUs', [
                'message' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @return array<int, string>
     */
    private function fetchOltIds(): array
    {
        return collect($this->fetchOltsList())
            ->map(fn (array $row) => (string) $row['id'])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function fetchOltNameMap(): array
    {
        $map = [];

        foreach ($this->fetchOltsList() as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }

            $name = trim((string) ($row['name'] ?? $row['olt_name'] ?? $row['hostname'] ?? ''));
            $map[$id] = $name !== '' ? $name : "OLT {$id}";
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<int, array<string, mixed>>
     */
    private function extractPendingResponseList(?array $body): array
    {
        if ($body === null) {
            return [];
        }

        foreach (['response', 'unconfigured_onus', 'onus', 'data', 'items'] as $key) {
            $list = $body[$key] ?? null;
            if (! is_array($list)) {
                continue;
            }

            if ($this->isListArray($list)) {
                return array_values(array_filter($list, 'is_array'));
            }
        }

        return $this->extractResponseList($body);
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function responseIndicatesSmartoltFailure(?array $body): bool
    {
        if ($body === null) {
            return true;
        }

        if (array_key_exists('status', $body) && $body['status'] === false) {
            return true;
        }

        if (isset($body['response_code']) && strtolower((string) $body['response_code']) !== 'success') {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function extractSmartoltMessage(?array $body): ?string
    {
        if ($body === null) {
            return null;
        }

        foreach (['error', 'message', 'response'] as $key) {
            if (! empty($body[$key]) && is_string($body[$key])) {
                return $body[$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function summarizePendingBody(?array $body, int $count): string
    {
        if ($body === null) {
            return 'Sin cuerpo JSON.';
        }

        $summary = [
            'keys'           => array_keys($body),
            'status'         => $body['status'] ?? null,
            'response_code'  => $body['response_code'] ?? null,
            'record_count'   => $count,
        ];

        return mb_substr((string) json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 500);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $diagnostics
     * @return array<string, mixed>
     */
    private function enrichPendingPayload(
        array $payload,
        string $source,
        ?string $notice = null,
        ?array $diagnostics = null,
    ): array {
        $payload['cached'] = $source !== 'live';
        $payload['source'] = $source;
        $payload['source_label'] = match ($source) {
            'live'  => 'SmartOLT en vivo',
            'stale' => 'Caché de respaldo',
            default => 'Caché',
        };

        if ($notice !== null) {
            $payload['notice'] = $notice;
        }

        if ($diagnostics !== null) {
            $payload['diagnostics'] = $diagnostics;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getPendingStalePayload(): ?array
    {
        $stale = Cache::get(self::CACHE_PENDING_STALE);

        return is_array($stale) ? $stale : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isPendingCacheStillValid(array $payload): bool
    {
        $cachedAt = $payload['cached_at'] ?? $payload['fetched_at'] ?? null;
        if ($cachedAt === null) {
            return false;
        }

        try {
            $expiresAt = \Carbon\Carbon::parse($cachedAt)->addSeconds(self::PENDING_CACHE_TTL_SECONDS);
        } catch (\Throwable) {
            return false;
        }

        return now()->lt($expiresAt);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolvePendingFallback(mixed $cached, ?array $stale, ?array $hotCache): ?array
    {
        if (is_array($cached)) {
            return $cached;
        }

        if (is_array($hotCache)) {
            return $hotCache;
        }

        return $stale;
    }

    private function buildPendingCacheRecentMessage(?string $cachedAt): string
    {
        if ($cachedAt === null) {
            return 'Datos recientes en caché. Espere antes de actualizar nuevamente.';
        }

        try {
            $next = \Carbon\Carbon::parse($cachedAt)->addSeconds(self::PENDING_CACHE_TTL_SECONDS);
            $minutes = $this->minutesUntil($next->toIso8601String()) ?? 1;
        } catch (\Throwable) {
            $minutes = 3;
        }

        return "Datos recientes en caché. Próxima actualización permitida en {$minutes} minutos.";
    }

    private function resolvePendingFailureNotice(\Throwable $e): string
    {
        $message = strtolower($e->getMessage());

        if (str_contains($message, '429')
            || str_contains($message, 'limit')
            || str_contains($message, 'rate')
            || str_contains($message, 'blocked')
            || str_contains($message, 'limitó')) {
            return 'SmartOLT limitó temporalmente esta consulta. Espere antes de actualizar nuevamente.';
        }

        return 'No se pudo actualizar desde SmartOLT. Mostrando últimos datos guardados.';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchApiResponse(string $path): ?array
    {
        $response = $path === self::CONFIGURED_PATH
            ? $this->requestConfiguredOnus()
            : $this->smartoltService->request('GET', $path);
        $body = $response['body'];

        if (! $response['ok']) {
            $message = is_array($body) ? ($body['response'] ?? $body['message'] ?? null) : null;
            $status = (int) ($response['status'] ?? 0);

            if ($status === 429) {
                throw new RuntimeException($message ?: 'SmartOLT limitó la solicitud por exceso de llamadas. Espere antes de actualizar.');
            }

            throw new RuntimeException($message ?: "SmartOLT respondió con HTTP {$status}.");
        }

        if ($body === null) {
            throw new RuntimeException('SmartOLT respondió sin JSON válido.');
        }

        if (array_key_exists('status', $body) && $body['status'] === false) {
            throw new RuntimeException((string) ($body['response'] ?? $body['message'] ?? 'SmartOLT rechazó la solicitud.'));
        }

        if (isset($body['response_code']) && strtolower((string) $body['response_code']) !== 'success') {
            throw new RuntimeException((string) ($body['response'] ?? 'SmartOLT devolvió un código de error.'));
        }

        return $body;
    }

    /**
     * @return array{ok: bool, status: int, body: array<string, mixed>|null, raw_body: string|null}
     */
    private function requestConfiguredOnus(): array
    {
        $setting = $this->settingsService->get();
        $apiKey = $setting->decrypted_api_key;
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);

        if (empty($apiKey) || $baseUrl === null) {
            throw new RuntimeException('SmartOLT no está configurado correctamente.');
        }

        $url = $this->smartoltService->buildApiUrl($baseUrl, self::CONFIGURED_PATH);

        $http = Http::acceptJson()
            ->withHeaders($this->smartoltService->buildHeaders($apiKey))
            ->timeout(SmartoltService::CONFIGURED_ONUS_TIMEOUT_SECONDS);

        if (app()->environment('local')) {
            $http = $http->withoutVerifying();
        }

        $response = $http->get($url);
        $rawBody = $response->body();

        return [
            'ok'       => $response->successful(),
            'status'   => $response->status(),
            'body'     => $response->json(),
            'raw_body' => is_string($rawBody) ? $rawBody : null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<int, array<string, mixed>>
     */
    private function extractResponseList(?array $body): array
    {
        if ($body === null) {
            return [];
        }

        $list = $body['onus'] ?? $body['response'] ?? $body['data'] ?? [];

        if (! is_array($list)) {
            return [];
        }

        if ($this->isListArray($list)) {
            return array_values(array_filter($list, 'is_array'));
        }

        return array_values(array_filter($list, 'is_array'));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeConfiguredOnu(array $raw): array
    {
        $operationalStatus = $this->resolveOperationalStatus($raw);
        $signalMeta = $this->resolveSignalMeta($raw);

        return [
            'id'                 => $raw['unique_external_id'] ?? $raw['external_id'] ?? $raw['onu_external_id'] ?? $raw['id'] ?? null,
            'customer_name'      => $raw['name'] ?? $raw['customer_name'] ?? $raw['address'] ?? $raw['onu_name'] ?? null,
            'onu_name'           => $raw['name'] ?? $raw['onu_name'] ?? null,
            'sn'                 => $raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? null,
            'olt'                => $raw['olt_name'] ?? $raw['olt'] ?? null,
            'olt_id'             => isset($raw['olt_id']) ? (string) $raw['olt_id'] : null,
            'pon_type'           => strtolower((string) ($raw['pon_type'] ?? $raw['gpon_channel'] ?? $raw['technology'] ?? 'gpon')),
            'board'              => $raw['board'] ?? $raw['slot'] ?? null,
            'port'               => $raw['port'] ?? $raw['pon_port'] ?? null,
            'pon'                => $raw['pon'] ?? $raw['pon_description'] ?? null,
            'zone'               => $raw['zone'] ?? $raw['zone_name'] ?? null,
            'odb'                => $raw['odb'] ?? $raw['odb_name'] ?? $raw['splitter'] ?? null,
            'status'             => $this->normalizeOnuStatusLabel($operationalStatus, $signalMeta['has_reading']),
            'signal'             => $signalMeta['display'],
            'rx_signal'          => $signalMeta['display'],
            'signal_dbm'         => $signalMeta['dbm'],
            'vlan'               => $raw['vlan'] ?? $raw['service_vlan'] ?? $raw['user_vlan'] ?? $this->extractVlanFromServicePorts($raw),
            'onu_type'           => $raw['onu_type'] ?? $raw['onu_type_name'] ?? $raw['onu_model'] ?? null,
            'authorization_date' => $raw['authorization_date'] ?? $raw['authorized_at'] ?? $raw['auth_date'] ?? null,
            'raw_status'         => $operationalStatus['raw'] ?: null,
            'status_category'    => $operationalStatus['category'],
            'has_signal_reading' => $signalMeta['has_reading'],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, string>  $oltNames
     */
    private function normalizePendingOnu(array $raw, array $oltNames = []): array
    {
        $status = trim((string) ($raw['status'] ?? $raw['onu_status'] ?? $raw['state'] ?? ''));
        if ($status === '') {
            $status = ! empty($raw['is_new']) || ! empty($raw['new']) ? 'Nuevo' : 'Pendiente';
        }

        $oltId = isset($raw['olt_id']) ? (string) $raw['olt_id'] : null;
        $oltName = $raw['olt_name'] ?? $raw['olt'] ?? null;
        if (($oltName === null || $oltName === '') && $oltId !== null) {
            $oltName = $oltNames[$oltId] ?? "OLT {$oltId}";
        }

        return [
            'id'           => $raw['unique_external_id'] ?? $raw['external_id'] ?? $raw['id'] ?? null,
            'sn'           => $raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? null,
            'olt'          => $oltName,
            'olt_id'       => $oltId,
            'board'        => $raw['board'] ?? $raw['slot'] ?? null,
            'port'         => $raw['port'] ?? $raw['pon_port'] ?? null,
            'pon'          => $raw['pon'] ?? $raw['pon_description'] ?? $raw['onu'] ?? null,
            'pon_type'     => $raw['pon_type'] ?? $raw['gpon_channel'] ?? $raw['technology'] ?? 'GPON',
            'detected_at'  => $raw['detected_at'] ?? $raw['first_seen'] ?? $raw['created_at'] ?? $raw['date'] ?? $raw['last_status_change'] ?? null,
            'onu_type'     => $raw['onu_type'] ?? $raw['onu_type_name'] ?? $raw['onu_model'] ?? null,
            'onu_type_id'  => $raw['onu_type_id'] ?? null,
            'external_id'  => $raw['external_id'] ?? null,
            'zone'         => $raw['new_location'] ?? $raw['old_location'] ?? $raw['location_name'] ?? $raw['zone'] ?? null,
            'is_disabled'  => $raw['is_disabled'] ?? null,
            'status'       => $status,
            'raw_status'   => $status,
            'raw'          => $this->summarizePendingOnuRaw($raw),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizePendingOnuRaw(array $raw): array
    {
        $summary = [];

        foreach ([
            'id',
            'sn',
            'olt_id',
            'board',
            'port',
            'pon_description',
            'onu',
            'pon_type',
            'onu_type_name',
            'onu_type_id',
            'external_id',
            'is_disabled',
            'old_location',
            'new_location',
            'actions',
        ] as $key) {
            if (array_key_exists($key, $raw)) {
                $summary[$key] = $raw[$key];
            }
        }

        return $summary;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $probeAttempts
     * @return array<string, mixed>
     */
    private function buildAuthorizationPresetsPayload(
        array $items,
        string $source,
        ?string $endpoint,
        array $probeAttempts,
        ?string $notice,
    ): array {
        return [
            'items'        => array_values(array_map(fn (array $row) => $this->formatAuthorizationPreset($row), $items)),
            'total'        => count($items),
            'source'       => $source,
            'source_label' => $source === 'smartolt_api' ? 'SmartOLT API' : 'Configuración GO Systems',
            'endpoint'     => $endpoint,
            'notice'       => $notice,
            'cached'       => false,
            'cached_at'    => now()->toIso8601String(),
            'api_probe'    => array_map(fn (array $row) => [
                'endpoint'    => $row['endpoint'] ?? null,
                'status_code' => $row['status_code'] ?? null,
                'records'     => count($row['items'] ?? []),
                'ok'          => $row['ok'] ?? false,
            ], $probeAttempts),
            'authorize_endpoint' => [
                'path'            => self::AUTHORIZE_PATH,
                'method'          => 'POST',
                'content_type'    => 'application/x-www-form-urlencoded',
                'required_fields' => ['olt_id', 'pon_type', 'sn', 'onu_type', 'onu_mode', 'vlan', 'zone', 'name'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAuthorizationPreset(array $preset): array
    {
        return [
            'id'                          => $preset['id'] ?? null,
            'name'                        => $preset['name'] ?? null,
            'olt_id'                      => $preset['olt_id'] ?? null,
            'olt_name'                    => $preset['olt_name'] ?? null,
            'onu_type'                    => $preset['onu_type'] ?? null,
            'mode'                        => $preset['onu_mode'] ?? $preset['mode'] ?? null,
            'vlan'                        => $preset['vlan'] ?? null,
            'zone'                        => $preset['zone'] ?? null,
            'pon_type'                    => $preset['pon_type'] ?? null,
            'upload_speed_profile_name'   => $preset['upload_speed_profile_name'] ?? null,
            'download_speed_profile_name' => $preset['download_speed_profile_name'] ?? null,
            'raw'                         => $preset['raw'] ?? $this->summarizeAuthorizationPresetRaw($preset),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizeAuthorizationPresetRaw(array $preset): array
    {
        $summary = [];
        foreach ([
            'id', 'name', 'olt_id', 'olt_name', 'pon_type', 'onu_type', 'onu_mode', 'vlan', 'zone',
            'upload_speed_profile_name', 'download_speed_profile_name', 'custom_profile',
        ] as $key) {
            if (! empty($preset[$key])) {
                $summary[$key] = $preset[$key];
            }
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function probeAuthorizationPresetsPath(string $path): array
    {
        $setting = $this->settingsService->get();
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
        $urlCalled = $this->smartoltService->buildApiUrl((string) $baseUrl, $path);

        try {
            $response = $this->smartoltService->request('GET', $path);
            $body = $response['body'];
            $items = $this->extractAuthorizationPresetsList($body);

            return [
                'ok'          => $response['ok'] && ! $this->responseIndicatesSmartoltFailure($body),
                'endpoint'    => $path,
                'url_called'  => $urlCalled,
                'status_code' => $response['status'],
                'items'       => $items,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'          => false,
                'endpoint'    => $path,
                'url_called'  => $urlCalled,
                'status_code' => null,
                'items'       => [],
                'error'       => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<int, array<string, mixed>>
     */
    private function extractAuthorizationPresetsList(?array $body): array
    {
        if ($body === null) {
            return [];
        }

        foreach (['authorization_presets', 'presets', 'response', 'data', 'items'] as $key) {
            $list = $body[$key] ?? null;
            if (is_array($list) && $this->isListArray($list)) {
                return array_values(array_filter($list, 'is_array'));
            }
        }

        return [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normalizeAuthorizationPresetsFromApi(array $items): array
    {
        return array_values(array_map(function (array $row) {
            return [
                'id'                          => (string) ($row['id'] ?? $row['preset_id'] ?? $row['authorization_preset_id'] ?? ''),
                'name'                        => $row['name'] ?? $row['preset_name'] ?? null,
                'olt_id'                      => isset($row['olt_id']) ? (string) $row['olt_id'] : null,
                'olt_name'                    => $row['olt_name'] ?? $row['olt'] ?? null,
                'pon_type'                    => strtolower((string) ($row['pon_type'] ?? 'gpon')),
                'onu_type'                    => $row['onu_type'] ?? $row['onu_type_name'] ?? null,
                'onu_mode'                    => $row['onu_mode'] ?? $row['mode'] ?? null,
                'vlan'                        => $row['vlan'] ?? null,
                'zone'                        => $row['zone'] ?? $row['zone_name'] ?? null,
                'upload_speed_profile_name'   => $row['upload_speed_profile_name'] ?? null,
                'download_speed_profile_name' => $row['download_speed_profile_name'] ?? null,
                'custom_profile'              => $row['custom_profile'] ?? null,
                'raw'                         => $this->summarizeAuthorizationPresetRaw($row),
            ];
        }, $items));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findAuthorizationPreset(string $presetId): ?array
    {
        $payload = $this->getAuthorizationPresets();

        foreach ($payload['items'] ?? [] as $preset) {
            if (is_array($preset) && (string) ($preset['id'] ?? '') === $presetId) {
                return $preset;
            }
        }

        foreach ($this->settingsService->getAuthorizationPresets($this->settingsService->get()) as $preset) {
            if ((string) ($preset['id'] ?? '') === $presetId) {
                return $this->formatAuthorizationPreset($preset);
            }
        }

        return null;
    }

    /**
     * Busca la ONU en pendientes y, si no existe, en ONUs ya configuradas/autorizadas.
     *
     * @return array<string, mixed>|null
     */
    public function findOnuBySn(string $sn, bool $refreshIfMissing = true, bool $preferPending = false): ?array
    {
        $scanned = OnuSerialNormalizer::sanitize($sn);
        if ($scanned === '') {
            return null;
        }

        $candidates = OnuSerialNormalizer::candidates($scanned);

        $resolvePending = function () use ($candidates, $refreshIfMissing, $scanned): ?array {
            foreach ($candidates as $candidate) {
                $pending = $this->findPendingOnuBySn($candidate, $refreshIfMissing);
                if ($pending !== null) {
                    $pending['lookup_source'] = 'pending';
                    $pending['matched_sn'] = $candidate;
                    $pending['scanned_sn'] = $scanned;
                    $pending['already_authorized'] = false;

                    return $pending;
                }
            }

            return null;
        };

        $resolveConfigured = function () use ($candidates, $refreshIfMissing, $scanned): ?array {
            foreach ($candidates as $candidate) {
                $configured = $this->findConfiguredOnuBySn($candidate, $refreshIfMissing);
                if ($configured !== null) {
                    $configured['matched_sn'] = $candidate;
                    $configured['scanned_sn'] = $scanned;

                    return $configured;
                }
            }

            return null;
        };

        if ($preferPending) {
            $pending = $resolvePending();
            if ($pending !== null) {
                return $pending;
            }

            if (! $refreshIfMissing) {
                return null;
            }

            return $this->resolveConfiguredOnuFromCacheOnly($scanned);
        }

        // Lectura de potencia: priorizar configuradas (evita API de pendientes).
        return $resolveConfigured() ?? $resolvePending();
    }

    /**
     * ONU para flujo de instalación: pendientes en vivo; autorizadas solo con consulta live (sin caché stale).
     *
     * @return array<string, mixed>|null
     */
    public function findOnuBySnForInstall(string $sn, bool $refreshIfMissing = true): ?array
    {
        return $this->findOnuBySn($sn, $refreshIfMissing, true);
    }

    /**
     * ONU autorizada: solo caché/stale local (sin disparar get_all_onus_details).
     *
     * @return array<string, mixed>|null
     */
    private function resolveConfiguredOnuFromCacheOnly(string $scanned): ?array
    {
        foreach (OnuSerialNormalizer::candidates($scanned) as $candidate) {
            $cached = Cache::get(self::CACHE_CONFIGURED);
            if (is_array($cached)) {
                $configured = $this->searchConfiguredOnuInPayload($cached, $candidate);
                if ($configured !== null) {
                    $configured['matched_sn'] = $candidate;
                    $configured['scanned_sn'] = $scanned;
                    $configured['lookup_source'] = $configured['lookup_source'] ?? 'configured';
                    $configured['already_authorized'] = true;

                    return $configured;
                }
            }

            $stale = $this->getStalePayload();
            if (is_array($stale)) {
                $configured = $this->searchConfiguredOnuInPayload($stale, $candidate);
                if ($configured !== null) {
                    $configured['matched_sn'] = $candidate;
                    $configured['scanned_sn'] = $scanned;
                    $configured['lookup_source'] = 'configured_stale';
                    $configured['already_authorized'] = true;

                    return $configured;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveConfiguredOnuForInstall(string $scanned, bool $allowFullListPull = true): ?array
    {
        if (! $allowFullListPull) {
            return $this->resolveConfiguredOnuFromCacheOnly($scanned);
        }

        foreach (OnuSerialNormalizer::candidates($scanned) as $candidate) {
            $configured = $this->findConfiguredOnuBySn($candidate, false);
            if ($configured !== null) {
                $configured['matched_sn'] = $candidate;
                $configured['scanned_sn'] = $scanned;
                $configured['lookup_source'] = $configured['lookup_source'] ?? 'configured';
                $configured['already_authorized'] = true;

                return $configured;
            }
        }

        foreach (OnuSerialNormalizer::candidates($scanned) as $candidate) {
            $configured = $this->findConfiguredOnuBySnLive($candidate);
            if ($configured !== null) {
                $configured['matched_sn'] = $candidate;
                $configured['scanned_sn'] = $scanned;

                return $configured;
            }
        }

        return null;
    }

    /**
     * Busca ONU autorizada consultando SmartOLT en vivo (PON filtrado o listado completo). No usa caché stale.
     *
     * @return array<string, mixed>|null
     */
    public function findConfiguredOnuBySnLive(
        string $sn,
        ?string $oltId = null,
        ?string $board = null,
        ?string $port = null,
    ): ?array {
        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            return null;
        }

        $oltId = trim((string) ($oltId ?? ''));
        $board = trim((string) ($board ?? ''));
        $port = trim((string) ($port ?? ''));

        if ($oltId !== '' && $board !== '' && $port !== '') {
            $livePon = $this->findAuthorizedOnuLiveByPon($sn, $oltId, $board, $port);
            if ($livePon !== null) {
                return $livePon;
            }
        }

        try {
            $payload = $this->pullConfiguredOnusFromApi();
            $this->recordConfiguredApiCall();
            Cache::put(self::CACHE_CONFIGURED, $payload, self::CACHE_TTL_SECONDS);
            Cache::put(self::CACHE_STALE, $payload, self::STALE_TTL_SECONDS);

            $match = $this->searchConfiguredOnuInPayload($payload, $sn);
            if ($match !== null) {
                $match['lookup_source'] = 'configured_live';

                return $match;
            }
        } catch (\Throwable $e) {
            Log::warning('SmartOLT live configured lookup failed', [
                'sn'      => $sn,
                'message' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * Verifica en SmartOLT en vivo si la ONU existe (pendiente o autorizada).
     */
    public function isOnuPresentInSmartoltLive(
        string $sn,
        ?string $oltId = null,
        ?string $board = null,
        ?string $port = null,
    ): bool {
        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            return false;
        }

        if ($this->findPendingOnuBySn($sn, true) !== null) {
            return true;
        }

        return $this->findConfiguredOnuBySnLive($sn, $oltId, $board, $port) !== null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPendingOnuBySn(string $sn, bool $refreshIfMissing = true): ?array
    {
        $sn = strtoupper(trim($sn));

        $cached = Cache::get(self::CACHE_PENDING);
        $pending = $this->searchPendingItemInPayload(is_array($cached) ? $cached : null, $sn);
        if ($pending !== null) {
            return $pending;
        }

        if ($refreshIfMissing) {
            $live = $this->getPendingOnus(true);
            $pending = $this->searchPendingItemInPayload($live, $sn);
            if ($pending !== null) {
                return $pending;
            }
        }

        return null;
    }

    /**
     * Lectura en vivo de la ONU autorizada en su PON exacto (olt/board/port + SN).
     * Evita el caché masivo que puede devolver signal_1310 desactualizado.
     *
     * @return array<string, mixed>|null
     */
    public function findAuthorizedOnuLiveByPon(
        string $sn,
        string $oltId,
        string $board,
        string $port,
    ): ?array {
        $this->assertIntegrationReady();

        $sn = strtoupper(trim($sn));
        $oltId = trim($oltId);
        $board = trim($board);
        $port = trim($port);

        if ($sn === '' || $oltId === '' || $board === '' || $port === '') {
            return null;
        }

        try {
            $response = $this->requestConfiguredOnusFiltered($oltId, $board, $port);
            $body = $response['body'];

            if (! ($response['ok'] ?? false) || $this->responseIndicatesSmartoltFailure($body)) {
                return null;
            }

            $rawItems = $this->extractResponseList($body);
            foreach ($rawItems as $raw) {
                if (! is_array($raw)) {
                    continue;
                }

                $candidate = strtoupper(trim((string) (
                    $raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? ''
                )));

                if ($candidate !== $sn && ! OnuSerialNormalizer::matches($candidate, $sn)) {
                    continue;
                }

                $onu = $this->configuredRawToLinkableOnu($raw);
                $onu['lookup_source'] = 'configured_live_pon';
                $onu['matched_sn'] = $candidate;
                $onu['scanned_sn'] = $sn;

                return $onu;
            }
        } catch (\Throwable $e) {
            Log::warning('SmartOLT live ONU signal fetch failed', [
                'sn'      => $sn,
                'olt_id'  => $oltId,
                'board'   => $board,
                'port'    => $port,
                'message' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * @return array{ok: bool, status: int, body: array<string, mixed>|null, raw_body: string|null}
     */
    private function requestConfiguredOnusFiltered(string $oltId, string $board, string $port): array
    {
        $setting = $this->settingsService->get();
        $apiKey = $setting->decrypted_api_key;
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);

        if (empty($apiKey) || $baseUrl === null) {
            throw new RuntimeException('SmartOLT no está configurado correctamente.');
        }

        $url = $this->smartoltService->buildApiUrl($baseUrl, self::CONFIGURED_PATH);
        $url .= '?' . http_build_query([
            'olt_id' => $oltId,
            'board'  => $board,
            'port'   => $port,
        ]);

        $http = Http::acceptJson()
            ->withHeaders($this->smartoltService->buildHeaders($apiKey))
            ->timeout(45);

        if (app()->environment('local')) {
            $http = $http->withoutVerifying();
        }

        $response = $http->get($url);
        $rawBody = $response->body();

        return [
            'ok'       => $response->successful(),
            'status'   => $response->status(),
            'body'     => $response->json(),
            'raw_body' => is_string($rawBody) ? $rawBody : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findConfiguredOnuBySn(string $sn, bool $refreshIfMissing = true): ?array
    {
        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            return null;
        }

        $payload = $this->getConfiguredOnusPayload(false);
        $match = $this->searchConfiguredOnuInPayload($payload, $sn);
        if ($match !== null) {
            return $match;
        }

        if ($refreshIfMissing) {
            $payload = $this->getConfiguredOnusPayload(true);
            $match = $this->searchConfiguredOnuInPayload($payload, $sn);
            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function searchConfiguredOnuInPayload(array $payload, string $sn): ?array
    {
        foreach ($payload['raw_items'] ?? [] as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $candidate = strtoupper(trim((string) (
                $raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? ''
            )));

            if ($candidate !== $sn && ! OnuSerialNormalizer::matches($candidate, $sn)) {
                continue;
            }

            return $this->configuredRawToLinkableOnu($raw);
        }

        foreach ($payload['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $itemSn = strtoupper(trim((string) ($item['sn'] ?? '')));
            if ($itemSn !== $sn && ! OnuSerialNormalizer::matches($itemSn, $sn)) {
                continue;
            }

            return $this->configuredItemToLinkableOnu($item);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function configuredRawToLinkableOnu(array $raw): array
    {
        $oltId = isset($raw['olt_id']) ? (string) $raw['olt_id'] : null;
        $oltName = $raw['olt_name'] ?? $raw['olt'] ?? null;
        $authDate = $raw['authorization_date'] ?? $raw['authorized_at'] ?? $raw['auth_date'] ?? null;

        return [
            'id'                  => $raw['unique_external_id'] ?? $raw['external_id'] ?? $raw['id'] ?? null,
            'sn'                  => strtoupper(trim((string) ($raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? ''))),
            'olt'                 => $oltName,
            'olt_id'              => $oltId,
            'board'               => $raw['board'] ?? $raw['slot'] ?? null,
            'port'                => $raw['port'] ?? $raw['pon_port'] ?? null,
            'pon_type'            => strtolower((string) ($raw['pon_type'] ?? $raw['gpon_channel'] ?? $raw['technology'] ?? 'gpon')),
            'onu_type'            => $raw['onu_type'] ?? $raw['onu_type_name'] ?? $raw['onu_model'] ?? null,
            'status'              => 'Autorizada',
            'authorization_date'  => $authDate,
            'signal_1310'         => $raw['signal_1310'] ?? null,
            'signal_1490'         => $raw['signal_1490'] ?? null,
            'signal'              => $raw['signal'] ?? null,
            'lookup_source'       => 'configured',
            'already_authorized'  => true,
            'raw'                 => $this->summarizePendingOnuRaw($raw),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function configuredItemToLinkableOnu(array $item): array
    {
        return [
            'id'                 => $item['id'] ?? null,
            'sn'                 => strtoupper(trim((string) ($item['sn'] ?? ''))),
            'olt'                => $item['olt'] ?? null,
            'olt_id'             => $item['olt_id'] ?? null,
            'board'              => $item['board'] ?? null,
            'port'               => $item['port'] ?? null,
            'pon_type'           => strtolower((string) ($item['pon_type'] ?? 'gpon')),
            'onu_type'           => $item['onu_type'] ?? null,
            'status'             => $item['status'] ?? 'Autorizada',
            'authorization_date' => $item['authorization_date'] ?? null,
            'signal_1310'        => $item['signal_1310'] ?? ($item['raw']['signal_1310'] ?? null),
            'signal_1490'        => $item['signal_1490'] ?? ($item['raw']['signal_1490'] ?? null),
            'signal'             => $item['signal'] ?? ($item['raw']['signal'] ?? null),
            'lookup_source'      => 'configured',
            'already_authorized' => true,
            'raw'                => $item,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private function searchPendingItemInPayload(?array $payload, string $sn): ?array
    {
        if ($payload === null) {
            return null;
        }

        foreach ($payload['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $itemSn = strtoupper((string) ($item['sn'] ?? ''));
            if ($itemSn === $sn || OnuSerialNormalizer::matches($itemSn, $sn)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function searchConfiguredItemInPayload(?array $payload, string $needle): ?array
    {
        if ($payload === null) {
            return null;
        }

        $needle = $this->sanitizeOnuExternalId($needle);
        if ($needle === '') {
            return null;
        }

        foreach ($payload['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            if ($this->configuredItemMatchesNeedle($item, $needle)) {
                return $item;
            }
        }

        foreach ($payload['raw_items'] ?? [] as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $normalized = $this->normalizeConfiguredOnu($raw);
            if ($this->configuredItemMatchesNeedle($normalized, $needle)) {
                return $normalized;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function configuredItemMatchesNeedle(array $item, string $needle): bool
    {
        $id = $this->sanitizeOnuExternalId((string) ($item['id'] ?? ''));
        if ($id !== '' && $id === $needle) {
            return true;
        }

        $sn = strtoupper(trim((string) ($item['sn'] ?? '')));

        return $sn !== '' && ($sn === strtoupper($needle) || OnuSerialNormalizer::matches($sn, $needle));
    }

    /**
     * @return array<string, mixed>
     */
    private function extractOnuDetailsRow(?array $detailsBody): array
    {
        if (! is_array($detailsBody)) {
            return [];
        }

        if (is_array($detailsBody['onu_details'] ?? null)) {
            return $detailsBody['onu_details'];
        }

        $object = $this->extractResponseObject($detailsBody);

        return is_array($object) ? $object : [];
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $sources
     * @param  array<int, string>  $keys
     */
    private function pickDetailValue(array $sources, array $keys): ?string
    {
        foreach ($sources as $source) {
            if (! is_array($source)) {
                continue;
            }

            foreach ($keys as $key) {
                if (! array_key_exists($key, $source)) {
                    continue;
                }

                $value = $source[$key];
                if ($value === null || $value === '') {
                    continue;
                }

                if (is_array($value)) {
                    $flat = array_values(array_filter(array_map(
                        fn ($item) => is_scalar($item) ? trim((string) $item) : null,
                        $value,
                    )));

                    if ($flat !== []) {
                        return implode(', ', $flat);
                    }

                    continue;
                }

                $string = trim((string) $value);

                return $string !== '' ? $string : null;
            }
        }

        return null;
    }

    /**
     * @return array{wan_status: ?string, wan_mode: ?string, ip_address: ?string}
     */
    private function parseDetailFieldsFromFullStatus(string $text): array
    {
        $result = [
            'wan_status' => null,
            'wan_mode'   => null,
            'ip_address' => null,
        ];

        if ($text === '') {
            return $result;
        }

        $patterns = [
            'wan_status' => [
                '/WAN (?:connection )?status\s*:\s*([^\r\n]+)/i',
                '/Connection status\s*:\s*([^\r\n]+)/i',
                '/Internet status\s*:\s*([^\r\n]+)/i',
            ],
            'wan_mode' => [
                '/WAN mode\s*:\s*([^\r\n]+)/i',
                '/Service mode\s*:\s*([^\r\n]+)/i',
            ],
            'ip_address' => [
                '/IP address\s*:\s*([0-9.]+)/i',
                '/IPv4 address\s*:\s*([0-9.]+)/i',
                '/WAN IP\s*:\s*([0-9.]+)/i',
            ],
        ];

        foreach ($patterns as $field => $fieldPatterns) {
            foreach ($fieldPatterns as $pattern) {
                if (preg_match($pattern, $text, $matches)) {
                    $value = trim($matches[1]);
                    if ($value !== '') {
                        $result[$field] = $value;
                        break;
                    }
                }
            }
        }

        return $result;
    }

    private function resolveDetailStatusTone(string $category): string
    {
        return match ($category) {
            'online'   => 'online',
            'pwr_fail', 'los' => 'offline',
            default    => 'neutral',
        };
    }

    private function resolveDetailRxTone(?float $onuDbm, ?float $oltDbm): string
    {
        $values = array_values(array_filter([$onuDbm, $oltDbm], fn ($value) => $value !== null));
        if ($values === []) {
            return 'neutral';
        }

        $worst = min($values);
        if ($worst <= -27) {
            return 'critical';
        }
        if ($worst <= -25) {
            return 'warning';
        }

        return 'good';
    }

    private function resolveDetailWanTone(?string $wanStatus): string
    {
        $token = strtolower(trim((string) $wanStatus));
        if ($token === '') {
            return 'neutral';
        }

        if (str_contains($token, 'connect') || str_contains($token, 'conect')) {
            return 'success';
        }

        if (str_contains($token, 'fail') || str_contains($token, 'error') || str_contains($token, 'down')) {
            return 'danger';
        }

        return 'neutral';
    }

    /**
     * @param  array<string, mixed>  $pending
     * @param  array<string, mixed>  $preset
     */
    private function validatePendingMatchesPreset(array $pending, array $preset): void
    {
        $pendingOltId = (string) ($pending['olt_id'] ?? '');
        $presetOltId = (string) ($preset['olt_id'] ?? '');

        if ($presetOltId !== '' && $pendingOltId !== '' && $presetOltId !== $pendingOltId) {
            throw new RuntimeException('El preajuste seleccionado pertenece a otro OLT.');
        }

        // El tipo de ONU enviado a SmartOLT es el detectado en la ONU pendiente
        // (buildAuthorizeOnuPayload). El preajuste aporta VLAN, zona, perfiles, etc.
    }

    /**
     * @param  array<string, mixed>  $pending
     * @param  array<string, mixed>  $preset
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function buildAuthorizeOnuPayload(array $pending, array $preset, array $input): array
    {
        $onuType = trim((string) ($pending['onu_type'] ?? $preset['onu_type'] ?? ''));
        if ($onuType === '') {
            throw new RuntimeException('No se pudo determinar el tipo de ONU para autorizar.');
        }

        $body = [
            'olt_id'   => (string) ($pending['olt_id'] ?? $preset['olt_id'] ?? ''),
            'pon_type' => strtolower((string) ($pending['pon_type'] ?? $preset['pon_type'] ?? 'gpon')),
            'sn'       => (string) ($pending['sn'] ?? ''),
            'onu_type' => $onuType,
            'onu_mode' => (string) ($preset['mode'] ?? $preset['onu_mode'] ?? 'Routing'),
            'vlan'     => (string) ($preset['vlan'] ?? ''),
            'zone'     => (string) ($preset['zone'] ?? ''),
            'name'     => SmartoltSettingsService::sanitizeAuthorizeField(
                trim((string) ($input['name'] ?? '')),
                120,
            ) ?? trim((string) ($input['name'] ?? '')),
        ];

        if ($body['olt_id'] === '' || $body['vlan'] === '' || $body['zone'] === '' || $body['sn'] === '') {
            throw new RuntimeException('Faltan datos obligatorios para autorizar la ONU en SmartOLT.');
        }

        if (! empty($pending['board'])) {
            $body['board'] = (string) $pending['board'];
        }

        if (! empty($pending['port'])) {
            $body['port'] = (string) $pending['port'];
        }

        if (! empty($preset['custom_profile'])) {
            $body['custom_profile'] = (string) $preset['custom_profile'];
        }

        if (! empty($preset['upload_speed_profile_name'])) {
            $body['upload_speed_profile_name'] = (string) $preset['upload_speed_profile_name'];
        }

        if (! empty($preset['download_speed_profile_name'])) {
            $body['download_speed_profile_name'] = (string) $preset['download_speed_profile_name'];
        }

        $address = SmartoltSettingsService::sanitizeAuthorizeField(
            trim((string) ($input['address_or_comment'] ?? '')),
            500,
        );
        if ($address !== null && $address !== '') {
            $body['address_or_comment'] = $address;
        }

        $externalId = trim((string) ($input['external_id'] ?? ''));
        if ($externalId !== '') {
            $body['onu_external_id'] = $externalId;
        }

        return $body;
    }

    /**
     * @return array<int, string>
     */
    private function compatibleOnuTypeCandidates(string $primary, ?string $fallback = null): array
    {
        $candidates = [];
        $push = static function (string $value) use (&$candidates): void {
            $value = trim($value);
            if ($value === '') {
                return;
            }

            foreach ($candidates as $existing) {
                if (strcasecmp($existing, $value) === 0) {
                    return;
                }
            }

            $candidates[] = $value;
        };

        $push($primary);
        if ($fallback !== null) {
            $push($fallback);
        }

        $upper = strtoupper($primary);
        if (str_starts_with($upper, 'HG8145')) {
            $push((string) preg_replace('/^HG/', 'EG', $upper));
        }
        if (str_starts_with($upper, 'HS8145')) {
            $push((string) preg_replace('/^HS/', 'EG', $upper));
        }
        if (str_starts_with($upper, 'ZTEG')) {
            $push('F660');
            $push('F670L');
        }

        return $candidates;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function summarizeAuthorizeResponse(?array $body, ?string $rawBody): string
    {
        if ($body !== null) {
            return mb_substr((string) json_encode([
                'status'        => $body['status'] ?? null,
                'response_code' => $body['response_code'] ?? null,
                'response'      => $body['response'] ?? null,
                'error'         => $body['error'] ?? null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 800);
        }

        return mb_substr(trim((string) $rawBody), 0, 800);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<string, mixed>
     */
    private function buildSummaryFromRawOnus(array $rawItems): array
    {
        $online = 0;
        $pwrFail = 0;
        $los = 0;
        $na = 0;
        $onlineWithoutReading = 0;
        $warningSignal = 0;
        $criticalSignal = 0;

        foreach ($rawItems as $raw) {
            $operationalStatus = $this->resolveOperationalStatus($raw);
            $signalMeta = $this->resolveSignalMeta($raw);
            $category = $operationalStatus['category'];

            if ($category === 'online') {
                if ($signalMeta['has_reading']) {
                    $online++;

                    if ($signalMeta['dbm'] !== null) {
                        if ($signalMeta['dbm'] <= -27) {
                            $criticalSignal++;
                        } elseif ($signalMeta['dbm'] <= -25) {
                            $warningSignal++;
                        }
                    }
                } else {
                    $onlineWithoutReading++;
                }

                continue;
            }

            if ($category === 'pwr_fail') {
                $pwrFail++;
                continue;
            }

            if ($category === 'los') {
                $los++;
                continue;
            }

            if ($category === 'na') {
                $na++;
            }
        }

        $offline = $pwrFail + $los + $na;
        $lowSignal = $warningSignal + $criticalSignal;

        return [
            'waiting_authorization'   => 0,
            'gpon_waiting'            => 0,
            'online'                  => $online,
            'offline'                 => $offline,
            'total_configured'        => count($rawItems),
            'total_authorized'        => count($rawItems),
            'low_signal'              => $lowSignal,
            'warning_signal'          => $warningSignal,
            'critical_signal'         => $criticalSignal,
            'pwr_fail'                => $pwrFail,
            'los'                     => $los,
            'na'                      => $na,
            'online_without_reading'  => $onlineWithoutReading,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function buildDiagnostics(array $rawItems, array $summary): array
    {
        $statusValues = [];
        $availableFields = [];

        if ($rawItems !== []) {
            $availableFields = array_keys($rawItems[0]);
        }

        foreach ($rawItems as $raw) {
            $status = trim((string) ($raw[self::STATUS_FIELD] ?? ''));
            $label = $status === '' ? '(vacío)' : $status;
            $statusValues[$label] = ($statusValues[$label] ?? 0) + 1;
        }

        arsort($statusValues);

        return [
            'total_records'          => count($rawItems),
            'status_field_used'      => self::STATUS_FIELD,
            'signal_fields_used'     => self::SIGNAL_FIELDS,
            'unique_status_values'   => $statusValues,
            'calculation_rules'      => [
                'online'         => 'status=Online y lectura óptica válida (signal_1310/signal/signal_1490)',
                'offline'        => 'Power fail + LOS + N/A (Offline o vacío)',
                'pwr_fail'       => 'status=Power fail',
                'los'            => 'status=LOS',
                'na'             => 'status=Offline o vacío',
                'warning_signal' => 'Online con señal entre -25 y -27 dBm',
                'critical_signal'=> 'Online con señal peor que -27 dBm',
                'low_signal'     => 'warning_signal + critical_signal',
            ],
            'sample_onus'            => $this->buildSampleOnus($rawItems),
            'calculated_summary'     => [
                'online'          => $summary['online'] ?? 0,
                'offline'         => $summary['offline'] ?? 0,
                'pwr_fail'        => $summary['pwr_fail'] ?? 0,
                'los'             => $summary['los'] ?? 0,
                'na'              => $summary['na'] ?? 0,
                'low_signal'      => $summary['low_signal'] ?? 0,
                'online_no_reading' => $summary['online_without_reading'] ?? 0,
            ],
            'available_fields'       => $availableFields,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array<string, mixed>>
     */
    private function buildSampleOnus(array $rawItems): array
    {
        $samples = [];
        $targets = ['online', 'pwr_fail', 'los', 'na', 'online_no_reading'];

        foreach ($targets as $target) {
            foreach ($rawItems as $raw) {
                $operationalStatus = $this->resolveOperationalStatus($raw);
                $signalMeta = $this->resolveSignalMeta($raw);
                $category = $operationalStatus['category'];

                $match = match ($target) {
                    'online'            => $category === 'online' && $signalMeta['has_reading'],
                    'online_no_reading' => $category === 'online' && ! $signalMeta['has_reading'],
                    default             => $category === $target,
                };

                if (! $match) {
                    continue;
                }

                $samples[] = [
                    'sn'               => $raw['sn'] ?? null,
                    'olt'              => $raw['olt_name'] ?? null,
                    'status'           => $raw[self::STATUS_FIELD] ?? null,
                    'signal_1310'      => $raw['signal_1310'] ?? null,
                    'signal'           => $raw['signal'] ?? null,
                    'signal_1490'      => $raw['signal_1490'] ?? null,
                    'board'            => $raw['board'] ?? null,
                    'port'             => $raw['port'] ?? null,
                    'onu_type'         => $raw['onu_type_name'] ?? $raw['onu_type'] ?? null,
                    'category'         => $category,
                    'has_signal_reading' => $signalMeta['has_reading'],
                ];

                break;
            }
        }

        if ($samples === [] && $rawItems !== []) {
            $raw = $rawItems[0];
            $samples[] = [
                'sn'          => $raw['sn'] ?? null,
                'olt'         => $raw['olt_name'] ?? null,
                'status'      => $raw[self::STATUS_FIELD] ?? null,
                'signal_1310' => $raw['signal_1310'] ?? null,
                'signal'      => $raw['signal'] ?? null,
                'board'       => $raw['board'] ?? null,
                'port'        => $raw['port'] ?? null,
            ];
        }

        return array_slice($samples, 0, 5);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{raw: string, token: string, category: string}
     */
    private function resolveOperationalStatus(array $raw): array
    {
        $rawStatus = trim((string) ($raw[self::STATUS_FIELD] ?? ''));
        $token = strtolower($rawStatus);

        $category = match (true) {
            $token === 'online' => 'online',
            $this->isPowerFailStatus($token) => 'pwr_fail',
            $this->isLosStatus($token) => 'los',
            $this->isNaStatus($token) => 'na',
            default => 'other',
        };

        return [
            'raw'      => $rawStatus,
            'token'    => $token,
            'category' => $category,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function resolveDualRxSignal(array $raw): array
    {
        // 1490 nm = Rx en la ONU (downstream). 1310 nm = Rx en la OLT (upstream).
        $onuMeta = $this->resolveSignalMetaFromField($raw, 'signal_1490');
        if (! ($onuMeta['has_reading'] ?? false)) {
            $onuMeta = $this->resolveSignalMetaFromField($raw, 'signal');
        }
        $oltMeta = $this->resolveSignalMetaFromField($raw, 'signal_1310');

        $hasOnu = (bool) ($onuMeta['has_reading'] ?? false);
        $hasOlt = (bool) ($oltMeta['has_reading'] ?? false);
        $hasBoth = $hasOnu && $hasOlt;
        $hasAny = $hasOnu || $hasOlt;
        $threshold = self::RX_THRESHOLD_DBM;
        $ok = $hasBoth
            && $onuMeta['dbm'] !== null
            && $oltMeta['dbm'] !== null
            && $onuMeta['dbm'] > $threshold
            && $oltMeta['dbm'] > $threshold;

        return [
            'has_reading'       => $hasAny,
            'has_both_readings' => $hasBoth,
            'ok'                => $ok,
            'threshold_dbm'     => $threshold,
            'onu'               => $onuMeta,
            'olt'               => $oltMeta,
            'display'           => match (true) {
                $hasBoth => sprintf(
                    'Señal Rx ONU/OLT: %s / %s',
                    $onuMeta['display'] ?? '—',
                    $oltMeta['display'] ?? '—',
                ),
                $hasOnu => sprintf('Señal Rx ONU: %s (esperando lectura OLT)', $onuMeta['display'] ?? '—'),
                $hasOlt => sprintf('Señal Rx OLT: %s (esperando lectura ONU)', $oltMeta['display'] ?? '—'),
                default => null,
            },
        ];
    }

    /**
     * @param  array<string, mixed>|null  $onu
     * @return array<string, mixed>
     */
    public function resolveDualRxForOnu(?array $onu): array
    {
        if ($onu === null) {
            return $this->emptyDualRxSignal();
        }

        $raw = [];
        foreach (['signal_1310', 'signal_1490', 'signal'] as $field) {
            if (array_key_exists($field, $onu) && $onu[$field] !== null && $onu[$field] !== '') {
                $raw[$field] = $onu[$field];
            } elseif (is_array($onu['raw'] ?? null) && array_key_exists($field, $onu['raw'])) {
                $raw[$field] = $onu['raw'][$field];
            }
        }

        if ($raw === []) {
            return $this->emptyDualRxSignal();
        }

        return $this->resolveDualRxSignal($raw);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyDualRxSignal(): array
    {
        return [
            'has_reading'       => false,
            'has_both_readings' => false,
            'ok'                => false,
            'threshold_dbm'     => self::RX_THRESHOLD_DBM,
            'onu'               => $this->emptySignalMeta('signal_1490'),
            'olt'               => $this->emptySignalMeta('signal_1310'),
            'display'           => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{has_reading: bool, dbm: ?float, display: ?string, field: string}
     */
    private function resolveSignalMetaFromField(array $raw, string $field): array
    {
        $value = $raw[$field] ?? null;
        if (! $this->isValidSignalValue($value)) {
            return $this->emptySignalMeta($field);
        }

        return [
            'has_reading' => true,
            'dbm'         => $this->parseSignalDbm($value),
            'display'     => $this->formatSignal($value),
            'field'       => $field,
        ];
    }

    /**
     * @return array{has_reading: bool, dbm: null, display: null, field: string}
     */
    private function emptySignalMeta(string $field): array
    {
        return [
            'has_reading' => false,
            'dbm'         => null,
            'display'     => null,
            'field'       => $field,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{has_reading: bool, dbm: ?float, display: ?string, field: ?string}
     */
    private function resolveSignalMeta(array $raw): array
    {
        foreach (self::SIGNAL_FIELDS as $field) {
            $value = $raw[$field] ?? null;
            if (! $this->isValidSignalValue($value)) {
                continue;
            }

            return [
                'has_reading' => true,
                'dbm'         => $this->parseSignalDbm($value),
                'display'     => $this->formatSignal($value),
                'field'       => $field,
            ];
        }

        return [
            'has_reading' => false,
            'dbm'         => null,
            'display'     => null,
            'field'       => null,
        ];
    }

    /**
     * @param  array{raw: string, token: string, category: string}  $operationalStatus
     */
    private function normalizeOnuStatusLabel(array $operationalStatus, bool $hasSignalReading): string
    {
        return match ($operationalStatus['category']) {
            'online'   => $hasSignalReading ? 'Online' : 'Online (sin lectura)',
            'pwr_fail' => 'Power fail',
            'los'      => 'LOS',
            'na'       => $operationalStatus['raw'] === '' ? 'N/A' : ucfirst($operationalStatus['raw']),
            default    => $operationalStatus['raw'] === '' ? 'Desconocido' : ucfirst($operationalStatus['raw']),
        };
    }

    private function isPowerFailStatus(string $token): bool
    {
        return in_array($token, [
            'power fail',
            'powerfail',
            'pwr fail',
            'pwrfail',
            'power failure',
            'dying gasp',
            'dyinggasp',
        ], true);
    }

    private function isLosStatus(string $token): bool
    {
        return in_array($token, [
            'los',
            'loss of signal',
            'fiber cut',
            'fibercut',
        ], true);
    }

    private function isNaStatus(string $token): bool
    {
        return $token === ''
            || in_array($token, ['offline', 'n/a', 'na', 'unknown'], true);
    }

    private function isValidSignalValue(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        $normalized = strtolower(trim((string) $value));

        return ! in_array($normalized, ['n/a', 'na', '-', 'null', 'none'], true);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function extractVlanFromServicePorts(array $raw): ?string
    {
        $ports = $raw['service_ports'] ?? null;
        if (! is_array($ports) || $ports === []) {
            return null;
        }

        $first = $ports[0] ?? null;

        return is_array($first) ? ($first['vlan'] ?? null) : null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, array<int, string>>
     */
    private function buildFilterOptions(array $items): array
    {
        $unique = fn (string $key) => collect($items)
            ->pluck($key)
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->map(fn ($v) => (string) $v)
            ->unique()
            ->sort()
            ->values()
            ->all();

        return [
            'olt'       => $unique('olt'),
            'board'     => $unique('board'),
            'port'      => $unique('port'),
            'zone'      => $unique('zone'),
            'onu_type'  => $unique('onu_type'),
            'status'    => $unique('status'),
        ];
    }

    private function formatSignal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        return trim((string) $value);
    }

  /**
     * @param  array<string, mixed>  $tr069Context
     */
    private function isTr069Enabled(mixed $tr069Value, array $tr069Context): bool
    {
        $token = strtolower(trim((string) $tr069Value));
        if (in_array($token, ['enabled', 'activado', '1', 'yes'], true)) {
            return true;
        }

        return (bool) ($tr069Context['tr069_enabled'] ?? false);
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $sources
     * @param  array<string, mixed>  $detailsRow
     * @param  array<string, mixed>|null  $listItem
     * @return array<string, mixed>
     */
    private function buildTr069AdminForm(array $sources, array $detailsRow, ?array $listItem): array
    {
        $oltId = $this->pickDetailValue($sources, ['olt_id']);
        $config = $this->settingsService->resolveProvisioningConfigForOlt($oltId);
        $mgmtMode = $this->normalizeMgmtIpMode(
            (string) ($this->pickDetailValue($sources, ['mgmt_ip_mode']) ?? 'inactive'),
        );
        $currentVlan = $this->pickDetailValue($sources, ['mgmt_ip_vlan', 'mgmt_vlan'])
            ?? (string) ($config['mgmt_vlan_id'] ?? '999');
        $currentProfile = $this->pickDetailValue($sources, ['tr069_profile'])
            ?? (string) ($config['tr069_profile'] ?? 'SmartOLT');
        $tr069Raw = strtolower((string) ($this->pickDetailValue($sources, ['tr069', 'tr069_status']) ?? ''));
        $tr069Enabled = in_array($tr069Raw, ['enabled', 'activado', '1', 'yes'], true);

        return [
            'tr069_profile'           => $currentProfile,
            'tr069_enabled'           => $tr069Enabled,
            'enable_tr069'            => ! $tr069Enabled,
            'mgmt_ip_mode'            => $mgmtMode,
            'mgmt_vlan_id'            => $currentVlan,
            'allow_remote_wan'        => $this->parseBoolDetailValue($sources, [
                'allow_remote_access_from_wan',
                'mgmt_allow_remote_wan',
                'remote_access_from_wan',
            ]),
            'mgmt_ip_address'         => $this->pickDetailValue($sources, ['mgmt_ip_address', 'mgmt_ip']),
            'mgmt_ip_subnet_mask'     => $this->pickDetailValue($sources, ['mgmt_ip_subnet_mask']),
            'mgmt_ip_default_gateway' => $this->pickDetailValue($sources, ['mgmt_ip_default_gateway']),
            'mgmt_ip_dns1'            => $this->pickDetailValue($sources, ['mgmt_ip_dns1']),
            'mgmt_ip_dns2'            => $this->pickDetailValue($sources, ['mgmt_ip_dns2']),
            'tr069_profiles'          => $this->buildTr069ProfileOptions($currentProfile, $config),
            'mgmt_vlan_options'       => $this->buildMgmtVlanOptions($oltId, $currentVlan, $config, $sources),
            'static_supported'        => true,
            'notice'                  => 'Tras cambiar la VLAN de gestión, verifique los puertos Ethernet y actualice las VLAN si corresponde.',
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<int, string>
     */
    private function buildTr069ProfileOptions(?string $currentProfile, array $config): array
    {
        $items = array_values(array_unique(array_filter([
            $currentProfile,
            (string) ($config['tr069_profile'] ?? ''),
            'SmartOLT',
        ])));

        return $items !== [] ? $items : ['SmartOLT'];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<int, array<string, mixed>|null>  $sources
     * @return array<int, array{id: string, label: string}>
     */
    private function buildMgmtVlanOptions(?string $oltId, ?string $currentVlan, array $config, array $sources): array
    {
        $options = [];
        $push = function (?string $id, ?string $label = null) use (&$options): void {
            $id = trim((string) $id);
            if ($id === '') {
                return;
            }

            foreach ($options as $option) {
                if ($option['id'] === $id) {
                    return;
                }
            }

            $options[] = [
                'id'    => $id,
                'label' => $label && trim($label) !== '' ? trim($label) : $id,
            ];
        };

        $push($currentVlan);
        $push((string) ($config['mgmt_vlan_id'] ?? ''), (string) ($config['mgmt_vlan_name'] ?? ''));

        $override = $this->settingsService->findOltProvisioningOverride((string) $oltId);
        if (is_array($override)) {
            $push((string) ($override['mgmt_vlan_id'] ?? ''), (string) ($override['mgmt_vlan_name'] ?? ''));
        }

        foreach ($this->settingsService->defaultOltProvisioningOverrides() as $override) {
            $push((string) ($override['mgmt_vlan_id'] ?? ''), (string) ($override['mgmt_vlan_name'] ?? ''));
        }

        $attached = $this->pickDetailValue($sources, ['attached_vlans', 'vlan', 'user_vlan']);
        if ($attached !== null) {
            foreach (preg_split('/\s*,\s*/', $attached) ?: [] as $vlan) {
                $push($vlan);
            }
        }

        if ($options === []) {
            $push('999');
        }

        return $options;
    }

    private function normalizeMgmtIpMode(string $mode): string
    {
        $token = strtolower(trim($mode));

        return match (true) {
            in_array($token, ['inactive', 'inactivo', 'disabled', 'disable', 'off', 'no'], true) => 'inactive',
            in_array($token, ['static', 'estatico', 'estático'], true) => 'static',
            in_array($token, ['dhcp'], true) => 'dhcp',
            default => 'dhcp',
        };
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $sources
     * @param  array<int, string>  $keys
     */
    private function parseBoolDetailValue(array $sources, array $keys): bool
    {
        $value = $this->pickDetailValue($sources, $keys);
        if ($value === null) {
            return false;
        }

        $token = strtolower(trim($value));

        return in_array($token, ['1', 'true', 'yes', 'enabled', 'on', 'si', 'sí'], true);
    }

    /**
     * @param  array<string, mixed>  $dualRx
     */
    private function formatDetailRxDisplay(array $dualRx): ?string
    {
        $onuDbm = $dualRx['onu']['dbm'] ?? null;
        $oltDbm = $dualRx['olt']['dbm'] ?? null;

        if ($onuDbm !== null && $oltDbm !== null) {
            return sprintf('%.2f dBm / %.2f dBm', $onuDbm, $oltDbm);
        }

        if ($onuDbm !== null) {
            return sprintf('%.2f dBm', $onuDbm);
        }

        if ($oltDbm !== null) {
            return sprintf('%.2f dBm', $oltDbm);
        }

        $display = $dualRx['display'] ?? null;
        if (! is_string($display) || trim($display) === '') {
            return null;
        }

        $compact = preg_replace('/^Señal Rx ONU\/OLT:\s*/u', '', trim($display));

        return $compact !== '' ? $compact : $display;
    }

    private function parseSignalDbm(mixed $value): ?float
    {
        if (! $this->isValidSignalValue($value)) {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        if (preg_match('/-?\d+(?:\.\d+)?/', (string) $value, $matches)) {
            return (float) $matches[0];
        }

        return null;
    }

    /**
     * @param  array<mixed>  $value
     */
    private function isListArray(array $value): bool
    {
        if ($value === []) {
            return true;
        }

        return array_keys($value) === range(0, count($value) - 1);
    }

    public function resolveOnuExternalIdBySn(
        string $sn,
        ?string $oltId = null,
        ?string $board = null,
        ?string $port = null,
    ): ?string {
        $this->assertIntegrationReady();

        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            return null;
        }

        $query = array_filter([
            'olt_id' => trim((string) $oltId) !== '' ? trim((string) $oltId) : null,
            'board'  => trim((string) $board) !== '' ? trim((string) $board) : null,
            'port'   => trim((string) $port) !== '' ? trim((string) $port) : null,
        ]);

        try {
            $setting = $this->settingsService->get();
            $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
            $url = $this->smartoltService->buildApiUrl($baseUrl, self::CONFIGURED_PATH);
            if ($query !== []) {
                $url .= '?' . http_build_query($query);
            }

            $http = \Illuminate\Support\Facades\Http::withHeaders(
                $this->smartoltService->buildHeaders($setting->decrypted_api_key)
            )->timeout(90);

            if (app()->environment('local')) {
                $http = $http->withoutVerifying();
            }

            $body = $http->get($url)->json();
            $items = $body['onus'] ?? $body['response'] ?? [];

            if (! is_array($items)) {
                return null;
            }

            foreach ($items as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $candidateSn = strtoupper(trim((string) ($row['sn'] ?? $row['serial'] ?? '')));
                if ($candidateSn !== $sn) {
                    continue;
                }

                $externalId = trim((string) ($row['unique_external_id'] ?? $row['onu_external_id'] ?? ''));
                if ($externalId !== '') {
                    return $externalId;
                }

                return $sn;
            }
        } catch (\Throwable $e) {
            Log::warning('SmartOLT resolve external id failed', ['sn' => $sn, 'error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function setOnuMgmtIpDhcp(string $externalId, array $config): array
    {
        $vlan = trim((string) ($config['mgmt_vlan_id'] ?? '3002'));

        $form = array_filter([
            'vlan'                          => $vlan,
            'tr069_profile'                 => (string) ($config['tr069_profile'] ?? 'SmartOLT'),
            'mgmt_ip_mode'                  => 'DHCP',
            'allow_remote_access_from_wan'  => ($config['allow_remote_wan'] ?? false) ? '1' : '0',
        ], fn ($value) => $value !== null && $value !== '');

        return $this->callOnuAction(self::SET_MGMT_IP_DHCP_PATH, $externalId, $form);
    }

    /**
     * @return array<string, mixed>
     */
    public function setOnuMgmtIpInactive(string $externalId): array
    {
        return $this->callOnuAction(self::SET_MGMT_IP_INACTIVE_PATH, $externalId, []);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function setOnuMgmtIpStatic(string $externalId, array $config): array
    {
        $ip = trim((string) ($config['mgmt_ip_address'] ?? ''));
        $mask = trim((string) ($config['mgmt_ip_subnet_mask'] ?? ''));
        $gateway = trim((string) ($config['mgmt_ip_default_gateway'] ?? ''));
        $dns1 = trim((string) ($config['mgmt_ip_dns1'] ?? ''));
        $vlan = trim((string) ($config['mgmt_vlan_id'] ?? ''));

        if ($ip === '' || $mask === '' || $gateway === '') {
            throw new RuntimeException('Complete IP, máscara y gateway para IP de gestión estática.');
        }

        $form = array_filter([
            'vlan'                          => $vlan,
            'tr069_profile'                 => (string) ($config['tr069_profile'] ?? 'SmartOLT'),
            'ip_address'                    => $ip,
            'subnet_mask'                   => $mask,
            'default_gateway'               => $gateway,
            'dns1'                          => $dns1 !== '' ? $dns1 : null,
            'dns2'                          => trim((string) ($config['mgmt_ip_dns2'] ?? '')) ?: null,
            'allow_remote_access_from_wan'  => ($config['allow_remote_wan'] ?? false) ? '1' : '0',
        ], fn ($value) => $value !== null && $value !== '');

        return $this->callOnuAction(self::SET_MGMT_IP_STATIC_PATH, $externalId, $form);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function enableOnuTr069(string $externalId, array $config): array
    {
        return $this->callOnuAction(self::ENABLE_TR069_PATH, $externalId, [
            'tr069_profile' => (string) ($config['tr069_profile'] ?? 'SmartOLT'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function setOnuWanModePppoe(string $externalId, string $username, string $password): array
    {
        return $this->callOnuAction(self::SET_WAN_PPPOE_PATH, $externalId, [
            'username' => $username,
            'password' => $password,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function resyncOnuConfig(string $externalId, int $attempts = 2): array
    {
        $attempts = max(1, $attempts);
        $lastError = null;

        for ($i = 0; $i < $attempts; $i++) {
            try {
                return $this->callOnuAction(
                    self::RESYNC_CONFIG_PATH,
                    $externalId,
                    [],
                    SmartoltService::RESYNC_TIMEOUT_SECONDS,
                );
            } catch (RuntimeException $e) {
                $lastError = $e;
                if ($i < $attempts - 1) {
                    sleep(3);
                }
            }
        }

        throw $lastError ?? new RuntimeException('No se pudo resincronizar la ONU en SmartOLT.');
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function setOnuWifiPortAccess(string $externalId, string $ssid, string $password, array $config = []): array
    {
        $ssid = trim($ssid);
        $password = trim($password);
        $wifiPort = trim((string) ($config['wifi_port'] ?? ''));

        if ($wifiPort === '') {
            throw new RuntimeException('Debe seleccionar un puerto WiFi válido de la ONU.');
        }

        if ($ssid === '') {
            throw new RuntimeException('El nombre de red WiFi (SSID) es obligatorio.');
        }

        if (strlen($password) < 8) {
            throw new RuntimeException('La contraseña WiFi debe tener al menos 8 caracteres.');
        }

        return $this->callOnuAction(self::SET_WIFI_PORT_ACCESS_PATH, $externalId, array_filter([
            'wifi_port'           => $wifiPort,
            'vlan'                => (string) ($config['wifi_vlan'] ?? '1'),
            'dhcp'                => (string) ($config['wifi_dhcp'] ?? 'From ONU'),
            'ssid'                => $ssid,
            'password'            => $password,
            'authentication_mode' => (string) ($config['wifi_authentication_mode'] ?? 'WPA2'),
        ], fn ($value) => $value !== null && $value !== ''));
    }

    /**
     * @return array{ports: array<int, array<string, mixed>>, discovered: bool, external_id: string, raw: array<string, mixed>|null}
     */
    public function getOnuWifiPorts(string $externalId, int $pollAttempts = 1, int $pollDelaySeconds = 3): array
    {
        $this->assertIntegrationReady();

        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            return [
                'ports'       => [],
                'discovered'  => false,
                'external_id' => '',
                'raw'         => null,
            ];
        }

        $pollAttempts = max(1, $pollAttempts);
        $pollDelaySeconds = max(1, $pollDelaySeconds);
        $raw = null;
        $ports = [];

        for ($attempt = 0; $attempt < $pollAttempts; $attempt++) {
            if ($attempt > 0) {
                sleep($pollDelaySeconds);
            }

            try {
                $response = $this->requestOnuGet(self::GET_ONU_WIFI_PORTS_PATH . '/' . $externalId);
                $body = $response['body'] ?? null;
                if (! is_array($body)) {
                    continue;
                }

                $raw = $body;
                $rows = $body['wifi_ports'] ?? $body['response']['wifi_ports'] ?? [];
                if (is_array($rows) && $rows !== []) {
                    $ports = $this->normalizeWifiPortsList($rows);
                    if ($ports !== []) {
                        break;
                    }
                }
            } catch (\Throwable $e) {
                Log::debug('SmartOLT get_onu_wifi_ports failed', [
                    'external_id' => $externalId,
                    'attempt'     => $attempt + 1,
                    'error'       => $e->getMessage(),
                ]);
            }
        }

        return [
            'ports'       => $ports,
            'discovered'  => $ports !== [],
            'external_id' => $externalId,
            'raw'         => $raw,
        ];
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function normalizeWifiPortsList(array $rows): array
    {
        $ports = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $normalized = $this->normalizeWifiPortRow($row);
            if ($normalized['port'] !== null && $normalized['port'] !== '') {
                $ports[] = $normalized;
            }
        }

        return $ports;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function normalizeWifiPortRow(array $row): array
    {
        $port = trim((string) (
            $row['wifi_port']
            ?? $row['port']
            ?? $row['wifiPort']
            ?? $row['name']
            ?? ''
        ));

        $ssid = trim((string) (
            $row['ssid']
            ?? $row['wlan_ssid']
            ?? $row['wifi_ssid']
            ?? $row['SSID']
            ?? ''
        ));

        $password = trim((string) (
            $row['password']
            ?? $row['wlan_password']
            ?? $row['wifi_password']
            ?? $row['key']
            ?? $row['passphrase']
            ?? ''
        ));

        $band = trim((string) ($row['band'] ?? $row['frequency'] ?? $row['radio'] ?? ''));
        $label = trim((string) ($row['label'] ?? $row['description'] ?? ''));

        if ($label === '') {
            $label = $this->guessWifiBandLabel($port, $ssid, $band);
        }

        return [
            'port'        => $port !== '' ? $port : null,
            'ssid'        => $ssid !== '' ? $ssid : null,
            'password'    => $password !== '' ? $password : null,
            'password_masked' => $password !== '' ? $this->maskWifiSecret($password) : null,
            'vlan'        => $row['vlan'] ?? $row['vlan_id'] ?? null,
            'dhcp'        => $row['dhcp'] ?? null,
            'mode'        => $row['mode'] ?? null,
            'status'      => $row['status'] ?? null,
            'authentication_mode' => $row['authentication_mode'] ?? null,
            'band'        => $band !== '' ? $band : null,
            'wlan_index'  => $this->guessWlanIndex($port),
            'label'       => $label,
            'discovered'  => true,
            'omci_source' => true,
            'data_layer'  => 'omci',
            'raw'         => $row,
        ];
    }

    private function guessWlanIndex(string $port): ?int
    {
        if ($port === 'wifi_0/1') {
            return 1;
        }

        if ($port === 'wifi_0/2') {
            return 2;
        }

        if (preg_match('/\/(\d+)$/', $port, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * Lee credenciales WiFi del router (equivalente a TR069 Stat → Wireless LAN).
     *
     * @return array{ports: array<int, array<string, mixed>>, discovered: bool, external_id: string, source: string, raw: array<string, mixed>|null}
     */
    /**
     * @return array<string, mixed>|null
     */
    public function getOnuDetails(string $externalId): ?array
    {
        $this->assertIntegrationReady();

        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            return null;
        }

        try {
            $response = $this->requestOnuGet(self::GET_ONU_DETAILS_PATH . '/' . $externalId);
            $body = $response['body'] ?? null;

            return is_array($body) ? $body : null;
        } catch (\Throwable $e) {
            Log::debug('SmartOLT get_onu_details failed', [
                'external_id' => $externalId,
                'error'       => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rebootOnu(string $externalId): array
    {
        return $this->callOnuAction(self::REBOOT_ONU_PATH, $externalId, [], 60);
    }

    public function isZteF660OnuType(?string $onuType): bool
    {
        $type = strtolower(trim((string) $onuType));

        return str_contains($type, 'f660')
            || str_contains($type, '6600')
            || str_contains($type, 'zteg');
    }

    public function normalizeWifiBaseSsid(string $ssid): string
    {
        $ssid = trim($ssid);

        return trim((string) preg_replace('/\s+5\s*g$/i', '', preg_replace('/\s+2\.?4\s*g$/i', '', $ssid)));
    }

    public function resolveBandSsidForPort(string $baseSsid, string $portId, ?string $onuType = null): string
    {
        $baseSsid = $this->normalizeWifiBaseSsid($baseSsid);
        if ($baseSsid === '') {
            return '';
        }

        if ($this->isDualBandOnuType((string) $onuType)) {
            if ($portId === 'wifi_0/1') {
                return $baseSsid.' 2.4G';
            }

            if ($portId === 'wifi_0/2') {
                return $baseSsid.' 5G';
            }
        }

        return $baseSsid;
    }

    /**
     * @param  array<int, string>  $portIds
     * @return array<string, string>
     */
    public function buildBandSsidMap(string $baseSsid, array $portIds, ?string $onuType = null): array
    {
        $baseSsid = $this->normalizeWifiBaseSsid($baseSsid);
        $map = [];

        foreach ($portIds as $portId) {
            $portId = trim((string) $portId);
            if ($portId === '') {
                continue;
            }

            $map[$portId] = $this->resolveBandSsidForPort($baseSsid, $portId, $onuType);
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>|null  $detailsBody
     * @return array<string, mixed>
     */
    public function extractTr069HealthContext(?array $detailsBody, ?string $expectedOnuType = null): array
    {
        $row = is_array($detailsBody['onu_details'] ?? null)
            ? $detailsBody['onu_details']
            : (is_array($detailsBody) ? $detailsBody : []);

        $catalogType = trim((string) ($row['onu_type_name'] ?? ''));
        $deviceId = trim((string) ($row['tr069_device_id'] ?? ''));
        $expected = strtolower(trim((string) $expectedOnuType));
        $catalog = strtolower($catalogType);

        $onuTypeMismatch = false;
        if ($expected !== '' && $catalog !== '') {
            $expectedCompact = str_replace(['.', '-', '_', ' '], '', $expected);
            $catalogCompact = str_replace(['.', '-', '_', ' '], '', $catalog);
            $onuTypeMismatch = ! str_contains($catalogCompact, $expectedCompact)
                && ! str_contains($expectedCompact, $catalogCompact);
        }

        if (! $onuTypeMismatch && $deviceId !== '' && $catalog !== '') {
            $deviceCompact = strtolower(str_replace(['.', '-', '_', ' '], '', $deviceId));
            $onuTypeMismatch = str_contains($deviceCompact, 'f6600')
                && ! str_contains($catalog, '6600')
                && ! str_contains($catalog, 'f6600');
        }

        $tr069Enabled = strtolower((string) ($row['tr069'] ?? '')) === 'enabled';

        return [
            'tr069_enabled'       => $tr069Enabled,
            'catalog_onu_type'    => $catalogType !== '' ? $catalogType : null,
            'tr069_device_id'     => $deviceId !== '' ? $deviceId : null,
            'onu_type_mismatch'   => $onuTypeMismatch,
            'wifi_risky'          => $onuTypeMismatch,
            'phone_ready'         => ! $onuTypeMismatch,
            'verification_layer'  => 'omci',
            'message'             => $onuTypeMismatch
                ? "SmartOLT cataloga la ONU como {$catalogType} pero el equipo real parece F6600P ({$deviceId}). Corrija el service profile en SmartOLT y resincronice."
                : null,
            'wifi_warning'        => $onuTypeMismatch
                ? 'El WiFi puede quedar solo en la capa OMCI de SmartOLT. Si el celular no ve las redes, corrija el service profile, resuelva «Pending actions» (LAN/WebUI/VoIP) y ejecute «Apply TR069 configurations» en el panel de la ONU.'
                : 'Si el celular no conecta tras cambiar WiFi, revise en SmartOLT la sección Pending actions (WebUI/LAN/VoIP) y ejecute «Apply TR069 configurations» desde el panel de la ONU.',
        ];
    }

    public function fetchRouterWifiLanPorts(string $externalId, ?string $onuType = null, int $pollAttempts = 1): array
    {
        $live = $this->getOnuWifiPorts($externalId, max(1, $pollAttempts), 2);
        $ports = $live['ports'] ?? [];

        if ($ports !== [] && $onuType !== null && $onuType !== '') {
            $ports = $this->filterPrimaryWifiPorts($ports, $onuType);
        }

        return [
            'ports'       => $ports,
            'discovered'  => $ports !== [],
            'external_id' => $live['external_id'] ?? $externalId,
            'source'      => 'get_onu_wifi_ports',
            'raw'         => $live['raw'] ?? null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function inferExpectedWifiPorts(?string $onuType): array
    {
        $type = strtolower(trim((string) $onuType));

        if ($type === '') {
            return [
                [
                    'port'       => null,
                    'ssid'       => null,
                    'password'   => null,
                    'label'      => 'WiFi principal',
                    'band'       => null,
                    'discovered' => false,
                ],
            ];
        }

        if ($this->isDualBandOnuType($type)) {
            return [
                [
                    'port'       => null,
                    'ssid'       => null,
                    'password'   => null,
                    'label'      => 'WiFi 2.4 GHz',
                    'band'       => '2.4G',
                    'discovered' => false,
                ],
                [
                    'port'       => null,
                    'ssid'       => null,
                    'password'   => null,
                    'label'      => 'WiFi 5 GHz',
                    'band'       => '5G',
                    'discovered' => false,
                ],
            ];
        }

        return [
            [
                'port'       => null,
                'ssid'       => null,
                'password'   => null,
                'label'      => 'WiFi',
                'band'       => null,
                'discovered' => false,
            ],
        ];
    }

    /**
     * Puertos WiFi estándar ZTE/Huawei vía TR069 cuando aún no aparecen en get_onu_wifi_ports.
     *
     * @return array<int, array<string, mixed>>
     */
    public function inferTr069WifiPorts(?string $onuType): array
    {
        $type = strtolower(trim((string) $onuType));

        if ($this->isDualBandOnuType($type)) {
            return [
                [
                    'port'           => 'wifi_0/1',
                    'ssid'           => null,
                    'password'       => null,
                    'label'          => 'WiFi 2.4 GHz',
                    'band'           => '2.4G',
                    'discovered'     => false,
                    'tr069_inferred' => true,
                ],
                [
                    'port'           => 'wifi_0/2',
                    'ssid'           => null,
                    'password'       => null,
                    'label'          => 'WiFi 5 GHz',
                    'band'           => '5G',
                    'discovered'     => false,
                    'tr069_inferred' => true,
                ],
            ];
        }

        return [
            [
                'port'           => 'wifi_0/1',
                'ssid'           => null,
                'password'       => null,
                'label'          => 'WiFi',
                'band'           => null,
                'discovered'     => false,
                'tr069_inferred' => true,
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $ports
     * @return array<int, array<string, mixed>>
     */
    public function filterPrimaryWifiPorts(array $ports, ?string $onuType = null): array
    {
        if ($ports === []) {
            return [];
        }

        $type = strtolower(trim((string) $onuType));
        if (! $this->isDualBandOnuType($type)) {
            return $ports;
        }

        $primaryIds = ['wifi_0/1', 'wifi_0/2'];
        $primary = [];

        foreach ($primaryIds as $portId) {
            foreach ($ports as $row) {
                if (($row['port'] ?? '') === $portId) {
                    $wlanIndex = $portId === 'wifi_0/1' ? 1 : 2;
                    $row['wlan_index'] = $wlanIndex;
                    $row['label'] = 'Wireless LAN '.$wlanIndex.' ('.($portId === 'wifi_0/1' ? '2.4 GHz' : '5 GHz').')';
                    $row['band'] = $portId === 'wifi_0/1' ? '2.4G' : '5G';
                    $row['omci_source'] = true;
                    $row['data_layer'] = 'omci';
                    $primary[] = $row;
                    break;
                }
            }
        }

        return count($primary) >= 2 ? $primary : $ports;
    }

    public function isDualBandOnuType(string $onuType): bool
    {
        $type = strtolower(trim($onuType));

        return str_contains($type, 'f660')
            || str_contains($type, '6600')
            || str_contains($type, 'f668')
            || str_contains($type, 'f627')
            || str_contains($type, 'f623')
            || str_contains($type, 'dual')
            || str_contains($type, 'hg8')
            || str_contains($type, 'huawei');
    }

    private function guessWifiBandLabel(string $port, string $ssid, string $band): string
    {
        if ($band !== '') {
            return 'WiFi ' . $band;
        }

        $haystack = strtolower($port . ' ' . $ssid);
        if ($port === 'wifi_0/1' || str_contains($haystack, '2.4') || str_contains($haystack, '/1') || str_contains($haystack, '24g')) {
            return 'Wireless LAN 1 (2.4 GHz)';
        }

        if ($port === 'wifi_0/2' || str_contains($haystack, '5g') || str_contains($haystack, '/5') || str_contains($haystack, '5ghz')) {
            return 'Wireless LAN 2 (5 GHz)';
        }

        return $port !== '' ? ('Puerto ' . $port) : 'WiFi';
    }

    private function maskWifiSecret(string $value): string
    {
        $len = strlen($value);
        if ($len <= 2) {
            return str_repeat('•', $len);
        }

        return substr($value, 0, 1) . str_repeat('•', max(1, $len - 2)) . substr($value, -1);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array{ssid: string|null, password: string|null, port: string|null}
     */
    public function extractWifiFromStatus(?array $body): array
    {
        $raw = $this->extractResponseObject($body);
        if (! is_array($raw)) {
            return ['ssid' => null, 'password' => null, 'port' => null];
        }

        $ssid = null;
        $password = null;
        $port = null;

        foreach (['wifi_ports', 'wifi', 'wlan_ports', 'wlans'] as $listKey) {
            $rows = $raw[$listKey] ?? null;
            if (! is_array($rows)) {
                continue;
            }

            $first = $this->isListArray($rows) ? ($rows[0] ?? null) : $rows;
            if (! is_array($first)) {
                continue;
            }

            $ssid = $ssid ?? ($first['ssid'] ?? $first['wlan_ssid'] ?? $first['name'] ?? null);
            $password = $password ?? ($first['password'] ?? $first['wlan_password'] ?? $first['key'] ?? null);
            $port = $port ?? ($first['port'] ?? $first['wifi_port'] ?? null);
        }

        foreach (['ssid', 'wlan_ssid', 'wifi_ssid'] as $key) {
            if ($ssid === null && ! empty($raw[$key])) {
                $ssid = (string) $raw[$key];
            }
        }

        return [
            'ssid'     => is_string($ssid) && $ssid !== '' ? $ssid : null,
            'password' => is_string($password) && $password !== '' ? $password : null,
            'port'     => is_string($port) && $port !== '' ? $port : null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $fullStatusBody
     * @param  array<string, mixed>|null  $configuredRow
     * @return array<string, mixed>
     */
    public function extractOnuSyncStatus(?array $fullStatusBody, ?array $configuredRow = null): array
    {
        $matchState = null;
        $runState = null;
        $info = is_array($fullStatusBody) ? (string) ($fullStatusBody['full_status_info'] ?? '') : '';

        if ($info !== '') {
            if (preg_match('/Match state\s*:\s*(\S+)/i', $info, $matches)) {
                $matchState = strtolower(trim($matches[1], " \t\n\r\0\x0B.,;"));
            }
            if (preg_match('/Run state\s*:\s*(\S+)/i', $info, $matches)) {
                $runState = strtolower(trim($matches[1], " \t\n\r\0\x0B.,;"));
            }
        }

        $failedResyncFromList = $configuredRow['is_failed_resync_config'] ?? null;
        $failedResyncFromList = $failedResyncFromList === '1'
            || $failedResyncFromList === 1
            || $failedResyncFromList === true;

        $runOnline = is_string($runState) && (
            str_contains($runState, 'online')
            || $runState === 'up'
            || $runState === 'working'
        );

        // Live OLT match state overrides a stale list flag from cache.
        if ($matchState === 'match' || ($matchState === 'initial' && $runOnline)) {
            $failedResync = false;
        } elseif ($matchState === 'mismatch' && ! $runOnline) {
            $failedResync = true;
        } elseif ($matchState === 'mismatch' && $runOnline) {
            // Online + mismatch is common on Huawei while service still works.
            $failedResync = false;
        } else {
            $failedResync = $failedResyncFromList;
        }

        // Only push resync when the ONU is not online yet or match is broken offline.
        $needsResync = false;
        if ($matchState === 'mismatch' && ! $runOnline) {
            $needsResync = true;
        } elseif ($matchState === 'initial' && ! $runOnline) {
            $needsResync = true;
        } elseif ($failedResync && $matchState !== 'match' && ! $runOnline) {
            $needsResync = true;
        }

        $message = null;
        $severity = null;
        if ($matchState === 'mismatch' && $runOnline) {
            // Informational only: service is up; OLT still reports config drift.
            $message = 'La OLT reporta Match state: mismatch (la configuración deseada no coincide del todo). El servicio puede funcionar con normalidad; revise perfiles en SmartOLT solo si hay fallas.';
            $severity = 'info';
        } elseif ($matchState === 'mismatch' || ($failedResync && $matchState !== 'initial' && $matchState !== 'match')) {
            $message = 'Los ajustes de esta ONU no están completamente sincronizados con la OLT. Use «Resincronizar configuración» en SmartOLT o el botón de abajo.';
            $severity = 'warning';
        } elseif ($matchState === 'initial' && ! $runOnline) {
            $message = 'La ONU aún no terminó de aplicar la configuración en la OLT. Espere unos segundos o use «Resincronizar configuración».';
            $severity = 'warning';
        }

        return [
            'match_state'      => $matchState,
            'run_state'        => $runState,
            'failed_resync'    => $failedResync,
            'needs_resync'     => $needsResync,
            'wifi_blocked'     => $matchState === 'mismatch' && ! $runOnline,
            'can_resync'       => true,
            'severity'        => $severity,
            'message'          => $message,
            'wifi_message'     => ($matchState === 'mismatch' && ! $runOnline)
                ? 'Match state: mismatch en la OLT. Corrija la sincronización antes de cambiar WiFi por API OMCI.'
                : null,
        ];
    }

    public function isOnuSyncErrorMessage(string $message): bool
    {
        $normalized = strtolower(trim($message));

        return str_contains($normalized, 'sincroniz')
            || str_contains($normalized, 'resincronizar')
            || str_contains($normalized, 'resync')
            || str_contains($normalized, 'not fully synced')
            || str_contains($normalized, 'completamente sincroniz');
    }

    public function isOnuWifiPortErrorMessage(string $message): bool
    {
        $normalized = strtolower(trim($message));

        return str_contains($normalized, 'valid onu wifi port')
            || str_contains($normalized, 'specify_valid_wifi_port');
    }

    /**
     * Lectura Rx únicamente para la ONU vinculada a una instalación (no lista global).
     *
     * @return array<string, mixed>|null
     */
    public function fetchOnuRxForInstallation(
        string $sn,
        string $externalId,
        ?string $oltId = null,
        ?string $board = null,
        ?string $port = null,
        bool $usePoll = false,
        int $pollAttempts = 4,
        int $pollDelaySeconds = 3,
    ): ?array {
        $sn = strtoupper(trim($sn));
        $externalId = $this->sanitizeOnuExternalId($externalId);

        if ($sn === '') {
            return null;
        }

        if ($externalId !== '') {
            $onu = $usePoll
                ? $this->pollOnuRxSignals($externalId, $pollAttempts, $pollDelaySeconds)
                : $this->wakeOnuAndFetchSignals($externalId);

            if ($onu !== null && $this->onuMatchesExpectedSn($onu, $sn)) {
                $onu['lookup_source'] = $usePoll ? 'obtener_estado_poll' : 'obtener_estado_live';

                return $onu;
            }
        }

        $oltId = trim((string) $oltId);
        $board = trim((string) $board);
        $port = trim((string) $port);

        if ($oltId !== '' && $board !== '' && $port !== '') {
            $onu = $this->findAuthorizedOnuLiveByPon($sn, $oltId, $board, $port);
            if ($onu !== null && $this->onuMatchesExpectedSn($onu, $sn)) {
                return $onu;
            }
        }

        if ($usePoll) {
            return null;
        }

        // Último recurso: caché local (puede estar desactualizada).
        $cached = $this->findConfiguredOnuBySn($sn, false);
        if ($cached !== null && $this->onuMatchesExpectedSn($cached, $sn)) {
            $cached['lookup_source'] = 'configured_cache_sn';

            return $cached;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $onu
     */
    private function onuMatchesExpectedSn(array $onu, string $expectedSn): bool
    {
        $expectedSn = strtoupper(trim($expectedSn));
        if ($expectedSn === '') {
            return false;
        }

        $candidate = strtoupper(trim((string) (
            $onu['sn']
            ?? $onu['matched_sn']
            ?? $onu['scanned_sn']
            ?? ''
        )));

        if ($candidate === '') {
            return true;
        }

        return $candidate === $expectedSn || OnuSerialNormalizer::matches($candidate, $expectedSn);
    }

    /**
     * Simula abrir la ONU en SmartOLT: fuerza lectura en vivo (potencia, TR069, WAN).
     *
     * @return array<string, mixed>|null
     */
    public function wakeOnuAndFetchSignals(string $externalId): ?array
    {
        $body = $this->getOnuFullStatusInfo($externalId);

        if ($body === null) {
            return null;
        }

        return $this->fullStatusBodyToLinkableOnu($body, $externalId);
    }

    /**
     * Equivalente al botón «Obtener estado» de SmartOLT: consulta en vivo y extrae Rx ONU/OLT.
     *
     * @return array{onu_dbm: ?float, olt_dbm: ?float, sn: ?string, source: string}
     */
    public function parseOpticalPowerFromFullStatusInfo(string $text): array
    {
        $text = trim($text);
        $onuDbm = null;
        $oltDbm = null;
        $sn = null;

        if ($text === '') {
            return [
                'onu_dbm' => null,
                'olt_dbm' => null,
                'sn'      => null,
                'source'  => 'full_status_info',
            ];
        }

        $patternsOnu = [
            '/Rx optical power\(dBm\)\s*:\s*([-\d.]+)/i',
            '/RX optical power\(dBm\)\s*:\s*([-\d.]+)/i',
            '/ONU Rx optical power\(dBm\)\s*:\s*([-\d.]+)/i',
            '/Rx power\(dBm\)\s*:\s*([-\d.]+)/i',
        ];
        $patternsOlt = [
            '/OLT Rx ONT optical power\(dBm\)\s*:\s*([-\d.]+)/i',
            '/OLT Rx optical power\(dBm\)\s*:\s*([-\d.]+)/i',
            '/Rx ONT optical power\(dBm\)\s*:\s*([-\d.]+)/i',
        ];

        foreach ($patternsOnu as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $onuDbm = (float) $matches[1];
                break;
            }
        }

        foreach ($patternsOlt as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $oltDbm = (float) $matches[1];
                break;
            }
        }

        if (preg_match('/SN\s*:\s*([^\r\n\(]+)/i', $text, $matches)) {
            $sn = strtoupper(trim($matches[1]));
        }

        return [
            'onu_dbm' => $onuDbm,
            'olt_dbm' => $oltDbm,
            'sn'      => $sn !== '' ? $sn : null,
            'source'  => 'full_status_info',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buildOnuFromFullStatusBody(array $body, string $externalId): ?array
    {
        return $this->fullStatusBodyToLinkableOnu($body, $externalId);
    }

    /**
     * Reintenta hasta obtener lectura óptica (idealmente ONU + OLT).
     *
     * @return array<string, mixed>|null
     */
    public function pollOnuRxSignals(
        string $externalId,
        int $attempts = 5,
        int $delaySeconds = 4,
        bool $requireBoth = true,
    ): ?array {
        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            return null;
        }

        $attempts = max(1, $attempts);
        $delaySeconds = max(1, $delaySeconds);
        $best = null;

        for ($i = 0; $i < $attempts; $i++) {
            $onu = $this->wakeOnuAndFetchSignals($externalId);
            if ($onu !== null) {
                $best = $onu;
                $rx = $this->resolveDualRxForOnu($onu);

                if ($requireBoth && ($rx['has_both_readings'] ?? false)) {
                    return $onu;
                }

                if (! $requireBoth && ($rx['has_reading'] ?? false)) {
                    return $onu;
                }
            }

            if ($i < $attempts - 1) {
                sleep($delaySeconds);
            }
        }

        return $best;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOnuFullStatusInfo(string $externalId): ?array
    {
        $this->assertIntegrationReady();

        $externalId = $this->sanitizeOnuExternalId($externalId);
        if ($externalId === '') {
            return null;
        }

        foreach ([
            self::GET_FULL_STATUS_PATH . '/' . $externalId,
        ] as $path) {
            try {
                $response = $this->requestOnuGet($path);
                $body = $response['body'];

                if (($response['ok'] ?? false)
                    && is_array($body)
                    && ! $this->responseIndicatesSmartoltFailure($body)
                ) {
                    return $body;
                }
            } catch (\Throwable $e) {
                Log::debug('SmartOLT ONU live status fetch failed', [
                    'path'  => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    public function hasWanPendingActionsFailed(?array $body): bool
    {
        if ($body === null) {
            return false;
        }

        $haystack = strtolower(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');

        return str_contains($haystack, 'pending actions for wan')
            || str_contains($haystack, 'wan services failed')
            || str_contains($haystack, 'pending actions');
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    public function isTr069SessionReady(?array $body): bool
    {
        if ($body === null) {
            return false;
        }

        if ($this->hasWanPendingActionsFailed($body)) {
            return false;
        }

        $raw = $this->extractResponseObject($body);
        if (! is_array($raw)) {
            return ! $this->hasWanPendingActionsFailed($body);
        }

        foreach (['tr069_enabled', 'tr069', 'is_tr069_enabled'] as $key) {
            $value = $raw[$key] ?? null;
            if ($value === true || $value === 1 || $value === '1') {
                return true;
            }
            if (is_string($value) && str_contains(strtolower($value), 'enabled')) {
                return true;
            }
        }

        foreach (['mgmt_ip', 'mgmt_ip_address', 'management_ip', 'ip_address'] as $key) {
            if (! empty($raw[$key])) {
                return true;
            }
        }

        $status = strtolower(trim((string) ($raw['status'] ?? $raw['onu_status'] ?? $raw['operational_status'] ?? '')));

        return str_contains($status, 'online');
    }

    /**
     * @return array{ok: bool, status: int, body: array<string, mixed>|null, raw_body: string|null}
     */
    private function requestOnuGet(string $path): array
    {
        $setting = $this->settingsService->get();
        $apiKey = $setting->decrypted_api_key;
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);

        if (empty($apiKey) || $baseUrl === null) {
            throw new RuntimeException('SmartOLT no está configurado correctamente.');
        }

        $url = $this->smartoltService->buildApiUrl($baseUrl, $path);

        $http = Http::acceptJson()
            ->withHeaders($this->smartoltService->buildHeaders($apiKey))
            ->timeout(45);

        if (app()->environment('local')) {
            $http = $http->withoutVerifying();
        }

        $response = $http->get($url);
        $rawBody = $response->body();

        return [
            'ok'       => $response->successful(),
            'status'   => $response->status(),
            'body'     => $response->json(),
            'raw_body' => is_string($rawBody) ? $rawBody : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|null
     */
    private function fullStatusBodyToLinkableOnu(array $body, string $externalId): ?array
    {
        $fullStatusText = trim((string) ($body['full_status_info'] ?? ''));
        if ($fullStatusText !== '') {
            $parsed = $this->parseOpticalPowerFromFullStatusInfo($fullStatusText);
            $onu = [
                'sn'            => $parsed['sn'] ?? $externalId,
                'external_id'   => $externalId,
                'lookup_source' => 'obtener_estado',
                'signal_1490'   => $parsed['onu_dbm'] !== null ? (string) $parsed['onu_dbm'] : null,
                'signal_1310'   => $parsed['olt_dbm'] !== null ? (string) $parsed['olt_dbm'] : null,
                'raw'           => [
                    'full_status_info' => $fullStatusText,
                    'parsed_optical'   => $parsed,
                ],
            ];

            if (($onu['signal_1490'] ?? null) !== null || ($onu['signal_1310'] ?? null) !== null) {
                return $onu;
            }
        }

        $raw = $this->extractResponseObject($body);
        if (! is_array($raw)) {
            return null;
        }

        $onu = $this->configuredRawToLinkableOnu($raw);
        $onu['lookup_source'] = 'full_status_info';
        $onu['external_id'] = $externalId;
        $onu['raw'] = array_merge(is_array($onu['raw'] ?? null) ? $onu['raw'] : [], $raw);

        foreach (['signal_1310', 'signal_1490', 'signal'] as $field) {
            if (! array_key_exists($field, $onu) || $onu[$field] === null || $onu[$field] === '') {
                if (array_key_exists($field, $raw) && $raw[$field] !== null && $raw[$field] !== '') {
                    $onu[$field] = $raw[$field];
                }
            }
        }

        return $onu;
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>|null
     */
    private function extractResponseObject(?array $body): ?array
    {
        if ($body === null) {
            return null;
        }

        $candidate = $body['response'] ?? $body['data'] ?? $body['onu'] ?? null;

        if (is_array($candidate)) {
            if ($this->isListArray($candidate)) {
                $first = $candidate[0] ?? null;

                return is_array($first) ? $first : null;
            }

            return $candidate;
        }

        if (isset($body['sn']) || isset($body['signal_1310']) || isset($body['signal_1490'])) {
            return $body;
        }

        return null;
    }

    private function sanitizeOnuExternalId(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($value)) ?? '');
    }

    /**
     * @param  array<string, string>  $form
     * @return array<string, mixed>
     */
    private function callOnuAction(
        string $pathTemplate,
        string $externalId,
        array $form,
        int $timeoutSeconds = SmartoltService::DEFAULT_TIMEOUT_SECONDS,
    ): array {
        $this->assertIntegrationReady();

        $externalId = preg_replace('/[^A-Za-z0-9]/', '', trim($externalId)) ?? '';
        if ($externalId === '') {
            throw new RuntimeException('ONU external ID inválido.');
        }

        $path = rtrim($pathTemplate, '/') . '/' . $externalId;
        $setting = $this->settingsService->get();
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
        $urlCalled = $this->smartoltService->buildApiUrl((string) $baseUrl, $path);

        $response = $this->smartoltService->requestForm('POST', $path, $form, null, null, $timeoutSeconds);
        $body = $response['body'];
        $message = $this->extractSmartoltMessage($body);
        $success = ($response['ok'] ?? false)
            && ($body['status'] ?? false) !== false
            && strtolower((string) ($body['response_code'] ?? 'success')) !== 'error';

        if (! $success) {
            throw new RuntimeException($message ?: 'SmartOLT rechazó la operación.');
        }

        return [
            'success'    => true,
            'message'    => $message ?: 'Operación completada en SmartOLT.',
            'endpoint'   => $path,
            'url_called' => $urlCalled,
            'status_code'=> $response['status'] ?? null,
            'payload'    => $form,
            'response'   => $body,
        ];
    }
}
