<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import RouterFormModal from '@/components/routers-subredes/RouterFormModal.vue'
import PoolFormModal from '@/components/routers-subredes/PoolFormModal.vue'
import settingsApi from '@/services/settings'
import ipPoolsApi from '@/services/ipPools'
import { formatDateTimeLima } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const VERIFY_KEY = 'gosystems_router_verified'

const routers = ref([])
const pools = ref([])
const hosts = ref([])
const hostsPagination = ref({ current_page: 1, last_page: 1, total: 0 })

const loadingRouters = ref(true)
const loadingPools = ref(false)
const loadingHosts = ref(false)
const savingRouter = ref(false)
const savingPool = ref(false)
const testingRouterId = ref(null)

const selectedRouterId = ref(null)
const selectedPoolId = ref(null)

const routerSearch = ref('')
const poolSearch = ref('')
const hostSearch = ref('')

const verifyStatus = ref({})

const showRouterModal = ref(false)
const editingRouter = ref(null)
const showPoolModal = ref(false)
const editingPool = ref(null)

const routerSummary = ref(null)
const routerLiveStatus = ref({})
const hostsFetchError = ref('')

const formatDate = formatDateTimeLima

function normalizeId(id) {
  if (id === null || id === undefined || id === '') return null
  const n = Number(id)
  return Number.isNaN(n) ? id : n
}

function sameId(a, b) {
  return normalizeId(a) === normalizeId(b)
}

const selectedRouter = computed(() => routers.value.find((r) => sameId(r.id, selectedRouterId.value)) ?? null)
const selectedPool = computed(() => pools.value.find((p) => sameId(p.id, selectedPoolId.value)) ?? null)

const currentLiveStatus = computed(() => {
  if (!selectedRouterId.value) return null
  return routerLiveStatus.value[selectedRouterId.value] ?? null
})

const filteredRouters = computed(() => {
  const q = routerSearch.value.trim().toLowerCase()
  if (!q) return routers.value
  return routers.value.filter((r) =>
    r.name?.toLowerCase().includes(q)
    || r.host?.toLowerCase().includes(q)
    || r.username?.toLowerCase().includes(q),
  )
})

const filteredPools = computed(() => {
  const q = poolSearch.value.trim().toLowerCase()
  if (!q) return pools.value
  return pools.value.filter((p) =>
    p.nombre?.toLowerCase().includes(q)
    || p.rango_inicio?.includes(q)
    || p.rango_fin?.includes(q),
  )
})

const estadoPoolClass = {
  activo: 'tech-badge tech-badge--success',
  inactivo: 'tech-badge tech-badge--muted',
}

const estadoHostClass = {
  disponible: 'tech-badge tech-badge--cyan',
  ocupado: 'tech-badge tech-badge--warning',
  reservado: 'tech-badge tech-badge--violet',
}

function loadVerifyData() {
  try {
    verifyStatus.value = JSON.parse(localStorage.getItem(VERIFY_KEY) || '{}')
  } catch {
    verifyStatus.value = {}
  }
}

function saveVerify(id, ok, message = '') {
  verifyStatus.value[id] = { ok, at: new Date().toISOString(), message }
  localStorage.setItem(VERIFY_KEY, JSON.stringify(verifyStatus.value))
}

function apiStatus(routerId) {
  const live = routerLiveStatus.value[routerId]
  if (live?.success === true) return { label: 'Conectado', badge: 'tech-badge tech-badge--success' }
  if (live?.success === false) return { label: 'Desconectado', badge: 'tech-badge tech-badge--danger' }
  const v = verifyStatus.value[routerId]
  if (v?.ok === true) return { label: 'Conectado', badge: 'tech-badge tech-badge--success' }
  if (v?.ok === false) return { label: 'Desconectado', badge: 'tech-badge tech-badge--danger' }
  return { label: 'Sin probar', badge: 'tech-badge tech-badge--muted' }
}

function formatBytes(bytes) {
  if (!bytes || bytes <= 0) return '—'
  const mb = bytes / (1024 * 1024)
  if (mb >= 1024) return `${(mb / 1024).toFixed(1)} GB`
  return `${mb.toFixed(1)} MB`
}

