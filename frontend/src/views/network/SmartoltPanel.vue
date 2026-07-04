<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import smartoltPortal from '@/services/smartoltPortal'
import smartoltApi from '@/services/smartolt'
import { useAuthStore } from '@/store/auth'
import { formatDateTimeLima } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'

const router = useRouter()
const auth = useAuthStore()
const goToast = useGoToast()
const buildStamp = import.meta.env.VITE_BUILD_TIME || ''

const activeTab = ref('resumen')
const loading = ref(false)
const refreshing = ref(false)
const error = ref('')
const info = ref('')

const summary = ref(null)
const configured = ref({ items: [], total: 0, filter_options: {}, cached: false, cached_at: null })
const unauthorized = ref({ items: [], total: 0, message: null, cached: false, cached_at: null, diagnostics: null })
const settings = ref(null)
const cacheMeta = ref(null)
const hasLoadedOnce = ref(false)
const pendingLoading = ref(false)
const pendingRefreshing = ref(false)
const pendingInfo = ref('')
const pendingError = ref('')
const pendingLoaded = ref(false)

const PENDING_POLL_MS = 120_000
let pendingPollTimer = null

const pendingDetailModal = ref(null)
const selectedConfiguredOnu = ref(null)
const onuDetail = ref(null)
const onuDetailLoading = ref(false)
const onuDetailRefreshing = ref(false)
const onuDetailError = ref('')
const showRunningConfig = ref(false)
const showTr069AdminModal = ref(false)
const tr069AdminSaving = ref(false)
const tr069AdminError = ref('')
const tr069AdminMeta = ref({
  tr069_profiles: [],
  mgmt_vlan_options: [],
  notice: '',
  static_supported: true,
})
const tr069AdminForm = reactive({
  tr069_profile: 'SmartOLT',
  mgmt_ip_mode: 'dhcp',
  mgmt_vlan_id: '999',
  allow_remote_wan: true,
  enable_tr069: true,
  mgmt_ip_address: '',
  mgmt_ip_subnet_mask: '',
  mgmt_ip_default_gateway: '',
  mgmt_ip_dns1: '',
  mgmt_ip_dns2: '',
})
const showWifiConfigModal = ref(false)
const wifiConfigLoading = ref(false)
const wifiConfigSaving = ref(false)
const wifiConfigError = ref('')
const wifiConfigLive = ref(null)
const wifiConfigForm = reactive({
  wifi_port: '',
  ssid: '',
  password: '',
  authentication_mode: 'WPA2',
  vlan: '1',
  dhcp: 'From ONU',
})
const showPppoeConfigModal = ref(false)
const pppoeConfigLoading = ref(false)
const pppoeConfigSaving = ref(false)
const pppoeConfigError = ref('')
const pppoeConfigLive = ref(null)
const pppoeConfigForm = reactive({
  username: '',
  password: '',
})
const onuTrafficGraphPeriod = ref('daily')
const onuSignalGraphPeriod = ref('weekly')
const onuTrafficGraph = ref(null)
const onuSignalGraph = ref(null)
const onuTrafficGraphLoading = ref(false)
const onuSignalGraphLoading = ref(false)
const onuTrafficGraphError = ref('')
const onuSignalGraphError = ref('')
const onuActionBusy = ref('')
const showAuthorizeForm = ref(false)
const authorizeStep = ref('form')
const authorizationPresets = ref([])
const presetsLoading = ref(false)
const presetsNotice = ref('')
const presetsSourceLabel = ref('')
const authorizing = ref(false)
const authorizeError = ref('')
const authorizeSuccess = ref('')
const authorizeDiagnostics = ref(null)
const authorizeConfirmText = ref('')
const authorizeForm = reactive({
  authorization_preset_id: '',
  name: '',
  address_or_comment: '',
  external_id: '',
})

const filters = reactive({
  search: '',
  olt: '',
  board: '',
  port: '',
  zone: '',
  onu_type: '',
  status: '',
  signal: '',
  quickView: '',
})

const baseTabs = [
  { id: 'resumen', label: 'Resumen' },
  { id: 'no_configuradas', label: 'ONUs no configuradas' },
  { id: 'configuradas', label: 'ONUs configuradas' },
  { id: 'configuracion', label: 'Configuración' },
]

const visibleTabs = computed(() => {
  const items = [...baseTabs]
  if (selectedConfiguredOnu.value) {
    items.push({ id: 'onu', label: 'ONU' })
  }
  return items
})

const configuredPageSizeOptions = [
  { value: 10, label: '10 resultados' },
  { value: 50, label: '50 resultados' },
  { value: 100, label: '100 resultados' },
  { value: 200, label: '200 resultados' },
  { value: 400, label: '400 resultados' },
  { value: 800, label: '800 resultados' },
  { value: 1000, label: '1000 resultados' },
  { value: 0, label: 'Todos' },
]

const configuredQuickViewOptions = [
  { value: '', label: 'Todas' },
  { value: 'online', label: 'En línea' },
  { value: 'offline', label: 'Desconectadas' },
  { value: 'low_signal', label: 'Señal baja' },
]

const configuredPage = ref(1)
const configuredPageSize = ref(50)

const summaryCards = computed(() => {
  const s = summary.value ?? {}
  const pwr = s.pwr_fail ?? 0
  const los = s.los ?? 0
  const na = s.na ?? 0
  const offlineFooter = `PwrFail: ${pwr} | LoS: ${los} | N/A: ${na}`
  const warningSignal = s.warning_signal ?? 0
  const criticalSignal = s.critical_signal ?? 0

  return [
    {
      key: 'waiting',
      title: 'Sin autorizar',
      value: s.waiting_authorization ?? unauthorized.value?.total ?? 0,
      footer: 'Detalles →',
      tone: 'blue',
      icon: 'wand',
      tab: 'no_configuradas',
    },
    {
      key: 'online',
      title: 'Conectados',
      value: s.online ?? 0,
      footer: `Total autorizados: ${s.total_authorized ?? s.total_configured ?? 0}`,
      tone: 'green',
      icon: 'server',
      tab: 'configuradas',
      preset: { quickView: 'online' },
    },
    {
      key: 'offline',
      title: 'Sin conexión',
      value: s.offline ?? 0,
      footer: offlineFooter,
      tone: 'dark',
      icon: 'offline',
      tab: 'configuradas',
      preset: { quickView: 'offline' },
    },
    {
      key: 'signal',
      title: 'Señal baja',
      value: s.low_signal ?? 0,
      footer: `Señal baja: ${warningSignal} | Señal crítica: ${criticalSignal}`,
      tone: 'yellow',
      icon: 'warning',
      tab: 'configuradas',
      preset: { quickView: 'low_signal' },
    },
  ]
})

const onuDetailLeftFields = [
  { key: 'customer_name', label: 'Nombres y apellidos' },
  { key: 'document_number', label: 'Número de documento' },
  { key: 'router', label: 'Router' },
  { key: 'olt', label: 'OLT' },
  { key: 'board_port_onu', label: 'Board / Port / ONU' },
  { key: 'sn', label: 'SN' },
  { key: 'onu_type', label: 'Tipo ONU' },
  { key: 'zone', label: 'Zona' },
  { key: 'odb', label: 'ODB' },
  { key: 'name', label: 'Nombre' },
  { key: 'address_or_comment', label: 'Dirección o comentario' },
  { key: 'authorization_date', label: 'Fecha de autorización' },
  { key: 'onu_external_id', label: 'ID externo ONU' },
]

const onuDetailLinkFieldKeys = new Set([
  'onu_type',
  'attached_vlans',
  'onu_mode',
  'tr069',
  'mgmt_ip',
  'wan_mode',
  'ip_address',
])

const onuDetailRightFields = [
  { key: 'status', label: 'Estado', toneKey: 'status_tone', always: true },
  { key: 'rx_signal', label: 'Señal Rx ONU/OLT', toneKey: 'rx_tone', always: true },
  { key: 'attached_vlans', label: 'VLANs adjuntas', always: true },
  { key: 'onu_mode', label: 'Modo ONU', always: true },
  { key: 'tr069', label: 'TR069', always: true },
  { key: 'mgmt_ip', label: 'IP gestión' },
  { key: 'wan_mode', label: 'Modo WAN', always: true },
  { key: 'ip_address', label: 'Dirección IP' },
  { key: 'wan_status', label: 'Estado WAN', toneKey: 'wan_status_tone', always: true },
]

const onuHasSpeedProfileRows = computed(() => (onuDetail.value?.speed_profile_rows ?? []).length > 0)
const onuHasServicePorts = computed(() => (onuDetail.value?.service_ports ?? []).length > 0)
const onuHasEthernetPorts = computed(() => (onuDetail.value?.ethernet_ports ?? []).length > 0)
const onuHasWifiPorts = computed(() => onuDetail.value?.tr069_enabled === true)
const onuTr069Enabled = computed(() => onuDetail.value?.tr069_enabled === true)
const onuCanEditPppoe = computed(() => onuTr069Enabled.value)
const onuHasVoipPorts = computed(() => (onuDetail.value?.voip_ports ?? []).length > 0)
const onuIsAdministrativelyDisabled = computed(() => {
  const status = String(onuDetail.value?.administrative_status ?? '').toLowerCase()
  return status.includes('disable') || status.includes('deshab')
})

// Always render the full label shell; SmartOLT only fills values.
const visibleOnuDetailLeftFields = computed(() => onuDetailLeftFields)
const visibleOnuDetailRightFields = computed(() => onuDetailRightFields)
const onuDetailFilling = computed(() => Boolean(onuDetail.value?.pending_fill || onuDetailRefreshing.value))

const filterOptions = computed(() => configured.value.filter_options ?? {})

const canRefreshNow = computed(() => cacheMeta.value?.refresh_allowed !== false)

const refreshButtonLabel = computed(() => {
  if (refreshing.value) return 'Actualizando…'
  if (!canRefreshNow.value) return 'Espere para actualizar'
  return 'Actualizar datos'
})

const dataSourceLabel = computed(() => cacheMeta.value?.source_label ?? 'Caché')

const infoIsWarning = computed(() => {
  const meta = cacheMeta.value
  return Boolean(meta?.refresh_blocked || meta?.notice || meta?.last_error)
})

const canRefreshPending = computed(() => !pendingRefreshing.value && !pendingLoading.value)

const pendingRefreshButtonLabel = computed(() => (
  pendingRefreshing.value ? 'Actualizando…' : 'Actualizar ONUs pendientes'
))

const canAuthorizePendingOnu = computed(() => auth.hasRole(['admin', 'supervisor']))

const filteredAuthorizationPresets = computed(() => {
  const row = pendingDetailModal.value
  const presets = authorizationPresets.value ?? []
  if (!row?.olt_id) return presets
  return presets.filter((preset) => !preset.olt_id || String(preset.olt_id) === String(row.olt_id))
})

const selectedAuthorizationPreset = computed(() =>
  filteredAuthorizationPresets.value.find((preset) => preset.id === authorizeForm.authorization_preset_id) ?? null,
)

const canSubmitAuthorizeForm = computed(() =>
  Boolean(authorizeForm.authorization_preset_id && authorizeForm.name.trim()),
)

const canConfirmAuthorize = computed(() => authorizeConfirmText.value.trim().toUpperCase() === 'AUTORIZAR')

const filteredConfigured = computed(() => {
  let rows = configured.value.items ?? []
  const q = filters.search.trim().toLowerCase()
  if (q) {
    rows = rows.filter((row) => [
      row.customer_name,
      row.onu_name,
      row.sn,
      row.olt,
      row.zone,
      row.id,
    ].some((v) => String(v ?? '').toLowerCase().includes(q)))
  }
  if (filters.olt) rows = rows.filter((r) => String(r.olt ?? '') === filters.olt)
  if (filters.board) rows = rows.filter((r) => String(r.board ?? '') === filters.board)
  if (filters.port) rows = rows.filter((r) => String(r.port ?? '') === filters.port)
  if (filters.zone) rows = rows.filter((r) => String(r.zone ?? '') === filters.zone)
  if (filters.onu_type) rows = rows.filter((r) => String(r.onu_type ?? '') === filters.onu_type)
  if (filters.status) rows = rows.filter((r) => String(r.status ?? '') === filters.status)
  if (filters.signal === 'low') {
    rows = rows.filter((r) => {
      const dbm = parseSignal(r.rx_signal ?? r.signal)
      return dbm !== null && dbm <= -25
    })
  }
  if (filters.signal === 'critical') {
    rows = rows.filter((r) => {
      const dbm = parseSignal(r.rx_signal ?? r.signal)
      return dbm !== null && dbm <= -27
    })
  }
  if (filters.quickView === 'online') {
    rows = rows.filter((r) => String(r.status ?? '').toLowerCase().includes('online'))
  } else if (filters.quickView === 'offline') {
    rows = rows.filter((r) => isOfflineConfiguredOnu(r))
  } else if (filters.quickView === 'low_signal') {
    rows = rows.filter((r) => {
      const dbm = parseSignal(r.rx_signal ?? r.signal)
      return dbm !== null && dbm <= -25
    })
  }
  return rows
})

const filteredConfiguredCount = computed(() => filteredConfigured.value.length)

const configuredTotalPages = computed(() => {
  if (configuredPageSize.value === 0) return 1
  return Math.max(1, Math.ceil(filteredConfiguredCount.value / configuredPageSize.value))
})

const paginatedConfigured = computed(() => {
  const rows = filteredConfigured.value
  if (configuredPageSize.value === 0) return rows
  const start = (configuredPage.value - 1) * configuredPageSize.value
  return rows.slice(start, start + configuredPageSize.value)
})

const configuredListCountLabel = computed(() => {
  const total = filteredConfiguredCount.value
  if (!total) return '0 de 0'
  if (configuredPageSize.value === 0) return `${total} de ${configured.value.total ?? total}`
  const from = (configuredPage.value - 1) * configuredPageSize.value + 1
  const to = Math.min(configuredPage.value * configuredPageSize.value, total)
  return `${from}-${to} de ${total}`
})

const quickViewLabel = computed(() => {
  const map = {
    online: 'En línea',
    offline: 'Desconectadas',
    low_signal: 'Señal baja',
  }
  return map[filters.quickView] || filters.quickView
})

function isOfflineConfiguredOnu(row) {
  const category = String(row?.status_category ?? '').toLowerCase()
  if (['pwr_fail', 'los', 'na'].includes(category)) return true
  const status = String(row?.status ?? '').toLowerCase()
  return status.includes('power')
    || status === 'los'
    || status.includes('n/a')
    || status.includes('offline')
}

function parseSignal(value) {
  if (value == null || value === '') return null
  const match = String(value).match(/-?\d+(?:\.\d+)?/)
  return match ? Number(match[0]) : null
}

function configuredOnuIconKind(row) {
  const category = String(row?.status_category ?? '').toLowerCase()
  if (category === 'online') return 'online'
  if (category === 'pwr_fail') return 'power'
  if (category === 'los') return 'los'
  if (category === 'na') return 'offline'
  const status = String(row?.status ?? '').toLowerCase()
  if (status.includes('online')) return 'online'
  if (status.includes('power')) return 'power'
  if (status === 'los') return 'los'
  return 'offline'
}

function configuredOnuIconTitle(row) {
  const kind = configuredOnuIconKind(row)
  if (kind === 'online') return 'En línea'
  if (kind === 'power') return 'Problema eléctrico'
  if (kind === 'los') return 'Pérdida de señal'
  return row?.status || 'Sin conexión'
}

function configuredOnuPonLabel(row) {
  if (row?.pon) return row.pon
  const board = row?.board
  const port = row?.port
  if (board != null && board !== '' && port != null && port !== '') return `${board}/${port}`
  return '—'
}

function configuredOnuSignalMeta(row) {
  const dbm = row?.signal_dbm != null && row.signal_dbm !== ''
    ? Number(row.signal_dbm)
    : parseSignal(row?.rx_signal ?? row?.signal)
  if (row?.has_signal_reading === false || dbm === null || Number.isNaN(dbm)) {
    return { label: '—', level: 'none', bars: 0 }
  }
  const label = `${dbm.toFixed(2)} dBm`
  if (dbm <= -27) return { label: `Señal crítica ${label}`, level: 'critical', bars: 1 }
  if (dbm <= -25) return { label: `Señal baja ${label}`, level: 'warning', bars: 2 }
  return { label: `Buena señal ${label}`, level: 'good', bars: 4 }
}

function goConfiguredPage(page) {
  configuredPage.value = Math.min(Math.max(1, page), configuredTotalPages.value)
}

function resetConfiguredPage() {
  configuredPage.value = 1
}

function statusBadgeClass(status) {
  const s = String(status ?? '').toLowerCase()
  if (s === 'online' || s.startsWith('online (')) return 'sol-badge sol-badge--online'
  if (s.includes('power fail') || s.includes('pwr')) return 'sol-badge sol-badge--offline'
  if (s === 'los' || s.includes('offline') || s === 'n/a') return 'sol-badge sol-badge--offline'
  if (s.includes('pend')) return 'sol-badge sol-badge--pending'
  return 'sol-badge sol-badge--neutral'
}

function formatCachedAt(value) {
  if (!value) return null
  return formatDateTimeLima(value)
}

