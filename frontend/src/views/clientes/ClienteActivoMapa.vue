<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import L from 'leaflet'
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png?url'
import markerIcon from 'leaflet/dist/images/marker-icon.png?url'
import markerShadow from 'leaflet/dist/images/marker-shadow.png?url'
import 'leaflet/dist/leaflet.css'
import activeClientsApi from '@/services/activeClients'
import WhatsappPhoneLink from '@/components/ui/WhatsappPhoneLink.vue'
import { openWhatsapp } from '@/utils/whatsapp'

delete L.Icon.Default.prototype._getIconUrl
L.Icon.Default.mergeOptions({
  iconRetinaUrl: markerIcon2x,
  iconUrl: markerIcon,
  shadowUrl: markerShadow,
})

const DEFAULT_LAT = -13.160000
const DEFAULT_LNG = -74.230000

const route = useRoute()
const router = useRouter()
const clientId = computed(() => route.params.id)

const client = ref(null)
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const successMsg = ref('')
const latitud = ref('')
const longitud = ref('')
const noCoords = ref(false)

const mapEl = ref(null)
const mapWrap = ref(null)
let map = null
let marker = null
let osmLayer = null

const titleLine = computed(() => {
  if (!client.value) return ''
  const code = client.value.codigo_pago ?? client.value.id
  return `${client.value.nombre_razon_social} #${code}`
})

const statusBadge = computed(() => {
  const c = client.value
  if (!c) return { label: '—', cls: 'badge-neutral' }
  const s = c.estado_conexion
  if (s === 'online') return { label: 'Online / Con conexión', cls: 'badge-green' }
  if (s === 'offline') return { label: 'Offline / Sin conexión', cls: 'badge-red' }
  if (s === 'deuda') return { label: 'Deuda / corte', cls: 'badge-amber' }
  if (c.service_status === 'suspendido') return { label: 'Suspendido', cls: 'badge-amber' }
  return { label: 'Pendiente', cls: 'badge-neutral' }
})

function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

function formatTecnologia(v) {
  if (!v) return '—'
  return v === 'pppoe' ? 'PPPoE' : 'SimpleQ'
}

function val(v) {
  return v != null && String(v).trim() !== '' ? v : '—'
}

function parseCoord(v, fallback) {
  const n = parseFloat(v)
  return Number.isFinite(n) ? n : fallback
}

function hasValidCoords(c) {
  const lat = parseFloat(c?.latitud)
  const lng = parseFloat(c?.longitud)
  return Number.isFinite(lat) && Number.isFinite(lng)
}

function syncCoordsFromMarker() {
  if (!marker) return
  const { lat, lng } = marker.getLatLng()
  latitud.value = lat.toFixed(7)
  longitud.value = lng.toFixed(7)
  noCoords.value = false
}

function invalidateMapSize() {
  nextTick(() => {
    setTimeout(() => {
      map?.invalidateSize()
      if (marker && map) map.panTo(marker.getLatLng(), { animate: false })
    }, 100)
    setTimeout(() => map?.invalidateSize(), 300)
  })
}

function initMap() {
  if (!mapEl.value || map) return

  const hasCoords = hasValidCoords(client.value)
  const startLat = hasCoords ? parseCoord(client.value.latitud, DEFAULT_LAT) : DEFAULT_LAT
  const startLng = hasCoords ? parseCoord(client.value.longitud, DEFAULT_LNG) : DEFAULT_LNG

  latitud.value = startLat.toFixed(7)
  longitud.value = startLng.toFixed(7)
  noCoords.value = !hasCoords

  map = L.map(mapEl.value, { scrollWheelZoom: true }).setView([startLat, startLng], hasCoords ? 16 : 13)

  osmLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap',
    maxZoom: 19,
  }).addTo(map)

  marker = L.marker([startLat, startLng], {
    draggable: true,
    icon: L.icon({
      iconUrl: markerIcon,
      iconRetinaUrl: markerIcon2x,
      shadowUrl: markerShadow,
      iconSize: [25, 41],
      iconAnchor: [12, 41],
      popupAnchor: [1, -34],
    }),
  }).addTo(map)

  marker.on('dragend', syncCoordsFromMarker)
  map.on('click', (e) => {
    marker.setLatLng(e.latlng)
    syncCoordsFromMarker()
  })

  invalidateMapSize()
}

function destroyMap() {
  if (map) {
    map.remove()
    map = null
    marker = null
    osmLayer = null
  }
}

async function load() {
  loading.value = true
  error.value = ''
  destroyMap()
  try {
    const { data } = await activeClientsApi.show(clientId.value)
    client.value = data.data
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el cliente.'
    client.value = null
  } finally {
    loading.value = false
  }

  if (client.value) {
    await nextTick()
    initMap()
  }
}

