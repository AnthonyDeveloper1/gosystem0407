<script setup>
import { ref, watch, nextTick, onBeforeUnmount } from 'vue'
import L from 'leaflet'
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png?url'
import markerIcon from 'leaflet/dist/images/marker-icon.png?url'
import markerShadow from 'leaflet/dist/images/marker-shadow.png?url'
import 'leaflet/dist/leaflet.css'

const DEFAULT_LAT = -13.160000
const DEFAULT_LNG = -74.230000

// Fix Leaflet default icon paths (Vite no resuelve las rutas por defecto)
delete L.Icon.Default.prototype._getIconUrl
L.Icon.Default.mergeOptions({
  iconRetinaUrl: markerIcon2x,
  iconUrl: markerIcon,
  shadowUrl: markerShadow,
})

function createPinIcon() {
  return L.icon({
    iconUrl: markerIcon,
    iconRetinaUrl: markerIcon2x,
    shadowUrl: markerShadow,
    iconSize: [25, 41],
    iconAnchor: [12, 41],
    popupAnchor: [1, -34],
    shadowSize: [41, 41],
  })
}

const props = defineProps({
  open: { type: Boolean, default: false },
  lat: { type: [String, Number], default: '' },
  lng: { type: [String, Number], default: '' },
})

const emit = defineEmits(['close', 'confirm'])

const mapEl = ref(null)
let map = null
let marker = null

const draftLat = ref('')
const draftLng = ref('')

function parseCoord(v, fallback) {
  const n = parseFloat(v)
  return Number.isFinite(n) ? n : fallback
}

function initMap() {
  if (!mapEl.value || map) return

  const startLat = parseCoord(props.lat, DEFAULT_LAT)
  const startLng = parseCoord(props.lng, DEFAULT_LNG)
  draftLat.value = parseCoord(props.lat, startLat).toFixed(7)
  draftLng.value = parseCoord(props.lng, startLng).toFixed(7)

  map = L.map(mapEl.value, { scrollWheelZoom: true }).setView([startLat, startLng], 15)

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap',
    maxZoom: 19,
  }).addTo(map)

  marker = L.marker([startLat, startLng], {
    draggable: true,
    icon: createPinIcon(),
    zIndexOffset: 1000,
  }).addTo(map)

  marker.on('dragend', () => {
    const { lat, lng } = marker.getLatLng()
    draftLat.value = lat.toFixed(7)
    draftLng.value = lng.toFixed(7)
  })

  map.on('click', (e) => {
    marker.setLatLng(e.latlng)
    draftLat.value = e.latlng.lat.toFixed(7)
    draftLng.value = e.latlng.lng.toFixed(7)
  })

  setTimeout(() => {
    map?.invalidateSize()
    marker?.setLatLng([startLat, startLng])
  }, 150)
}

function destroyMap() {
  if (map) {
    map.remove()
    map = null
    marker = null
  }
}

function confirmCoords() {
  emit('confirm', { lat: draftLat.value, lng: draftLng.value })
  emit('close')
}

function cancel() {
  emit('close')
}

watch(() => props.open, async (isOpen) => {
  if (isOpen) {
    await nextTick()
    initMap()
  } else {
    destroyMap()
  }
})

onBeforeUnmount(destroyMap)
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center p-4">
      <div class="absolute inset-0 bg-black/40" @click="cancel" />
      <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-2xl border border-gray-100 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-gray-900">Ubicación en mapa</h3>
            <p class="text-[11px] text-gray-500">OpenStreetMap · haga clic o arrastre el marcador</p>
          </div>
          <button type="button" class="text-gray-400 hover:text-gray-600 p-1" @click="cancel">✕</button>
        </div>

        <div ref="mapEl" class="h-72 sm:h-80 w-full bg-gray-100 relative z-0" />

        <div class="px-4 py-3 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div class="flex gap-3 text-xs font-mono text-gray-600">
            <span>Lat: {{ draftLat || '—' }}</span>
            <span>Lng: {{ draftLng || '—' }}</span>
          </div>
          <div class="flex gap-2 justify-end">
            <button type="button" class="btn-secondary !text-sm" @click="cancel">Cancelar</button>
            <button type="button" class="btn-primary !py-2 !px-4 !text-sm" @click="confirmCoords">Usar coordenadas</button>
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
:deep(.leaflet-control-attribution) {
  font-size: 10px;
}

:deep(.leaflet-marker-icon) {
  z-index: 1000 !important;
}
</style>