function isLivePendingPayload(payload) {
  if (!payload) return false
  return payload.source === 'live' || payload.cached === false
}

function applyDashboard(data) {
  if (!data) return
  if (data.summary) summary.value = data.summary
  if (data.configured) configured.value = data.configured
  if (data.unauthorized) {
    const incoming = data.unauthorized
    const current = unauthorized.value
    // Never replace a live pending list with passive cache/stale from dashboard.
    if (!pendingLoaded.value || isLivePendingPayload(incoming) || !isLivePendingPayload(current)) {
      applyPendingPayload(incoming)
    } else if (summary.value) {
      summary.value = {
        ...summary.value,
        waiting_authorization: current.total ?? summary.value.waiting_authorization,
        gpon_waiting: current.total ?? summary.value.gpon_waiting,
      }
    }
  }
  if (data.cache_meta) cacheMeta.value = data.cache_meta
}

function applyPendingPayload(data) {
  if (!data) return
  unauthorized.value = data
  pendingLoaded.value = true
  if (summary.value) {
    summary.value = {
      ...summary.value,
      waiting_authorization: data.total ?? 0,
      gpon_waiting: data.total ?? 0,
    }
  }
}

function stopPendingPoll() {
  if (pendingPollTimer) {
    clearInterval(pendingPollTimer)
    pendingPollTimer = null
  }
}

function startPendingPoll() {
  stopPendingPoll()
  pendingPollTimer = setInterval(() => {
    if (activeTab.value === 'no_configuradas' && !pendingRefreshing.value && !pendingLoading.value) {
      loadPendingOnus({ force: true, silent: true })
    }
  }, PENDING_POLL_MS)
}

async function loadPendingOnus({ force = false, silent = false } = {}) {
  if (force && (pendingRefreshing.value || !canRefreshPending.value)) return
  if (force) pendingRefreshing.value = true
  else pendingLoading.value = true
  pendingError.value = ''
  if (!force && !silent) pendingInfo.value = ''
  try {
    const res = await smartoltPortal.getPendingOnus({ force })
    applyPendingPayload(res.data?.data)
    pendingLoaded.value = true

    const payload = res.data?.data
    if (silent) {
      // Sin banner en refrescos automáticos en segundo plano.
    } else if (payload?.notice) {
      pendingInfo.value = payload.notice
    } else if (force && payload?.source === 'live') {
      pendingInfo.value = `ONUs pendientes actualizadas desde SmartOLT en vivo (${payload.total ?? 0} registros).`
    } else if (!payload?.items?.length && payload?.message) {
      pendingInfo.value = payload.message
    } else if (force) {
      pendingInfo.value = ''
    }
  } catch (e) {
    const message = e.response?.data?.message ?? 'No se pudieron cargar las ONUs pendientes.'
    if (pendingLoaded.value && unauthorized.value?.items?.length) {
      pendingInfo.value = 'No se pudo actualizar desde SmartOLT. Mostrando últimos datos guardados.'
    } else {
      pendingError.value = message
    }
  } finally {
    if (force) pendingRefreshing.value = false
    else pendingLoading.value = false
  }
}

async function refreshPendingOnus() {
  if (pendingRefreshing.value || pendingLoading.value) return
  await loadPendingOnus({ force: true })
}

async function loadAll({ refresh = false } = {}) {
  if (refresh && (refreshing.value || !canRefreshNow.value)) return
  if (refresh) refreshing.value = true
  else loading.value = true
  error.value = ''
  info.value = ''
  try {
    const [dashboardResult, settingsResult] = await Promise.allSettled([
      smartoltPortal.getDashboard({ refresh }),
      settingsResNeedsLoad() ? smartoltApi.getSettings() : Promise.resolve(null),
    ])

    if (dashboardResult.status === 'fulfilled') {
      applyDashboard(dashboardResult.value.data?.data)
      hasLoadedOnce.value = true
    } else {
      const message = dashboardResult.reason?.response?.data?.message
        ?? 'No se pudieron cargar los datos de SmartOLT.'
      if (hasLoadedOnce.value && summary.value) {
        info.value = 'No se pudo actualizar desde SmartOLT. Mostrando últimos datos guardados.'
      } else {
        error.value = message
      }
    }

    if (settingsResult.status === 'fulfilled' && settingsResult.value) {
      settings.value = settingsResult.value.data?.data ?? settingsResult.value.data ?? settings.value
    }

    if (dashboardResult.status === 'fulfilled') {
      const meta = cacheMeta.value
      if (meta?.notice) {
        info.value = meta.notice
      } else if (refresh && meta?.source === 'live') {
        info.value = 'Datos actualizados desde SmartOLT en vivo.'
      } else if (refresh && meta?.refresh_blocked) {
        info.value = meta.notice
          || (meta.minutes_until_refresh
            ? `Datos recientes en caché. Próxima actualización permitida en ${meta.minutes_until_refresh} minutos.`
            : 'Datos recientes en caché. Espere antes de actualizar nuevamente.')
      }
    }
  } catch (e) {
    const message = e.response?.data?.message ?? 'No se pudieron cargar los datos de SmartOLT.'
    if (hasLoadedOnce.value && summary.value) {
      info.value = 'No se pudo actualizar desde SmartOLT. Mostrando últimos datos guardados.'
    } else {
      error.value = message
    }
  } finally {
    if (refresh) refreshing.value = false
    else loading.value = false
  }
}

function settingsResNeedsLoad() {
  return settings.value == null
}

async function refreshData() {
  if (refreshing.value || loading.value || !canRefreshNow.value) return
  await loadAll({ refresh: true })
  await loadPendingOnus({ force: true, silent: true })
}

function resolveConfiguredExternalId(row) {
  return row?.id ?? row?.sn ?? ''
}

function clearConfiguredQuickView() {
  resetConfiguredFilters()
}

function resetConfiguredFilters() {
  filters.search = ''
  filters.olt = ''
  filters.board = ''
  filters.port = ''
  filters.zone = ''
  filters.onu_type = ''
  filters.status = ''
  filters.signal = ''
  filters.quickView = ''
  resetConfiguredPage()
}

async function selectTab(tabId) {
  activeTab.value = tabId
  if (tabId !== 'onu') {
    selectedConfiguredOnu.value = null
    onuDetail.value = null
    onuDetailError.value = ''
    showRunningConfig.value = false
  }
  if (tabId === 'no_configuradas') {
    if (!pendingRefreshing.value && !pendingLoading.value) {
      await loadPendingOnus({ force: true, silent: pendingLoaded.value })
    }
    startPendingPoll()
    return
  }
  stopPendingPoll()
}

async function applySummaryCard(card) {
  if (!card?.tab) return
  selectedConfiguredOnu.value = null
  onuDetail.value = null
  onuDetailError.value = ''
  showRunningConfig.value = false
  showTr069AdminModal.value = false
  resetConfiguredFilters()
  activeTab.value = card.tab
  if (card.preset?.quickView) filters.quickView = card.preset.quickView
  if (card.preset?.signal) filters.signal = card.preset.signal
  if (card.tab === 'no_configuradas') {
    if (!pendingRefreshing.value && !pendingLoading.value) {
      await loadPendingOnus({ force: true, silent: pendingLoaded.value })
    }
    startPendingPoll()
    return
  }
  stopPendingPoll()
}

function buildOnuDetailShell(row) {
  const status = row?.status ?? null
  const signal = row?.rx_signal ?? row?.signal ?? null
  return {
    external_id: row?.id ?? row?.sn ?? null,
    title: row?.customer_name || row?.onu_name || row?.sn || 'ONU',
    loaded_at: null,
    live: false,
    pending_fill: true,
    notice: null,
    full_status_info: null,
    list_item: row,
    left: {
      customer_name: row?.customer_name || row?.onu_name || null,
      document_number: null,
      router: null,
      olt: row?.olt ?? null,
      board: row?.board ?? null,
      port: row?.port ?? null,
      onu: row?.pon ?? null,
      sn: row?.sn ?? null,
      onu_type: row?.onu_type ?? null,
      onu_type_id: null,
      zone: row?.zone ?? null,
      odb: row?.odb ?? null,
      name: row?.onu_name || row?.customer_name || null,
      address_or_comment: null,
      authorization_date: row?.authorization_date ?? null,
      onu_external_id: row?.id ?? row?.sn ?? null,
    },
    right: {
      status,
      status_tone: status && String(status).toLowerCase().includes('online') ? 'online' : 'neutral',
      rx_signal: signal,
      rx_onu_dbm: row?.signal_dbm ?? null,
      rx_olt_dbm: null,
      rx_tone: 'neutral',
      attached_vlans: row?.vlan ?? null,
      onu_mode: null,
      tr069: null,
      mgmt_ip: null,
      wan_mode: null,
      ip_address: null,
      wan_status: null,
      wan_status_tone: 'neutral',
    },
    signal: null,
    sync: { message: null, severity: null },
    tr069_context: null,
    onu_status: status,
    administrative_status: null,
    catv: null,
    speed_profiles: null,
    speed_profile_rows: [],
    ethernet_ports: [],
    service_ports: [],
    wifi_ports: [],
    voip_ports: [],
    tr069_enabled: false,
    device: {
      onu_type_id: null,
      onu_type_name: row?.onu_type ?? null,
    },
    tr069_admin: null,
  }
}

async function openConfiguredOnu(row) {
  if (!row) return
  selectedConfiguredOnu.value = row
  onuDetailError.value = ''
  resetOnuGraphState()
  showRunningConfig.value = false
  activeTab.value = 'onu'
  // Shell first (labels + list data), then SmartOLT fills the rest.
  onuDetail.value = buildOnuDetailShell(row)
  onuDetailLoading.value = false
  loadConfiguredOnuDetail({ refresh: true })
}

function resetOnuGraphState() {
  onuTrafficGraph.value = null
  onuSignalGraph.value = null
  onuTrafficGraphError.value = ''
  onuSignalGraphError.value = ''
  onuTrafficGraphPeriod.value = 'daily'
  onuSignalGraphPeriod.value = 'weekly'
}

async function loadConfiguredOnuDetail({ refresh = false } = {}) {
  const row = selectedConfiguredOnu.value
  const externalId = resolveConfiguredExternalId(row)
  if (!externalId) {
    onuDetailError.value = 'No se pudo identificar la ONU seleccionada.'
    return
  }

  const hasShell = Boolean(onuDetail.value)
  if (hasShell) onuDetailRefreshing.value = true
  else onuDetailLoading.value = true
  onuDetailError.value = ''

  try {
    const res = await smartoltPortal.getConfiguredOnuDetail(externalId, { refresh })
    // Ignore stale responses if the user opened another ONU.
    if (resolveConfiguredExternalId(selectedConfiguredOnu.value) !== externalId) return
    onuDetail.value = res.data?.data ?? null
    loadConfiguredOnuGraphs()
  } catch (e) {
    if (resolveConfiguredExternalId(selectedConfiguredOnu.value) !== externalId) return
    onuDetailError.value = e.response?.data?.message
      ?? e.message
      ?? 'No se pudo cargar el detalle de la ONU desde SmartOLT.'
    if (onuDetail.value?.pending_fill) {
      onuDetail.value = {
        ...onuDetail.value,
        pending_fill: false,
      }
    }
  } finally {
    onuDetailLoading.value = false
    onuDetailRefreshing.value = false
  }
}

async function loadConfiguredOnuTrafficGraph() {
  const externalId = resolveConfiguredExternalId(selectedConfiguredOnu.value)
  if (!externalId || onuDetailLoading.value) return

  onuTrafficGraphLoading.value = true
  onuTrafficGraphError.value = ''

  try {
    const res = await smartoltPortal.getConfiguredOnuGraph(externalId, {
      kind: 'traffic',
      period: onuTrafficGraphPeriod.value,
    })
    onuTrafficGraph.value = res.data?.data ?? null
  } catch (e) {
    onuTrafficGraph.value = null
    onuTrafficGraphError.value = e.response?.data?.message ?? 'No se pudo cargar el gráfico de tráfico desde SmartOLT.'
  } finally {
    onuTrafficGraphLoading.value = false
  }
}

async function loadConfiguredOnuSignalGraph() {
  const externalId = resolveConfiguredExternalId(selectedConfiguredOnu.value)
  if (!externalId || onuDetailLoading.value) return

  onuSignalGraphLoading.value = true
  onuSignalGraphError.value = ''

  try {
    const res = await smartoltPortal.getConfiguredOnuGraph(externalId, {
      kind: 'signal',
      period: onuSignalGraphPeriod.value,
    })
    onuSignalGraph.value = res.data?.data ?? null
  } catch (e) {
    onuSignalGraph.value = null
    onuSignalGraphError.value = e.response?.data?.message ?? 'No se pudo cargar el gráfico de señal desde SmartOLT.'
  } finally {
    onuSignalGraphLoading.value = false
  }
}

async function loadConfiguredOnuGraphs() {
  await Promise.all([
    loadConfiguredOnuTrafficGraph(),
    loadConfiguredOnuSignalGraph(),
  ])
}

async function runConfiguredOnuAction(action) {
  const externalId = resolveConfiguredExternalId(selectedConfiguredOnu.value)
  if (!externalId || onuActionBusy.value) return

  const labels = {
    reboot: 'reiniciar',
    resync: 'resincronizar',
    disable: 'deshabilitar',
    enable: 'habilitar',
    delete: 'eliminar',
  }

  if (action === 'delete') {
    const ok = window.confirm('¿Eliminar esta ONU en SmartOLT? Se liberará el puerto PON.')
    if (!ok) return
  } else if (action === 'disable') {
    const ok = window.confirm('¿Deshabilitar esta ONU en SmartOLT?')
    if (!ok) return
  } else if (!window.confirm(`¿Confirma ${labels[action] ?? 'ejecutar'} esta ONU en SmartOLT?`)) {
    return
  }

  onuActionBusy.value = action

  try {
    let res
    if (action === 'reboot') res = await smartoltPortal.rebootConfiguredOnu(externalId)
    else if (action === 'resync') res = await smartoltPortal.resyncConfiguredOnu(externalId)
    else if (action === 'disable') res = await smartoltPortal.disableConfiguredOnu(externalId)
    else if (action === 'enable') res = await smartoltPortal.enableConfiguredOnu(externalId)
    else if (action === 'delete') res = await smartoltPortal.deleteConfiguredOnu(externalId)

    const payload = res?.data ?? {}
    if (payload.success === false) {
      throw new Error(payload.message ?? 'SmartOLT rechazó la operación.')
    }

    goToast.success(payload.message ?? 'Operación completada en SmartOLT.')

    if (action === 'delete') {
      selectedConfiguredOnu.value = null
      onuDetail.value = null
      resetOnuGraphState()
      activeTab.value = 'configuradas'
      await loadAll({ refresh: true })
      return
    }

    // Free the action button immediately; refresh detail in background.
    onuActionBusy.value = ''
    loadConfiguredOnuDetail({ refresh: true }).catch(() => {})
  } catch (e) {
    goToast.error(configuredOnuActionErrorMessage(e))
  } finally {
    onuActionBusy.value = ''
  }
}

function configuredOnuActionErrorMessage(e) {
  const status = e.response?.status
  const apiMessage = e.response?.data?.message
  if (apiMessage) return apiMessage

  const raw = String(e.message ?? '')
  if (
    e.code === 'ECONNABORTED'
    || /timeout/i.test(raw)
    || raw === 'Network Error'
  ) {
    return 'La operación tardó demasiado o se perdió la conexión con SmartOLT. Intente de nuevo.'
  }
  if (status === 504 || status === 502) {
    return 'SmartOLT no respondió a tiempo. Intente de nuevo en unos segundos.'
  }

  return raw || 'No se pudo completar la operación en SmartOLT.'
}

function onuActionLabel(action) {
  const busy = onuActionBusy.value === action
  return {
    reboot: busy ? 'Reiniciando…' : 'Reiniciar',
    resync: busy ? 'Resincronizando…' : 'Resincronizar',
    disable: busy ? 'Deshabilitando…' : 'Deshabilitar',
    enable: busy ? 'Habilitando…' : 'Habilitar',
    delete: busy ? 'Eliminando…' : 'Eliminar',
  }[action] ?? action
}

function formatOnuDetailValue(key, value) {
  if (key === 'board_port_onu') {
    const left = onuDetail.value?.left ?? {}
    const parts = [left.board, left.port, left.onu]
      .filter((part) => part != null && String(part).trim() !== '')
      .map((part) => String(part).trim())
    return parts.length ? parts.join(' / ') : 'Sin información'
  }
  if (value == null || value === '') return 'Sin información'
  if (key === 'authorization_date') {
    // Misma presentación que SmartOLT / captura operativa.
    return String(value).replace('T', ' ').replace(/\.\d+Z?$/, '').trim() || value
  }
  if (key === 'tr069') {
    const token = String(value).toLowerCase()
    if (token === 'disabled' || token === '0' || token === 'no') return 'Desactivado'
    if (token === 'enabled' || token === '1' || token === 'yes') return 'Activado'
  }
  if (key === 'mgmt_ip') {
    const token = String(value).toLowerCase()
    if (token === 'disabled' || token === '0' || token === 'no') return 'Desactivado'
  }
  return value
}