async function saveCoords() {
  const lat = parseFloat(latitud.value)
  const lng = parseFloat(longitud.value)
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
    error.value = 'Ingrese latitud y longitud válidas.'
    return
  }
  if (lat < -90 || lat > 90 || lng < -180 || lng > 180) {
    error.value = 'Coordenadas fuera de rango.'
    return
  }

  saving.value = true
  error.value = ''
  successMsg.value = ''
  try {
    const { data } = await activeClientsApi.updateCoordenadas(clientId.value, {
      latitud: lat,
      longitud: lng,
    })
    client.value = data.data
    successMsg.value = data.message ?? 'Coordenadas guardadas.'
    noCoords.value = false
    if (marker) marker.setLatLng([lat, lng])
    map?.setView([lat, lng], map.getZoom())
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron guardar las coordenadas.'
  } finally {
    saving.value = false
  }
}

function openWhatsApp() {
  if (!openWhatsapp(client.value?.telefono_1)) {
    error.value = 'El cliente no tiene un teléfono válido para WhatsApp.'
  }
}

async function shareCoords() {
  const text = client.value
    ? `${client.value.nombre_razon_social}\n${latitud.value}, ${longitud.value}\n${window.location.href}`
    : window.location.href
  try {
    await navigator.clipboard.writeText(text)
    successMsg.value = 'Enlace/coordenadas copiados al portapapeles.'
  } catch {
    error.value = 'No se pudo copiar al portapapeles.'
  }
}

async function copyIp() {
  const ip = client.value?.ip_address
  if (!ip) {
    error.value = 'El cliente no tiene IP fija registrada.'
    return
  }
  try {
    await navigator.clipboard.writeText(ip)
    successMsg.value = `IP ${ip} copiada.`
  } catch {
    error.value = 'No se pudo copiar la IP.'
  }
}

function onCoordsInput() {
  const lat = parseFloat(latitud.value)
  const lng = parseFloat(longitud.value)
  if (Number.isFinite(lat) && Number.isFinite(lng) && marker && map) {
    marker.setLatLng([lat, lng])
    map.panTo([lat, lng])
    noCoords.value = false
  }
}

function onWindowResize() {
  map?.invalidateSize()
}

onMounted(async () => {
  await load()
  window.addEventListener('resize', onWindowResize)
})

onBeforeUnmount(() => {
  window.removeEventListener('resize', onWindowResize)
  destroyMap()
})
</script>

<template>
  <div class="client-map-page">
    <header class="client-map-header">
      <div>
        <p class="client-map-eyebrow">CLIENTES · MAPA</p>
        <h1 class="client-map-title">{{ loading ? 'Cargando...' : titleLine }}</h1>
      </div>
      <button type="button" class="btn-secondary !text-xs" @click="router.push('/clientes/activos')">Volver</button>
    </header>

    <div v-if="error" class="alert-error mb-2">{{ error }}</div>
    <div v-if="successMsg" class="alert-success mb-2">{{ successMsg }}</div>

    <div v-if="loading" class="text-center py-12 text-gray-400 text-sm">Cargando mapa del cliente...</div>

    <div v-else-if="client" class="client-map-layout">
      <!-- Mapa -->
      <div class="client-map-main">
        <div v-if="noCoords" class="client-map-hint">
          Cliente sin coordenadas registradas. Marca la ubicación en el mapa.
        </div>
        <div ref="mapWrap" class="client-map-wrap">
          <div ref="mapEl" class="client-map-canvas" />
        </div>

        <div class="client-map-footer">
          <div class="client-map-coords">
            <label class="coord-field">
              <span>Latitud</span>
              <input v-model="latitud" type="text" class="input !py-1.5 !text-xs font-mono" @change="onCoordsInput" />
            </label>
            <label class="coord-field">
              <span>Longitud</span>
              <input v-model="longitud" type="text" class="input !py-1.5 !text-xs font-mono" @change="onCoordsInput" />
            </label>
          </div>
          <div class="client-map-actions">
            <button type="button" class="btn-primary !text-xs !py-1.5 !px-3" :disabled="saving" @click="saveCoords">
              {{ saving ? 'Guardando...' : 'Guardar coords' }}
            </button>
            <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="openWhatsApp">WhatsApp</button>
            <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="shareCoords">Compartir</button>
            <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="copyIp">IP fija</button>
          </div>
        </div>
      </div>

      <!-- Panel derecho -->
      <aside class="client-map-panel">
        <div class="client-map-panel__head">
          <h2 class="text-sm font-bold text-gray-900">Detalle técnico / comercial</h2>
          <span :class="['badge', statusBadge.cls]">{{ statusBadge.label }}</span>
        </div>

        <dl class="detail-table">
          <div class="detail-row"><dt>Dirección</dt><dd>{{ val(client.direccion) }}</dd></div>
          <div class="detail-row"><dt>Teléfono</dt><dd><WhatsappPhoneLink :phone="client.telefono_1" /></dd></div>
          <div class="detail-row"><dt>Plan</dt><dd><span class="badge badge-plan">{{ val(client.plan?.nombre) }}</span></dd></div>
          <div class="detail-row"><dt>Mensual</dt><dd>{{ formatMoney(client.precio_referencia) }}</dd></div>
          <div class="detail-row"><dt>Estado</dt><dd>{{ val(client.estado) }}</dd></div>
          <div class="detail-row"><dt>Tecnología</dt><dd>{{ formatTecnologia(client.tecnologia) }}</dd></div>
          <div class="detail-row"><dt>Tipo conexión</dt><dd>{{ val(client.conexion) }}</dd></div>
          <div class="detail-row"><dt>Usuario PPPoE</dt><dd class="font-mono text-xs">{{ val(client.usuario_pppoe ?? client.servicio) }}</dd></div>
          <div class="detail-row"><dt>IP fija</dt><dd class="font-mono text-xs">{{ val(client.ip_address) }}</dd></div>
          <div class="detail-row"><dt>Mufa</dt><dd>{{ val(client.planta_externa?.mufa) }}</dd></div>
          <div class="detail-row"><dt>NAP</dt><dd>{{ val(client.planta_externa?.caja_nap) }}</dd></div>
          <div class="detail-row"><dt>Puerto</dt><dd>{{ val(client.planta_externa?.puerto) }}</dd></div>
          <div class="detail-row"><dt>Etiqueta</dt><dd>{{ val(client.planta_externa?.etiqueta_cliente) }}</dd></div>
        </dl>
      </aside>
    </div>
  </div>
