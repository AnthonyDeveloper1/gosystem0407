<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import 'leaflet.markercluster/dist/MarkerCluster.css'
import 'leaflet.markercluster/dist/MarkerCluster.Default.css'
import 'leaflet.markercluster'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import WhatsappPhoneLink from '@/components/ui/WhatsappPhoneLink.vue'
import activeClientsApi from '@/services/activeClients'
import { conexionBadge } from '@/utils/clientDisplay'

/** Estados de conexión MikroTik distintos de online/offline (filtro «Pendiente»). */
const PENDING_CONEXION = ['consultando', 'pendiente', 'sin_datos', 'sin_router', 'error_rb']

const DEFAULT_LAT = -13.160000
const DEFAULT_LNG = -74.230000
const DEFAULT_ZOOM = 13

const MARKER_COLORS = {
  online: '#22c55e',
  offline: '#ef4444',
  deuda: '#f59e0b',
  pendiente: '#94a3b8',
}

const router = useRouter()

const loading = ref(true)
const error = ref('')
const allItems = ref([])
const sinUbicacion = ref(0)
const mapEl = ref(null)
const mapWrap = ref(null)
const mapType = ref('mapa')
const fichaClient = ref(null)
const isFullscreen = ref(false)

const search = ref('')
const filterChip = ref('')
const filterEstado = ref('')
const filterConexion = ref('')
const filterServicio = ref('')
const filterDeuda = ref('')

let map = null
let clusterGroup = null
let osmLayer = null
let satLayer = null
let userMarker = null

const filteredItems = computed(() => {
  let list = allItems.value

  if (filterChip.value === 'deuda') {
    list = list.filter((c) => c.deuda_estado === 'deuda')
  } else if (filterChip.value === 'pendiente') {
    list = list.filter((c) => PENDING_CONEXION.includes(c.estado_conexion))
  } else if (filterChip.value) {
    list = list.filter((c) => c.estado_conexion === filterChip.value)
  }
  if (filterEstado.value) {
    list = list.filter((c) => c.estado === filterEstado.value || c.service_status === filterEstado.value)
  }
  if (filterConexion.value === 'deuda') {
    list = list.filter((c) => c.deuda_estado === 'deuda')
  } else if (filterConexion.value === 'pendiente') {
    list = list.filter((c) => PENDING_CONEXION.includes(c.estado_conexion))
  } else if (filterConexion.value) {
    list = list.filter((c) => c.estado_conexion === filterConexion.value)
  }
  if (filterServicio.value) {
    list = list.filter((c) => c.servicio === filterServicio.value)
  }
  if (filterDeuda.value) {
    list = list.filter((c) => c.deuda_estado === filterDeuda.value)
  }
  if (search.value.trim()) {
    const q = search.value.trim().toLowerCase()
    list = list.filter((c) => {
      const hay = [c.nombre_razon_social, c.documento, c.codigo, c.codigo_pago, c.ip_address, c.servicio, c.telefono_1].join(' ').toLowerCase()
      return hay.includes(q)
    })
  }

  return list
})

const stats = computed(() => {
  const base = allItems.value
  return {
    total: base.length,
    online: base.filter((c) => c.estado_conexion === 'online').length,
    offline: base.filter((c) => c.estado_conexion === 'offline').length,
    deuda: base.filter((c) => c.deuda_estado === 'deuda').length,
    pendiente: base.filter((c) => PENDING_CONEXION.includes(c.estado_conexion)).length,
  }
})

const chipOptions = [
  { key: '', label: 'Total', stat: () => stats.value.total },
  { key: 'online', label: 'Online', stat: () => stats.value.online },
  { key: 'offline', label: 'Offline', stat: () => stats.value.offline },
  { key: 'deuda', label: 'Deuda / corte', stat: () => stats.value.deuda },
  { key: 'pendiente', label: 'Pendiente', stat: () => stats.value.pendiente },
]

