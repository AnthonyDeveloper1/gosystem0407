<script setup>
import { ref, watch, nextTick, onBeforeUnmount } from 'vue'
import L from 'leaflet'
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png?url'
import markerIcon from 'leaflet/dist/images/marker-icon.png?url'
import markerShadow from 'leaflet/dist/images/marker-shadow.png?url'
import 'leaflet/dist/leaflet.css'

delete L.Icon.Default.prototype._getIconUrl
L.Icon.Default.mergeOptions({
  iconRetinaUrl: markerIcon2x,
  iconUrl: markerIcon,
  shadowUrl: markerShadow,
})

const props = defineProps({
  lat: { type: [String, Number], default: null },
  lng: { type: [String, Number], default: null },
  active: { type: Boolean, default: true },
})

const mapEl = ref(null)
let map = null
let marker = null

function parseCoord(value) {
  const n = Number(value)
  return Number.isFinite(n) ? n : null
}

function hasCoords() {
  const lat = parseCoord(props.lat)
  const lng = parseCoord(props.lng)
  return lat != null && lng != null && !(lat === 0 && lng === 0)
}

function initMap() {
  if (!mapEl.value || map || !hasCoords()) return

  const lat = parseCoord(props.lat)
  const lng = parseCoord(props.lng)

  map = L.map(mapEl.value, {
    scrollWheelZoom: true,
    zoomControl: true,
    attributionControl: true,
  }).setView([lat, lng], 16)

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap',
    maxZoom: 19,
  }).addTo(map)

  marker = L.marker([lat, lng], { draggable: false }).addTo(map)

  setTimeout(() => {
    map?.invalidateSize()
    marker?.setLatLng([lat, lng])
    map?.setView([lat, lng], 16)
  }, 180)
}

function destroyMap() {
  if (map) {
    map.remove()
    map = null
    marker = null
  }
}

watch(
  () => [props.active, props.lat, props.lng],
  async ([active]) => {
    if (!active || !hasCoords()) {
      destroyMap()
      return
    }
    await nextTick()
    initMap()
  },
  { immediate: true },
)

onBeforeUnmount(destroyMap)
</script>

<template>
  <div
    v-if="hasCoords()"
    ref="mapEl"
    class="prospect-readonly-map"
    aria-label="Mapa de ubicación del prospecto"
  />
</template>

<style scoped>
.prospect-readonly-map {
  width: 100%;
  height: 220px;
  border-radius: 0.625rem;
  border: 1px solid #e2e8f0;
  background: #f1f5f9;
  z-index: 0;
}

:deep(.leaflet-control-attribution) {
  font-size: 10px;
}
</style>