function isOnuDetailLinkField(key, value) {
  if (key === 'tr069' || key === 'mgmt_ip') return true
  if (key === 'wan_mode' && onuCanEditPppoe.value) return true
  if (!onuDetailLinkFieldKeys.has(key)) return false
  const text = formatOnuDetailValue(key, value)
  return text !== '—' && text !== 'Desactivado' && text !== 'Sin información'
}

function openOnuDetailField(key) {
  if (key === 'wan_mode' && onuCanEditPppoe.value) {
    openPppoeConfigModal()
    return
  }
  if (key === 'tr069' || key === 'mgmt_ip') {
    openTr069AdminModal()
  }
}

function openTr069AdminModal() {
  const admin = onuDetail.value?.tr069_admin
  if (!admin) {
    goToast.error('No hay datos de administración TR069 para esta ONU.')
    return
  }

  tr069AdminError.value = ''
  tr069AdminMeta.value = {
    tr069_profiles: admin.tr069_profiles ?? ['SmartOLT'],
    mgmt_vlan_options: admin.mgmt_vlan_options ?? [],
    notice: admin.notice ?? '',
    static_supported: admin.static_supported ?? true,
  }
  Object.assign(tr069AdminForm, {
    tr069_profile: admin.tr069_profile ?? 'SmartOLT',
    mgmt_ip_mode: admin.mgmt_ip_mode ?? 'dhcp',
    mgmt_vlan_id: admin.mgmt_vlan_id ?? '999',
    allow_remote_wan: Boolean(admin.allow_remote_wan),
    enable_tr069: !admin.tr069_enabled,
    mgmt_ip_address: admin.mgmt_ip_address ?? '',
    mgmt_ip_subnet_mask: admin.mgmt_ip_subnet_mask ?? '',
    mgmt_ip_default_gateway: admin.mgmt_ip_default_gateway ?? '',
    mgmt_ip_dns1: admin.mgmt_ip_dns1 ?? '',
    mgmt_ip_dns2: admin.mgmt_ip_dns2 ?? '',
  })
  showTr069AdminModal.value = true
}

function closeTr069AdminModal() {
  showTr069AdminModal.value = false
  tr069AdminError.value = ''
}

async function saveTr069Admin() {
  const externalId = resolveConfiguredExternalId(selectedConfiguredOnu.value)
  if (!externalId || tr069AdminSaving.value) return

  tr069AdminSaving.value = true
  tr069AdminError.value = ''

  try {
    const res = await smartoltPortal.updateConfiguredOnuTr069Admin(externalId, { ...tr069AdminForm })
    const payload = res?.data ?? {}
    if (payload.success === false) {
      throw new Error(payload.message ?? 'SmartOLT rechazó la operación.')
    }
    goToast.success(payload.message ?? 'Administración TR069 actualizada en SmartOLT.')
    closeTr069AdminModal()
    await loadConfiguredOnuDetail({ refresh: true })
  } catch (e) {
    tr069AdminError.value = e.response?.data?.message ?? e.message ?? 'No se pudo actualizar la administración TR069.'
  } finally {
    tr069AdminSaving.value = false
  }
}

function onuSignalBarClass(tone) {
  return {
    good: 'sol-onu-signal-bars--good',
    online: 'sol-onu-signal-bars--good',
    success: 'sol-onu-signal-bars--good',
    warning: 'sol-onu-signal-bars--warning',
    critical: 'sol-onu-signal-bars--critical',
    danger: 'sol-onu-signal-bars--critical',
    offline: 'sol-onu-signal-bars--critical',
  }[tone] ?? 'sol-onu-signal-bars--good'
}

function isOnuStatusOnline(tone) {
  return tone === 'online' || tone === 'success' || tone === 'good'
}

function isOnuWanConnected(tone, value) {
  if (tone === 'success') return true
  const token = String(value ?? '').toLowerCase()
  return token.includes('connect') || token.includes('conect')
}

function formatPortStatusLabel(value) {
  if (value == null || value === '') return '—'
  const token = String(value).toLowerCase()
  if (['enabled', 'enable', 'up', 'active', 'activado', 'on'].some((item) => token.includes(item))) {
    return 'Activado'
  }
  if (['disabled', 'disable', 'down', 'inactive', 'desactivado', 'off', 'shutdown'].some((item) => token.includes(item))) {
    return 'Desactivado'
  }
  return value
}

function portStatusBadgeClass(value) {
  const label = formatPortStatusLabel(value)
  if (label === 'Activado') return 'sol-onu-port-badge sol-onu-port-badge--on'
  if (label === 'Desactivado') return 'sol-onu-port-badge sol-onu-port-badge--off'
  return 'sol-onu-port-badge sol-onu-port-badge--neutral'
}

function displayPortValue(value) {
  if (value == null || value === '') return '—'
  return value
}

function notifyPortConfigure(section, row) {
  if (section === 'puerto WiFi') {
    openWifiConfigModal(row)
    return
  }
  const port = row?.port || 'puerto'
  goToast.info(`La configuración avanzada de ${section} (${port}) se gestiona desde SmartOLT.`)
}

async function loadTr069LiveConfig() {
  const externalId = resolveConfiguredExternalId(selectedConfiguredOnu.value)
  if (!externalId) throw new Error('No se pudo identificar la ONU.')
  const res = await smartoltPortal.getConfiguredOnuTr069Config(externalId)
  return res.data?.data ?? null
}

function applyWifiLiveToForm(live, preferredPort = '') {
  const ports = live?.wifi_ports ?? []
  const wanted = String(preferredPort || '').trim()
  let row = ports.find((item) => String(item.port ?? '') === wanted)
  if (!row) {
    row = ports.find((item) => item.ssid) || ports[0] || {}
  }
  Object.assign(wifiConfigForm, {
    wifi_port: String(row.port ?? row.wifi_port ?? wanted ?? ''),
    ssid: String(row.ssid ?? ''),
    password: String(row.password ?? ''),
    authentication_mode: String(row.authentication ?? row.authentication_mode ?? 'WPA2'),
    vlan: String(row.vlan || '1'),
    dhcp: String(row.dhcp || 'From ONU'),
  })
  wifiConfigLive.value = row
}

function applyPppoeLiveToForm(live) {
  const pppoe = live?.pppoe ?? {}
  pppoeConfigLive.value = pppoe
  Object.assign(pppoeConfigForm, {
    username: String(pppoe.username ?? ''),
    password: String(pppoe.password ?? ''),
  })
}

async function openWifiConfigModal(row = {}) {
  if (!onuTr069Enabled.value) {
    goToast.error('Active TR069 en la ONU para cambiar el WiFi.')
    return
  }
  wifiConfigError.value = ''
  wifiConfigLive.value = null
  applyWifiLiveToForm({ wifi_ports: [row] }, row.port ?? row.wifi_port ?? '')
  showWifiConfigModal.value = true
  wifiConfigLoading.value = true
  try {
    const live = await loadTr069LiveConfig()
    applyWifiLiveToForm(live, row.port ?? row.wifi_port ?? wifiConfigForm.wifi_port)
    if (live?.wifi_ports?.length && onuDetail.value) {
      onuDetail.value = { ...onuDetail.value, wifi_ports: live.wifi_ports }
    }
  } catch (e) {
    wifiConfigError.value = configuredOnuActionErrorMessage(e)
  } finally {
    wifiConfigLoading.value = false
  }
}

function closeWifiConfigModal() {
  if (wifiConfigSaving.value || wifiConfigLoading.value) return
  showWifiConfigModal.value = false
  wifiConfigError.value = ''
  wifiConfigLive.value = null
}

async function saveWifiConfig() {
  const externalId = resolveConfiguredExternalId(selectedConfiguredOnu.value)
  if (!externalId || wifiConfigSaving.value) return
  if (!wifiConfigForm.wifi_port.trim()) {
    wifiConfigError.value = 'Indique el puerto WiFi.'
    return
  }
  if (!wifiConfigForm.ssid.trim()) {
    wifiConfigError.value = 'El SSID es obligatorio.'
    return
  }
  if (wifiConfigForm.password.length < 8) {
    wifiConfigError.value = 'La contraseña WiFi debe tener al menos 8 caracteres.'
    return
  }

  wifiConfigSaving.value = true
  wifiConfigError.value = ''
  try {
    const res = await smartoltPortal.updateConfiguredOnuWifi(externalId, { ...wifiConfigForm })
    const payload = res?.data ?? {}
    if (payload.success === false) {
      throw new Error(payload.message ?? 'SmartOLT rechazó el cambio de WiFi.')
    }
    goToast.success(payload.message ?? 'WiFi actualizado vía TR069.')
    showWifiConfigModal.value = false
    await loadConfiguredOnuDetail({ refresh: true })
  } catch (e) {
    wifiConfigError.value = configuredOnuActionErrorMessage(e)
  } finally {
    wifiConfigSaving.value = false
  }
}

async function openPppoeConfigModal() {
  if (!onuCanEditPppoe.value) {
    goToast.error('Active TR069 en la ONU para cambiar el PPPoE.')
    return
  }
  pppoeConfigError.value = ''
  pppoeConfigLive.value = null
  Object.assign(pppoeConfigForm, { username: '', password: '' })
  showPppoeConfigModal.value = true
  pppoeConfigLoading.value = true
  try {
    const live = await loadTr069LiveConfig()
    applyPppoeLiveToForm(live)
  } catch (e) {
    pppoeConfigError.value = configuredOnuActionErrorMessage(e)
  } finally {
    pppoeConfigLoading.value = false
  }
}

function closePppoeConfigModal() {
  if (pppoeConfigSaving.value || pppoeConfigLoading.value) return
  showPppoeConfigModal.value = false
  pppoeConfigError.value = ''
  pppoeConfigLive.value = null
}

async function savePppoeConfig() {
  const externalId = resolveConfiguredExternalId(selectedConfiguredOnu.value)
  if (!externalId || pppoeConfigSaving.value) return
  if (!pppoeConfigForm.username.trim()) {
    pppoeConfigError.value = 'El usuario PPPoE es obligatorio.'
    return
  }
  if (!pppoeConfigForm.password) {
    pppoeConfigError.value = 'La contraseña PPPoE es obligatoria.'
    return
  }

  pppoeConfigSaving.value = true
  pppoeConfigError.value = ''
  try {
    const res = await smartoltPortal.updateConfiguredOnuPppoe(externalId, { ...pppoeConfigForm })
    const payload = res?.data ?? {}
    if (payload.success === false) {
      throw new Error(payload.message ?? 'SmartOLT rechazó el cambio de PPPoE.')
    }
    goToast.success(payload.message ?? 'PPPoE actualizado vía TR069.')
    showPppoeConfigModal.value = false
    await loadConfiguredOnuDetail({ refresh: true })
  } catch (e) {
    pppoeConfigError.value = configuredOnuActionErrorMessage(e)
  } finally {
    pppoeConfigSaving.value = false
  }
}

function onuDetailToneClass(tone) {
  return {
    online: 'sol-onu-value--online',
    offline: 'sol-onu-value--offline',
    good: 'sol-onu-value--good',
    warning: 'sol-onu-value--warning',
    critical: 'sol-onu-value--critical',
    success: 'sol-onu-value--success',
    danger: 'sol-onu-value--danger',
  }[tone] ?? ''
}

function openRunningConfig() {
  if (!onuDetail.value?.full_status_info) return
  showRunningConfig.value = true
}

function closeRunningConfig() {
  showRunningConfig.value = false
}

function openPendingDetail(row) {
  pendingDetailModal.value = row
  resetAuthorizeFlow(row)
}

function closePendingDetail() {
  pendingDetailModal.value = null
  resetAuthorizeFlow()
}

function resetAuthorizeFlow(row = null) {
  showAuthorizeForm.value = false
  authorizeStep.value = 'form'
  authorizeError.value = ''
  authorizeSuccess.value = ''
  authorizeDiagnostics.value = null
  authorizeConfirmText.value = ''
  authorizationPresets.value = []
  presetsNotice.value = ''
  presetsSourceLabel.value = ''
  authorizeForm.authorization_preset_id = ''
  authorizeForm.name = row?.sn ? `ONU-${row.sn}` : ''
  authorizeForm.address_or_comment = ''
  authorizeForm.external_id = row?.sn ?? ''
}

async function openAuthorizeForm() {
  if (!pendingDetailModal.value || !canAuthorizePendingOnu.value) return
  showAuthorizeForm.value = true
  authorizeStep.value = 'form'
  authorizeError.value = ''
  authorizeSuccess.value = ''
  authorizeDiagnostics.value = null
  authorizeConfirmText.value = ''
  if (!authorizeForm.name && pendingDetailModal.value?.sn) {
    authorizeForm.name = `ONU-${pendingDetailModal.value.sn}`
  }
  if (!authorizeForm.external_id && pendingDetailModal.value?.sn) {
    authorizeForm.external_id = pendingDetailModal.value.sn
  }
  await loadAuthorizationPresets()
}

function goToAuthorizeConfirm() {
  if (!canSubmitAuthorizeForm.value) return
  authorizeStep.value = 'confirm'
  authorizeConfirmText.value = ''
  authorizeError.value = ''
}

function backToAuthorizeForm() {
  authorizeStep.value = 'form'
  authorizeConfirmText.value = ''
  authorizeError.value = ''
}

async function loadAuthorizationPresets() {
  presetsLoading.value = true
  presetsNotice.value = ''
  try {
    const res = await smartoltPortal.getAuthorizationPresets()
    const payload = res.data?.data ?? {}
    authorizationPresets.value = payload.items ?? []
    presetsNotice.value = payload.notice ?? ''
    presetsSourceLabel.value = payload.source_label ?? ''
    if (!authorizeForm.authorization_preset_id && filteredAuthorizationPresets.value.length === 1) {
      authorizeForm.authorization_preset_id = filteredAuthorizationPresets.value[0].id
    }
  } catch (e) {
    authorizeError.value = e.response?.data?.message ?? 'No se pudieron cargar los preajustes de autorización.'
  } finally {
    presetsLoading.value = false
  }
}

async function submitAuthorizeOnu() {
  if (!pendingDetailModal.value?.sn || !canConfirmAuthorize.value || authorizing.value) return
  authorizing.value = true
  authorizeError.value = ''
  authorizeSuccess.value = ''
  try {
    const res = await smartoltPortal.authorizePendingOnu(pendingDetailModal.value.sn, {
      authorization_preset_id: authorizeForm.authorization_preset_id,
      name: authorizeForm.name.trim(),
      address_or_comment: authorizeForm.address_or_comment.trim() || null,
      external_id: authorizeForm.external_id.trim() || null,
    })
    const payload = res.data ?? {}
    if (!payload.success) {
      authorizeDiagnostics.value = payload.data?.diagnostics ?? null
      authorizeError.value = payload.message ?? 'SmartOLT rechazó la autorización.'
      return
    }
    authorizeSuccess.value = payload.message ?? 'ONU autorizada correctamente en SmartOLT.'
    authorizeDiagnostics.value = payload.data?.diagnostics ?? null
    authorizeStep.value = 'result'
    await loadPendingOnus({ force: true })
  } catch (e) {
    const payload = e.response?.data ?? {}
    authorizeDiagnostics.value = payload.data?.diagnostics ?? null
    authorizeError.value = payload.message ?? e.response?.data?.message ?? 'No se pudo autorizar la ONU.'
  } finally {
    authorizing.value = false
  }
}

function displayValue(value) {
  if (value == null || value === '') return '—'
  return value
}

function formatPendingRaw(raw) {
  if (!raw || typeof raw !== 'object') return '—'
  return Object.entries(raw)
    .map(([key, value]) => `${key}: ${typeof value === 'object' ? JSON.stringify(value) : value}`)
    .join('\n')
}

const pendingTechnicalFields = computed(() => {
  const row = pendingDetailModal.value
  if (!row) return []
  return [
    { label: 'ID interno', value: row.id },
    { label: 'Tipo ONU', value: row.onu_type },
    { label: 'ID tipo ONU', value: row.onu_type_id },
    { label: 'External ID', value: row.external_id },
    { label: 'Deshabilitada', value: row.is_disabled == null ? null : (row.is_disabled ? 'Sí' : 'No') },
    { label: 'Estado crudo', value: row.raw_status },
  ].filter((field) => field.value != null && field.value !== '')
})

function goToSettings() {
  router.push('/configuracion/smartolt')
}


watch(
  () => [
    filters.search,
    filters.olt,
    filters.board,
    filters.port,
    filters.zone,
    filters.onu_type,
    filters.status,
    filters.signal,
    filters.quickView,
    configuredPageSize.value,
  ],
  () => {
    resetConfiguredPage()
  },
)

watch(configuredTotalPages, (totalPages) => {
  if (configuredPage.value > totalPages) configuredPage.value = totalPages
})

watch(onuTrafficGraphPeriod, () => {
  if (activeTab.value === 'onu' && selectedConfiguredOnu.value && onuDetail.value) {
    loadConfiguredOnuTrafficGraph()
  }
})
watch(onuSignalGraphPeriod, () => {
  if (activeTab.value === 'onu' && selectedConfiguredOnu.value && onuDetail.value) {
    loadConfiguredOnuSignalGraph()
  }
})
watch(activeTab, (tab) => {
  if (tab === 'onu' && selectedConfiguredOnu.value && onuDetail.value && !onuDetailLoading.value) {
    loadConfiguredOnuGraphs()
  }
})