function escapeHtml(v) {
  return String(v ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
}

function connectionMarkerKey(estado) {
  if (estado === 'online') return 'online'
  if (estado === 'offline') return 'offline'
  return 'pendiente'
}

function createMarkerIcon(estadoConexion) {
  const color = MARKER_COLORS[connectionMarkerKey(estadoConexion)] ?? MARKER_COLORS.pendiente
  return L.divIcon({
    className: 'client-map-marker-wrap',
    html: `<div class="client-map-marker" style="background:${color}"></div>`,
    iconSize: [16, 16],
    iconAnchor: [8, 8],
  })
}

function buildPopup(client) {
  const status = conexionBadge(client)
  return `
    <div class="map-popup">
      <p class="map-popup__title">${escapeHtml(client.nombre_razon_social)}</p>
      <p class="map-popup__row"><span>Doc.</span> ${escapeHtml(client.tipo_documento?.toUpperCase() ?? 'DNI')} ${escapeHtml(client.documento)}</p>
      <p class="map-popup__row"><span>Tel.</span> ${escapeHtml(client.telefono_1 ?? '—')}</p>
      <p class="map-popup__row"><span>Plan</span> ${escapeHtml(client.plan?.nombre ?? '—')}</p>
      <p class="map-popup__row"><span>IP</span> <code>${escapeHtml(client.ip_address ?? '—')}</code></p>
      <p class="map-popup__row"><span>Router</span> ${escapeHtml(client.router?.name ?? '—')}</p>
      <p class="map-popup__row"><span>Status</span> <span class="badge ${status.cls}">${escapeHtml(status.label)}</span></p>
      <p class="map-popup__row map-popup__addr">${escapeHtml(client.direccion ?? '—')}</p>
      <div class="map-popup__actions">
        <button type="button" class="map-popup-btn map-popup-btn--primary" data-map-action="ficha" data-id="${client.id}">Ver ficha</button>
        <button type="button" class="map-popup-btn" data-map-action="listado" data-id="${client.id}">Ver en listado</button>
      </div>
    </div>
  `
}

function initMap() {
  if (!mapEl.value || map) return

  map = L.map(mapEl.value, { scrollWheelZoom: true }).setView([DEFAULT_LAT, DEFAULT_LNG], DEFAULT_ZOOM)

  osmLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap',
    maxZoom: 19,
  })

  satLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
    attribution: '&copy; Esri',
    maxZoom: 19,
  })

  osmLayer.addTo(map)
  clusterGroup = L.markerClusterGroup({ maxClusterRadius: 50, spiderfyOnMaxZoom: true, showCoverageOnHover: false })
  map.addLayer(clusterGroup)

  mapEl.value.addEventListener('click', onPopupClick)

  invalidateMapSize()
  renderMarkers()
}

function invalidateMapSize() {
  nextTick(() => {
    setTimeout(() => map?.invalidateSize(), 100)
  })
}

function destroyMap() {
  mapEl.value?.removeEventListener('click', onPopupClick)
  if (map) {
    map.remove()
    map = null
    clusterGroup = null
    osmLayer = null
    satLayer = null
    userMarker = null
  }
}

function renderMarkers() {
  if (!clusterGroup) return
  clusterGroup.clearLayers()

  const bounds = []
  filteredItems.value.forEach((client) => {
    const lat = parseFloat(client.latitud)
    const lng = parseFloat(client.longitud)
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return

    const marker = L.marker([lat, lng], { icon: createMarkerIcon(client.estado_conexion) })
    marker.bindPopup(buildPopup(client), { maxWidth: 280, minWidth: 220 })
    clusterGroup.addLayer(marker)
    bounds.push([lat, lng])
  })

  if (bounds.length === 1) {
    map.setView(bounds[0], 15)
  } else if (bounds.length > 1) {
    map.fitBounds(bounds, { padding: [40, 40], maxZoom: 15 })
  } else {
    map.setView([DEFAULT_LAT, DEFAULT_LNG], DEFAULT_ZOOM)
  }
}

function onPopupClick(e) {
  const btn = e.target.closest('[data-map-action]')
  if (!btn) return
  const id = Number(btn.dataset.id)
  const client = allItems.value.find((c) => c.id === id)
  if (!client) return

  if (btn.dataset.mapAction === 'ficha') {
    fichaClient.value = client
  } else if (btn.dataset.mapAction === 'listado') {
    router.push('/clientes/activos')
  }
}

function applyFilters() {
  renderMarkers()
}

function clearFilters() {
  search.value = ''
  filterChip.value = ''
  filterEstado.value = ''
  filterConexion.value = ''
  filterServicio.value = ''
  filterDeuda.value = ''
  renderMarkers()
}

function setChip(key) {
  filterChip.value = filterChip.value === key ? '' : key
  renderMarkers()
}