</template>

<style scoped>
.client-map-page {
  @apply w-full max-w-none flex flex-col overflow-hidden;
  height: calc(100vh - 5.5rem);
}

.client-map-header {
  @apply flex items-start justify-between gap-3 mb-2 shrink-0;
}

.client-map-eyebrow {
  @apply text-[10px] font-semibold tracking-wider text-gray-400 uppercase;
}

.client-map-title {
  @apply text-base sm:text-lg font-bold text-gray-900 leading-tight uppercase;
}

.client-map-layout {
  @apply flex flex-col lg:flex-row gap-3 flex-1 min-h-0;
}

.client-map-main {
  @apply flex flex-col flex-1 min-w-0 relative rounded-xl border border-gray-200 overflow-hidden bg-gray-100;
}

.client-map-wrap {
  @apply relative flex-1 w-full overflow-hidden;
  height: calc(100vh - 230px);
  min-height: 560px;
}

.client-map-hint {
  @apply absolute top-2 left-2 right-2 z-[500] text-[11px] bg-amber-50 text-amber-800 border border-amber-100 rounded-lg px-3 py-1.5;
  max-width: calc(100% - 1rem);
}

.client-map-canvas {
  @apply absolute inset-0 w-full h-full;
  z-index: 0;
}

:deep(.leaflet-container) {
  width: 100% !important;
  height: 100% !important;
  font-family: inherit;
}

.client-map-footer {
  @apply shrink-0 bg-white border-t border-gray-100 px-3 py-2 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2 z-10;
}

.client-map-coords {
  @apply flex flex-wrap gap-2;
}

.coord-field {
  @apply flex flex-col gap-0.5;
}

.coord-field span {
  @apply text-[10px] text-gray-500 font-medium;
}

.client-map-actions {
  @apply flex flex-wrap gap-1.5;
}

.client-map-panel {
  @apply w-full lg:w-72 xl:w-80 shrink-0 bg-white rounded-xl border border-gray-200 overflow-y-auto max-h-full;
}

.client-map-panel__head {
  @apply px-3 py-2.5 border-b border-gray-100 flex flex-col gap-1.5 sticky top-0 bg-white z-10;
}

.detail-table {
  @apply px-3 py-2;
}

.detail-row {
  @apply grid grid-cols-[110px_1fr] gap-2 py-1.5 border-b border-gray-50 text-xs items-start;
}

.detail-row dt {
  @apply text-gray-500 font-medium;
}

.detail-row dd {
  @apply text-gray-800 text-right break-words;
}

.badge {
  @apply inline-flex px-1.5 py-0.5 rounded text-[10px] font-medium;
}

.badge-green { @apply bg-green-50 text-green-700 border border-green-100; }
.badge-amber { @apply bg-amber-50 text-amber-700 border border-amber-100; }
.badge-red { @apply bg-red-50 text-red-700 border border-red-100; }
.badge-neutral { @apply bg-gray-50 text-gray-600 border border-gray-100; }
.badge-plan { @apply bg-primary/10 text-primary border border-primary/20; }
</style>