function hostsEmptyMessage() {
  if (hostSearch.value.trim()) return 'No se encontraron hosts para la búsqueda.'
  return 'Esta subred no tiene hosts generados.'
}

function poolPrefix(pool) {
  if (!pool?.rango_inicio) return '—'
  const parts = pool.rango_inicio.split('.')
  if (parts.length === 4) return `${parts[0]}.${parts[1]}.${parts[2]}.0/24`
  return '—'
}

function hostPrefix(addr) {
  return poolPrefix(selectedPool.value) || '—'
}

function flash(msg, isError = false) {
  if (isError) {
    goToast.error(msg)
  } else {
    goToast.success(msg)
  }
}

function requireSelection(item, label) {
  if (!item) {
    flash(`Seleccione un ${label} de la lista.`, true)
    return false
  }
  return true
}

async function fetchRouters() {
  loadingRouters.value = true
  try {
    const { data } = await settingsApi.getRouters()
    routers.value = data
    if (selectedRouterId.value && !routers.value.some((r) => sameId(r.id, selectedRouterId.value))) {
      selectedRouterId.value = null
      routerSummary.value = null
      pools.value = []
      selectedPoolId.value = null
      hosts.value = []
    }
  } catch {
    flash('No se pudieron cargar los routers.', true)
  } finally {
    loadingRouters.value = false
  }
}

async function loadRouterSummary() {
  if (!selectedRouterId.value) {
    routerSummary.value = null
    return
  }
  try {
    const { data } = await settingsApi.getRouterSummary(selectedRouterId.value)
    routerSummary.value = data.data
  } catch {
    routerSummary.value = selectedRouter.value
  }
}

async function fetchPools() {
  if (!selectedRouterId.value) {
    pools.value = []
    return
  }
  loadingPools.value = true
  try {
    const { data } = await ipPoolsApi.list({ router_id: selectedRouterId.value })
    pools.value = data.data ?? []
    if (selectedPoolId.value && !pools.value.some((p) => sameId(p.id, selectedPoolId.value))) {
      selectedPoolId.value = null
      hosts.value = []
    }
  } catch {
    flash('No se pudieron cargar las subredes.', true)
    pools.value = []
  } finally {
    loadingPools.value = false
  }
}

async function fetchHosts(page = 1) {
  if (!selectedPoolId.value) {
    hosts.value = []
    hostsFetchError.value = ''
    return
  }
  loadingHosts.value = true
  hostsFetchError.value = ''
  try {
    const params = { page, per_page: 100 }
    if (hostSearch.value.trim()) params.search = hostSearch.value.trim()
    const { data } = await ipPoolsApi.addresses(selectedPoolId.value, params)
    hosts.value = data.data ?? []
    hostsPagination.value = {
      current_page: data.current_page,
      last_page: data.last_page,
      total: data.total,
    }
  } catch (e) {
    hostsFetchError.value = e.response?.data?.message ?? 'No se pudieron cargar los hosts.'
    hosts.value = []
  } finally {
    loadingHosts.value = false
  }
}

function selectRouter(router) {
  selectedRouterId.value = normalizeId(router.id)
  selectedPoolId.value = null
  hosts.value = []
  hostsFetchError.value = ''
}

function selectPool(pool) {
  selectedPoolId.value = normalizeId(pool.id)
  hostSearch.value = ''
  fetchHosts(1)
}

function openCreateRouter() {
  editingRouter.value = null
  showRouterModal.value = true
}

function openEditRouter() {
  if (!requireSelection(selectedRouter.value, 'router')) return
  editingRouter.value = { ...selectedRouter.value }
  showRouterModal.value = true
}