function toggleMapType() {
  if (!map || !osmLayer || !satLayer) return
  if (mapType.value === 'mapa') {
    map.removeLayer(osmLayer)
    satLayer.addTo(map)
    mapType.value = 'satelite'
  } else {
    map.removeLayer(satLayer)
    osmLayer.addTo(map)
    mapType.value = 'mapa'
  }
  invalidateMapSize()
}

function goMyLocation() {
  if (!navigator.geolocation || !map) return
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      const { latitude, longitude } = pos.coords
      if (userMarker) map.removeLayer(userMarker)
      userMarker = L.circleMarker([latitude, longitude], {
        radius: 8,
        color: '#ff0080',
        fillColor: '#ff0080',
        fillOpacity: 0.7,
        weight: 2,
      }).addTo(map).bindPopup('Mi ubicación')
      map.setView([latitude, longitude], 15)
    },
    () => {
      error.value = 'No se pudo obtener su ubicación.'
    },
    { enableHighAccuracy: true, timeout: 10000 },
  )
}

async function toggleFullscreen() {
  const el = mapWrap.value
  if (!el) return
  try {
    if (!document.fullscreenElement) {
      await el.requestFullscreen()
      isFullscreen.value = true
    } else {
      await document.exitFullscreen()
      isFullscreen.value = false
    }
    setTimeout(() => map?.invalidateSize(), 150)
  } catch {
    /* ignore */
  }
  invalidateMapSize()
}

async function refreshConexiones() {
  if (!allItems.value.length) return
  allItems.value = allItems.value.map((c) => ({ ...c, estado_conexion: 'consultando' }))
  try {
    const { data } = await activeClientsApi.conexiones()
    const items = data.data?.items ?? []
    const map = Object.fromEntries(items.map((i) => [i.cliente_id, i.estado_conexion]))
    allItems.value = allItems.value.map((c) => ({
      ...c,
      estado_conexion: map[c.id] ?? 'offline',
    }))
  } catch {
    allItems.value = allItems.value.map((c) => ({
      ...c,
      estado_conexion: 'error_rb',
    }))
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await activeClientsApi.mapa()
    allItems.value = (data.data?.items ?? []).map((c) => ({ ...c, estado_conexion: 'consultando' }))
    sinUbicacion.value = data.data?.sin_ubicacion ?? 0
    await refreshConexiones()
  } catch {
    error.value = 'No se pudieron cargar los clientes para el mapa.'
  } finally {
    loading.value = false
    await nextTick()
    if (!map) initMap()
    else {
      renderMarkers()
      invalidateMapSize()
    }
  }
}

watch(filteredItems, () => {
  if (map) renderMarkers()
}, { deep: true })

function onWindowResize() {
  map?.invalidateSize()
}

onMounted(async () => {
  await load()
  window.addEventListener('resize', onWindowResize)
  document.addEventListener('fullscreenchange', () => {
    isFullscreen.value = Boolean(document.fullscreenElement)
    invalidateMapSize()
  })
})

onBeforeUnmount(() => {
  window.removeEventListener('resize', onWindowResize)
  destroyMap()
})
</script>

