<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import LocationMapModal from '@/components/ui/LocationMapModal.vue'
import ticketsApi from '@/services/tickets'
import activeClientsApi from '@/services/activeClients'
import { todayLimaDateString } from '@/utils/dateFormat'

const route = useRoute()
const router = useRouter()

const loading = ref(false)
const saving = ref(false)
const error = ref('')
const success = ref('')
const catalog = ref({ tipos: [], prioridades: [], canales: [] })

const clientSearch = ref('')
const clientResults = ref([])
const searchLoading = ref(false)
const searchDone = ref(false)
let searchTimer = null

const selectedClient = ref(null)
const mapOpen = ref(false)
const gpsError = ref('')

const contacto = reactive({
  nombre: '',
  documento: '',
  direccion: '',
})

const form = reactive({
  tipo: 'sin_internet',
  prioridad: 'normal',
  asunto: '',
  descripcion: '',
  canal_origen: 'whatsapp',
  telefono_contacto: '',
  fecha_atencion: todayLimaDateString(),
  hora_atencion: '',
  latitud: '',
  longitud: '',
})

const CANAL_LABELS = {
  telefono: 'Tel',
  whatsapp: 'Wsp',
  presencial: 'Pres',
  web: 'Web',
  otro: 'Otro',
}

const CANAL_TITLES = {
  telefono: 'Teléfono',
  whatsapp: 'WhatsApp',
  presencial: 'Presencial',
  web: 'Web',
  otro: 'Otro',
}

const prioridadOptions = computed(() => catalog.value.prioridades?.length
  ? catalog.value.prioridades
  : [
      { value: 'normal', label: 'Normal' },
      { value: 'alta', label: 'Alta' },
      { value: 'urgente', label: 'Urgente' },
    ])

const canSubmit = computed(() => {
  const nombre = resolveContactoNombre()
  if (!selectedClient.value?.id && nombre.length < 2) return false
  if (!resolveDocumento()) return false
  if (!form.telefono_contacto.trim()) return false
  if (!hasValidCoordinates()) return false
  if (!form.hora_atencion.trim()) return false
  if (!form.asunto.trim()) return false
  return true
})

function hasValidCoordinates() {
  const lat = parseFloat(form.latitud)
  const lng = parseFloat(form.longitud)
  return Number.isFinite(lat) && Number.isFinite(lng)
}

function resolveDocumento() {
  const doc = contacto.documento.trim().replace(/\D/g, '')
  if (doc.length >= 8) return doc
  const fromClient = String(selectedClient.value?.documento ?? selectedClient.value?.dni ?? '').replace(/\D/g, '')
  return fromClient.length >= 8 ? fromClient : ''
}

function validateForm() {
  const nombre = resolveContactoNombre()
  if (!selectedClient.value?.id && nombre.length < 2) {
    return 'Indique el nombre del cliente o contacto.'
  }
  if (!resolveDocumento()) {
    return 'El DNI es obligatorio (8 dígitos).'
  }
  if (!form.telefono_contacto.trim()) {
    return 'El teléfono es obligatorio.'
  }
  if (!hasValidCoordinates()) {
    return 'La ubicación GPS es obligatoria. Use el mapa o Ubicar GPS.'
  }
  if (!form.hora_atencion.trim()) {
    return 'La hora de atención es obligatoria.'
  }
  if (!form.asunto.trim()) {
    return 'Indique un asunto para el ticket.'
  }
  return ''
}

async function loadCatalog() {
  const { data } = await ticketsApi.catalog()
  catalog.value = data?.data ?? catalog.value
}

function onSearchInput() {
  searchDone.value = false
  if (selectedClient.value) return
  if (searchTimer) clearTimeout(searchTimer)
  const q = clientSearch.value.trim()
  if (q.length < 2) {
    clientResults.value = []
    return
  }
  searchTimer = setTimeout(() => searchClients(q), 300)
}