async function saveRouter(form) {
  savingRouter.value = true
  try {
    const payload = {
      name: form.name,
      host: form.host,
      port: form.port,
      username: form.username,
      use_tls: form.use_tls,
      is_active: form.is_active,
    }
    if (form.password) payload.password = form.password

    if (editingRouter.value?.id) {
      if (!payload.password) delete payload.password
      const { data } = await settingsApi.updateRouter(editingRouter.value.id, payload)
      flash(data.message ?? 'Router actualizado.')
      selectedRouterId.value = data.router?.id ?? editingRouter.value.id
    } else {
      if (!form.password) {
        flash('La contraseña es obligatoria al registrar un router.', true)
        return
      }
      payload.password = form.password
      const { data } = await settingsApi.createRouter(payload)
      flash(data.message ?? 'Router registrado.')
      selectedRouterId.value = data.router?.id ?? null
    }
    showRouterModal.value = false
    editingRouter.value = null
    await fetchRouters()
    await loadRouterSummary()
    await fetchPools()
  } catch (e) {
    flash(e.response?.data?.message ?? 'Error al guardar router.', true)
  } finally {
    savingRouter.value = false
  }
}

async function deleteSelectedRouter() {
  if (!requireSelection(selectedRouter.value, 'router')) return
  const r = selectedRouter.value
  if (!confirm(`¿Eliminar el router "${r.name}"? Solo es posible si no tiene subredes asociadas.`)) return
  try {
    const { data } = await settingsApi.deleteRouter(r.id)
    flash(data.message ?? 'Router eliminado.')
    delete verifyStatus.value[r.id]
    localStorage.setItem(VERIFY_KEY, JSON.stringify(verifyStatus.value))
    selectedRouterId.value = null
    selectedPoolId.value = null
    routerSummary.value = null
    pools.value = []
    hosts.value = []
    await fetchRouters()
  } catch (e) {
    flash(e.response?.data?.message ?? 'No se pudo eliminar el router.', true)
  }
}

function isRouterStatusInfrastructureError(error) {
  const status = error?.response?.status
  if (!error?.response) return true
  if (status === 404) return true
  if (status >= 500) return true
  return false
}

function applyRouterStatus(id, data, { persistVerify = true } = {}) {
  routerLiveStatus.value[id] = {
    success: data.success,
    status: data.status ?? (data.success ? 'connected' : 'disconnected'),
    checked_at: data.checked_at ?? new Date().toISOString(),
    data: data.data ?? null,
    message: data.message ?? null,
  }
  if (!persistVerify) return
  if (data.success) {
    saveVerify(id, true, data.data?.identity || data.message || 'Conectado')
  } else if (data.status === 'disconnected') {
    saveVerify(id, false, data.message || 'No se pudo conectar al router MikroTik.')
  }
}

async function fetchRouterStatus(routerId = selectedRouterId.value) {
  if (!routerId) return
  testingRouterId.value = routerId
  try {
    const { data } = await settingsApi.getRouterStatus(routerId)
    applyRouterStatus(routerId, data)
    if (data.success) {
      flash(`Estado actualizado: ${data.data?.identity || selectedRouter.value?.name || 'OK'}`)
    } else {
      flash(data.message || 'No se pudo conectar al router MikroTik.', true)
    }
  } catch (e) {
    if (isRouterStatusInfrastructureError(e)) {
      flash('No se pudo consultar el estado del router.', true)
      return
    }
    const msg = e.response?.data?.message ?? 'No se pudo consultar el estado del router.'
    flash(msg, true)
  } finally {
    testingRouterId.value = null
  }
}

async function testSelectedRouter() {
  const id = editingRouter.value?.id ?? selectedRouterId.value
  if (!id) return
  testingRouterId.value = id
  try {
    const { data } = await settingsApi.testRouter(id)
    applyRouterStatus(id, data)
    if (data.success) {
      flash(data.message)
    } else {
      flash(data.message || 'No se pudo conectar al router MikroTik.', true)
    }
  } catch (e) {
    if (isRouterStatusInfrastructureError(e)) {
      flash('No se pudo consultar el estado del router.', true)
      return
    }
    const msg = e.response?.data?.message ?? 'No se pudo conectar al router MikroTik.'
    applyRouterStatus(id, { success: false, status: 'disconnected', message: msg })
    flash(msg, true)
  } finally {
    testingRouterId.value = null
  }
}

function openCreatePool() {
  if (!requireSelection(selectedRouter.value, 'router')) return
  editingPool.value = null
  showPoolModal.value = true
}

function openEditPool() {
  if (!requireSelection(selectedPool.value, 'subred')) return
  editingPool.value = { ...selectedPool.value }
  showPoolModal.value = true
}