<template>
  <div class="page-content clients-module-go map-page" data-module="clients">
    <ModuleHeader
      eyebrow="Clientes"
      title="Mapa de clientes"
      subtitle="Ubicación de clientes instalados con coordenadas registradas."
    />

    <div v-if="error" class="alert-error mb-2">{{ error }}</div>

    <!-- Filtros compactos -->
    <div class="map-toolbar">
      <div class="map-chips">
        <button
          v-for="chip in chipOptions"
          :key="chip.key || 'all'"
          type="button"
          :class="['map-chip', filterChip === chip.key ? 'map-chip--active' : '']"
          @click="setChip(chip.key)"
        >
          {{ chip.label }} <span class="map-chip__n">{{ chip.stat() }}</span>
        </button>
      </div>

      <div class="map-filters">
        <input v-model="search" type="search" class="input !py-1.5 !text-xs lg:max-w-[200px]" placeholder="Buscar cliente, DNI, código o IP..." />
        <select v-model="filterEstado" class="input !py-1.5 !text-xs !w-auto">
          <option value="">Estado</option>
          <option value="activo">Activo</option>
          <option value="suspendido">Suspendido</option>
          <option value="moroso">Moroso</option>
        </select>
        <select v-model="filterConexion" class="input !py-1.5 !text-xs !w-auto">
          <option value="">Status</option>
          <option value="online">Online</option>
          <option value="offline">Offline</option>
          <option value="deuda">Deuda / corte</option>
          <option value="pendiente">Pendiente</option>
        </select>
        <select v-model="filterServicio" class="input !py-1.5 !text-xs !w-auto">
          <option value="">Servicio</option>
          <option v-for="s in [...new Set(allItems.map((c) => c.servicio).filter(Boolean))]" :key="s" :value="s">{{ s }}</option>
        </select>
        <select v-model="filterDeuda" class="input !py-1.5 !text-xs !w-auto">
          <option value="">Deuda</option>
          <option value="al_dia">Al día</option>
          <option value="deuda">Deuda</option>
          <option value="suspendido">Suspendido</option>
        </select>
        <button type="button" class="btn-primary !text-xs !py-1.5 !px-3" @click="applyFilters">Filtrar</button>
        <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="clearFilters">Limpiar</button>
      </div>

      <div class="map-legend">
        <span class="map-legend__item"><i class="dot dot--online" /> Online</span>
        <span class="map-legend__item"><i class="dot dot--offline" /> Offline</span>
        <span class="map-legend__item"><i class="dot dot--deuda" /> Deuda / corte</span>
        <span class="map-legend__item"><i class="dot dot--pendiente" /> Pendiente</span>
        <span v-if="sinUbicacion > 0" class="text-[11px] text-gray-400 ml-auto">Sin ubicación: {{ sinUbicacion }}</span>
      </div>
    </div>

    <!-- Mapa -->
    <div ref="mapWrap" class="map-wrap">
      <div class="map-controls">
        <button type="button" class="map-ctrl-btn" title="Mi ubicación" @click="goMyLocation">
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
        </button>
        <button type="button" class="map-ctrl-btn" :title="mapType === 'mapa' ? 'Satélite' : 'Mapa'" @click="toggleMapType">
          {{ mapType === 'mapa' ? 'Satélite' : 'Mapa' }}
        </button>
        <button type="button" class="map-ctrl-btn" title="Pantalla completa" @click="toggleFullscreen">⛶</button>
        <button type="button" class="map-ctrl-btn" :disabled="loading" @click="load">↻</button>
      </div>
      <div v-if="loading" class="map-loading">Cargando mapa...</div>
      <div ref="mapEl" class="map-canvas" />
    </div>

    <!-- Ficha modal -->
    <Teleport to="body">
      <div v-if="fichaClient" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="fichaClient = null">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 w-full max-w-md p-4">
          <div class="flex items-start justify-between mb-3">
            <div>
              <p class="text-[11px] text-gray-400 font-mono">{{ fichaClient.codigo }}</p>
              <h3 class="text-sm font-bold text-gray-900">{{ fichaClient.nombre_razon_social }}</h3>
            </div>
            <button type="button" class="text-gray-400" @click="fichaClient = null">✕</button>
          </div>
          <div class="grid grid-cols-2 gap-2 text-sm">
            <div><span class="text-gray-500 text-xs block">Documento</span>{{ fichaClient.documento }}</div>
            <div><span class="text-gray-500 text-xs block">Teléfono</span><WhatsappPhoneLink :phone="fichaClient.telefono_1" /></div>
            <div><span class="text-gray-500 text-xs block">Plan</span>{{ fichaClient.plan?.nombre ?? '—' }}</div>
            <div><span class="text-gray-500 text-xs block">IP</span><span class="font-mono text-xs">{{ fichaClient.ip_address ?? '—' }}</span></div>
            <div><span class="text-gray-500 text-xs block">Router</span>{{ fichaClient.router?.name ?? '—' }}</div>
            <div>
              <span class="text-gray-500 text-xs block">Status</span>
              <span :class="['badge', conexionBadge(fichaClient).cls]">{{ conexionBadge(fichaClient).label }}</span>
            </div>
            <div class="col-span-2"><span class="text-gray-500 text-xs block">Dirección</span>{{ fichaClient.direccion ?? '—' }}</div>
          </div>
          <div class="flex gap-2 mt-4 justify-end">
            <button type="button" class="btn-secondary !text-xs" @click="router.push('/clientes/activos'); fichaClient = null">Ver en listado</button>
            <button type="button" class="btn-primary !text-xs" @click="fichaClient = null">Cerrar</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.map-page {
  @apply flex flex-col w-full overflow-hidden;
  max-width: none;
}

.map-page :deep(.module-header) {
  @apply mb-2 shrink-0;
}

.map-toolbar {
  @apply mb-2 space-y-1.5 shrink-0;
}