watch(activeTab, (tab) => {
  if (tab === 'no_configuradas') {
    if (!pendingRefreshing.value && !pendingLoading.value) {
      loadPendingOnus({ force: true, silent: pendingLoaded.value })
    }
    startPendingPoll()
    return
  }
  stopPendingPoll()
})

onMounted(async () => {
  await loadAll()
  await loadPendingOnus({ force: true, silent: true })
})

onUnmounted(() => {
  stopPendingPoll()
})
</script>

<template>
  <div class="page-content sol-panel" data-module="app">
    <ModuleHeader
      eyebrow="Gestión de Red"
      title="SmartOLT"
      :subtitle="buildStamp
        ? `Panel operativo de OLTs y ONUs. Build ${buildStamp}`
        : 'Panel operativo de OLTs y ONUs. Los datos se consultan bajo demanda y se cachean temporalmente.'"
    >
      <template #actions>
        <button
          type="button"
          class="btn-secondary !text-xs"
          :disabled="refreshing || loading || !canRefreshNow"
          @click="refreshData"
        >
          {{ refreshButtonLabel }}
        </button>
      </template>
    </ModuleHeader>

    <p v-if="loading" class="text-sm text-gray-500 mb-4">Cargando panel SmartOLT…</p>
    <p v-if="error" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-xl px-3 py-2 mb-4">{{ error }}</p>
    <p
      v-if="info && !infoIsWarning"
      class="text-sm rounded-xl px-3 py-2 mb-4 border text-green-700 bg-green-50 border-green-100"
    >
      {{ info }}
    </p>
    <p
      v-if="info && infoIsWarning"
      class="text-sm rounded-xl px-3 py-2 mb-4 border text-amber-800 bg-amber-50 border-amber-100"
    >
      {{ info }}
    </p>

    <div class="sol-dashboard mb-4">
      <nav class="sol-tabs" aria-label="Secciones SmartOLT">
        <button
          v-for="tab in visibleTabs"
          :key="tab.id"
          type="button"
          class="sol-tabs__btn"
          :class="{ 'sol-tabs__btn--active': activeTab === tab.id }"
          @click="selectTab(tab.id)"
        >
          {{ tab.label }}
        </button>
      </nav>

      <div v-if="activeTab === 'resumen'" class="sol-cards">
        <article
          v-for="card in summaryCards"
          :key="card.key"
          class="sol-card sol-card--clickable"
          :class="`sol-card--${card.tone}`"
          role="button"
          tabindex="0"
          :title="`Ver ${card.title.toLowerCase()}`"
          @click="applySummaryCard(card)"
          @keydown.enter.prevent="applySummaryCard(card)"
        >
          <div class="sol-card__body">
            <div class="sol-card__content">
              <p class="sol-card__value">{{ card.value }}</p>
              <p class="sol-card__title">{{ card.title }}</p>
            </div>
            <div class="sol-card__icon" aria-hidden="true">
              <svg v-if="card.icon === 'wand'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="M15 4l5 5M9.5 10.5L3 17v4h4l6.5-6.5M14 6l4 4" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M5 3l2 2M3 5l2 2M7 3l1 1" stroke-linecap="round" />
              </svg>
              <svg v-else-if="card.icon === 'server'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <rect x="3" y="4" width="18" height="5" rx="1.5" />
                <rect x="3" y="10" width="18" height="5" rx="1.5" />
                <rect x="3" y="16" width="18" height="5" rx="1.5" />
                <circle cx="7" cy="6.5" r="0.8" fill="currentColor" stroke="none" />
                <circle cx="7" cy="12.5" r="0.8" fill="currentColor" stroke="none" />
                <circle cx="7" cy="18.5" r="0.8" fill="currentColor" stroke="none" />
              </svg>
              <svg v-else-if="card.icon === 'offline'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <circle cx="12" cy="12" r="8.5" />
                <path d="M8 8l8 8" stroke-linecap="round" />
              </svg>
              <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <circle cx="12" cy="12" r="8.5" />
                <path d="M12 8v5" stroke-linecap="round" />
                <circle cx="12" cy="16.2" r="0.9" fill="currentColor" stroke="none" />
              </svg>
            </div>
          </div>
          <p v-if="card.footer" class="sol-card__footer">{{ card.footer }}</p>
        </article>
      </div>

      <div v-if="activeTab === 'resumen'" class="sol-dashboard__body sol-resumen-tab">
      <details class="sol-tech-accordion">
        <summary class="sol-tech-accordion__summary">Ver diagnóstico técnico</summary>
        <div class="sol-tech-accordion__body">
          <h3 class="text-sm font-semibold text-gray-900 mb-3">Resumen operativo</h3>
          <div class="grid md:grid-cols-2 gap-3 text-sm">
            <div class="sol-stat-row"><span>ONUs configuradas</span><strong>{{ summary?.total_configured ?? configured.total ?? 0 }}</strong></div>
            <div class="sol-stat-row"><span>En línea (con lectura óptica)</span><strong>{{ summary?.online ?? 0 }}</strong></div>
            <div class="sol-stat-row"><span>Online sin lectura</span><strong>{{ summary?.online_without_reading ?? 0 }}</strong></div>
            <div class="sol-stat-row"><span>Total desconectado</span><strong>{{ summary?.offline ?? 0 }}</strong></div>
            <div class="sol-stat-row"><span>PwrFail / LoS / N/A</span><strong>{{ summary?.pwr_fail ?? 0 }} / {{ summary?.los ?? 0 }} / {{ summary?.na ?? 0 }}</strong></div>
            <div class="sol-stat-row"><span>Esperando autorización</span><strong>{{ summary?.waiting_authorization ?? unauthorized.total ?? 0 }}</strong></div>
            <div class="sol-stat-row"><span>Señal warning</span><strong>{{ summary?.warning_signal ?? 0 }}</strong></div>
            <div class="sol-stat-row"><span>Señal critical</span><strong>{{ summary?.critical_signal ?? 0 }}</strong></div>
          </div>
          <p v-if="cacheMeta?.last_successful_update || configured.cached_at" class="text-xs text-gray-400 mt-3">
            Última actualización correcta: {{ formatCachedAt(cacheMeta?.last_successful_update ?? configured.cached_at) }}
            · Fuente: {{ dataSourceLabel }}
          </p>

          <div v-if="summary?.diagnostics" class="mt-4 border-t border-gray-100 pt-4">
            <h4 class="text-sm font-semibold text-gray-900 mb-2">Diagnóstico de cálculo</h4>
            <div class="grid md:grid-cols-2 gap-2 text-xs text-gray-600 mb-3">
              <p><span class="font-medium text-gray-800">Registros recibidos:</span> {{ summary.diagnostics.total_records }}</p>
              <p><span class="font-medium text-gray-800">Campo de estado:</span> {{ summary.diagnostics.status_field_used }}</p>
              <p class="md:col-span-2">
                <span class="font-medium text-gray-800">Campos de señal:</span>
                {{ (summary.diagnostics.signal_fields_used || []).join(', ') }}
              </p>
            </div>

            <p class="text-xs font-medium text-gray-800 mb-1">Valores únicos en estado SmartOLT</p>
            <div class="flex flex-wrap gap-2 mb-3">
              <span
                v-for="(count, value) in summary.diagnostics.unique_status_values"
                :key="value"
                class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-1 text-[11px] text-gray-700"
              >
                {{ value }}: {{ count }}
              </span>
            </div>

            <p class="text-xs font-medium text-gray-800 mb-1">Reglas aplicadas</p>
            <ul class="text-xs text-gray-600 list-disc pl-4 mb-3 space-y-1">
              <li v-for="(rule, key) in summary.diagnostics.calculation_rules" :key="key">
                <span class="font-medium text-gray-700">{{ key }}</span>: {{ rule }}
              </li>
            </ul>

            <p class="text-xs font-medium text-gray-800 mb-1">Ejemplos (5 ONUs)</p>
            <div class="overflow-x-auto">
              <table class="sol-table">
                <thead>
                  <tr>
                    <th>SN</th>
                    <th>OLT</th>
                    <th>status</th>
                    <th>signal_1310</th>
                    <th>signal</th>
                    <th>Categoría</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, idx) in summary.diagnostics.sample_onus" :key="idx">
                    <td class="font-mono text-xs">{{ row.sn || '—' }}</td>
                    <td>{{ row.olt || '—' }}</td>
                    <td>{{ row.status ?? '—' }}</td>
                    <td>{{ row.signal_1310 ?? '—' }}</td>
                    <td>{{ row.signal ?? '—' }}</td>
                    <td>{{ row.category || '—' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </details>
      </div>

      <div v-else-if="activeTab === 'configuradas'" class="sol-dashboard__body sol-list-panel">
      <div class="sol-list-toolbar">
        <div>
          <h3 class="sol-list-toolbar__title">ONUs configuradas</h3>
          <p v-if="filters.quickView" class="sol-list-toolbar__hint">
            Vista filtrada.
            <button type="button" class="sol-link-btn" @click="clearConfiguredQuickView">Quitar filtro</button>
          </p>
        </div>
        <div class="sol-list-toolbar__controls">
          <label class="sol-toolbar-field">
            <span class="sol-toolbar-field__label">Filtro:</span>
            <select v-model="filters.quickView" class="sol-toolbar-input">
              <option
                v-for="option in configuredQuickViewOptions"
                :key="option.value || 'all'"
                :value="option.value"
              >
                {{ option.label }}
              </option>
            </select>
          </label>
          <label class="sol-toolbar-field">
            <select v-model.number="configuredPageSize" class="sol-toolbar-input">
              <option
                v-for="option in configuredPageSizeOptions"
                :key="option.value"
                :value="option.value"
              >
                {{ option.label }}
              </option>
            </select>
          </label>
          <input
            v-model="filters.search"
            type="search"
            class="sol-toolbar-input sol-toolbar-input--search"
            placeholder="Buscar SN, nombre, cliente, OLT…"
          >
        </div>
      </div>

      <div class="sol-filters sol-filters--onus mb-3">
        <select v-model="filters.olt" class="sol-toolbar-input"><option value="">OLT</option><option v-for="v in filterOptions.olt" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.board" class="sol-toolbar-input"><option value="">Board</option><option v-for="v in filterOptions.board" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.port" class="sol-toolbar-input"><option value="">Puerto</option><option v-for="v in filterOptions.port" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.zone" class="sol-toolbar-input"><option value="">Zona</option><option v-for="v in filterOptions.zone" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.onu_type" class="sol-toolbar-input"><option value="">Tipo ONU</option><option v-for="v in filterOptions.onu_type" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.status" class="sol-toolbar-input"><option value="">Estado</option><option v-for="v in filterOptions.status" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.signal" class="sol-toolbar-input">
          <option value="">Señal</option>
          <option value="low">Baja (≤ -25 dBm)</option>
          <option value="critical">Crítica (≤ -27 dBm)</option>
        </select>
      </div>

      <div class="sol-list-meta">
        <p class="sol-list-meta__count">Mostrando {{ configuredListCountLabel }} ONUs configuradas</p>
        <div v-if="configuredPageSize !== 0 && configuredTotalPages > 1" class="sol-pagination">
          <button
            type="button"
            class="sol-pagination__btn"
            :disabled="configuredPage <= 1"
            @click="goConfiguredPage(configuredPage - 1)"
          >
            Anterior
          </button>
          <span class="sol-pagination__label">Pág. {{ configuredPage }} / {{ configuredTotalPages }}</span>
          <button
            type="button"
            class="sol-pagination__btn"
            :disabled="configuredPage >= configuredTotalPages"
            @click="goConfiguredPage(configuredPage + 1)"
          >
            Siguiente
          </button>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="sol-table sol-table--onus">
          <thead>
            <tr>
              <th>Cliente</th>
              <th>SN / MAC</th>
              <th>OLT</th>
              <th>ONU</th>
              <th>Señal</th>
              <th>VLAN</th>
              <th>Tipo</th>
              <th>Zona</th>
              <th>Estado</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in paginatedConfigured"
              :key="row.id ?? row.sn"
              class="sol-table__row--clickable"
              @click="openConfiguredOnu(row)"
            >
              <td class="sol-table__client">
                <span class="sol-table__client-inner">
                  <span
                    class="sol-onu-icon sol-onu-icon--inline"
                    :class="`sol-onu-icon--${configuredOnuIconKind(row)}`"
                    :title="configuredOnuIconTitle(row)"
                  >
                    <svg v-if="configuredOnuIconKind(row) === 'online'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                      <circle cx="12" cy="12" r="9" />
                      <path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" stroke-linecap="round" />
                    </svg>
                    <svg v-else-if="configuredOnuIconKind(row) === 'power'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                      <path d="M12 3v9" stroke-linecap="round" />
                      <path d="M8.5 8.5A5 5 0 0 0 12 17a5 5 0 0 0 3.5-8.5" stroke-linecap="round" />
                    </svg>
                    <svg v-else-if="configuredOnuIconKind(row) === 'los'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                      <path d="M4 7h16M7 7l2 14h6l2-14" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                      <circle cx="12" cy="12" r="9" />
                      <path d="M8 8l8 8" stroke-linecap="round" />
                    </svg>
                  </span>
                  <span>{{ row.customer_name || row.onu_name || '—' }}</span>
                </span>
              </td>
              <td class="font-mono">{{ row.sn || '—' }}</td>
              <td>{{ row.olt || '—' }}</td>
              <td class="font-mono">{{ configuredOnuPonLabel(row) }}</td>
              <td>
                <span class="sol-signal-cell" :class="`sol-signal-cell--${configuredOnuSignalMeta(row).level}`">
                  <span v-if="configuredOnuSignalMeta(row).bars" class="sol-signal-bars" aria-hidden="true">
                    <i
                      v-for="bar in 4"
                      :key="bar"
                      class="sol-signal-bars__bar"
                      :class="{ 'sol-signal-bars__bar--on': bar <= configuredOnuSignalMeta(row).bars }"
                    />
                  </span>
                  <span class="sol-signal-cell__label">{{ configuredOnuSignalMeta(row).label }}</span>
                </span>
              </td>
              <td>{{ row.vlan || '—' }}</td>
              <td>{{ row.onu_type || '—' }}</td>
              <td>{{ row.zone || '—' }}</td>
              <td><span :class="statusBadgeClass(row.status)">{{ row.status || '—' }}</span></td>
              <td>
                <button
                  type="button"
                  class="btn-secondary sol-table__action"
                  @click.stop="openConfiguredOnu(row)"
                >
                  Ver
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      </div>

      <div v-else-if="activeTab === 'onu'" class="sol-dashboard__body sol-onu-panel">
        <p v-if="onuDetailFilling" class="sol-onu-smartolt__meta sol-onu-smartolt__meta--filling">
          <span class="sol-onu-panel__spinner sol-onu-panel__spinner--inline" aria-hidden="true" />
          Consultando SmartOLT… rellenando datos
        </p>
        <p v-else-if="onuDetail?.loaded_at" class="sol-onu-smartolt__meta">
          Última consulta: {{ formatCachedAt(onuDetail.loaded_at) || onuDetail.loaded_at }}
          <span v-if="onuDetail.live"> · Estado en vivo</span>
        </p>

        <p
          v-if="onuDetail?.sync?.message"
          class="text-sm rounded-xl px-3 py-2 mb-3 border"
          :class="onuDetail.sync.severity === 'info'
            ? 'text-slate-700 bg-slate-50 border-slate-200'
            : 'text-amber-800 bg-amber-50 border-amber-100'"
        >
          {{ onuDetail.sync.message }}
        </p>
        <p v-if="onuDetail?.notice" class="text-sm rounded-xl px-3 py-2 mb-3 border text-amber-800 bg-amber-50 border-amber-100">
          {{ onuDetail.notice }}
        </p>
        <p v-if="onuDetailError" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-xl px-3 py-2 mb-3">
          {{ onuDetailError }}
        </p>

        <div v-if="onuDetailLoading && !onuDetail" class="sol-onu-panel__loading">
          <span class="sol-onu-panel__spinner" aria-hidden="true" />
          <p>Consultando SmartOLT…</p>
        </div>

        <div v-else-if="onuDetail" class="sol-onu-smartolt" :class="{ 'sol-onu-smartolt--filling': onuDetailFilling }">
          <div class="sol-onu-smartolt__card">
            <div class="sol-onu-smartolt__grid">
              <table class="sol-onu-smartolt__table">
                <tbody>
                  <tr v-for="field in visibleOnuDetailLeftFields" :key="field.key">
                    <th scope="row">{{ field.label }}</th>
                    <td :class="{ 'font-mono': field.key === 'sn' || field.key === 'onu_external_id' }">
                      <a
                        v-if="isOnuDetailLinkField(field.key, onuDetail.left?.[field.key])"
                        href="#"
                        class="sol-onu-smartolt__link"
                        @click.prevent="openOnuDetailField(field.key)"
                      >
                        {{ formatOnuDetailValue(field.key, onuDetail.left?.[field.key]) }}
                      </a>
                      <template v-else>
                        {{ formatOnuDetailValue(field.key, onuDetail.left?.[field.key]) }}
                      </template>
                    </td>
                  </tr>
                </tbody>
              </table>

              <div class="sol-onu-smartolt__right">
                <div class="sol-onu-smartolt__device" aria-hidden="true">
                  <svg class="sol-onu-smartolt__device-svg" viewBox="0 0 320 150" role="img">
                    <rect x="24" y="28" width="272" height="94" rx="8" fill="#f8fafc" stroke="#cbd5e1" stroke-width="2" />
                    <rect x="42" y="48" width="34" height="22" rx="3" fill="#facc15" stroke="#ca8a04" />
                    <rect x="84" y="48" width="34" height="22" rx="3" fill="#facc15" stroke="#ca8a04" />
                    <rect x="126" y="48" width="34" height="22" rx="3" fill="#facc15" stroke="#ca8a04" />
                    <rect x="168" y="48" width="34" height="22" rx="3" fill="#facc15" stroke="#ca8a04" />
                    <circle cx="232" cy="59" r="10" fill="#e2e8f0" stroke="#94a3b8" />
                    <circle cx="258" cy="59" r="10" fill="#38bdf8" stroke="#0284c7" />
                    <text x="160" y="118" text-anchor="middle" fill="#64748b" font-size="12" font-family="Arial, sans-serif">
                      {{ onuDetail.device?.onu_type_name || onuDetail.left?.onu_type || 'ONU' }}
                    </text>
                  </svg>
                </div>

                <table class="sol-onu-smartolt__table">
                  <tbody>
                    <tr v-for="field in visibleOnuDetailRightFields" :key="field.key">
                      <th scope="row">{{ field.label }}</th>
                      <td>
                        <template v-if="field.key === 'status'">
                          <span
                            class="sol-onu-smartolt__status"
                            :class="onuDetailToneClass(onuDetail.right?.[field.toneKey])"
                          >
                            <svg
                              v-if="isOnuStatusOnline(onuDetail.right?.status_tone)"
                              class="sol-onu-smartolt__status-icon"
                              viewBox="0 0 20 20"
                              fill="currentColor"
                              aria-hidden="true"
                            >
                              <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                            </svg>
                            {{ formatOnuDetailValue(field.key, onuDetail.right?.[field.key]) }}
                          </span>
                        </template>

                        <template v-else-if="field.key === 'rx_signal'">
                          <span
                            class="sol-onu-smartolt__signal"
                            :class="onuDetailToneClass(onuDetail.right?.[field.toneKey])"
                          >
                            {{ formatOnuDetailValue(field.key, onuDetail.right?.[field.key]) }}
                            <span
                              class="sol-onu-signal-bars sol-onu-signal-bars--inline"
                              :class="onuSignalBarClass(onuDetail.right?.rx_tone)"
                              aria-hidden="true"
                            >
                              <i
                                v-for="bar in 4"
                                :key="`onu-rx-${bar}`"
                                class="sol-onu-signal-bars__bar"
                                :class="{ 'sol-onu-signal-bars__bar--on': bar <= (onuDetail.right?.rx_tone === 'warning' ? 2 : onuDetail.right?.rx_tone === 'critical' ? 1 : 4) }"
                              />
                            </span>
                          </span>
                        </template>

                        <template v-else-if="field.key === 'wan_status'">
                          <div class="sol-onu-smartolt__wan">
                            <span
                              v-if="isOnuWanConnected(onuDetail.right?.wan_status_tone, onuDetail.right?.wan_status)"
                              class="sol-onu-smartolt__badge sol-onu-smartolt__badge--success"
                            >
                              {{ formatOnuDetailValue(field.key, onuDetail.right?.[field.key]) }}
                            </span>
                            <span v-else class="sol-onu-smartolt__wan-empty">
                              {{ formatOnuDetailValue(field.key, onuDetail.right?.[field.key]) }}
                            </span>
                            <button
                              type="button"
                              class="sol-onu-smartolt__wan-refresh"
                              :disabled="onuDetailLoading || onuDetailRefreshing"
                              @click="loadConfiguredOnuDetail({ refresh: true })"
                            >
                              <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M15.312 11.424a5.5 5.5 0 0 1-9.201 2.466l-.312-.311h2.433a.75.75 0 0 0 0-1.5H3.5a.75.75 0 0 0-.75.75v4.242a.75.75 0 0 0 1.5 0v-2.43l.31.31a7 7 0 0 0 11.712-3.138.75.75 0 0 0-1.449-.39Zm-2.866-6.32a.75.75 0 0 0-1.061 0l-4.5 4.5a.75.75 0 0 0 1.06 1.06l3.22-3.22V13.5a.75.75 0 0 0 1.5 0v-4.69l3.22 3.22a.75.75 0 1 0 1.06-1.06l-4.5-4.5Z" clip-rule="evenodd" />
                              </svg>
                              {{ onuDetailRefreshing ? 'Actualizando…' : 'Actualizar' }}
                            </button>
                          </div>
                        </template>

                        <a
                          v-else-if="isOnuDetailLinkField(field.key, onuDetail.right?.[field.key])"
                          href="#"
                          class="sol-onu-smartolt__link"
                          @click.prevent="openOnuDetailField(field.key)"
                        >
                          {{ formatOnuDetailValue(field.key, onuDetail.right?.[field.key]) }}
                        </a>

                        <span
                          v-else
                          :class="field.toneKey ? onuDetailToneClass(onuDetail.right?.[field.toneKey]) : ''"
                        >
                          {{ formatOnuDetailValue(field.key, onuDetail.right?.[field.key]) }}
                        </span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="sol-onu-smartolt__actions">
            <button
              type="button"
              class="sol-onu-smartolt__action-btn"
              :disabled="onuDetailLoading || onuDetailRefreshing"
              @click="loadConfiguredOnuDetail({ refresh: true })"
            >
              {{ onuDetailRefreshing ? 'Consultando…' : 'Obtener estado' }}
            </button>
            <button
              type="button"
              class="sol-onu-smartolt__action-btn"
              :disabled="!onuDetail?.full_status_info"
              @click="openRunningConfig"
            >
              Ver running-config
            </button>
          </div>
        </div>

        <div v-if="onuDetail" class="sol-onu-phase2">
          <div class="sol-onu-smartolt__graphs">
            <section class="sol-onu-smartolt__graph-card">
              <div class="sol-onu-smartolt__graph-head">
                <h4 class="sol-onu-smartolt__graph-title">Tráfico</h4>
                <select v-model="onuTrafficGraphPeriod" class="sol-onu-smartolt__graph-period">
                  <option value="hourly">Hora</option>
                  <option value="daily">Día</option>
                  <option value="weekly">Semana</option>
                  <option value="monthly">Mes</option>
                  <option value="yearly">Año</option>
                </select>
              </div>
              <div v-if="onuTrafficGraphLoading" class="sol-onu-graphs__loading">
                <span class="sol-onu-panel__spinner" aria-hidden="true" />
                <p>Cargando tráfico…</p>
              </div>
              <p v-else-if="onuTrafficGraphError" class="sol-onu-smartolt__graph-error">{{ onuTrafficGraphError }}</p>
              <div v-else-if="onuTrafficGraph?.data_url" class="sol-onu-graphs__canvas">
                <img
                  :src="onuTrafficGraph.data_url"
                  alt="Gráfico de tráfico ONU"
                  class="sol-onu-graphs__image"
                >
              </div>
              <p v-else class="sol-onu-smartolt__graph-empty">Sin gráfico de tráfico.</p>
            </section>
            <section class="sol-onu-smartolt__graph-card">
              <div class="sol-onu-smartolt__graph-head">
                <h4 class="sol-onu-smartolt__graph-title">Señal</h4>
                <select v-model="onuSignalGraphPeriod" class="sol-onu-smartolt__graph-period">
                  <option value="hourly">Hora</option>
                  <option value="daily">Día</option>
                  <option value="weekly">Semana</option>
                  <option value="monthly">Mes</option>
                  <option value="yearly">Año</option>
                </select>
              </div>
              <div v-if="onuSignalGraphLoading" class="sol-onu-graphs__loading">
                <span class="sol-onu-panel__spinner" aria-hidden="true" />
                <p>Cargando señal…</p>
              </div>
              <p v-else-if="onuSignalGraphError" class="sol-onu-smartolt__graph-error">{{ onuSignalGraphError }}</p>
              <div v-else-if="onuSignalGraph?.data_url" class="sol-onu-graphs__canvas">
                <img
                  :src="onuSignalGraph.data_url"
                  alt="Gráfico de señal ONU"
                  class="sol-onu-graphs__image"
                >
              </div>
              <p v-else class="sol-onu-smartolt__graph-empty">Sin gráfico de señal.</p>
            </section>
          </div>

          <div class="sol-onu-tables">
            <section class="sol-onu-table-section">
              <h4 class="sol-onu-table-section__title">Perfiles de velocidad</h4>
              <div v-if="onuHasSpeedProfileRows" class="overflow-x-auto">
                <table class="sol-onu-port-table">
                  <thead>
                    <tr>
                      <th>Service port</th>
                      <th>VLAN</th>
                      <th>Modo VLAN</th>
                      <th>Subida</th>
                      <th>Bajada</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in onuDetail.speed_profile_rows" :key="`speed-${idx}`">
                      <td class="font-mono">{{ row.service_port || '—' }}</td>
                      <td>{{ row.vlan || '—' }}</td>
                      <td>{{ row.vlan_mode || '—' }}</td>
                      <td>{{ row.upload || '—' }}</td>
                      <td>{{ row.download || '—' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <div v-else class="sol-onu-speed-profiles">
                <div class="sol-onu-speed-profiles__item">
                  <span>Subida</span>
                  <strong>{{ formatOnuDetailValue('upload', onuDetail.speed_profiles?.upload) }}</strong>
                </div>
                <div class="sol-onu-speed-profiles__item">
                  <span>Bajada</span>
                  <strong>{{ formatOnuDetailValue('download', onuDetail.speed_profiles?.download) }}</strong>
                </div>
              </div>
            </section>

            <section v-if="onuHasServicePorts" class="sol-onu-table-section">
              <h4 class="sol-onu-table-section__title">Service ports</h4>
              <div class="overflow-x-auto">
                <table class="sol-table sol-table--compact">
                  <thead>
                    <tr>
                      <th>Port</th>
                      <th>VLAN</th>
                      <th>CVLAN</th>
                      <th>SVLAN</th>
                      <th>Modo tag</th>
                      <th>Subida</th>
                      <th>Bajada</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in onuDetail.service_ports" :key="`sp-${idx}`">
                      <td>{{ row.service_port || '—' }}</td>
                      <td>{{ row.vlan || '—' }}</td>
                      <td>{{ row.cvlan || '—' }}</td>
                      <td>{{ row.svlan || '—' }}</td>
                      <td>{{ row.tag_transform_mode || '—' }}</td>
                      <td>{{ row.upload_speed || '—' }}</td>
                      <td>{{ row.download_speed || '—' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>

            <section class="sol-onu-table-section">
              <h4 class="sol-onu-table-section__title">Puertos Ethernet</h4>
              <div class="overflow-x-auto">
                <table class="sol-onu-port-table">
                  <thead>
                    <tr>
                      <th>Puerto</th>
                      <th>Estado</th>
                      <th>Modo</th>
                      <th>DHCP</th>
                      <th>VLAN</th>
                      <th>VLANs permitidas</th>
                      <th class="sol-onu-port-table__actions-col">Acciones</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in onuDetail.ethernet_ports" :key="`eth-${idx}`">
                      <td class="font-mono">{{ displayPortValue(row.port) }}</td>
                      <td>
                        <span :class="portStatusBadgeClass(row.status || row.admin_state || row.oper_state)">
                          {{ formatPortStatusLabel(row.status || row.admin_state || row.oper_state) }}
                        </span>
                      </td>
                      <td>{{ displayPortValue(row.mode) }}</td>
                      <td>{{ displayPortValue(row.dhcp) }}</td>
                      <td>{{ displayPortValue(row.vlan) }}</td>
                      <td>{{ displayPortValue(row.allowed_vlans) }}</td>
                      <td class="sol-onu-port-table__actions-col">
                        <button
                          type="button"
                          class="sol-onu-port-config-btn"
                          @click="notifyPortConfigure('puerto Ethernet', row)"
                        >
                          <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M7.84 1.804A1 1 0 0 1 8.82 1h2.36a1 1 0 0 1 .98.804l.331 1.652a6.993 6.993 0 0 1 1.929 1.115l1.598-.54a1 1 0 0 1 1.186.447l1.18 2.043a1 1 0 0 1-.033 1.067l-1.2 1.653a7.002 7.002 0 0 1 0 2.474l1.2 1.653a1 1 0 0 1 .033 1.067l-1.18 2.043a1 1 0 0 1-1.186.447l-1.598-.54a6.993 6.993 0 0 1-1.929 1.115l-.331 1.652a1 1 0 0 1-.98.804H8.82a1 1 0 0 1-.98-.804l-.331-1.652a6.993 6.993 0 0 1-1.929-1.115l-1.598.54a1 1 0 0 1-1.186-.447l-1.18-2.043a1 1 0 0 1 .033-1.067l1.2-1.653a7.002 7.002 0 0 1 0-2.474l-1.2-1.653a1 1 0 0 1-.033-1.067l1.18-2.043a1 1 0 0 1 1.186-.447l1.598.54a6.993 6.993 0 0 1 1.929-1.115l.331-1.652ZM10 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" clip-rule="evenodd" />
                          </svg>
                          Configurar
                        </button>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>

            <section class="sol-onu-table-section">
              <div class="sol-onu-table-section__head">
                <h4 class="sol-onu-table-section__title">PPPoE (TR069)</h4>
                <button
                  v-if="onuCanEditPppoe"
                  type="button"
                  class="sol-onu-port-config-btn"
                  :disabled="onuDetailFilling"
                  @click="openPppoeConfigModal"
                >
                  Configurar PPPoE
                </button>
              </div>
              <p class="sol-onu-table-section__hint">
                Modo WAN actual: <strong>{{ formatOnuDetailValue('wan_mode', onuDetail.right?.wan_mode) }}</strong>
                · Estado: <strong>{{ formatOnuDetailValue('wan_status', onuDetail.right?.wan_status) }}</strong>
              </p>
            </section>

            <section class="sol-onu-table-section">
              <div class="sol-onu-table-section__head">
                <h4 class="sol-onu-table-section__title">WiFi (TR069)</h4>
              </div>
              <div class="overflow-x-auto">
                <table class="sol-onu-port-table">
                  <thead>
                    <tr>
                      <th>Puerto</th>
                      <th>Estado</th>
                      <th>Modo</th>
                      <th>DHCP</th>
                      <th>VLAN</th>
                      <th>SSID</th>
                      <th>Autenticación</th>
                      <th>Contraseña</th>
                      <th class="sol-onu-port-table__actions-col">Acciones</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in (onuDetail.wifi_ports || [])" :key="`wifi-${idx}`">
                      <td class="font-mono">{{ displayPortValue(row.port) }}</td>
                      <td>
                        <span :class="portStatusBadgeClass(row.status || row.admin_state)">
                          {{ formatPortStatusLabel(row.status || row.admin_state) }}
                        </span>
                      </td>
                      <td>{{ displayPortValue(row.mode) }}</td>
                      <td>{{ displayPortValue(row.dhcp) }}</td>
                      <td>{{ displayPortValue(row.vlan) }}</td>
                      <td>{{ displayPortValue(row.ssid) }}</td>
                      <td>{{ displayPortValue(row.authentication) }}</td>
                      <td>{{ displayPortValue(row.password) }}</td>
                      <td class="sol-onu-port-table__actions-col">
                        <button
                          type="button"
                          class="sol-onu-port-config-btn"
                          @click="openWifiConfigModal(row)"
                        >
                          Configurar
                        </button>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <p v-if="onuDetail.wifi_ports_inferred" class="sol-onu-table-section__hint">
                SmartOLT no devolvió SSIDs de este router. Se muestran los puertos WiFi del modelo para que pueda configurarlos por TR069.
              </p>
              <p v-else-if="!(onuDetail.wifi_ports || []).length" class="sol-onu-table-section__hint">
                {{ onuDetailFilling ? 'Sin información' : 'No se listaron puertos WiFi. Pulse «Obtener estado» si TR069 está activo.' }}
              </p>
            </section>

            <section v-if="onuHasVoipPorts" class="sol-onu-table-section">
              <h4 class="sol-onu-table-section__title">VoIP</h4>
              <div class="overflow-x-auto">
                <table class="sol-onu-port-table">
                  <thead>
                    <tr>
                      <th>Puerto</th>
                      <th>Estado</th>
                      <th>Modo</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(row, idx) in onuDetail.voip_ports" :key="`voip-${idx}`">
                      <td class="font-mono">{{ displayPortValue(row.port) }}</td>
                      <td>
                        <span :class="portStatusBadgeClass(row.status || row.admin_state)">
                          {{ formatPortStatusLabel(row.status || row.admin_state) }}
                        </span>
                      </td>
                      <td>{{ displayPortValue(row.mode) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>
          </div>

          <div class="sol-onu-ops">
            <div class="sol-onu-ops__buttons">
              <button
                type="button"
                class="sol-onu-op-btn sol-onu-op-btn--warning"
                :disabled="!!onuActionBusy"
                @click="runConfiguredOnuAction('reboot')"
              >
                {{ onuActionLabel('reboot') }}
              </button>
              <button
                type="button"
                class="sol-onu-op-btn sol-onu-op-btn--warning"
                :disabled="!!onuActionBusy"
                @click="runConfiguredOnuAction('resync')"
              >
                {{ onuActionLabel('resync') }}
              </button>
              <button
                v-if="onuIsAdministrativelyDisabled"
                type="button"
                class="sol-onu-op-btn sol-onu-op-btn--warning"
                :disabled="!!onuActionBusy"
                @click="runConfiguredOnuAction('enable')"
              >
                {{ onuActionLabel('enable') }}
              </button>
              <button
                v-else
                type="button"
                class="sol-onu-op-btn sol-onu-op-btn--warning"
                :disabled="!!onuActionBusy"
                @click="runConfiguredOnuAction('disable')"
              >
                {{ onuActionLabel('disable') }}
              </button>
              <button
                type="button"
                class="sol-onu-op-btn sol-onu-op-btn--danger"
                :disabled="!!onuActionBusy"
                @click="runConfiguredOnuAction('delete')"
              >
                {{ onuActionLabel('delete') }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <div v-else-if="activeTab === 'no_configuradas'" class="sol-dashboard__body sol-list-panel">
      <div class="sol-list-toolbar">
        <div>
          <h3 class="sol-list-toolbar__title">ONUs no configuradas</h3>
          <p class="sol-list-toolbar__hint">
            Pendientes detectadas por SmartOLT (esperando autorización / nuevas).
            Se consultan automáticamente al abrir el panel y cada 2 minutos en esta pestaña.
          </p>
        </div>
        <div class="sol-list-toolbar__controls">
          <button
            type="button"
            class="btn-secondary sol-table__action"
            :disabled="!canRefreshPending"
            @click="refreshPendingOnus"
          >
            {{ pendingRefreshButtonLabel }}
          </button>
        </div>
      </div>

      <p v-if="pendingLoading || pendingRefreshing" class="sol-list-meta__count mb-3">
        {{ pendingRefreshing ? 'Consultando SmartOLT en vivo…' : 'Cargando ONUs pendientes…' }}
      </p>
      <p v-if="pendingError" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-xl px-3 py-2 mb-3">{{ pendingError }}</p>
      <p
        v-if="pendingInfo"
        class="text-sm rounded-xl px-3 py-2 mb-3 border"
        :class="unauthorized.notice
          ? 'text-amber-800 bg-amber-50 border-amber-100'
          : 'text-green-700 bg-green-50 border-green-100'"
      >
        {{ pendingInfo }}
      </p>

      <div v-if="unauthorized.items?.length" class="sol-list-meta">
        <p class="sol-list-meta__count">
          Mostrando {{ unauthorized.items.length }} de {{ unauthorized.total ?? unauthorized.items.length }} ONUs no configuradas
        </p>
      </div>

      <p v-if="unauthorized.message && !unauthorized.items?.length" class="sol-list-meta__count mb-3">{{ unauthorized.message }}</p>
      <p v-else-if="!pendingLoading && !unauthorized.items?.length" class="sol-list-meta__count mb-3">Ninguna ONU pendiente de autorización.</p>

      <div v-if="unauthorized.items?.length" class="overflow-x-auto">
        <table class="sol-table sol-table--onus">
          <thead>
            <tr>
              <th>SN / MAC</th>
              <th>OLT</th>
              <th>Board</th>
              <th>Port</th>
              <th>PON</th>
              <th>Tipo PON</th>
              <th>Detectada</th>
              <th>Estado</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in unauthorized.items"
              :key="row.id ?? row.sn"
              class="sol-table__row--clickable"
              @click="openPendingDetail(row)"
            >
              <td class="sol-table__client font-mono">{{ row.sn || '—' }}</td>
              <td>{{ row.olt || '—' }}</td>
              <td>{{ row.board || '—' }}</td>
              <td>{{ row.port || '—' }}</td>
              <td>{{ row.pon || '—' }}</td>
              <td>{{ row.pon_type || '—' }}</td>
              <td>{{ row.detected_at || '—' }}</td>
              <td><span :class="statusBadgeClass(row.status)">{{ row.status || '—' }}</span></td>
              <td>
                <button
                  type="button"
                  class="btn-secondary sol-table__action"
                  @click.stop="openPendingDetail(row)"
                >
                  Ver
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      </div>

      <div v-else class="sol-dashboard__body sol-list-panel">
      <h3 class="text-sm font-semibold text-gray-900 mb-3">Configuración SmartOLT</h3>
      <div class="grid md:grid-cols-2 gap-3 text-sm mb-4">
        <div class="sol-stat-row"><span>Integración activa</span><strong>{{ settings?.is_enabled ? 'Sí' : 'No' }}</strong></div>
        <div class="sol-stat-row"><span>URL base</span><strong class="break-all">{{ settings?.base_url || '—' }}</strong></div>
        <div class="sol-stat-row"><span>Última prueba</span><strong>{{ settings?.last_test_status === 'connected' ? 'Conectado' : settings?.last_test_status === 'error' ? 'Error' : 'No probado' }}</strong></div>
        <div class="sol-stat-row"><span>Fecha última prueba</span><strong>{{ formatCachedAt(settings?.last_test_at) || '—' }}</strong></div>
      </div>
      <p v-if="settings?.last_test_message" class="text-xs text-gray-600 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2 mb-4">{{ settings.last_test_message }}</p>
      <button type="button" class="btn-primary !text-xs" @click="goToSettings">Ir a Configuración SmartOLT</button>
      </div>
    </div>

    <div v-if="pendingDetailModal" class="sol-modal-backdrop" @click.self="closePendingDetail">
      <div class="sol-modal sol-modal--pending">
        <div class="sol-modal__header">
          <div>
            <h3 class="text-sm font-semibold text-gray-900">Detalle de ONU pendiente</h3>
            <p class="text-xs text-gray-500 mt-0.5 font-mono">{{ pendingDetailModal.sn || '—' }}</p>
          </div>
          <div class="flex items-center gap-2">
            <button
              v-if="canAuthorizePendingOnu && !showAuthorizeForm && authorizeStep !== 'result'"
              type="button"
              class="btn-primary !text-xs"
              @click="openAuthorizeForm"
            >
              Autorizar ONU
            </button>
            <button type="button" class="btn-secondary !text-xs" @click="closePendingDetail">Cerrar</button>
          </div>
        </div>

        <div class="sol-detail-grid">
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">SN / MAC</span>
            <strong class="sol-detail-item__value font-mono">{{ displayValue(pendingDetailModal.sn) }}</strong>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">OLT</span>
            <strong class="sol-detail-item__value">{{ displayValue(pendingDetailModal.olt) }}</strong>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">OLT ID</span>
            <strong class="sol-detail-item__value">{{ displayValue(pendingDetailModal.olt_id) }}</strong>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">Board</span>
            <strong class="sol-detail-item__value">{{ displayValue(pendingDetailModal.board) }}</strong>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">Port</span>
            <strong class="sol-detail-item__value">{{ displayValue(pendingDetailModal.port) }}</strong>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">PON</span>
            <strong class="sol-detail-item__value">{{ displayValue(pendingDetailModal.pon) }}</strong>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">Tipo PON</span>
            <strong class="sol-detail-item__value">{{ displayValue(pendingDetailModal.pon_type) }}</strong>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">Estado</span>
            <span :class="statusBadgeClass(pendingDetailModal.status)">{{ displayValue(pendingDetailModal.status) }}</span>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">Fecha detectada</span>
            <strong class="sol-detail-item__value">{{ formatCachedAt(pendingDetailModal.detected_at) || displayValue(pendingDetailModal.detected_at) }}</strong>
          </div>
          <div class="sol-detail-item">
            <span class="sol-detail-item__label">Zona</span>
            <strong class="sol-detail-item__value">{{ displayValue(pendingDetailModal.zone) }}</strong>
          </div>
        </div>

        <div v-if="pendingTechnicalFields.length" class="sol-detail-section">
          <h4 class="sol-detail-section__title">Datos técnicos disponibles</h4>
          <div class="sol-detail-grid sol-detail-grid--compact">
            <div v-for="field in pendingTechnicalFields" :key="field.label" class="sol-detail-item">
              <span class="sol-detail-item__label">{{ field.label }}</span>
              <strong class="sol-detail-item__value">{{ field.value }}</strong>
            </div>
          </div>
        </div>

        <div v-if="pendingDetailModal.raw && !showAuthorizeForm" class="sol-detail-section">
          <h4 class="sol-detail-section__title">Respuesta cruda resumida</h4>
          <pre class="sol-modal__raw">{{ formatPendingRaw(pendingDetailModal.raw) }}</pre>
        </div>

        <div v-if="showAuthorizeForm" class="sol-detail-section sol-authorize">
          <h4 class="sol-detail-section__title">Autorizar ONU en SmartOLT</h4>

          <div v-if="authorizeStep === 'form'" class="space-y-3">
            <div class="sol-authorize-summary">
              <p><span class="font-medium">SN:</span> {{ pendingDetailModal.sn }}</p>
              <p><span class="font-medium">OLT:</span> {{ displayValue(pendingDetailModal.olt) }} (ID {{ displayValue(pendingDetailModal.olt_id) }})</p>
              <p><span class="font-medium">Board/Port:</span> {{ displayValue(pendingDetailModal.board) }} / {{ displayValue(pendingDetailModal.port) }}</p>
              <p><span class="font-medium">Tipo PON / ONU:</span> {{ displayValue(pendingDetailModal.pon_type) }} / {{ displayValue(pendingDetailModal.onu_type) }}</p>
            </div>

            <p v-if="presetsLoading" class="text-xs text-gray-500">Cargando preajustes…</p>
            <p v-if="presetsNotice" class="text-xs text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2">{{ presetsNotice }}</p>
            <p v-if="presetsSourceLabel" class="text-xs text-gray-500">Fuente preajustes: {{ presetsSourceLabel }}</p>

            <label class="sol-form-field">
              <span>Preajuste de autorización *</span>
              <select v-model="authorizeForm.authorization_preset_id" class="sol-form-input" :disabled="presetsLoading || !filteredAuthorizationPresets.length">
                <option value="">Seleccione un preajuste</option>
                <option v-for="preset in filteredAuthorizationPresets" :key="preset.id" :value="preset.id">
                  {{ preset.name }} · OLT {{ preset.olt_name || preset.olt_id }} · VLAN {{ preset.vlan }} · {{ preset.zone }}
                </option>
              </select>
            </label>

            <div v-if="selectedAuthorizationPreset" class="text-xs text-gray-600 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2">
              <p>Modo: {{ selectedAuthorizationPreset.mode || '—' }}</p>
              <p>VLAN: {{ selectedAuthorizationPreset.vlan || '—' }} · Zona: {{ selectedAuthorizationPreset.zone || '—' }}</p>
              <p v-if="selectedAuthorizationPreset.onu_type">Tipo ONU preajuste: {{ selectedAuthorizationPreset.onu_type }}</p>
            </div>

            <label class="sol-form-field">
              <span>Nombre para la ONU *</span>
              <input v-model="authorizeForm.name" type="text" class="sol-form-input" maxlength="255">
            </label>

            <label class="sol-form-field">
              <span>Dirección o comentario</span>
              <input v-model="authorizeForm.address_or_comment" type="text" class="sol-form-input" maxlength="500">
            </label>

            <label class="sol-form-field">
              <span>ID externo del ONU</span>
              <input v-model="authorizeForm.external_id" type="text" class="sol-form-input" maxlength="120">
            </label>

            <div class="flex flex-wrap gap-2 pt-1">
              <button type="button" class="btn-primary !text-xs" :disabled="!canSubmitAuthorizeForm" @click="goToAuthorizeConfirm">
                Continuar
              </button>
              <button type="button" class="btn-secondary !text-xs" @click="showAuthorizeForm = false">Cancelar</button>
            </div>
          </div>

          <div v-else-if="authorizeStep === 'confirm'" class="space-y-3">
            <p class="text-sm text-gray-700">
              Esta acción autorizará la ONU en SmartOLT usando el preajuste seleccionado. ¿Deseas continuar?
            </p>
            <div class="text-xs text-gray-600 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2">
              <p><span class="font-medium">SN:</span> {{ pendingDetailModal.sn }}</p>
              <p><span class="font-medium">Preajuste:</span> {{ selectedAuthorizationPreset?.name || authorizeForm.authorization_preset_id }}</p>
              <p><span class="font-medium">Nombre:</span> {{ authorizeForm.name }}</p>
            </div>
            <label class="sol-form-field">
              <span>Escribe AUTORIZAR para confirmar *</span>
              <input v-model="authorizeConfirmText" type="text" class="sol-form-input font-mono uppercase" placeholder="AUTORIZAR">
            </label>
            <div class="flex flex-wrap gap-2 pt-1">
              <button
                type="button"
                class="btn-primary !text-xs"
                :disabled="!canConfirmAuthorize || authorizing"
                @click="submitAuthorizeOnu"
              >
                {{ authorizing ? 'Autorizando…' : 'Autorizar en SmartOLT' }}
              </button>
              <button type="button" class="btn-secondary !text-xs" :disabled="authorizing" @click="backToAuthorizeForm">Volver</button>
            </div>
          </div>

          <div v-else class="space-y-3">
            <p class="text-sm text-green-700 bg-green-50 border border-green-100 rounded-lg px-3 py-2">{{ authorizeSuccess }}</p>
            <button type="button" class="btn-secondary !text-xs" @click="closePendingDetail">Cerrar</button>
          </div>

          <p v-if="authorizeError" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2">{{ authorizeError }}</p>

          <div v-if="authorizeDiagnostics" class="text-xs text-gray-600 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2">
            <p><span class="font-medium text-gray-800">Endpoint:</span> {{ authorizeDiagnostics.endpoint }} ({{ authorizeDiagnostics.method }})</p>
            <p><span class="font-medium text-gray-800">Status:</span> {{ authorizeDiagnostics.status_code ?? '—' }}</p>
            <p class="break-all"><span class="font-medium text-gray-800">URL:</span> {{ authorizeDiagnostics.url_called || '—' }}</p>
            <p class="mt-1"><span class="font-medium text-gray-800">Respuesta SmartOLT:</span> {{ authorizeDiagnostics.response_summary || authorizeDiagnostics.smartolt_message || '—' }}</p>
          </div>
        </div>
      </div>
    </div>

    <div v-if="showTr069AdminModal" class="sol-modal-backdrop" @click.self="closeTr069AdminModal">
      <div class="sol-modal sol-tr069-admin-modal">
        <div class="sol-tr069-admin-modal__header">
          <h3>Actualizar administración</h3>
          <button type="button" class="sol-tr069-admin-modal__close" @click="closeTr069AdminModal">×</button>
        </div>

        <p v-if="tr069AdminError" class="sol-tr069-admin-modal__error">
          {{ tr069AdminError }}
        </p>

        <div class="sol-tr069-admin-modal__body">
          <label class="sol-tr069-admin-field">
            <span>TR069 profile</span>
            <select v-model="tr069AdminForm.tr069_profile" class="sol-toolbar-input">
              <option v-for="profile in tr069AdminMeta.tr069_profiles" :key="profile" :value="profile">
                {{ profile }}
              </option>
            </select>
          </label>

          <fieldset class="sol-tr069-admin-field">
            <legend>MGMT IP</legend>
            <div class="sol-tr069-admin-radios">
              <label>
                <input v-model="tr069AdminForm.mgmt_ip_mode" type="radio" value="inactive">
                Inactivo
              </label>
              <label>
                <input
                  v-model="tr069AdminForm.mgmt_ip_mode"
                  type="radio"
                  value="static"
                  :disabled="!tr069AdminMeta.static_supported"
                >
                Estático
              </label>
              <label>
                <input v-model="tr069AdminForm.mgmt_ip_mode" type="radio" value="dhcp">
                DHCP
              </label>
            </div>
          </fieldset>

          <label class="sol-tr069-admin-check">
            <input v-model="tr069AdminForm.allow_remote_wan" type="checkbox">
            <span>Permitir acceso remoto desde la WAN</span>
          </label>

          <label v-if="tr069AdminForm.mgmt_ip_mode !== 'inactive'" class="sol-tr069-admin-field">
            <span>MGMT VLAN</span>
            <select v-model="tr069AdminForm.mgmt_vlan_id" class="sol-toolbar-input">
              <option
                v-for="vlan in tr069AdminMeta.mgmt_vlan_options"
                :key="vlan.id"
                :value="vlan.id"
              >
                {{ vlan.label }}
              </option>
            </select>
          </label>

          <div v-if="tr069AdminForm.mgmt_ip_mode === 'static'" class="sol-tr069-admin-static">
            <label class="sol-tr069-admin-field">
              <span>IP</span>
              <input v-model="tr069AdminForm.mgmt_ip_address" type="text" class="sol-toolbar-input">
            </label>
            <label class="sol-tr069-admin-field">
              <span>Máscara</span>
              <input v-model="tr069AdminForm.mgmt_ip_subnet_mask" type="text" class="sol-toolbar-input">
            </label>
            <label class="sol-tr069-admin-field">
              <span>Gateway</span>
              <input v-model="tr069AdminForm.mgmt_ip_default_gateway" type="text" class="sol-toolbar-input">
            </label>
            <label class="sol-tr069-admin-field">
              <span>DNS 1</span>
              <input v-model="tr069AdminForm.mgmt_ip_dns1" type="text" class="sol-toolbar-input">
            </label>
            <label class="sol-tr069-admin-field">
              <span>DNS 2</span>
              <input v-model="tr069AdminForm.mgmt_ip_dns2" type="text" class="sol-toolbar-input">
            </label>
          </div>

          <label v-if="!onuDetail?.tr069_admin?.tr069_enabled" class="sol-tr069-admin-check">
            <input v-model="tr069AdminForm.enable_tr069" type="checkbox">
            <span>Habilitar TR069 en la ONU</span>
          </label>

          <p v-if="tr069AdminMeta.notice" class="sol-tr069-admin-modal__hint">
            {{ tr069AdminMeta.notice }}
          </p>
        </div>

        <div class="sol-tr069-admin-modal__footer">
          <button type="button" class="sol-tr069-admin-modal__btn sol-tr069-admin-modal__btn--muted" @click="closeTr069AdminModal">
            Cancelar
          </button>
          <button
            type="button"
            class="sol-tr069-admin-modal__btn sol-tr069-admin-modal__btn--primary"
            :disabled="tr069AdminSaving"
            @click="saveTr069Admin"
          >
            {{ tr069AdminSaving ? 'Guardando…' : 'Guardar' }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="showRunningConfig" class="sol-modal-backdrop" @click.self="closeRunningConfig">
      <div class="sol-modal sol-modal--wide">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-sm font-semibold text-gray-900">Running-config / estado completo</h3>
          <button type="button" class="btn-secondary !text-xs" @click="closeRunningConfig">Cerrar</button>
        </div>
        <pre class="sol-modal__json">{{ onuDetail?.full_status_info || '—' }}</pre>
      </div>
    </div>

    <div v-if="showWifiConfigModal" class="sol-modal-backdrop" @click.self="closeWifiConfigModal">
      <div class="sol-modal sol-tr069-admin-modal">
        <div class="sol-tr069-admin-modal__header">
          <h3>Wireless LAN (TR069)</h3>
          <button type="button" class="sol-tr069-admin-modal__close" @click="closeWifiConfigModal">×</button>
        </div>
        <p v-if="wifiConfigLoading" class="sol-tr069-admin-modal__hint">Leyendo WiFi actual del router…</p>
        <p v-if="wifiConfigError" class="sol-tr069-admin-modal__error">{{ wifiConfigError }}</p>
        <div class="sol-tr069-admin-modal__body">
          <div v-if="wifiConfigLive" class="sol-tr069-live-grid">
            <div><span>Puerto</span><strong>{{ displayPortValue(wifiConfigLive.port) }}</strong></div>
            <div><span>Estado</span><strong>{{ displayPortValue(wifiConfigLive.status || wifiConfigLive.admin_state) }}</strong></div>
            <div><span>Modo</span><strong>{{ displayPortValue(wifiConfigLive.mode) }}</strong></div>
          </div>
          <label class="sol-tr069-admin-field">
            <span>Puerto WiFi</span>
            <input v-model="wifiConfigForm.wifi_port" type="text" class="sol-toolbar-input" placeholder="wifi_0/1" :disabled="wifiConfigLoading">
          </label>
          <label class="sol-tr069-admin-field">
            <span>SSID</span>
            <input v-model="wifiConfigForm.ssid" type="text" class="sol-toolbar-input" maxlength="64" :disabled="wifiConfigLoading">
          </label>
          <label class="sol-tr069-admin-field">
            <span>Contraseña</span>
            <input v-model="wifiConfigForm.password" type="text" class="sol-toolbar-input" minlength="8" maxlength="64" :disabled="wifiConfigLoading">
          </label>
          <label class="sol-tr069-admin-field">
            <span>Autenticación</span>
            <select v-model="wifiConfigForm.authentication_mode" class="sol-toolbar-input" :disabled="wifiConfigLoading">
              <option value="WPA2">WPA2</option>
              <option value="WPA2 PreSharedKey">WPA2 PreSharedKey</option>
              <option value="WPA-WPA2">WPA-WPA2</option>
              <option value="WPA3">WPA3</option>
            </select>
          </label>
          <label class="sol-tr069-admin-field">
            <span>VLAN</span>
            <input v-model="wifiConfigForm.vlan" type="text" class="sol-toolbar-input" :disabled="wifiConfigLoading">
          </label>
          <p class="sol-tr069-admin-modal__hint">Valores leídos del router vía SmartOLT/TR069. Edite y guarde para aplicar.</p>
        </div>
        <div class="sol-tr069-admin-modal__footer">
          <button type="button" class="sol-tr069-admin-modal__btn sol-tr069-admin-modal__btn--muted" :disabled="wifiConfigSaving || wifiConfigLoading" @click="closeWifiConfigModal">Cancelar</button>
          <button type="button" class="sol-tr069-admin-modal__btn sol-tr069-admin-modal__btn--primary" :disabled="wifiConfigSaving || wifiConfigLoading" @click="saveWifiConfig">
            {{ wifiConfigSaving ? 'Guardando…' : 'Guardar WiFi' }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="showPppoeConfigModal" class="sol-modal-backdrop" @click.self="closePppoeConfigModal">
      <div class="sol-modal sol-tr069-admin-modal">
        <div class="sol-tr069-admin-modal__header">
          <h3>PPP Interface (TR069)</h3>
          <button type="button" class="sol-tr069-admin-modal__close" @click="closePppoeConfigModal">×</button>
        </div>
        <p v-if="pppoeConfigLoading" class="sol-tr069-admin-modal__hint">Leyendo PPPoE actual del router…</p>
        <p v-if="pppoeConfigError" class="sol-tr069-admin-modal__error">{{ pppoeConfigError }}</p>
        <div class="sol-tr069-admin-modal__body">
          <div v-if="pppoeConfigLive" class="sol-tr069-live-grid">
            <div><span>Connection name</span><strong>{{ displayPortValue(pppoeConfigLive.connection_name) }}</strong></div>
            <div><span>Connection status</span><strong class="sol-tr069-live-ok">{{ displayPortValue(pppoeConfigLive.connection_status) }}</strong></div>
            <div><span>IP Address</span><strong>{{ displayPortValue(pppoeConfigLive.ip_address) }}</strong></div>
            <div><span>PPP Gateway</span><strong>{{ displayPortValue(pppoeConfigLive.gateway) }}</strong></div>
            <div><span>DNS Servers</span><strong>{{ displayPortValue(pppoeConfigLive.dns_servers) }}</strong></div>
            <div><span>VLAN ID</span><strong>{{ displayPortValue(pppoeConfigLive.vlan) }}</strong></div>
            <div><span>MAC Address</span><strong>{{ displayPortValue(pppoeConfigLive.mac_address) }}</strong></div>
            <div><span>WAN mode</span><strong>{{ displayPortValue(pppoeConfigLive.wan_mode) }}</strong></div>
          </div>
          <label class="sol-tr069-admin-field">
            <span>Username</span>
            <input v-model="pppoeConfigForm.username" type="text" class="sol-toolbar-input" autocomplete="off" :disabled="pppoeConfigLoading">
          </label>
          <label class="sol-tr069-admin-field">
            <span>Password</span>
            <input v-model="pppoeConfigForm.password" type="text" class="sol-toolbar-input" autocomplete="off" :disabled="pppoeConfigLoading">
          </label>
          <p class="sol-tr069-admin-modal__hint">Valores leídos del router vía SmartOLT/TR069. Edite usuario/contraseña y guarde para aplicar.</p>
        </div>
        <div class="sol-tr069-admin-modal__footer">
          <button type="button" class="sol-tr069-admin-modal__btn sol-tr069-admin-modal__btn--muted" :disabled="pppoeConfigSaving || pppoeConfigLoading" @click="closePppoeConfigModal">Cancelar</button>
          <button type="button" class="sol-tr069-admin-modal__btn sol-tr069-admin-modal__btn--primary" :disabled="pppoeConfigSaving || pppoeConfigLoading" @click="savePppoeConfig">
            {{ pppoeConfigSaving ? 'Guardando…' : 'Guardar PPPoE' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.sol-panel{background:var(--go-bg, #f3f4f6)}
.sol-dashboard{background:var(--tech-surface, #fff);border:1px solid var(--tech-border, #e5e7eb);border-radius:var(--tech-radius, .75rem);box-shadow:var(--tech-shadow-panel, 0 1px 3px rgba(15, 23, 42, .08));overflow:hidden}
.sol-dashboard:before{content:"";display:block;height:3px;background:linear-gradient(90deg,var(--tech-primary-deep, #0a2d6b) 0%,var(--tech-primary, #2563eb) 55%,var(--tech-cyan, #06b6d4) 100%)}
.sol-dashboard__body{padding:.85rem 1rem 1rem;background:var(--tech-surface, #fff)}
.sol-list-panel{min-height:12rem}
.sol-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.75rem;padding:.75rem;background:var(--tech-surface, #fff)}
@media(max-width:1100px){.sol-cards{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:640px){.sol-cards{grid-template-columns:1fr}
}
.sol-card{position:relative;overflow:hidden;border:none;border-radius:3px;color:#fff;min-height:7.5rem;box-shadow:0 1px 3px #00000024;display:flex;flex-direction:column}
.sol-card__body{position:relative;display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;padding:.85rem 1rem .65rem;flex:1}
.sol-card__content{position:relative;z-index:1;min-width:0}
.sol-card__icon{position:relative;z-index:1;width:3.5rem;height:3.5rem;flex-shrink:0;opacity:.35}
.sol-card__icon svg{width:100%;height:100%}
.sol-card--blue{background:#00c0ef}
.sol-card--green{background:#00a65a}
.sol-card--dark{background:#444}
.sol-card--yellow{background:#f39c12;color:#1f2937}
.sol-card--clickable{cursor:pointer;transition:transform .15s ease,box-shadow .15s ease}
.sol-card--clickable:hover{transform:translateY(-1px);box-shadow:0 4px 10px #0000002e}
.sol-card--clickable:focus-visible{outline:2px solid #fff;outline-offset:2px}
.sol-card__footer{position:relative;z-index:1;margin:0;padding:.45rem .85rem;font-size:.68rem;font-weight:700;color:#fffffff2;letter-spacing:.01em;background:#0000001f}
.sol-card--yellow .sol-card__footer{color:#111827e6;background:#00000014}
.sol-card--yellow .sol-card__icon{color:#11182773}
.sol-signal--good{color:#15803d;font-weight:600}
.sol-signal--warning{color:#b45309;font-weight:600}
.sol-signal--critical{color:#b91c1c;font-weight:600}
.sol-signal--neutral{color:#4b5563}
.sol-card__title{position:relative;z-index:1;font-size:.95rem;font-weight:700;margin:.15rem 0 0;color:inherit}
.sol-card__value{position:relative;z-index:1;font-size:2.35rem;font-weight:700;line-height:1;margin:0;color:inherit}
.sol-tabs{display:flex;flex-wrap:wrap;align-items:center;gap:.35rem;padding:.55rem .75rem;background:linear-gradient(180deg,var(--go-primary-soft, #eff6ff) 0%,color-mix(in srgb,var(--go-primary-soft, #eff6ff) 70%,white) 100%);border-bottom:1px solid var(--tech-border, #e5e7eb)}
.sol-tabs__btn{font-size:.75rem;padding:.45rem .85rem;border-radius:var(--tech-radius-sm, .5rem);color:var(--tech-primary-deep, #0a2d6b);background:transparent;border:1px solid transparent;font-weight:700;letter-spacing:.01em}
.sol-tabs__btn:hover{background:#ffffffb8;border-color:var(--tech-border, #e5e7eb)}
.sol-tabs__btn--active{background:#fff;color:var(--tech-primary-deep, #0a2d6b);border-color:var(--tech-border-strong, #d1d5db);box-shadow:0 1px 3px #0f172a14}
.sol-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.5rem}
.sol-filters--onus{grid-template-columns:repeat(auto-fit,minmax(8.5rem,1fr))}
.sol-list-toolbar{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.75rem;margin-bottom:.85rem}
.sol-list-toolbar__title{margin:0;font-size:1.05rem;font-weight:700;color:#111827}
.sol-list-toolbar__hint{margin:.2rem 0 0;font-size:.8rem;color:#6b7280}
.sol-list-toolbar__controls{display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:.45rem}
.sol-toolbar-field{display:inline-flex;align-items:center;gap:.35rem}
.sol-toolbar-field__label{font-size:.82rem;font-weight:600;color:#374151}
.sol-toolbar-input{border:1px solid #d1d5db;border-radius:.35rem;padding:.42rem .55rem;font-size:.82rem;color:#111827;background:#fff;min-height:2rem}
.sol-toolbar-input--search{min-width:10rem}
.sol-link-btn{color:#2563eb;font-weight:600}
.sol-link-btn:hover{text-decoration:underline}
.sol-list-meta{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.55rem}
.sol-list-meta__count{margin:0;font-size:.82rem;color:#4b5563;font-weight:600}
.sol-pagination{display:inline-flex;align-items:center;gap:.45rem}
.sol-pagination__btn{border:1px solid #d1d5db;background:#fff;color:#374151;border-radius:.35rem;padding:.3rem .65rem;font-size:.78rem;font-weight:600}
.sol-pagination__btn:disabled{opacity:.45;cursor:not-allowed}
.sol-pagination__label{font-size:.78rem;color:#6b7280;font-weight:600}
.sol-table{width:100%;border-collapse:collapse;font-size:.72rem}
.sol-table--onus{font-size:.84rem}
.sol-table--onus th{background:#f8fafc;color:#1e3a8a;font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.02em;padding:.6rem .55rem}
.sol-table--onus td{padding:.55rem;color:#111827;border-bottom:1px solid #e5e7eb}
.sol-table--onus tbody tr:nth-child(2n){background:#fafafa}
.sol-table--onus tbody tr:hover{background:#f1f5f9}
.sol-table--onus .sol-badge{font-size:.75rem;padding:.15rem .5rem}
.sol-table--onus .font-mono{font-size:.82rem}
.sol-table__icon-col{width:2.5rem;text-align:center}
.sol-table__client{font-weight:600;color:#111827}
.sol-table__client-inner{display:inline-flex;align-items:center;gap:.45rem}
.sol-onu-icon--inline{flex-shrink:0}
.sol-table__action{font-size:.75rem!important;padding:.28rem .55rem!important}
.sol-onu-icon{display:inline-flex;align-items:center;justify-content:center;width:1.35rem;height:1.35rem}
.sol-onu-icon svg{width:1.15rem;height:1.15rem}
.sol-onu-icon--online{color:#16a34a}
.sol-onu-icon--power{color:#6b7280}
.sol-onu-icon--los{color:#dc2626}
.sol-onu-icon--offline{color:#9ca3af}
.sol-signal-cell{display:inline-flex;align-items:center;gap:.4rem;font-weight:600;white-space:nowrap}
.sol-signal-cell--good{color:#15803d}
.sol-signal-cell--warning{color:#b45309}
.sol-signal-cell--critical{color:#dc2626}
.sol-signal-cell--none{color:#6b7280}
.sol-signal-bars{display:inline-flex;align-items:flex-end;gap:1px;height:.9rem}
.sol-signal-bars__bar{display:block;width:3px;border-radius:1px;background:#d1d5db}
.sol-signal-bars__bar:nth-child(1){height:35%}
.sol-signal-bars__bar:nth-child(2){height:55%}
.sol-signal-bars__bar:nth-child(3){height:75%}
.sol-signal-bars__bar:nth-child(4){height:100%}
.sol-signal-cell--good .sol-signal-bars__bar--on{background:#16a34a}
.sol-signal-cell--warning .sol-signal-bars__bar--on{background:#d97706}
.sol-signal-cell--critical .sol-signal-bars__bar--on{background:#dc2626}
.sol-signal-cell__label{font-size:.8rem}
.sol-table th,.sol-table td{border-bottom:1px solid #e5e7eb;padding:.45rem .5rem;text-align:left;white-space:nowrap}
.sol-table th{background:#f9fafb;color:#6b7280;font-weight:600}
.sol-table tbody tr:hover{background:#f9fafb}
.sol-badge{display:inline-flex;align-items:center;border-radius:999px;padding:.1rem .45rem;font-size:.68rem;font-weight:600}
.sol-badge--online{background:#d1fae5;color:#047857}
.sol-badge--offline{background:#fee2e2;color:#b91c1c}
.sol-badge--pending{background:#fef3c7;color:#b45309}
.sol-badge--neutral{background:#f3f4f6;color:#4b5563}
.sol-resumen-tab{padding:0}
.sol-tech-accordion{border:1px solid #e5e7eb;border-radius:.75rem;background:#fff}
.sol-tech-accordion__summary{cursor:pointer;list-style:none;font-size:.82rem;font-weight:600;color:#374151;padding:.75rem 1rem;-webkit-user-select:none;-moz-user-select:none;user-select:none}
.sol-tech-accordion__summary::-webkit-details-marker{display:none}
.sol-tech-accordion__summary:before{content:"▸";display:inline-block;margin-right:.45rem;color:#6b7280;transition:transform .15s ease}
.sol-tech-accordion[open] .sol-tech-accordion__summary:before{transform:rotate(90deg)}
.sol-tech-accordion__body{padding:0 1rem 1rem;border-top:1px solid #f3f4f6}
.sol-stat-row{display:flex;justify-content:space-between;gap:1rem;padding:.55rem .7rem;background:#f9fafb;border:1px solid #f3f4f6;border-radius:.5rem}
.sol-modal-backdrop{position:fixed;inset:0;background:#0f172a73;display:flex;align-items:center;justify-content:center;z-index:50;padding:1rem}
.sol-modal{width:min(40rem,100%);max-height:80vh;overflow:auto;background:#fff;border-radius:.75rem;padding:1rem;box-shadow:0 10px 30px #0f172a33}
.sol-modal--pending{width:min(34rem,100%)}
.sol-modal--wide{width:min(56rem,100%)}
.sol-modal--wide .sol-modal__json{max-height:60vh}
.sol-table__row--clickable{cursor:pointer}
.sol-table__row--clickable:hover td{background:#f8fafc}
.sol-onu-panel__header{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.75rem;margin-bottom:1rem}
.sol-onu-panel__actions{display:flex;flex-wrap:wrap;gap:.5rem}
.sol-onu-panel__loading{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.75rem;min-height:14rem;color:#6b7280;font-size:.9rem}
.sol-onu-panel__spinner{width:2rem;height:2rem;border:3px solid #dbeafe;border-top-color:#2563eb;border-radius:999px;animation:sol-onu-spin .8s linear infinite}
.sol-onu-panel__spinner--inline{width:.9rem;height:.9rem;border-width:2px;display:inline-block;vertical-align:-.1rem;margin-right:.35rem}
.sol-onu-smartolt__meta--filling{display:flex;align-items:center;color:#2563eb;font-weight:600}
.sol-onu-smartolt--filling{opacity:.96}
@keyframes sol-onu-spin{to{transform:rotate(360deg)}
}
.sol-onu-detail{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem}
.sol-onu-smartolt__meta{margin:0 0 .75rem;font-size:.75rem;color:#6b7280}
.sol-onu-smartolt__card{border:1px solid #d1d5db;border-radius:2px;background:#fff;overflow:hidden}
.sol-onu-smartolt__grid{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr)}
@media(max-width:900px){.sol-onu-smartolt__grid{grid-template-columns:1fr}
}
.sol-onu-smartolt__table{width:100%;border-collapse:collapse;font-size:.82rem}
.sol-onu-smartolt__table th,.sol-onu-smartolt__table td{border:1px solid #e5e7eb;padding:.42rem .65rem;vertical-align:middle}
.sol-onu-smartolt__table th{width:42%;text-align:right;font-weight:700;color:#374151;background:#f9fafb}
.sol-onu-smartolt__table td{color:#111827;background:#fff}
.sol-onu-smartolt__right{border-left:1px solid #e5e7eb}
@media(max-width:900px){.sol-onu-smartolt__right{border-left:0;border-top:1px solid #e5e7eb}
}
.sol-onu-smartolt__device{display:flex;justify-content:center;padding:.65rem .75rem .35rem;background:#fff;border-bottom:1px solid #e5e7eb}
.sol-onu-smartolt__device-svg{width:min(100%,18rem);height:auto}
.sol-onu-smartolt__link{color:#2563eb;text-decoration:none;font-weight:600}
.sol-onu-smartolt__link:hover{text-decoration:underline}
.sol-onu-smartolt__status,.sol-onu-smartolt__signal{display:inline-flex;align-items:center;gap:.35rem;font-weight:600}
.sol-onu-smartolt__status-icon{width:1rem;height:1rem;flex-shrink:0}
.sol-onu-smartolt__wan{display:inline-flex;align-items:center;flex-wrap:wrap;gap:.45rem}
.sol-onu-smartolt__badge{display:inline-flex;align-items:center;padding:.15rem .55rem;border-radius:.2rem;font-size:.75rem;font-weight:700}
.sol-onu-smartolt__badge--success{background:#22c55e;color:#fff}
.sol-onu-smartolt__wan-refresh{display:inline-flex;align-items:center;gap:.25rem;border:1px solid #f59e0b;background:#fbbf24;color:#78350f;font-size:.72rem;font-weight:700;padding:.2rem .5rem;border-radius:.2rem;cursor:pointer}
.sol-onu-smartolt__wan-refresh:disabled{opacity:.6;cursor:not-allowed}
.sol-onu-smartolt__wan-refresh svg{width:.85rem;height:.85rem}
.sol-onu-smartolt__actions{display:flex;justify-content:center;flex-wrap:wrap;gap:.65rem;margin-top:1rem}
.sol-onu-smartolt__action-btn{border:0;background:#3c8dbc;color:#fff;font-size:.82rem;font-weight:600;padding:.45rem .9rem;border-radius:.2rem;cursor:pointer}
.sol-onu-smartolt__action-btn:hover:not(:disabled){background:#367fa9}
.sol-onu-smartolt__action-btn:disabled{opacity:.55;cursor:not-allowed}
.sol-onu-smartolt__graphs-toolbar{display:flex;justify-content:flex-end;margin-bottom:.65rem}
.sol-onu-smartolt__graph-head{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.55rem}
.sol-onu-smartolt__graph-period{border:1px solid #d1d5db;border-radius:.2rem;background:#fff;font-size:.75rem;padding:.2rem .45rem;color:#374151}
.sol-onu-smartolt__graph-error{margin:0;padding:.65rem .5rem;font-size:.78rem;color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;border-radius:.25rem}
.sol-onu-speed-table th,.sol-onu-speed-table td{white-space:nowrap}
.sol-onu-smartolt__graphs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem}
@media(max-width:900px){.sol-onu-smartolt__graphs{grid-template-columns:1fr}
}
.sol-onu-smartolt__graph-card{border:1px solid #e5e7eb;border-radius:.2rem;background:#fff;padding:.55rem}
.sol-onu-smartolt__graph-title{margin:0 0 .5rem;font-size:.85rem;font-weight:700;color:#374151}
.sol-onu-smartolt__graph-empty{margin:0;padding:1.5rem .5rem;text-align:center;font-size:.78rem;color:#9ca3af}
.sol-onu-signal-bars--inline{display:inline-flex;align-items:flex-end;gap:2px;height:.85rem;margin-left:.15rem}
.sol-onu-signal-bars--good .sol-onu-signal-bars__bar--on{background:#16a34a}
.sol-onu-signal-bars--warning .sol-onu-signal-bars__bar--on{background:#d97706}
.sol-onu-signal-bars--critical .sol-onu-signal-bars__bar--on{background:#dc2626}
.sol-onu-signal-bars__bar{display:block;width:3px;border-radius:1px;background:#e5e7eb}
.sol-onu-signal-bars__bar:nth-child(1){height:35%}
.sol-onu-signal-bars__bar:nth-child(2){height:55%}
.sol-onu-signal-bars__bar:nth-child(3){height:75%}
.sol-onu-signal-bars__bar:nth-child(4){height:100%}
@media(max-width:900px){.sol-onu-detail{grid-template-columns:1fr}
}
.sol-onu-detail__column{display:flex;flex-direction:column;gap:.55rem}
.sol-onu-detail__row{display:grid;grid-template-columns:minmax(8rem,38%) 1fr;gap:.75rem;align-items:start;padding:.65rem .75rem;background:#f9fafb;border:1px solid #f3f4f6;border-radius:.55rem}
.sol-onu-detail__label{font-size:.78rem;color:#6b7280}
.sol-onu-detail__value{font-size:.9rem;color:#111827;font-weight:600;display:inline-flex;align-items:center;gap:.35rem}
.sol-onu-detail__status-icon{flex-shrink:0}
.sol-onu-value--online,.sol-onu-value--good,.sol-onu-value--success{color:#15803d}
.sol-onu-value--warning{color:#b45309}
.sol-onu-value--critical,.sol-onu-value--danger,.sol-onu-value--offline{color:#b91c1c}
.sol-onu-phase2{display:flex;flex-direction:column;gap:1rem;margin-top:1rem;padding-top:1rem;border-top:1px solid #e5e7eb}
.sol-onu-graphs{background:#f9fafb;border:1px solid #e5e7eb;border-radius:.65rem;padding:.75rem}
.sol-onu-graphs__toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.75rem}
.sol-onu-graphs__tabs{display:inline-flex;gap:.35rem;padding:.2rem;background:#fff;border:1px solid #e5e7eb;border-radius:.55rem}
.sol-onu-graphs__tab{border:0;background:transparent;color:#4b5563;font-size:.78rem;font-weight:600;padding:.35rem .7rem;border-radius:.4rem;cursor:pointer}
.sol-onu-graphs__tab--active{background:#2563eb;color:#fff}
.sol-onu-graphs__loading{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.6rem;min-height:10rem;color:#6b7280;font-size:.85rem}
.sol-onu-graphs__canvas{background:#fff;border:1px solid #e5e7eb;border-radius:.5rem;padding:.5rem;overflow:auto}
.sol-onu-graphs__image{display:block;width:100%;max-width:100%;height:auto}
.sol-onu-tables{display:flex;flex-direction:column;gap:.85rem}
.sol-tr069-live-grid{display:grid;grid-template-columns:1fr 1fr;gap:.45rem .75rem;margin-bottom:.85rem;padding:.65rem .75rem;border:1px solid #e5e7eb;border-radius:.5rem;background:#f8fafc}
.sol-tr069-live-grid div{display:flex;flex-direction:column;gap:.1rem;min-width:0}
.sol-tr069-live-grid span{font-size:.68rem;color:#6b7280;font-weight:600}
.sol-tr069-live-grid strong{font-size:.8rem;color:#111827;font-weight:600;word-break:break-word}
.sol-tr069-live-ok{color:#15803d!important}
.sol-onu-table-section{background:#fff;border:1px solid #e5e7eb;border-radius:.65rem;padding:.75rem}
.sol-onu-table-section__head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.45rem}
.sol-onu-table-section__title{font-size:.82rem;font-weight:700;color:#111827;margin:0}
.sol-onu-table-section__hint{margin:.35rem 0 0;font-size:.78rem;color:#6b7280}
.sol-onu-speed-profiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(10rem,1fr));gap:.55rem}
.sol-onu-speed-profiles__item{display:flex;flex-direction:column;gap:.2rem;padding:.6rem .7rem;background:#f9fafb;border:1px solid #f3f4f6;border-radius:.5rem;font-size:.78rem;color:#6b7280}
.sol-onu-speed-profiles__item strong{color:#111827;font-size:.86rem}
.sol-table--compact th,.sol-table--compact td{padding:.45rem .55rem;font-size:.78rem}
.sol-onu-ops{background:#fff;border:1px solid #e5e7eb;border-radius:.65rem;padding:.85rem .75rem}
.sol-onu-ops__buttons{display:flex;flex-wrap:wrap;justify-content:center;gap:.55rem}
.sol-onu-op-btn{border:0;border-radius:.2rem;padding:.45rem .9rem;font-size:.8rem;font-weight:700;cursor:pointer;color:#fff}
.sol-onu-op-btn--warning{background:#f39c12}
.sol-onu-op-btn--warning:hover:not(:disabled){background:#e08e0b}
.sol-onu-op-btn--danger{background:#dd4b39}
.sol-onu-op-btn--danger:hover:not(:disabled){background:#c9302c}
.sol-onu-op-btn:disabled{opacity:.6;cursor:not-allowed}
.sol-onu-port-table{width:100%;border-collapse:collapse;font-size:.8rem}
.sol-onu-port-table th,.sol-onu-port-table td{border:1px solid #e5e7eb;padding:.5rem .65rem;vertical-align:middle}
.sol-onu-port-table th{background:#f8fafc;color:#374151;font-weight:700;white-space:nowrap}
.sol-onu-port-table tbody tr:nth-child(2n){background:#fcfcfd}
.sol-onu-port-table tbody tr:hover{background:#f8fafc}
.sol-onu-port-table__actions-col{width:7.5rem;text-align:center;white-space:nowrap}
.sol-onu-port-badge{display:inline-flex;align-items:center;justify-content:center;min-width:5.75rem;padding:.22rem .7rem;border-radius:.2rem;font-size:.72rem;font-weight:700;letter-spacing:.01em;text-transform:none}
.sol-onu-port-badge--on{background:#00a65a;color:#fff;box-shadow:inset 0 -1px #00000014}
.sol-onu-port-badge--off{background:#dd4b39;color:#fff;box-shadow:inset 0 -1px #00000014}
.sol-onu-port-badge--neutral{background:#d2d6de;color:#444}
.sol-onu-port-config-btn{display:inline-flex;align-items:center;justify-content:center;gap:.3rem;border:1px solid #d1d5db;background:linear-gradient(180deg,#fff,#f3f4f6);color:#374151;font-size:.72rem;font-weight:600;padding:.28rem .55rem;border-radius:.2rem;cursor:pointer}
.sol-onu-port-config-btn svg{width:.85rem;height:.85rem;color:#00a65a}
.sol-onu-port-config-btn:hover{background:#fff;border-color:#9ca3af}
.sol-modal__header{display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;margin-bottom:1rem;padding-bottom:.75rem;border-bottom:1px solid #f3f4f6}
.sol-detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.65rem}
.sol-detail-grid--compact{gap:.5rem}
.sol-detail-item{display:flex;flex-direction:column;gap:.15rem;padding:.55rem .65rem;background:#f9fafb;border:1px solid #f3f4f6;border-radius:.5rem;min-width:0}
.sol-detail-item__label{font-size:.68rem;text-transform:uppercase;letter-spacing:.03em;color:#6b7280}
.sol-detail-item__value{font-size:.82rem;color:#111827;word-break:break-word}
.sol-detail-section{margin-top:.9rem;padding-top:.9rem;border-top:1px solid #f3f4f6}
.sol-detail-section__title{font-size:.75rem;font-weight:600;color:#374151;margin-bottom:.55rem}
.sol-authorize-summary{font-size:.78rem;color:#4b5563;background:#f9fafb;border:1px solid #f3f4f6;border-radius:.5rem;padding:.65rem .75rem;display:grid;gap:.2rem}
.sol-form-field{display:flex;flex-direction:column;gap:.25rem;font-size:.75rem;color:#374151}
.sol-form-input{border:1px solid #e5e7eb;border-radius:.5rem;padding:.5rem .65rem;font-size:.82rem;background:#fff}
.sol-modal__raw,.sol-modal__json{font-size:.72rem;background:#f9fafb;border:1px solid #e5e7eb;border-radius:.5rem;padding:.75rem;overflow:auto;white-space:pre-wrap;word-break:break-word;color:#374151;line-height:1.45;max-height:12rem}
.sol-tr069-admin-modal{width:min(28rem,100%);padding:0;overflow:hidden}
.sol-tr069-admin-modal__header{display:flex;align-items:center;justify-content:space-between;padding:.85rem 1rem;background:#f8fafc;border-bottom:1px solid #e5e7eb}
.sol-tr069-admin-modal__header h3{margin:0;font-size:1rem;font-weight:700;color:#111827}
.sol-tr069-admin-modal__close{border:0;background:transparent;font-size:1.35rem;line-height:1;color:#6b7280;cursor:pointer}
.sol-tr069-admin-modal__body{display:flex;flex-direction:column;gap:.85rem;padding:1rem}
.sol-tr069-admin-modal__error{margin:0;padding:.65rem 1rem;background:#fef2f2;color:#b91c1c;border-bottom:1px solid #fecaca;font-size:.8rem}
.sol-tr069-admin-field{display:flex;flex-direction:column;gap:.35rem;font-size:.82rem;color:#374151}
.sol-tr069-admin-field legend{font-size:.82rem;font-weight:700;color:#374151;margin-bottom:.35rem}
.sol-tr069-admin-radios{display:flex;flex-wrap:wrap;gap:.85rem}
.sol-tr069-admin-radios label{display:inline-flex;align-items:center;gap:.35rem;font-size:.82rem}
.sol-tr069-admin-check{display:flex;align-items:flex-start;gap:.5rem;font-size:.82rem;color:#2563eb}
.sol-tr069-admin-static{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.65rem}
.sol-tr069-admin-modal__hint{margin:0;font-size:.75rem;color:#6b7280;line-height:1.45}
.sol-tr069-admin-modal__footer{display:flex;justify-content:flex-end;gap:.5rem;padding:.85rem 1rem 1rem;border-top:1px solid #e5e7eb}
.sol-tr069-admin-modal__btn{border:0;border-radius:.2rem;padding:.45rem .9rem;font-size:.82rem;font-weight:600;cursor:pointer}
.sol-tr069-admin-modal__btn--muted{background:#4b5563;color:#fff}
.sol-tr069-admin-modal__btn--primary{background:#dc2626;color:#fff}
.sol-tr069-admin-modal__btn:disabled{opacity:.6;cursor:not-allowed}


.sol-filter-banner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.5rem 0.75rem;
  border-radius: 0.65rem;
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  color: #1e3a8a;
  font-size: 0.75rem;
}

</style>