async function savePool(payload) {
  savingPool.value = true
  try {
    if (editingPool.value?.id) {
      const { data } = await ipPoolsApi.update(editingPool.value.id, payload)
      flash(data.message ?? 'Subred actualizada.')
      selectedPoolId.value = data.data?.id ?? editingPool.value.id
    } else {
      const { data } = await ipPoolsApi.create(payload)
      flash(data.message ?? 'Subred registrada.')
      selectedPoolId.value = data.data?.id ?? null
    }
    showPoolModal.value = false
    editingPool.value = null
    await fetchPools()
    await loadRouterSummary()
    if (selectedPoolId.value) await fetchHosts(1)
  } catch (e) {
    flash(e.response?.data?.message ?? 'Error al guardar subred.', true)
  } finally {
    savingPool.value = false
  }
}

async function deleteSelectedPool() {
  if (!requireSelection(selectedPool.value, 'subred')) return
  const p = selectedPool.value
  if (!p.can_delete) {
    flash('No se puede eliminar: la subred tiene IPs ocupadas, reservadas o clientes asociados.', true)
    return
  }
  if (!confirm(`¿Eliminar la subred "${p.nombre}" y todas sus direcciones?`)) return
  try {
    const { data } = await ipPoolsApi.remove(p.id)
    flash(data.message ?? 'Subred eliminada.')
    selectedPoolId.value = null
    hosts.value = []
    await fetchPools()
    await loadRouterSummary()
  } catch (e) {
    flash(e.response?.data?.message ?? 'No se pudo eliminar la subred.', true)
  }
}

let hostSearchTimer = null
watch(hostSearch, () => {
  clearTimeout(hostSearchTimer)
  hostSearchTimer = setTimeout(() => {
    if (selectedPoolId.value) fetchHosts(1)
  }, 300)
})

watch(selectedRouterId, async () => {
  await loadRouterSummary()
  await fetchPools()
})

watch(selectedPoolId, () => {
  if (selectedPoolId.value) fetchHosts(1)
  else hosts.value = []
})

onMounted(() => {
  loadVerifyData()
  fetchRouters()
})
</script>