.map-chips {
  @apply flex flex-wrap gap-1.5;
}

.map-chip {
  @apply inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-medium border border-gray-200 bg-white text-gray-600 transition-colors;
}

.map-chip--active {
  @apply bg-primary text-white border-primary;
}

.map-chip__n {
  @apply opacity-80 font-bold;
}

.map-filters {
  @apply flex flex-wrap items-center gap-1.5;
}

.map-legend {
  @apply flex flex-wrap items-center gap-3 text-[11px] text-gray-500;
}

.map-legend__item {
  @apply inline-flex items-center gap-1;
}

.dot {
  @apply inline-block w-2.5 h-2.5 rounded-full border border-white;
  box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.08);
}

.dot--online { background: #22c55e; }
.dot--offline { background: #ef4444; }
.dot--deuda { background: #f59e0b; }
.dot--pendiente { background: #94a3b8; }

.map-wrap {
  @apply relative flex-1 rounded-xl border border-gray-200 overflow-hidden bg-gray-100;
  width: 100%;
  height: calc(100vh - 260px);
  min-height: 560px;
}

.map-wrap:fullscreen {
  @apply rounded-none border-0;
  height: 100vh;
  min-height: 100vh;
}

.map-canvas {
  @apply absolute inset-0 w-full h-full;
  z-index: 0;
}

:deep(.leaflet-container) {
  width: 100% !important;
  height: 100% !important;
}

.map-controls {
  @apply absolute top-2 right-2 z-[500] flex flex-col gap-1;
}

.map-ctrl-btn {
  @apply bg-white border border-gray-200 rounded-lg px-2 py-1.5 text-[11px] font-medium text-gray-700 shadow-sm hover:bg-gray-50 transition-colors;
}

.map-loading {
  @apply absolute inset-0 z-[400] flex items-center justify-center bg-white/70 text-sm text-gray-500;
}

:deep(.client-map-marker-wrap) {
  background: transparent;
  border: none;
}

:deep(.client-map-marker) {
  width: 14px;
  height: 14px;
  border-radius: 50%;
  border: 2px solid #fff;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
}

:deep(.map-popup) {
  font-size: 12px;
  line-height: 1.4;
  color: #374151;
}

:deep(.map-popup__title) {
  font-weight: 700;
  font-size: 13px;
  margin-bottom: 6px;
  color: #111827;
}

:deep(.map-popup__row) {
  margin: 2px 0;
}

:deep(.map-popup__row span:first-child) {
  color: #9ca3af;
  margin-right: 4px;
}

:deep(.map-popup .badge) {
  display: inline-block;
  font-size: 10px;
  font-weight: 600;
  padding: 2px 6px;
  border-radius: 6px;
  vertical-align: middle;
}

:deep(.map-popup .badge-green) {
  background: #f0fdf4;
  color: #15803d;
  border: 1px solid #bbf7d0;
}

:deep(.map-popup .badge-red) {
  background: #fef2f2;
  color: #b91c1c;
  border: 1px solid #fecaca;
}

:deep(.map-popup .badge-amber) {
  background: #fffbeb;
  color: #b45309;
  border: 1px solid #fde68a;
}

:deep(.map-popup .badge-neutral) {
  background: #f3f4f6;
  color: #4b5563;
  border: 1px solid #e5e7eb;
}

.badge {
  @apply inline-block text-xs font-semibold px-2 py-0.5 rounded-md;
}

.badge-green {
  @apply bg-green-50 text-green-700 border border-green-100;
}

.badge-red {
  @apply bg-red-50 text-red-700 border border-red-100;
}

.badge-amber {
  @apply bg-amber-50 text-amber-700 border border-amber-100;
}

.badge-neutral {
  @apply bg-gray-50 text-gray-600 border border-gray-200;
}

:deep(.map-popup__addr) {
  margin-top: 4px;
  font-size: 11px;
  color: #6b7280;
}

:deep(.map-popup__actions) {
  display: flex;
  gap: 6px;
  margin-top: 8px;
  flex-wrap: wrap;
}

:deep(.map-popup-btn) {
  font-size: 11px;
  padding: 4px 8px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: #fff;
  cursor: pointer;
  color: #374151;
}

:deep(.map-popup-btn--primary) {
  background: #ff0080;
  border-color: #ff0080;
  color: #fff;
}

:deep(.leaflet-control-attribution) {
  font-size: 9px;
}
</style>