async function searchClients(q = clientSearch.value.trim()) {
  if (q.length < 2) {
    clientResults.value = []
    return
  }
  searchLoading.value = true
  searchDone.value = false
  try {
    const { data } = await ticketsApi.searchClients(q)
    clientResults.value = data?.data ?? []
  } catch {
    clientResults.value = []
  } finally {
    searchLoading.value = false
    searchDone.value = true
  }
}

function applyCoordsFromClient(client) {
  if (client?.latitud != null && client?.longitud != null && client.latitud !== '' && client.longitud !== '') {
    form.latitud = String(client.latitud)
    form.longitud = String(client.longitud)
  }
}

function pickClient(client) {
  selectedClient.value = client
  contacto.nombre = client.nombre ?? client.nombre_completo ?? ''
  contacto.documento = client.documento ?? client.dni ?? ''
  contacto.direccion = client.direccion ?? ''
  form.telefono_contacto = client.telefono_1 ?? client.telefono_2 ?? ''
  applyCoordsFromClient(client)
  clientResults.value = []
  clientSearch.value = contacto.nombre
  searchDone.value = false
}

function clearClient() {
  selectedClient.value = null
  clientSearch.value = ''
  clientResults.value = []
  searchDone.value = false
  form.latitud = ''
  form.longitud = ''
}

function locateGps() {
  gpsError.value = ''
  if (!navigator.geolocation) {
    gpsError.value = 'Tu navegador no soporta geolocalización.'
    return
  }
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      form.latitud = String(pos.coords.latitude)
      form.longitud = String(pos.coords.longitude)
    },
    () => { gpsError.value = 'No se pudo obtener la ubicación GPS.' },
  )
}

function openMap() {
  mapOpen.value = true
}

function onMapConfirm({ lat, lng }) {
  form.latitud = String(lat)
  form.longitud = String(lng)
  mapOpen.value = false
}

function goBack() {
  router.push({ name: 'AtencionTickets' })
}

function onNombreInput() {
  if (selectedClient.value) {
    selectedClient.value = null
    clientSearch.value = contacto.nombre
  }
}

async function preloadClient() {
  const id = route.query.client_id
  if (!id) return
  try {
    const { data } = await activeClientsApi.show(id)
    if (data?.data) pickClient(data.data)
  } catch {
    error.value = 'No se pudo cargar el cliente indicado.'
  }
}

function resolveContactoNombre() {
  if (contacto.nombre.trim()) return contacto.nombre.trim()
  if (clientSearch.value.trim().length >= 2) return clientSearch.value.trim()
  return ''
}

async function submit() {
  error.value = ''
  success.value = ''

  const validationError = validateForm()
  if (validationError) {
    error.value = validationError
    return
  }

  const nombre = resolveContactoNombre()
  const documento = resolveDocumento()

  saving.value = true
  try {
    const payload = {
      tipo: form.tipo,
      prioridad: form.prioridad,
      asunto: form.asunto.trim(),
      descripcion: form.descripcion.trim() || null,
      canal_origen: form.canal_origen,
      telefono_contacto: form.telefono_contacto.trim(),
      fecha_atencion: form.fecha_atencion || todayLimaDateString(),
      hora_atencion: form.hora_atencion.trim(),
      latitud: parseFloat(form.latitud),
      longitud: parseFloat(form.longitud),
    }

    if (selectedClient.value?.id) {
      payload.client_id = selectedClient.value.id
      payload.contacto_documento = documento
    } else {
      payload.contacto_nombre = nombre
      payload.contacto_documento = documento
      payload.contacto_direccion = contacto.direccion.trim() || null
    }

    const { data } = await ticketsApi.create(payload)
    success.value = data.message ?? 'Ticket creado.'
    router.push({
      name: 'AtencionTickets',
      query: { fecha: form.fecha_atencion || todayLimaDateString() },
    })
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo crear el ticket.'
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  loading.value = true
  await loadCatalog()
  await preloadClient()
  loading.value = false
})
</script>

