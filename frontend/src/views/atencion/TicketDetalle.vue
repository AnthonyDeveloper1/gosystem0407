<script setup>
import { ref, computed, reactive, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ProspectReadonlyMap from '@/components/ventas/ProspectReadonlyMap.vue'
import LocationMapModal from '@/components/ui/LocationMapModal.vue'
import ticketsApi from '@/services/tickets'
import { ticketEstadoBadge, ticketPrioridadBadge } from '@/utils/ticketDisplay'
import { formatDateTimeLima, formatDateLima } from '@/utils/dateFormat'

const route = useRoute()
const router = useRouter()

const ticket = ref(null)
const catalog = ref({ tipos: [], prioridades: [], canales: [] })
const loading = ref(true)
const error = ref('')
const success = ref('')
const actionLoading = ref(false)
const editing = ref(false)
const mapOpen = ref(false)
const cerrarModalOpen = ref(false)

const comentario = ref('')
const resolucion = ref('')
const nuevoEstado = ref('')

const editForm = reactive({
  tipo: '',
  prioridad: '',
  asunto: '',
  descripcion: '',
  canal_origen: '',
  telefono_contacto: '',
  fecha_atencion: '',
  hora_atencion: '',
  contacto_nombre: '',
  contacto_documento: '',
  contacto_direccion: '',
  latitud: '',
  longitud: '',
})

const ticketId = computed(() => route.params.id)
const estadoBadge = computed(() => ticketEstadoBadge(ticket.value?.estado ?? ''))
const prioridadBadge = computed(() => ticketPrioridadBadge(ticket.value?.prioridad ?? ''))

const canClose = computed(() => {
  const e = ticket.value?.estado
  return e && !['cerrado', 'cancelado'].includes(e)
})

const canEdit = computed(() => canClose.value)

const displayLat = computed(() => {
  const v = ticket.value?.latitud ?? ticket.value?.cliente_detalle?.latitud
  return v != null && v !== '' ? String(v) : ''
})

const displayLng = computed(() => {
  const v = ticket.value?.longitud ?? ticket.value?.cliente_detalle?.longitud
  return v != null && v !== '' ? String(v) : ''
})

const displayDireccion = computed(() =>
  ticket.value?.direccion
  ?? ticket.value?.cliente_detalle?.direccion
  ?? ticket.value?.contacto_direccion
  ?? '—',
)

function ticketMapsUrl() {
  const lat = parseFloat(displayLat.value)
  const lng = parseFloat(displayLng.value)
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null
  return `https://www.google.com/maps?q=${lat},${lng}`
}

function openTicketMaps() {
  const url = ticketMapsUrl()
  if (url) window.open(url, '_blank', 'noopener,noreferrer')
}

function goBack() {
  router.push({ name: 'AtencionTickets' })
}

function syncEditForm() {
  if (!ticket.value) return
  editForm.tipo = ticket.value.tipo
  editForm.prioridad = ticket.value.prioridad
  editForm.asunto = ticket.value.asunto
  editForm.descripcion = ticket.value.descripcion
  editForm.canal_origen = ticket.value.canal_origen
  editForm.telefono_contacto = ticket.value.telefono ?? ticket.value.cliente_detalle?.telefono_1 ?? ''
  editForm.fecha_atencion = ticket.value.fecha_atencion ?? ''
  editForm.hora_atencion = ticket.value.hora_atencion ?? ''
  editForm.contacto_nombre = ticket.value.cliente_detalle?.nombre ?? ''
  editForm.contacto_documento = ticket.value.cliente_detalle?.documento ?? ticket.value.documento ?? ''
  editForm.contacto_direccion = displayDireccion.value === '—' ? '' : displayDireccion.value
  editForm.latitud = displayLat.value
  editForm.longitud = displayLng.value
}

async function loadCatalog() {
  try {
    const { data } = await ticketsApi.catalog()
    catalog.value = data?.data ?? catalog.value
  } catch {
    /* optional */
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await ticketsApi.show(ticketId.value)
    ticket.value = data?.data ?? null
    nuevoEstado.value = ''
    syncEditForm()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el ticket.'
    ticket.value = null
  } finally {
    loading.value = false
  }
}

function startEdit() {
  syncEditForm()
  editing.value = true
  success.value = ''
}

function cancelEdit() {
  editing.value = false
  syncEditForm()
}

function onMapConfirm({ lat, lng }) {
  editForm.latitud = String(lat)
  editForm.longitud = String(lng)
  mapOpen.value = false
}

async function saveEdit() {
  actionLoading.value = true
  error.value = ''
  try {
    const payload = {
      tipo: editForm.tipo,
      prioridad: editForm.prioridad,
      asunto: editForm.asunto,
      descripcion: editForm.descripcion,
      canal_origen: editForm.canal_origen,
      telefono_contacto: editForm.telefono_contacto || null,
      fecha_atencion: editForm.fecha_atencion || null,
      hora_atencion: editForm.hora_atencion || null,
    }
    const lat = parseFloat(editForm.latitud)
    const lng = parseFloat(editForm.longitud)
    if (Number.isFinite(lat) && Number.isFinite(lng)) {
      payload.latitud = lat
      payload.longitud = lng
    }
    if (ticket.value?.es_invitado) {
      payload.contacto_nombre = editForm.contacto_nombre
      payload.contacto_documento = editForm.contacto_documento || null
      payload.contacto_direccion = editForm.contacto_direccion || null
    }
    const { data } = await ticketsApi.update(ticketId.value, payload)
    ticket.value = data?.data ?? ticket.value
    editing.value = false
    success.value = data.message ?? 'Ticket actualizado.'
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo actualizar el ticket.'
  } finally {
    actionLoading.value = false
  }
}

async function changeEstado() {
  if (!nuevoEstado.value) return
  actionLoading.value = true
  error.value = ''
  try {
    const { data } = await ticketsApi.changeEstado(ticketId.value, { estado: nuevoEstado.value })
    ticket.value = data?.data ?? ticket.value
    success.value = 'Estado actualizado.'
    nuevoEstado.value = ''
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cambiar el estado.'
  } finally {
    actionLoading.value = false
  }
}

async function addComentario() {
  if (!comentario.value.trim()) return
  actionLoading.value = true
  error.value = ''
  try {
    const { data } = await ticketsApi.comentario(ticketId.value, comentario.value.trim())
    ticket.value = data?.data ?? ticket.value
    comentario.value = ''
    success.value = 'Comentario agregado.'
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo agregar el comentario.'
  } finally {
    actionLoading.value = false
  }
}

function openCerrarModal() {
  resolucion.value = ''
  error.value = ''
  cerrarModalOpen.value = true
}

function closeCerrarModal() {
  cerrarModalOpen.value = false
  resolucion.value = ''
}

async function cerrarTicket() {
  if (!resolucion.value.trim()) {
    error.value = 'Indique la resolución al cerrar.'
    return
  }
  actionLoading.value = true
  error.value = ''
  try {
    const { data } = await ticketsApi.cerrar(ticketId.value, resolucion.value.trim())
    ticket.value = data?.data ?? ticket.value
    closeCerrarModal()
    editing.value = false
    success.value = data.message ?? 'Ticket cerrado.'
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cerrar el ticket.'
  } finally {
    actionLoading.value = false
  }
}

async function reabrirTicket() {
  actionLoading.value = true
  error.value = ''
  try {
    const { data } = await ticketsApi.reabrir(ticketId.value, 'Ticket reabierto desde mesa de ayuda.')
    ticket.value = data?.data ?? ticket.value
    success.value = 'Ticket reabierto.'
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo reabrir.'
  } finally {
    actionLoading.value = false
  }
}

watch(ticketId, load)
onMounted(async () => {
  await loadCatalog()
  await load()
})
</script>

<template>
  <div class="page-content ticket-detail-page">
    <div v-if="loading" class="text-gray-400 py-8 text-center">Cargando...</div>

    <template v-else-if="ticket">
      <header class="ticket-detail-head">
        <div class="ticket-detail-toolbar">
          <div class="ticket-detail-toolbar__left">
            <button type="button" class="tk-toolbar-btn tk-toolbar-btn--ghost" @click="goBack">
              Volver
            </button>
            <button
              v-if="canEdit && !editing"
              type="button"
              class="tk-toolbar-btn tk-toolbar-btn--ghost"
              @click="startEdit"
            >
              Editar
            </button>
            <template v-if="editing">
              <button type="button" class="tk-toolbar-btn tk-toolbar-btn--primary" :disabled="actionLoading" @click="saveEdit">
                Guardar
              </button>
              <button type="button" class="tk-toolbar-btn tk-toolbar-btn--ghost" @click="cancelEdit">
                Cancelar
              </button>
            </template>
            <button
              v-else-if="ticket.estado === 'cerrado'"
              type="button"
              class="tk-toolbar-btn tk-toolbar-btn--ghost"
              :disabled="actionLoading"
              @click="reabrirTicket"
            >
              Reabrir
            </button>
          </div>
          <button
            v-if="canClose"
            type="button"
            class="tk-toolbar-btn tk-toolbar-btn--close"
            :disabled="actionLoading"
            @click="openCerrarModal"
          >
            Cerrar ticket
          </button>
        </div>

        <div class="ticket-detail-head__main">
          <p class="ticket-detail-head__eyebrow">{{ ticket.numero }}</p>
          <h1 class="ticket-detail-head__title">{{ ticket.asunto }}</h1>
          <div class="ticket-detail-chips">
            <div class="ticket-detail-meta-item">
              <span class="ticket-detail-meta-k">Estado</span>
              <span class="ticket-detail-meta-v" :class="`ticket-detail-meta-v--estado-${ticket.estado}`">{{ estadoBadge.label }}</span>
            </div>
            <div class="ticket-detail-meta-item">
              <span class="ticket-detail-meta-k">Prioridad</span>
              <span class="ticket-detail-meta-v" :class="`ticket-detail-meta-v--prio-${ticket.prioridad}`">{{ prioridadBadge.label }}</span>
            </div>
            <div class="ticket-detail-meta-item">
              <span class="ticket-detail-meta-k">Tipo</span>
              <span class="ticket-detail-meta-v ticket-detail-meta-v--tipo">{{ ticket.tipo_label }}</span>
            </div>
            <div v-if="ticket.fecha_atencion_label" class="ticket-detail-meta-item">
              <span class="ticket-detail-meta-k">Atención</span>
              <span class="ticket-detail-meta-v">
                {{ ticket.fecha_atencion_label }}
                <span v-if="ticket.hora_atencion"> · {{ ticket.hora_atencion }}</span>
              </span>
            </div>
            <div v-if="ticket.es_invitado" class="ticket-detail-meta-item">
              <span class="ticket-detail-meta-k">Origen</span>
              <span class="ticket-detail-meta-v ticket-detail-meta-v--invitado">Contacto manual</span>
            </div>
          </div>
        </div>
      </header>

      <div v-if="error" class="alert-error mb-2">{{ error }}</div>
      <div v-if="success" class="alert-success mb-2">{{ success }}</div>

      <div class="ticket-detail-grid">
        <div class="ticket-detail-main space-y-2">
          <section class="ticket-detail-card">
            <div class="ticket-detail-client-row">
              <div class="ticket-detail-client-col">
                <h3 class="ticket-detail-card__title">Cliente y contacto</h3>
                <div class="ticket-detail-info-grid ticket-detail-info-grid--dense">
                  <div class="ticket-detail-info">
                    <span class="ticket-detail-info__label">Nombre</span>
                    <router-link
                      v-if="ticket.client_id"
                      :to="{ name: 'ClienteActivoDetalle', params: { id: ticket.client_id } }"
                      class="ticket-detail-info__value ticket-detail-link"
                    >
                      {{ ticket.cliente_detalle?.nombre }}
                    </router-link>
                    <span v-else class="ticket-detail-info__value">{{ ticket.cliente_detalle?.nombre }}</span>
                  </div>
                  <div class="ticket-detail-info">
                    <span class="ticket-detail-info__label">DNI</span>
                    <span class="ticket-detail-info__value">{{ ticket.cliente_detalle?.documento || ticket.documento || '—' }}</span>
                  </div>
                  <div class="ticket-detail-info">
                    <span class="ticket-detail-info__label">Celular</span>
                    <span class="ticket-detail-info__value ticket-detail-tel">{{ ticket.telefono ?? ticket.cliente_detalle?.telefono_1 ?? '—' }}</span>
                  </div>
                  <div class="ticket-detail-info ticket-detail-info--full">
                    <span class="ticket-detail-info__label">Dirección</span>
                    <span v-if="!editing || ticket.client_id" class="ticket-detail-info__value">{{ displayDireccion }}</span>
                    <input v-else v-model="editForm.contacto_direccion" type="text" class="ticket-detail-input" />
                  </div>
                  <div class="ticket-detail-info ticket-detail-info--coords">
                    <span class="ticket-detail-info__label">GPS</span>
                    <span v-if="!editing" class="ticket-detail-info__value font-mono text-sm">
                      {{ displayLat && displayLng ? `${displayLat}, ${displayLng}` : '—' }}
                    </span>
                    <span v-else class="ticket-detail-info__value font-mono text-sm">
                      {{ editForm.latitud && editForm.longitud ? `${editForm.latitud}, ${editForm.longitud}` : '—' }}
                    </span>
                  </div>
                  <div class="ticket-detail-info ticket-detail-info--maps-btn">
                    <button
                      v-if="ticketMapsUrl() && !editing"
                      type="button"
                      class="tk-toolbar-btn tk-toolbar-btn--maps tk-toolbar-btn--sm"
                      @click="openTicketMaps"
                    >
                      Maps
                    </button>
                    <button v-if="editing" type="button" class="tk-toolbar-btn tk-toolbar-btn--ghost tk-toolbar-btn--sm" @click="mapOpen = true">
                      Mapa
                    </button>
                  </div>
                </div>
              </div>

              <div class="ticket-detail-map-wrap">
                <ProspectReadonlyMap
                  v-if="!editing"
                  :lat="displayLat"
                  :lng="displayLng"
                  :active="!!displayLat && !!displayLng"
                />
                <ProspectReadonlyMap
                  v-else
                  :lat="editForm.latitud"
                  :lng="editForm.longitud"
                  :active="!!editForm.latitud && !!editForm.longitud"
                />
              </div>
            </div>
          </section>

          <section class="ticket-detail-card ticket-detail-card--compact">
            <h3 class="ticket-detail-card__title">Detalle del ticket</h3>

            <template v-if="editing">
              <div class="ticket-detail-edit-grid">
                <div>
                  <label class="ticket-detail-info__label">Tipo</label>
                  <select v-model="editForm.tipo" class="ticket-detail-input">
                    <option v-for="t in catalog.tipos" :key="t.value" :value="t.value">{{ t.label }}</option>
                  </select>
                </div>
                <div>
                  <label class="ticket-detail-info__label">Prioridad</label>
                  <select v-model="editForm.prioridad" class="ticket-detail-input">
                    <option v-for="p in catalog.prioridades" :key="p.value" :value="p.value">{{ p.label }}</option>
                  </select>
                </div>
                <div>
                  <label class="ticket-detail-info__label">Canal</label>
                  <select v-model="editForm.canal_origen" class="ticket-detail-input">
                    <option v-for="c in catalog.canales" :key="c.value" :value="c.value">{{ c.label }}</option>
                  </select>
                </div>
                <div>
                  <label class="ticket-detail-info__label">Fecha atención</label>
                  <input v-model="editForm.fecha_atencion" type="date" class="ticket-detail-input" />
                </div>
                <div>
                  <label class="ticket-detail-info__label">Hora *</label>
                  <input v-model="editForm.hora_atencion" type="text" class="ticket-detail-input" placeholder="10:30 am" />
                </div>
                <div>
                  <label class="ticket-detail-info__label">Teléfono *</label>
                  <input v-model="editForm.telefono_contacto" type="text" class="ticket-detail-input" />
                </div>
                <div class="ticket-detail-info--full">
                  <label class="ticket-detail-info__label">Asunto</label>
                  <input v-model="editForm.asunto" type="text" class="ticket-detail-input" maxlength="200" />
                </div>
                <div class="ticket-detail-info--full">
                  <label class="ticket-detail-info__label">Descripción</label>
                  <textarea v-model="editForm.descripcion" rows="2" class="ticket-detail-input" />
                </div>
                <template v-if="ticket.es_invitado">
                  <div>
                    <label class="ticket-detail-info__label">Nombre contacto</label>
                    <input v-model="editForm.contacto_nombre" type="text" class="ticket-detail-input" />
                  </div>
                  <div>
                    <label class="ticket-detail-info__label">DNI</label>
                    <input v-model="editForm.contacto_documento" type="text" class="ticket-detail-input" />
                  </div>
                </template>
              </div>
            </template>

            <template v-else>
              <p class="ticket-detail-desc">{{ ticket.descripcion || 'Sin descripción.' }}</p>
              <p v-if="ticket.fecha_atencion" class="ticket-detail-meta">
                Programado para {{ formatDateLima(ticket.fecha_atencion) }}
                <span v-if="ticket.hora_atencion"> · {{ ticket.hora_atencion }}</span>
              </p>
            </template>

            <div v-if="ticket.resolucion && !editing" class="ticket-detail-resolution">
              <p class="ticket-detail-info__label">Resolución</p>
              <p class="whitespace-pre-wrap">{{ ticket.resolucion }}</p>
              <p v-if="ticket.cerrado_por" class="ticket-detail-meta">Cerrado por {{ ticket.cerrado_por }}</p>
            </div>
          </section>

          <section class="ticket-detail-card ticket-detail-card--compact">
            <h3 class="ticket-detail-card__title">Historial</h3>
            <div class="ticket-detail-timeline ticket-detail-timeline--scroll">
              <div v-for="ev in ticket.timeline" :key="ev.id" class="ticket-detail-timeline__item">
                <div class="ticket-detail-timeline__head">
                  <span>{{ ev.user }}</span>
                  <span>{{ formatDateTimeLima(ev.created_at) }}</span>
                </div>
                <p class="ticket-detail-timeline__msg">{{ ev.mensaje }}</p>
                <p v-if="ev.estado_nuevo_label" class="ticket-detail-timeline__state">→ {{ ev.estado_nuevo_label }}</p>
              </div>
            </div>
          </section>
        </div>

        <aside class="ticket-detail-aside space-y-2">
          <section v-if="ticket.client_id" class="ticket-detail-card">
            <h3 class="ticket-detail-card__title">Servicio</h3>
            <div class="ticket-detail-info-grid ticket-detail-info-grid--compact">
              <div class="ticket-detail-info">
                <span class="ticket-detail-info__label">Plan</span>
                <span class="ticket-detail-info__value">{{ ticket.cliente_detalle?.plan ?? '—' }}</span>
              </div>
              <div class="ticket-detail-info">
                <span class="ticket-detail-info__label">IP</span>
                <span class="ticket-detail-info__value font-mono text-xs">{{ ticket.cliente_detalle?.ip_address ?? '—' }}</span>
              </div>
              <div class="ticket-detail-info">
                <span class="ticket-detail-info__label">Estado servicio</span>
                <span class="ticket-detail-info__value">{{ ticket.cliente_detalle?.service_status ?? '—' }}</span>
              </div>
              <div class="ticket-detail-info">
                <span class="ticket-detail-info__label">Creado</span>
                <span class="ticket-detail-info__value text-xs">{{ formatDateTimeLima(ticket.created_at) }}</span>
              </div>
            </div>
          </section>

          <section v-if="canClose" class="ticket-detail-card">
            <h3 class="ticket-detail-card__title">Seguimiento</h3>
            <div v-if="ticket.transiciones_permitidas?.length" class="space-y-2 mb-4">
              <label class="ticket-detail-info__label">Cambiar estado</label>
              <div class="flex gap-2">
                <select v-model="nuevoEstado" class="ticket-detail-input flex-1">
                  <option value="">— Seleccionar —</option>
                  <option v-for="e in ticket.transiciones_permitidas" :key="e" :value="e">
                    {{ e.replace(/_/g, ' ') }}
                  </option>
                </select>
                <button type="button" class="tk-toolbar-btn tk-toolbar-btn--ghost" :disabled="actionLoading || !nuevoEstado" @click="changeEstado">
                  Aplicar
                </button>
              </div>
            </div>
            <div>
              <label class="ticket-detail-info__label">Comentario interno</label>
              <textarea v-model="comentario" rows="3" class="ticket-detail-input w-full" />
              <button type="button" class="tk-toolbar-btn tk-toolbar-btn--ghost w-full mt-2" :disabled="actionLoading" @click="addComentario">
                Agregar comentario
              </button>
            </div>
          </section>
        </aside>
      </div>
    </template>

    <LocationMapModal
      :open="mapOpen"
      :lat="editForm.latitud"
      :lng="editForm.longitud"
      @close="mapOpen = false"
      @confirm="onMapConfirm"
    />

    <Teleport to="body">
      <div v-if="cerrarModalOpen" class="tk-modal-backdrop" @click.self="closeCerrarModal">
        <div class="tk-modal">
          <h4 class="tk-modal__title">Cerrar ticket</h4>
          <p class="tk-modal__sub">{{ ticket?.numero }} · {{ ticket?.cliente }}</p>
          <label class="tk-modal__label">¿Por qué se cierra? *</label>
          <textarea
            v-model="resolucion"
            rows="4"
            class="tk-modal__input"
            placeholder="Describa la resolución o motivo del cierre..."
          />
          <div class="tk-modal__actions">
            <button type="button" class="tk-toolbar-btn tk-toolbar-btn--close" :disabled="actionLoading" @click="cerrarTicket">
              Confirmar cierre
            </button>
            <button type="button" class="tk-toolbar-btn tk-toolbar-btn--ghost" @click="closeCerrarModal">Cancelar</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.ticket-detail-page {
  max-width: 80rem;
}

.ticket-detail-head {
  @apply mb-2 space-y-1.5;
}

.ticket-detail-toolbar {
  @apply flex flex-wrap items-center justify-between gap-2;
}

.ticket-detail-toolbar__left {
  @apply flex flex-wrap items-center gap-1.5;
}

.tk-toolbar-btn {
  @apply inline-flex items-center justify-center rounded-lg border px-3.5 py-2 text-sm font-semibold transition shadow-sm;
}

.tk-toolbar-btn--sm {
  @apply px-2.5 py-1.5 text-xs;
}

.tk-toolbar-btn--ghost {
  @apply border-gray-200 bg-white text-gray-700 hover:bg-gray-50;
}

.tk-toolbar-btn--primary {
  border-color: var(--mw-primary-dark, #367fa9);
  background: var(--mw-primary, #3c8dbc);
  @apply text-white hover:opacity-90;
}

.tk-toolbar-btn--close {
  border-color: var(--mw-primary-dark, #367fa9);
  background: var(--mw-primary, #3c8dbc);
  @apply text-white hover:opacity-90 shrink-0;
}

.tk-toolbar-btn--maps {
  border-color: var(--mw-primary, #3c8dbc);
  color: var(--mw-primary-dark, #367fa9);
  background: color-mix(in srgb, var(--mw-primary, #3c8dbc) 8%, white);
}

.tk-toolbar-btn:disabled {
  @apply opacity-50 cursor-not-allowed;
}

.ticket-detail-head__eyebrow {
  @apply text-sm font-mono font-bold text-gray-500;
}

.ticket-detail-head__title {
  @apply text-lg font-bold text-gray-900 leading-snug;
}

.ticket-detail-chips {
  @apply flex flex-wrap gap-4 mt-2;
}

.ticket-detail-meta-item {
  @apply flex flex-col leading-tight select-none;
}

.ticket-detail-meta-k {
  @apply text-[10px] uppercase tracking-wide text-gray-400 font-medium;
}

.ticket-detail-meta-v {
  @apply text-sm font-semibold text-gray-800;
}

.ticket-detail-meta-v--prio-normal {
  @apply text-gray-600;
}

.ticket-detail-meta-v--prio-alta {
  @apply text-amber-700;
}

.ticket-detail-meta-v--prio-urgente {
  @apply text-red-700;
}

.ticket-detail-meta-v--estado-abierto {
  color: var(--mw-primary-dark, #367fa9);
}

.ticket-detail-meta-v--estado-en_proceso {
  @apply text-sky-700;
}

.ticket-detail-meta-v--estado-pendiente_cliente {
  @apply text-amber-700;
}

.ticket-detail-meta-v--estado-resuelto {
  @apply text-green-700;
}

.ticket-detail-meta-v--estado-cerrado,
.ticket-detail-meta-v--estado-cancelado {
  @apply text-gray-500;
}

.ticket-detail-meta-v--tipo {
  color: var(--mw-primary-dark, #367fa9);
}

.ticket-detail-meta-v--invitado {
  @apply text-amber-700;
}

.ticket-detail-grid {
  @apply grid grid-cols-1 lg:grid-cols-3 gap-2;
}

.ticket-detail-main {
  @apply lg:col-span-2;
}

.ticket-detail-card {
  @apply bg-white rounded-lg border border-gray-200 shadow-sm p-3.5;
}

.ticket-detail-card--compact {
  @apply py-3;
}

.ticket-detail-card__title {
  @apply text-sm font-semibold text-gray-800 mb-2.5;
}

.ticket-detail-client-row {
  @apply flex flex-col sm:flex-row gap-2 sm:gap-3;
}

.ticket-detail-client-col {
  @apply flex-1 min-w-0;
}

.ticket-detail-map-wrap {
  @apply w-full sm:w-44 lg:w-48 shrink-0;
}

.ticket-detail-map-wrap :deep(.prospect-readonly-map) {
  height: 7.5rem;
  border-radius: 0.5rem;
}

.ticket-detail-info-grid {
  @apply grid grid-cols-2 sm:grid-cols-3 gap-x-3 gap-y-1.5;
}

.ticket-detail-info-grid--dense {
  @apply mb-0;
}

.ticket-detail-info-grid--compact {
  @apply mb-0 grid-cols-1 gap-1.5;
}

.ticket-detail-info--full {
  @apply col-span-2 sm:col-span-3;
}

.ticket-detail-info--coords {
  @apply col-span-2 sm:col-span-2;
}

.ticket-detail-info--maps-btn {
  @apply flex items-end;
}

.ticket-detail-info__label {
  @apply block text-xs font-medium text-gray-500 leading-tight mb-0.5;
}

.ticket-detail-info__value {
  @apply text-base text-gray-900 leading-snug;
}

.ticket-detail-tel {
  @apply font-bold text-base;
  color: var(--mw-primary-dark, #367fa9);
}

.ticket-detail-link {
  @apply underline text-base font-medium;
  color: var(--mw-primary-dark, #367fa9);
}

.ticket-detail-input {
  @apply w-full rounded-md border border-gray-200 bg-white px-2.5 py-2 text-sm outline-none;
}

.ticket-detail-input:focus {
  border-color: var(--mw-primary, #3c8dbc);
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--mw-primary, #3c8dbc) 18%, transparent);
}

.ticket-detail-edit-grid {
  @apply grid grid-cols-2 md:grid-cols-3 gap-2;
}

.ticket-detail-desc {
  @apply text-base text-gray-700 whitespace-pre-wrap leading-relaxed;
}

.ticket-detail-meta {
  @apply text-sm text-gray-500 mt-1.5;
}

.ticket-detail-resolution {
  @apply border-t border-gray-100 mt-2.5 pt-2.5 text-base;
}

.ticket-detail-timeline {
  @apply space-y-2;
}

.ticket-detail-timeline--scroll {
  max-height: 10rem;
  overflow-y: auto;
}

.ticket-detail-timeline__item {
  @apply border-l-2 pl-2 py-0.5;
  border-color: color-mix(in srgb, var(--mw-primary, #3c8dbc) 35%, transparent);
}

.ticket-detail-timeline__head {
  @apply flex justify-between text-xs text-gray-500;
}

.ticket-detail-timeline__msg {
  @apply text-sm mt-0.5 text-gray-800 leading-snug;
}

.ticket-detail-timeline__state {
  @apply text-xs mt-0.5 font-medium;
  color: var(--mw-primary-dark, #367fa9);
}

.tk-modal-backdrop {
  @apply fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-[1px];
}

.tk-modal {
  @apply w-full max-w-md bg-white rounded-xl border border-gray-200 shadow-xl p-5 space-y-3;
}

.tk-modal__title {
  @apply text-base font-semibold text-gray-800;
}

.tk-modal__sub {
  @apply text-xs text-gray-500;
}

.tk-modal__label {
  @apply block text-xs font-medium text-gray-600 mb-1;
}

.tk-modal__input {
  @apply w-full rounded-lg border border-gray-200 bg-gray-50/50 px-3 py-2 text-sm outline-none resize-none w-full;
}

.tk-modal__actions {
  @apply flex gap-2 pt-1;
}
</style>
