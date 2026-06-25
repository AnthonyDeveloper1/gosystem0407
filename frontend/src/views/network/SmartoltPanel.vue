<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import smartoltPortal from '@/services/smartoltPortal'
import smartoltApi from '@/services/smartolt'
import { useAuthStore } from '@/store/auth'
import { formatDateTimeLima } from '@/utils/dateFormat'

const router = useRouter()
const auth = useAuthStore()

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

const detailModal = ref(null)
const pendingDetailModal = ref(null)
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
})

const tabs = [
  { id: 'resumen', label: 'Resumen' },
  { id: 'configuradas', label: 'ONUs configuradas' },
  { id: 'no_configuradas', label: 'ONUs no configuradas' },
  { id: 'configuracion', label: 'Configuración' },
]

const summaryCards = computed(() => {
  const s = summary.value ?? {}
  const pwr = s.pwr_fail ?? 0
  const los = s.los ?? 0
  const na = s.na ?? 0
  const offlineSub = `PwrFail: ${pwr} / LoS: ${los} / N/A: ${na}`

  return [
    {
      key: 'waiting',
      title: 'Esperando autorización',
      value: s.waiting_authorization ?? 0,
      sub: `GPON: ${s.gpon_waiting ?? s.waiting_authorization ?? 0}`,
      tone: 'blue',
    },
    {
      key: 'online',
      title: 'Online',
      value: s.online ?? 0,
      sub: `Total autorizados: ${s.total_authorized ?? s.total_configured ?? 0}`,
      tone: 'green',
    },
    {
      key: 'offline',
      title: 'Total offline',
      value: s.offline ?? 0,
      sub: offlineSub,
      tone: 'dark',
    },
    {
      key: 'signal',
      title: 'Low signals',
      value: s.low_signal ?? 0,
      sub: `Warning: ${s.warning_signal ?? 0} / Critical: ${s.critical_signal ?? 0}`,
      tone: 'orange',
    },
  ]
})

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

const pendingDiagnostics = computed(() => unauthorized.value?.diagnostics ?? null)

const pendingSourceLabel = computed(() => unauthorized.value?.source_label ?? (unauthorized.value?.cached ? 'Caché' : 'SmartOLT en vivo'))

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
  return rows
})