<template>
  <div class="page-content ticket-form-page">
    <ModuleHeader
      eyebrow="Soporte"
      title="Nuevo ticket"
      subtitle="Busque al cliente o complete los datos y registre el ticket."
    />

    <div v-if="error" class="alert-error mb-5">{{ error }}</div>
    <div v-if="success" class="alert-success mb-5">{{ success }}</div>

    <div class="ticket-form-card">
      <!-- Barra superior: búsqueda + acciones -->
      <section class="ticket-toolbar">
        <div class="ticket-toolbar__row">
          <div class="ticket-toolbar__search-wrap">
            <label class="ticket-form-label ticket-toolbar__label">Buscar cliente</label>
            <input
              v-model="clientSearch"
              type="search"
              class="ticket-form-input ticket-toolbar__search"
              placeholder="DNI o nombre..."
              :disabled="!!route.query.client_id && !!selectedClient"
              @input="onSearchInput"
              @keyup.enter="searchClients()"
            />
          </div>
          <div class="ticket-toolbar__actions">
            <button
              type="button"
              class="btn-primary ticket-toolbar__btn"
              :disabled="saving || !canSubmit"
              @click="submit"
            >
              {{ saving ? 'Guardando...' : 'Crear ticket' }}
            </button>
            <button type="button" class="btn-secondary ticket-toolbar__btn" @click="goBack">
              Cancelar
            </button>
          </div>
        </div>

        <p v-if="searchLoading" class="ticket-form-hint">Buscando...</p>

        <ul v-if="clientResults.length" class="ticket-search-results">
          <li
            v-for="c in clientResults"
            :key="c.id"
            class="ticket-search-results__item"
            @click="pickClient(c)"
          >
            <span class="font-semibold text-gray-900">{{ c.nombre ?? c.nombre_completo }}</span>
            <span class="text-sm text-gray-500 ml-2">DNI {{ c.documento ?? c.dni }}</span>
            <span v-if="c.telefono_1" class="text-sm text-gray-400 ml-1">· {{ c.telefono_1 }}</span>
            <span v-if="c.latitud && c.longitud" class="text-[10px] text-teal-600 ml-1">· GPS</span>
          </li>
        </ul>

        <p
          v-else-if="searchDone && clientSearch.trim().length >= 2 && !selectedClient"
          class="ticket-form-hint text-amber-700"
        >
          Sin coincidencias — complete los datos del contacto.
        </p>

        <div v-if="selectedClient" class="ticket-client-picked">
          <div>
            <p class="font-semibold text-green-900">{{ selectedClient.nombre ?? selectedClient.nombre_completo }}</p>
            <p class="text-sm text-green-800">
              DNI {{ selectedClient.documento ?? selectedClient.dni }}
              <span v-if="selectedClient.telefono_1"> · {{ selectedClient.telefono_1 }}</span>
              <span v-if="form.latitud && form.longitud"> · GPS registrado</span>
            </p>
          </div>
          <button
            v-if="!route.query.client_id"
            type="button"
            class="text-sm text-gray-500 underline shrink-0"
            @click="clearClient"
          >
            Cambiar
          </button>
        </div>
      </section>

      <div class="ticket-form-grid">
        <!-- Columna izquierda: contacto -->
        <section class="ticket-form-section">
          <h3 class="ticket-form-section-title">Contacto</h3>
          <div class="ticket-form-fields">
            <div class="ticket-form-field ticket-form-field--full">
              <label class="ticket-form-label">Nombre *</label>
              <input
                v-model="contacto.nombre"
                type="text"
                class="ticket-form-input"
                placeholder="Nombre completo"
                @input="onNombreInput"
              />
            </div>
            <div class="ticket-form-field">
              <label class="ticket-form-label">DNI *</label>
              <input
                v-model="contacto.documento"
                type="text"
                class="ticket-form-input"
                placeholder="8 dígitos"
                maxlength="8"
                inputmode="numeric"
              />
            </div>
            <div class="ticket-form-field">
              <label class="ticket-form-label">Teléfono *</label>
              <input v-model="form.telefono_contacto" type="text" class="ticket-form-input" placeholder="999 888 777" />
            </div>
            <div class="ticket-form-field ticket-form-field--full">
              <label class="ticket-form-label">Dirección</label>
              <input v-model="contacto.direccion" type="text" class="ticket-form-input" placeholder="Opcional" />
            </div>
            <div class="ticket-form-field">
              <label class="ticket-form-label">Latitud *</label>
              <input v-model="form.latitud" type="text" class="ticket-form-input font-mono text-xs" readonly placeholder="—" />
            </div>
            <div class="ticket-form-field">
              <label class="ticket-form-label">Longitud *</label>
              <input v-model="form.longitud" type="text" class="ticket-form-input font-mono text-xs" readonly placeholder="—" />
            </div>
            <div class="ticket-form-field ticket-form-field--full ticket-form-map-actions">
              <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="locateGps">Ubicar GPS</button>
              <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="openMap">Ver en mapa</button>
            </div>
            <p v-if="gpsError" class="ticket-form-hint text-amber-600 ticket-form-field--full">{{ gpsError }}</p>
          </div>
        </section>

        <!-- Columna derecha: ticket -->
        <section class="ticket-form-section ticket-form-section--main">
          <div class="ticket-form-block">
            <label class="ticket-form-label">Asunto *</label>
            <input
              v-model="form.asunto"
              type="text"
              class="ticket-form-input"
              maxlength="200"
              placeholder="Resumen breve del ticket"
            />
          </div>

          <div class="ticket-form-block">
            <label class="ticket-form-label">Tipo de ticket</label>
            <div class="ticket-pill-grid">
              <button
                v-for="t in catalog.tipos"
                :key="t.value"
                type="button"
                class="ticket-pill"
                :class="{ 'ticket-pill--active': form.tipo === t.value }"
                @click="form.tipo = t.value"
              >
                {{ t.label }}
              </button>
            </div>
          </div>

          <div class="ticket-form-inline-pairs">
            <div class="ticket-form-block">
              <label class="ticket-form-label">Canal</label>
              <div class="ticket-pill-row ticket-pill-row--tight">
                <button
                  v-for="c in catalog.canales"
                  :key="c.value"
                  type="button"
                  class="ticket-pill ticket-pill--canal"
                  :class="{ 'ticket-pill--active': form.canal_origen === c.value }"
                  :title="CANAL_TITLES[c.value] ?? c.label"
                  @click="form.canal_origen = c.value"
                >
                  {{ CANAL_LABELS[c.value] ?? c.label }}
                </button>
              </div>
            </div>
            <div class="ticket-form-block">
              <label class="ticket-form-label">Prioridad</label>
              <div class="ticket-pill-row ticket-pill-row--tight">
                <button
                  v-for="p in prioridadOptions"
                  :key="p.value"
                  type="button"
                  class="ticket-pill ticket-pill--prio"
                  :class="{
                    'ticket-pill--active': form.prioridad === p.value,
                    'ticket-pill--urgente': p.value === 'urgente' && form.prioridad === p.value,
                    'ticket-pill--alta': p.value === 'alta' && form.prioridad === p.value,
                  }"
                  @click="form.prioridad = p.value"
                >
                  {{ p.label }}
                </button>
              </div>
            </div>
          </div>

          <div class="ticket-form-fields ticket-form-fields--schedule">
            <div class="ticket-form-field">
              <label class="ticket-form-label">Fecha atención</label>
              <input v-model="form.fecha_atencion" type="date" class="ticket-form-input" />
            </div>
            <div class="ticket-form-field">
              <label class="ticket-form-label">Hora *</label>
              <input
                v-model="form.hora_atencion"
                type="text"
                class="ticket-form-input"
                placeholder="10:30 am, por la tarde..."
              />
            </div>
          </div>

          <div class="ticket-form-block">
            <label class="ticket-form-label">
              Descripción <span class="text-gray-400 font-normal">(opc.)</span>
            </label>
            <textarea
              v-model="form.descripcion"
              rows="2"
              class="ticket-form-input ticket-form-textarea"
              placeholder="Detalle del reporte..."
            />
          </div>
        </section>
      </div>
    </div>

    <LocationMapModal
      :open="mapOpen"
      :lat="form.latitud"
      :lng="form.longitud"
      @close="mapOpen = false"
      @confirm="onMapConfirm"
    />
  </div>