<template>
  <div class="page-content tech-module" data-module="tech">
    <ModuleHeader
      eyebrow="General"
      title="Routers y subredes"
      subtitle="Gestión operativa de routers MikroTik, subredes e IPs"
    />

    <div class="tech-module__grid">
      <!-- ROUTERS -->
      <section class="tech-panel">
        <header class="tech-panel__head">
          <h2 class="tech-panel__title">Routers</h2>
          <div class="tech-panel__actions">
            <input v-model="routerSearch" type="text" class="tech-panel__search tech-input" placeholder="Buscar..." />
            <button type="button" class="tech-btn tech-btn--primary" @click="openCreateRouter">Registrar</button>
            <button type="button" class="tech-btn" @click="openEditRouter">Editar</button>
            <button type="button" class="tech-btn tech-btn--danger" @click="deleteSelectedRouter">Eliminar</button>
          </div>
        </header>
        <div class="tech-panel__body">
          <div v-if="loadingRouters" class="tech-empty">Cargando routers...</div>
          <div v-else-if="!filteredRouters.length" class="tech-empty">
            <svg class="tech-empty__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2" />
            </svg>
            No hay routers registrados.
          </div>
          <table v-else class="tech-table">
            <thead>
              <tr>
                <th class="w-8">#</th>
                <th>Nombre</th>
                <th>IP / Host</th>
                <th>Estado API</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(r, idx) in filteredRouters"
                :key="r.id"
                :class="{ 'tech-row--selected': sameId(selectedRouterId, r.id) }"
                class="tech-row"
                @click="selectRouter(r)"
              >
                <td class="tech-table__num">{{ idx + 1 }}</td>
                <td>
                  <div class="font-semibold text-sm">{{ r.name }}</div>
                  <span v-if="!r.is_active" class="tech-badge tech-badge--warning !text-[9px] !py-0">Inactivo</span>
                </td>
                <td class="tech-table__mono">{{ r.host }}</td>
                <td>
                  <span :class="apiStatus(r.id).badge">{{ apiStatus(r.id).label }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- INFORMACIÓN ROUTER -->
      <section class="tech-panel">
        <header class="tech-panel__head">
          <h2 class="tech-panel__title">Información de router</h2>
          <div v-if="selectedRouter" class="tech-panel__actions">
            <button
              type="button"
              class="tech-btn tech-btn--primary"
              :disabled="testingRouterId === selectedRouter.id"
              @click="fetchRouterStatus(selectedRouter.id)"
            >
              {{ testingRouterId === selectedRouter.id ? 'Consultando...' : 'Ver estado' }}
            </button>
            <button
              type="button"
              class="tech-btn"
              :disabled="testingRouterId === selectedRouter.id"
              @click="testSelectedRouter"
            >
              Probar API
            </button>
          </div>
        </header>
        <div class="tech-panel__body">
          <div v-if="!selectedRouter" class="tech-empty">
            <svg class="tech-empty__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122" />
            </svg>
            Seleccione un router
          </div>
          <div v-else class="tech-info">
            <div class="tech-info__fixed">
              <div class="tech-info__hero">
                <div class="tech-info__icon" aria-hidden="true">
                  <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2" />
                  </svg>
                </div>
                <div class="tech-info__hero-text">
                  <h3 class="tech-info__name">{{ selectedRouter.name }}</h3>
                  <p class="tech-info__host">{{ selectedRouter.host }}:{{ selectedRouter.port }}</p>
                  <div class="tech-info__badges">
                    <span :class="apiStatus(selectedRouter.id).badge">{{ apiStatus(selectedRouter.id).label }}</span>
                    <span :class="selectedRouter.is_active ? 'tech-badge tech-badge--success' : 'tech-badge tech-badge--muted'">
                      {{ selectedRouter.is_active ? 'Activo' : 'Inactivo' }}
                    </span>
                  </div>
                </div>
              </div>

              <div class="tech-stat-grid">
                <div class="tech-stat-chip">
                  <span class="tech-stat-chip__label">Subredes</span>
                  <span class="tech-stat-chip__value">{{ routerSummary?.pools_count ?? pools.length }}</span>
                </div>
                <div class="tech-stat-chip tech-stat-chip--info">
                  <span class="tech-stat-chip__label">Total IPs</span>
                  <span class="tech-stat-chip__value">{{ routerSummary?.total_ips ?? 0 }}</span>
                </div>
                <div class="tech-stat-chip tech-stat-chip--ok">
                  <span class="tech-stat-chip__label">Disponibles</span>
                  <span class="tech-stat-chip__value">{{ routerSummary?.disponibles ?? 0 }}</span>
                </div>
                <div class="tech-stat-chip tech-stat-chip--hot">
                  <span class="tech-stat-chip__label">Ocupadas</span>
                  <span class="tech-stat-chip__value">{{ routerSummary?.ocupadas ?? 0 }}</span>
                </div>
                <div class="tech-stat-chip tech-stat-chip--warn">
                  <span class="tech-stat-chip__label">Reservadas</span>
                  <span class="tech-stat-chip__value">{{ routerSummary?.reservadas ?? 0 }}</span>
                </div>
              </div>
            </div>

            <div class="tech-info__scroll">
              <dl class="tech-info__details">
                <div class="tech-info__row"><dt>Usuario API</dt><dd>{{ selectedRouter.username }}</dd></div>
                <div class="tech-info__row"><dt>TLS</dt><dd>{{ selectedRouter.use_tls ? 'Sí' : 'No' }}</dd></div>
                <div class="tech-info__row">
                  <dt>Última consulta</dt>
                  <dd>{{ formatDate(currentLiveStatus?.checked_at || verifyStatus[selectedRouter.id]?.at) || '—' }}</dd>
                </div>
              </dl>

              <p v-if="testingRouterId === selectedRouter.id" class="tech-info__loading">Consultando estado del router…</p>

              <div v-else-if="currentLiveStatus?.success && currentLiveStatus.data" class="tech-info__live">
                <h4 class="tech-info__live-title">Estado en vivo</h4>
                <div class="tech-live-grid">
                  <div class="tech-live-metric">
                    <span class="tech-live-metric__label">CPU</span>
                    <span class="tech-live-metric__value">
                      {{ currentLiveStatus.data.cpu_load != null ? `${currentLiveStatus.data.cpu_load}%` : '—' }}
                    </span>
                  </div>
                  <div class="tech-live-metric">
                    <span class="tech-live-metric__label">RAM</span>
                    <span class="tech-live-metric__value">
                      {{ formatBytes(currentLiveStatus.data.used_memory) }}
                      / {{ formatBytes(currentLiveStatus.data.total_memory) }}
                    </span>
                  </div>
                  <div class="tech-live-metric">
                    <span class="tech-live-metric__label">RouterOS</span>
                    <span class="tech-live-metric__value">{{ currentLiveStatus.data.routeros_version || '—' }}</span>
                  </div>
                  <div class="tech-live-metric">
                    <span class="tech-live-metric__label">Uptime</span>
                    <span class="tech-live-metric__value">{{ currentLiveStatus.data.uptime || '—' }}</span>
                  </div>
                  <div class="tech-live-metric">
                    <span class="tech-live-metric__label">Fecha</span>
                    <span class="tech-live-metric__value">{{ currentLiveStatus.data.date || '—' }}</span>
                  </div>
                  <div class="tech-live-metric">
                    <span class="tech-live-metric__label">Hora</span>
                    <span class="tech-live-metric__value">{{ currentLiveStatus.data.time || '—' }}</span>
                  </div>
                  <div class="tech-live-metric">
                    <span class="tech-live-metric__label">Board / modelo</span>
                    <span class="tech-live-metric__value">{{ currentLiveStatus.data.board_name || '—' }}</span>
                  </div>
                  <div class="tech-live-metric">
                    <span class="tech-live-metric__label">Arquitectura</span>
                    <span class="tech-live-metric__value">{{ currentLiveStatus.data.architecture || '—' }}</span>
                  </div>
                  <div class="tech-live-metric tech-live-metric--wide">
                    <span class="tech-live-metric__label">Identidad</span>
                    <span class="tech-live-metric__value">{{ currentLiveStatus.data.identity || '—' }}</span>
                  </div>
                </div>
              </div>
              <div v-else-if="currentLiveStatus && !currentLiveStatus.success" class="tech-info__error">
                {{ currentLiveStatus.message || 'No se pudo conectar al router MikroTik.' }}
              </div>
              <p v-else class="tech-info__hint">Pulse «Ver estado» para consultar métricas en vivo del router.</p>
            </div>
          </div>
        </div>
      </section>

      <!-- SUBREDES -->
      <section class="tech-panel">
        <header class="tech-panel__head">
          <h2 class="tech-panel__title">Subredes</h2>
          <div class="tech-panel__actions">
            <input v-model="poolSearch" type="text" class="tech-panel__search tech-input" placeholder="Buscar..." :disabled="!selectedRouter" />
            <button type="button" class="tech-btn tech-btn--primary" :disabled="!selectedRouter" @click="openCreatePool">Registrar</button>
            <button type="button" class="tech-btn" :disabled="!selectedPool" @click="openEditPool">Editar</button>
            <button type="button" class="tech-btn tech-btn--danger" :disabled="!selectedPool" @click="deleteSelectedPool">Eliminar</button>
          </div>
        </header>
        <div class="tech-panel__body">
          <div v-if="!selectedRouter" class="tech-empty">Seleccione un router</div>
          <div v-else-if="loadingPools" class="tech-empty">Cargando subredes...</div>
          <div v-else-if="!filteredPools.length" class="tech-empty">Sin subredes para este router.</div>
          <table v-else class="tech-table">
            <thead>
              <tr>
                <th class="w-8">#</th>
                <th>Nombre</th>
                <th>Subred / rango</th>
                <th>Uso</th>
                <th class="text-right">Total</th>
                <th class="text-right">Disp.</th>
                <th class="text-right">Ocup.</th>
                <th class="text-right">Res.</th>
                <th>Estado</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(p, idx) in filteredPools"
                :key="p.id"
                :class="{ 'tech-row--selected': sameId(selectedPoolId, p.id) }"
                class="tech-row"
                @click="selectPool(p)"
              >
                <td class="tech-table__num">{{ idx + 1 }}</td>
                <td class="font-semibold text-sm">{{ p.nombre }}</td>
                <td class="tech-table__mono whitespace-nowrap">{{ p.rango_inicio }} – {{ p.rango_fin }}</td>
                <td><span class="tech-badge tech-badge--primary">{{ p.uso }}</span></td>
                <td class="text-right tech-table__metric">{{ p.total_ips }}</td>
                <td class="text-right tech-table__metric tech-table__metric--ok">{{ p.disponibles }}</td>
                <td class="text-right tech-table__metric tech-table__metric--hot">{{ p.ocupadas }}</td>
                <td class="text-right tech-table__metric tech-table__metric--warn">{{ p.reservadas }}</td>
                <td>
                  <span :class="estadoPoolClass[p.estado]">{{ p.estado }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- HOSTS -->
      <section class="tech-panel">
        <header class="tech-panel__head">
          <h2 class="tech-panel__title">Hosts</h2>
          <div class="tech-panel__actions">
            <input
              v-model="hostSearch"
              type="text"
              class="tech-panel__search tech-input"
              placeholder="Buscar IP o cliente..."
              :disabled="!selectedPoolId"
            />
          </div>
        </header>
        <div class="tech-panel__body tech-panel__body--stack">
          <div v-if="!selectedPoolId" class="tech-empty">Seleccione una subred</div>
          <div v-else-if="loadingHosts" class="tech-empty">Cargando hosts...</div>
          <div v-else-if="hostsFetchError" class="tech-empty tech-empty--error">{{ hostsFetchError }}</div>
          <div v-else-if="!hosts.length" class="tech-empty">{{ hostsEmptyMessage() }}</div>
          <table v-else class="tech-table">
            <thead>
              <tr>
                <th class="w-8">#</th>
                <th>Host / IP</th>
                <th>Prefijo</th>
                <th>Estado</th>
                <th>Cliente / doc.</th>
                <th>Nombre cliente</th>
                <th>Usuario PPPoE</th>
                <th>Ocupado por / notas</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(h, idx) in hosts"
                :key="h.id"
                :class="{ 'tech-row--host-ocupado': h.estado === 'ocupado' }"
              >
                <td class="tech-table__num">{{ (hostsPagination.current_page - 1) * 100 + idx + 1 }}</td>
                <td class="tech-table__mono font-semibold">{{ h.ip }}</td>
                <td class="tech-table__mono" style="color: var(--tech-text-muted)">{{ hostPrefix(h) }}</td>
                <td>
                  <span :class="estadoHostClass[h.estado]">{{ h.estado }}</span>
                </td>
                <td class="text-xs">{{ h.cliente_documento || '—' }}</td>
                <td class="text-xs">{{ h.cliente_nombre || '—' }}</td>
                <td class="tech-table__mono">{{ h.usuario_pppoe || '—' }}</td>
                <td class="text-xs">{{ h.notas || '—' }}</td>
              </tr>
            </tbody>
          </table>
          <div v-if="hostsPagination.last_page > 1" class="tech-pagination">
            <button
              type="button"
              class="tech-btn"
              :disabled="hostsPagination.current_page <= 1"
              @click="fetchHosts(hostsPagination.current_page - 1)"
            >
              Anterior
            </button>
            <span class="tech-pagination__label">Pág. {{ hostsPagination.current_page }} / {{ hostsPagination.last_page }} ({{ hostsPagination.total }})</span>
            <button
              type="button"
              class="tech-btn"
              :disabled="hostsPagination.current_page >= hostsPagination.last_page"
              @click="fetchHosts(hostsPagination.current_page + 1)"
            >
              Siguiente
            </button>
          </div>
        </div>
      </section>
    </div>

    <RouterFormModal
      :open="showRouterModal"
      :editing="editingRouter"
      :saving="savingRouter"
      @close="showRouterModal = false"
      @save="saveRouter"
      @test="testSelectedRouter"
    />

    <PoolFormModal
      :open="showPoolModal"
      :editing="editingPool"
      :router-id="selectedRouterId"
      :saving="savingPool"
      @close="showPoolModal = false"
      @save="savePool"
    />
  </div>
</template>
