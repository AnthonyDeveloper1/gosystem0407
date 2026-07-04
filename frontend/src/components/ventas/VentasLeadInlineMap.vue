<script setup>
import { ref, watch, nextTick, onBeforeUnmount } from 'vue'
import L from 'leaflet'
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png?url'
import markerIcon from 'leaflet/dist/images/marker-icon.png?url'
import markerShadow from 'leaflet/dist/images/marker-shadow.png?url'
import 'leaflet/dist/leaflet.css'

const DEFAULT_LAT = -13.160000
const DEFAULT_LNG = -74.230000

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
  lat: { type: [String, Number], default: '' },
  lng: { type: [String, Number], default: '' },
  active: { type: Boolean, default: true },
})

const emit = defineEmits(['update:lat', 'update:lng'])

const mapEl = ref(null)
const searchQuery = ref('')
const searching = ref(false)
const searchError = ref('')

let map = null
let marker = null

function parseCoord(value, fallback) {
  const n = parseFloat(value)
  return Number.isFinite(n) ? n : fallback
}

function emitCoords(lat, lng) {
  emit('update:lat', lat.toFixed(7))
  emit('update:lng', lng.toFixed(7))
}

function currentCoords() {
  const lat = parseCoord(props.lat, DEFAULT_LAT)
  const lng = parseCoord(props.lng, DEFAULT_LNG)
  return { lat, lng }
}

function placeMarker(lat, lng, zoom = null) {
  if (!map || !marker) return
  marker.setLatLng([lat, lng])
  if (zoom != null) map.setView([lat, lng], zoom)
  else map.panTo([lat, lng])
  emitCoords(lat, lng)
}

function initMap() {
  if (!mapEl.value || map || !props.active) return
  const { lat, lng } = currentCoords()

  map = L.map(mapEl.value, { scrollWheelZoom: true }).setView([lat, lng], 15)
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap',
    maxZoom: 19,
  }).addTo(map)

  marker = L.marker([lat, lng], {
    draggable: true,
    icon: createPinIcon(),
    zIndexOffset: 1000,
  }).addTo(map)

  marker.on('dragend', () => {
    const { lat: mLat, lng: mLng } = marker.getLatLng()
    emitCoords(mLat, mLng)
  })

  map.on('click', (event) => placeMarker(event.latlng.lat, event.latlng.lng))

  if (!props.lat && !props.lng) emitCoords(lat, lng)

  setTimeout(() => {
    map?.invalidateSize()
    marker?.setLatLng([lat, lng])
  }, 180)
}

function destroyMap() {
  if (map) {
    map.remove()
    map = null
    marker = null
  }
}

async function searchLocation() {
  const query = searchQuery.value.trim()
  if (query.length < 3) {
    searchError.value = 'Escriba al menos 3 caracteres.'
    return
  }
  searching.value = true
  searchError.value = ''
  try {
    const url = new URL('https://nominatim.openstreetmap.org/search')
    url.searchParams.set('format', 'json')
    url.searchParams.set('q', query)
    url.searchParams.set('countrycodes', 'pe')
    url.searchParams.set('limit', '1')
    const response = await fetch(url.toString(), { headers: { Accept: 'application/json' } })
    if (!response.ok) throw new Error('search_failed')
    const results = await response.json()
    if (!results.length) {
      searchError.value = 'No se encontró la ubicación.'
      return
    }
    const hit = results[0]
    const lat = parseFloat(hit.lat)
    const lng = parseFloat(hit.lon)
    placeMarker(lat, lng, 16)
  } catch {
    searchError.value = 'No se pudo buscar la ubicación.'
  } finally {
    searching.value = false
  }
}

function syncFromMarker() {
  const { lat, lng } = currentCoords()
  placeMarker(lat, lng, map?.getZoom() ?? 15)
}

watch(
  () => [props.active, props.lat, props.lng],
  async ([active]) => {
    if (!active) {
      destroyMap()
      return
    }
    await nextTick()
    if (!map) initMap()
    else if (props.lat && props.lng) {
      const lat = parseCoord(props.lat, DEFAULT_LAT)
      const lng = parseCoord(props.lng, DEFAULT_LNG)
      marker?.setLatLng([lat, lng])
      map?.panTo([lat, lng])
    }
  },
  { immediate: true },
)

onBeforeUnmount(destroyMap)
defineExpose({ syncFromMarker })
</script>

<template>
  <div class="ventas-lead-inline-map">
    <div class="ventas-lead-inline-map__search">
      <input
        v-model="searchQuery"
        type="search"
        class="ventas-lead-inline-map__search-input"
        placeholder="Introduce una ubicación"
        autocomplete="off"
        @keydown.enter.prevent="searchLocation"
      />
      <button type="button" class="ventas-lead-inline-map__search-btn" :disabled="searching" @click="searchLocation">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </button>
    </div>
    <div class="ventas-lead-inline-map__tools" aria-hidden="true">
      <span class="ventas-lead-inline-map__tool">▦</span>
      <span class="ventas-lead-inline-map__tool">📡</span>
      <span class="ventas-lead-inline-map__tool">☰</span>
    </div>
    <div ref="mapEl" class="ventas-lead-inline-map__canvas" />
    <p v-if="searchError" class="ventas-lead-inline-map__error">{{ searchError }}</p>
  </div>
</template>

<style scoped>
.ventas-lead-inline-map { position: relative; border: 1px solid #e2e8f0; border-radius: 0.5rem; overflow: hidden; background: #f1f5f9; min-height: 18rem; }
.ventas-lead-inline-map__canvas { width: 100%; height: 18rem; z-index: 0; }
.ventas-lead-inline-map__search { position: absolute; top: 0.55rem; left: 0.55rem; right: 3.25rem; z-index: 500; display: flex; gap: 0.25rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 0.375rem; padding: 0.2rem 0.35rem; box-shadow: 0 2px 8px rgba(15,23,42,.08); }
.ventas-lead-inline-map__search-input { flex: 1; border: 0; outline: none; font-size: 0.75rem; background: transparent; min-width: 0; }
.ventas-lead-inline-map__search-btn { display: inline-flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border: 0; border-radius: 0.25rem; color: #0369a1; background: #f0f9ff; cursor: pointer; }
.ventas-lead-inline-map__tools { position: absolute; top: 0.55rem; right: 0.55rem; z-index: 500; display: flex; flex-direction: column; gap: 0.35rem; }
.ventas-lead-inline-map__tool { display: inline-flex; align-items: center; justify-content: center; width: 1.85rem; height: 1.85rem; border-radius: 0.3rem; background: #0ea5e9; color: #fff; font-size: 0.72rem; box-shadow: 0 2px 6px rgba(14,165,233,.35); }
.ventas-lead-inline-map__error { position: absolute; left: 0.55rem; right: 0.55rem; bottom: 0.45rem; z-index: 500; margin: 0; padding: 0.25rem 0.45rem; border-radius: 0.25rem; background: rgba(254,226,226,.95); color: #b91c1c; font-size: 0.6875rem; }
:deep(.leaflet-control-attribution) { font-size: 10px; }
:deep(.leaflet-marker-icon) { z-index: 1000 !important; }
</style>