</template>

<style scoped>
.ticket-form-page {
  max-width: 72rem;
}

.ticket-form-card {
  @apply bg-white rounded-2xl border border-gray-200 shadow-sm p-4 md:p-5 space-y-4;
}

.ticket-toolbar {
  @apply space-y-2 pb-3 border-b border-gray-100;
}

.ticket-toolbar__row {
  @apply flex flex-wrap items-end gap-2 sm:gap-3;
}

.ticket-toolbar__search-wrap {
  @apply flex-1 min-w-0;
  max-width: 18rem;
}

.ticket-toolbar__label {
  @apply mb-0.5;
}

.ticket-toolbar__search {
  @apply min-w-0;
}

.ticket-toolbar__actions {
  @apply flex flex-wrap items-center gap-2 shrink-0 ml-auto;
}

.ticket-toolbar__btn {
  @apply !text-xs !py-2 !px-4 whitespace-nowrap;
}

.ticket-form-map-actions {
  @apply flex flex-wrap gap-2;
}

.ticket-form-grid {
  @apply grid grid-cols-1 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-4 lg:gap-5;
}

.ticket-form-section {
  @apply space-y-2.5 rounded-xl border border-gray-100 bg-gray-50/40 p-4;
}

.ticket-form-section--flush {
  @apply border-0 bg-transparent p-0;
}