function parseSignal(value) {
  if (value == null || value === '') return null
  const match = String(value).match(/-?\d+(?:\.\d+)?/)
  return match ? Number(match[0]) : null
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

function applyDashboard(data) {
  if (!data) return
  if (data.summary) summary.value = data.summary
  if (data.configured) configured.value = data.configured
  if (data.unauthorized) applyPendingPayload(data.unauthorized)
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
    const [dashboardRes, settingsRes] = await Promise.all([
      smartoltPortal.getDashboard({ refresh }),
      settingsResNeedsLoad() ? smartoltApi.getSettings() : Promise.resolve(null),
    ])
    applyDashboard(dashboardRes.data?.data)
    if (settingsRes) {
      settings.value = settingsRes.data?.data ?? settingsRes.data ?? settings.value
    }
    hasLoadedOnce.value = true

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
}

function openDetail(row) {
  detailModal.value = row
}

function closeDetail() {
  detailModal.value = null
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
      subtitle="Panel operativo de OLTs y ONUs. Los datos se consultan bajo demanda y se cachean temporalmente."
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

    <details class="sol-cache-banner mb-4">
      <summary class="sol-cache-banner__summary">Información de caché y límites de API</summary>
      <div class="sol-cache-banner__body">
        <div class="flex flex-wrap gap-x-4 gap-y-1 text-gray-700">
          <span><span class="font-medium text-gray-900">Última actualización correcta:</span> {{ formatCachedAt(cacheMeta?.last_successful_update) || 'Sin datos previos' }}</span>
          <span><span class="font-medium text-gray-900">Fuente:</span> {{ dataSourceLabel }}</span>
          <span>
            <span class="font-medium text-gray-900">Próxima actualización permitida:</span>
            <template v-if="cacheMeta?.minutes_until_refresh">
              en {{ cacheMeta.minutes_until_refresh }} min ({{ formatCachedAt(cacheMeta?.next_refresh_allowed_at) }})
            </template>
            <template v-else>Disponible ahora</template>
          </span>
          <span><span class="font-medium text-gray-900">Método usado:</span> {{ cacheMeta?.method_label || 'get_all_onus_details' }}</span>
          <span>
            <span class="font-medium text-gray-900">Llamadas/hora:</span>
            {{ cacheMeta?.calls_last_hour ?? 0 }} / {{ cacheMeta?.calls_limit_per_hour ?? 15 }}
          </span>
        </div>
        <p v-if="info && infoIsWarning" class="text-amber-800 mt-2 font-medium">{{ info }}</p>
        <p class="text-amber-800 mt-2 font-medium">
          {{ cacheMeta?.rate_limit_warning || 'Este método está limitado a 15 llamadas por hora.' }}
        </p>
        <p class="text-amber-700 mt-1">
          Los datos se sirven desde caché (mínimo 10 minutos). SmartOLT solo se consulta si no hay caché, venció, o usted actualiza manualmente tras el intervalo permitido.
        </p>
      </div>
    </details>

    <div class="sol-cards mb-4">
      <article v-for="card in summaryCards" :key="card.key" class="sol-card" :class="`sol-card--${card.tone}`">
        <p class="sol-card__title">{{ card.title }}</p>
        <p class="sol-card__value">{{ card.value }}</p>
        <p class="sol-card__sub">{{ card.sub }}</p>
      </article>
    </div>

    <div class="sol-tabs mb-4">
      <button
        v-for="tab in tabs"
        :key="tab.id"
        type="button"
        class="sol-tabs__btn"
        :class="{ 'sol-tabs__btn--active': activeTab === tab.id }"
        @click="activeTab = tab.id"
      >
        {{ tab.label }}
      </button>
    </div>

    <section v-if="activeTab === 'resumen'" class="card-compact sol-resumen-tab">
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
    </section>

    <section v-else-if="activeTab === 'configuradas'" class="card-compact">
      <div class="sol-filters mb-3">
        <input v-model="filters.search" type="search" class="input !text-xs" placeholder="Buscar SN, nombre, cliente, OLT…" />
        <select v-model="filters.olt" class="input !text-xs"><option value="">OLT</option><option v-for="v in filterOptions.olt" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.board" class="input !text-xs"><option value="">Board</option><option v-for="v in filterOptions.board" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.port" class="input !text-xs"><option value="">Puerto</option><option v-for="v in filterOptions.port" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.zone" class="input !text-xs"><option value="">Zona</option><option v-for="v in filterOptions.zone" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.onu_type" class="input !text-xs"><option value="">Tipo ONU</option><option v-for="v in filterOptions.onu_type" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.status" class="input !text-xs"><option value="">Estado</option><option v-for="v in filterOptions.status" :key="v" :value="v">{{ v }}</option></select>
        <select v-model="filters.signal" class="input !text-xs">
          <option value="">Señal</option>
          <option value="low">Baja (≤ -25 dBm)</option>
          <option value="critical">Crítica (≤ -27 dBm)</option>
        </select>
      </div>

      <p class="text-xs text-gray-500 mb-2">
        Mostrando {{ filteredConfigured.length }} de {{ configured.total ?? 0 }} ONUs configuradas
      </p>

      <div class="overflow-x-auto">
        <table class="sol-table">
          <thead>
            <tr>
              <th>Cliente</th>
              <th>ID</th>
              <th>SN / MAC</th>
              <th>OLT</th>
              <th>Estado</th>
              <th>Board</th>
              <th>Port</th>
              <th>Señal</th>
              <th>RX</th>
              <th>VLAN</th>
              <th>Tipo</th>
              <th>Autorización</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in filteredConfigured" :key="row.id ?? row.sn">
              <td>{{ row.customer_name || row.onu_name || '—' }}</td>
              <td class="font-mono text-xs">{{ row.id || '—' }}</td>
              <td class="font-mono text-xs">{{ row.sn || '—' }}</td>
              <td>{{ row.olt || '—' }}</td>
              <td><span :class="statusBadgeClass(row.status)">{{ row.status || '—' }}</span></td>
              <td>{{ row.board || '—' }}</td>
              <td>{{ row.port || '—' }}</td>
              <td>{{ row.signal || '—' }}</td>
              <td>{{ row.rx_signal || '—' }}</td>
              <td>{{ row.vlan || '—' }}</td>
              <td>{{ row.onu_type || '—' }}</td>
              <td>{{ row.authorization_date || '—' }}</td>
              <td><button type="button" class="btn-secondary !text-[11px] !py-1 !px-2" @click="openDetail(row)">Ver</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-else-if="activeTab === 'no_configuradas'" class="card-compact">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <div>
          <h3 class="text-sm font-semibold text-gray-900">ONUs no configuradas</h3>
          <p class="text-xs text-gray-500 mt-1">
            Pendientes detectadas por SmartOLT (esperando autorización / nuevas).
            Se consultan automáticamente al abrir el panel y cada 2 minutos en esta pestaña.
          </p>
        </div>
        <button
          type="button"
          class="btn-secondary !text-xs"
          :disabled="!canRefreshPending"
          @click="refreshPendingOnus"
        >
          {{ pendingRefreshButtonLabel }}
        </button>
      </div>

      <p v-if="pendingLoading || pendingRefreshing" class="text-sm text-gray-500 mb-3">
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

      <div class="text-xs border rounded-lg px-3 py-2 mb-4 bg-gray-50 border-gray-200">
        <p class="font-semibold text-gray-900 mb-2">Diagnóstico ONUs pendientes</p>
        <div class="grid md:grid-cols-2 gap-x-4 gap-y-1 text-gray-700">
          <p><span class="font-medium text-gray-900">Endpoint:</span> {{ pendingDiagnostics?.endpoint || unauthorized.endpoint || '—' }}</p>
          <p><span class="font-medium text-gray-900">URL llamada:</span> <span class="break-all">{{ pendingDiagnostics?.url_called || '—' }}</span></p>
          <p><span class="font-medium text-gray-900">Status code:</span> {{ pendingDiagnostics?.status_code ?? '—' }}</p>
          <p><span class="font-medium text-gray-900">Total registros:</span> {{ pendingDiagnostics?.total_records ?? unauthorized.total ?? 0 }}</p>
          <p><span class="font-medium text-gray-900">Fuente:</span> {{ pendingSourceLabel }}</p>
          <p><span class="font-medium text-gray-900">Caché:</span> {{ formatCachedAt(unauthorized.cached_at) || 'Sin datos previos' }}</p>
          <p class="md:col-span-2">
            <span class="font-medium text-gray-900">Respuesta resumida:</span>
            {{ pendingDiagnostics?.response_summary || '—' }}
          </p>
          <p v-if="pendingDiagnostics?.smartolt_message || unauthorized.message" class="md:col-span-2">
            <span class="font-medium text-gray-900">Mensaje SmartOLT:</span>
            {{ pendingDiagnostics?.smartolt_message || unauthorized.message }}
          </p>
          <p v-if="pendingDiagnostics?.authorizations_report_note" class="md:col-span-2 text-amber-800">
            {{ pendingDiagnostics.authorizations_report_note }}
          </p>
        </div>
      </div>

      <p v-if="unauthorized.message && !unauthorized.items?.length" class="text-sm text-gray-600 mb-3">{{ unauthorized.message }}</p>
      <p v-else-if="!pendingLoading && !unauthorized.items?.length" class="text-sm text-gray-600 mb-3">Ninguna ONU pendiente de autorización.</p>

      <div v-if="unauthorized.items?.length" class="overflow-x-auto">
        <table class="sol-table">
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
            <tr v-for="row in unauthorized.items" :key="row.id ?? row.sn">
              <td class="font-mono text-xs">{{ row.sn || '—' }}</td>
              <td>{{ row.olt || '—' }}</td>
              <td>{{ row.board || '—' }}</td>
              <td>{{ row.port || '—' }}</td>
              <td>{{ row.pon || '—' }}</td>
              <td>{{ row.pon_type || '—' }}</td>
              <td>{{ row.detected_at || '—' }}</td>
              <td><span :class="statusBadgeClass(row.status)">{{ row.status || '—' }}</span></td>
              <td><button type="button" class="btn-secondary !text-[11px] !py-1 !px-2" @click="openPendingDetail(row)">Ver</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-else class="card-compact">
      <h3 class="text-sm font-semibold text-gray-900 mb-3">Configuración SmartOLT</h3>
      <div class="grid md:grid-cols-2 gap-3 text-sm mb-4">
        <div class="sol-stat-row"><span>Integración activa</span><strong>{{ settings?.is_enabled ? 'Sí' : 'No' }}</strong></div>
        <div class="sol-stat-row"><span>URL base</span><strong class="break-all">{{ settings?.base_url || '—' }}</strong></div>
        <div class="sol-stat-row"><span>Última prueba</span><strong>{{ settings?.last_test_status === 'connected' ? 'Conectado' : settings?.last_test_status === 'error' ? 'Error' : 'No probado' }}</strong></div>
        <div class="sol-stat-row"><span>Fecha última prueba</span><strong>{{ formatCachedAt(settings?.last_test_at) || '—' }}</strong></div>
      </div>
      <p v-if="settings?.last_test_message" class="text-xs text-gray-600 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2 mb-4">{{ settings.last_test_message }}</p>
      <button type="button" class="btn-primary !text-xs" @click="goToSettings">Ir a Configuración SmartOLT</button>
    </section>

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

    <div v-if="detailModal" class="sol-modal-backdrop" @click.self="closeDetail">
      <div class="sol-modal">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-sm font-semibold text-gray-900">Detalle ONU</h3>
          <button type="button" class="btn-secondary !text-xs" @click="closeDetail">Cerrar</button>
        </div>
        <pre class="sol-modal__json">{{ JSON.stringify(detailModal, null, 2) }}</pre>
      </div>
    </div>
  </div>
</template>

<style scoped>
.sol-panel {
  background: #f3f4f6;
}

.sol-cache-banner {
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  background: #fff;
}

.sol-cache-banner__summary {
  cursor: pointer;
  list-style: none;
  font-size: 0.75rem;
  font-weight: 600;
  color: #6b7280;
  padding: 0.55rem 0.75rem;
  user-select: none;
}

.sol-cache-banner__summary::-webkit-details-marker {
  display: none;
}

.sol-cache-banner__summary::before {
  content: '▸';
  display: inline-block;
  margin-right: 0.4rem;
  color: #9ca3af;
  transition: transform 0.15s ease;
}

.sol-cache-banner[open] .sol-cache-banner__summary::before {
  transform: rotate(90deg);
}

.sol-cache-banner__body {
  font-size: 0.75rem;
  padding: 0 0.75rem 0.75rem;
  border-top: 1px solid #f3f4f6;
  background: #fffbeb;
}

.sol-cards {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.75rem;
}

@media (max-width: 1100px) {
  .sol-cards {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .sol-cards {
    grid-template-columns: 1fr;
  }
}

.sol-card {
  position: relative;
  overflow: hidden;
  border: none;
  border-radius: 3px;
  padding: 0.85rem 1rem 0.75rem;
  color: #fff;
  min-height: 7.5rem;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.14);
}

.sol-card::after {
  content: '';
  position: absolute;
  right: 0.65rem;
  top: 0.65rem;
  width: 3.75rem;
  height: 3.75rem;
  border: 3px solid rgba(255, 255, 255, 0.22);
  border-radius: 50%;
  opacity: 0.45;
  pointer-events: none;
}

.sol-card--blue { background: #00c0ef; }
.sol-card--green { background: #00a65a; }
.sol-card--dark { background: #444; }
.sol-card--orange { background: #f39c12; }

.sol-card__title {
  position: relative;
  z-index: 1;
  font-size: 0.72rem;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: rgba(255, 255, 255, 0.95);
  font-weight: 700;
  margin: 0;
}

.sol-card__value {
  position: relative;
  z-index: 1;
  font-size: 2.1rem;
  font-weight: 700;
  line-height: 1.1;
  margin: 0.35rem 0 0;
  color: #fff;
}

.sol-card__sub {
  position: relative;
  z-index: 1;
  font-size: 0.7rem;
  color: rgba(255, 255, 255, 0.92);
  margin: 0.55rem 0 0;
  padding-top: 0.45rem;
  border-top: 1px solid rgba(255, 255, 255, 0.28);
}

.sol-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 0.75rem;
  padding: 0.35rem;
}

.sol-tabs__btn {
  font-size: 0.78rem;
  padding: 0.45rem 0.8rem;
  border-radius: 0.5rem;
  color: #4b5563;
}

.sol-tabs__btn--active {
  background: #111827;
  color: #fff;
}

.sol-filters {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));
  gap: 0.5rem;
}

.sol-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.72rem;
}

.sol-table th,
.sol-table td {
  border-bottom: 1px solid #e5e7eb;
  padding: 0.45rem 0.5rem;
  text-align: left;
  white-space: nowrap;
}

.sol-table th {
  background: #f9fafb;
  color: #6b7280;
  font-weight: 600;
}

.sol-table tbody tr:hover {
  background: #f9fafb;
}

.sol-badge {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  padding: 0.1rem 0.45rem;
  font-size: 0.68rem;
  font-weight: 600;
}

.sol-badge--online { background: #d1fae5; color: #047857; }
.sol-badge--offline { background: #fee2e2; color: #b91c1c; }
.sol-badge--pending { background: #fef3c7; color: #b45309; }
.sol-badge--neutral { background: #f3f4f6; color: #4b5563; }

.sol-resumen-tab {
  padding: 0.75rem 1rem;
}

.sol-tech-accordion {
  border: 1px solid #e5e7eb;
  border-radius: 0.75rem;
  background: #fff;
}

.sol-tech-accordion__summary {
  cursor: pointer;
  list-style: none;
  font-size: 0.82rem;
  font-weight: 600;
  color: #374151;
  padding: 0.75rem 1rem;
  user-select: none;
}

.sol-tech-accordion__summary::-webkit-details-marker {
  display: none;
}

.sol-tech-accordion__summary::before {
  content: '▸';
  display: inline-block;
  margin-right: 0.45rem;
  color: #6b7280;
  transition: transform 0.15s ease;
}

.sol-tech-accordion[open] .sol-tech-accordion__summary::before {
  transform: rotate(90deg);
}

.sol-tech-accordion__body {
  padding: 0 1rem 1rem;
  border-top: 1px solid #f3f4f6;
}

.sol-stat-row {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.55rem 0.7rem;
  background: #f9fafb;
  border: 1px solid #f3f4f6;
  border-radius: 0.5rem;
}

.sol-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 50;
  padding: 1rem;
}

.sol-modal {
  width: min(40rem, 100%);
  max-height: 80vh;
  overflow: auto;
  background: #fff;
  border-radius: 0.75rem;
  padding: 1rem;
  box-shadow: 0 10px 30px rgba(15, 23, 42, 0.2);
}

.sol-modal--pending {
  width: min(34rem, 100%);
}

.sol-modal__header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 1rem;
  padding-bottom: 0.75rem;
  border-bottom: 1px solid #f3f4f6;
}

.sol-detail-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.65rem;
}

.sol-detail-grid--compact {
  gap: 0.5rem;
}

.sol-detail-item {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  padding: 0.55rem 0.65rem;
  background: #f9fafb;
  border: 1px solid #f3f4f6;
  border-radius: 0.5rem;
  min-width: 0;
}

.sol-detail-item__label {
  font-size: 0.68rem;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: #6b7280;
}

.sol-detail-item__value {
  font-size: 0.82rem;
  color: #111827;
  word-break: break-word;
}

.sol-detail-section {
  margin-top: 0.9rem;
  padding-top: 0.9rem;
  border-top: 1px solid #f3f4f6;
}

.sol-detail-section__title {
  font-size: 0.75rem;
  font-weight: 600;
  color: #374151;
  margin-bottom: 0.55rem;
}

.sol-authorize-summary {
  font-size: 0.78rem;
  color: #4b5563;
  background: #f9fafb;
  border: 1px solid #f3f4f6;
  border-radius: 0.5rem;
  padding: 0.65rem 0.75rem;
  display: grid;
  gap: 0.2rem;
}

.sol-form-field {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.75rem;
  color: #374151;
}

.sol-form-input {
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  padding: 0.5rem 0.65rem;
  font-size: 0.82rem;
  background: #fff;
}

.sol-modal__raw,
.sol-modal__json {
  font-size: 0.72rem;
  background: #f9fafb;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  padding: 0.75rem;
  overflow: auto;
  white-space: pre-wrap;
  word-break: break-word;
  color: #374151;
  line-height: 1.45;
  max-height: 12rem;
}
</style>