.ticket-form-section--main {
  @apply space-y-3;
}

.ticket-form-section-title {
  @apply text-sm font-semibold text-gray-800;
}

.ticket-form-label {
  @apply block text-xs font-medium text-gray-600 mb-1;
}

.ticket-form-fields {
  @apply grid grid-cols-2 gap-2.5;
}

.ticket-form-fields--schedule {
  @apply grid-cols-2;
}

.ticket-form-fields--text {
  @apply grid-cols-1 sm:grid-cols-2 gap-2.5;
}

.ticket-form-field--full {
  @apply col-span-2;
}

.ticket-form-block {
  @apply space-y-1.5;
}

.ticket-form-inline-pairs {
  @apply grid grid-cols-1 xl:grid-cols-2 gap-3;
}

.ticket-form-input {
  @apply w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm text-gray-900
    placeholder:text-gray-400 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition;
}

.ticket-form-textarea {
  @apply resize-none min-h-[2.75rem] leading-snug;
}

.ticket-form-hint {
  @apply text-xs text-gray-400;
}

.ticket-search-results {
  @apply mt-1.5 rounded-xl border border-gray-200 divide-y max-h-36 overflow-auto shadow-sm bg-white;
}

.ticket-search-results__item {
  @apply px-3 py-2 cursor-pointer hover:bg-primary/5 transition text-sm;
}

.ticket-client-picked {
  @apply mt-2 flex justify-between items-start gap-3 rounded-xl border border-green-200 bg-green-50 px-3 py-2;
}

.ticket-pill-grid {
  @apply grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-1.5;
}

.ticket-pill-row {
  @apply flex flex-wrap gap-1.5;
}

.ticket-pill-row--tight .ticket-pill {
  @apply px-1.5 py-2 text-[10px] leading-tight;
}

.ticket-pill {
  @apply rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs font-medium text-gray-700
    hover:border-primary/40 hover:bg-primary/5 transition text-left;
}

.ticket-pill--canal {
  @apply flex-1 min-w-0 max-w-[2.75rem] text-center truncate px-1;
}

.ticket-pill--prio {
  @apply flex-1 min-w-0 text-center;
}

.ticket-pill--active {
  @apply border-primary bg-primary text-white shadow-sm shadow-primary/20 hover:bg-primary hover:border-primary;
}

.ticket-pill--urgente.ticket-pill--active {
  @apply border-red-600 bg-red-600 shadow-red-600/20 hover:bg-red-600 hover:border-red-600;
}

.ticket-pill--alta.ticket-pill--active {
  @apply border-amber-500 bg-amber-500 shadow-amber-500/20 hover:bg-amber-500 hover:border-amber-500;
}
</style>
