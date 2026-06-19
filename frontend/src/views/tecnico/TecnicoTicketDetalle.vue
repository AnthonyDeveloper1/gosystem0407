<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ProspectReadonlyMap from '@/components/ventas/ProspectReadonlyMap.vue'
import WhatsappPhoneLink from '@/components/ui/WhatsappPhoneLink.vue'
import tecnicoApi from '@/services/tecnico'
import { useAuthStore } from '@/store/auth'
import { ticketEstadoBadge, ticketPrioridadBadge } from '@/utils/ticketDisplay'
import { formatDateTimeLima, formatDateLima } from '@/utils/dateFormat'

const auth = useAuthStore()

const route = useRoute()
const router = useRouter()

const ticket = ref(null)
const loading = ref(true)
const error = ref('')
const success = ref('')
const actionLoading = ref(false)
const finalizarOpen = ref(false)
const resolucion = ref('')

const ticketId = computed(() => route.params.id)
const isClosed = computed(() => ['cerrado', 'cancelado'].includes(ticket.value?.estado))
const isMine = computed(() => Number(ticket.value?.assigned_to_id) === Number(auth.user?.id))
const isAvailable = computed(() => !ticket.value?.assigned_to_id && !isClosed.value)
const canEnCamino = computed(() => isMine.value && !isClosed.value && ['asignado', null].includes(ticket.value?.campo_fase))
const canEnSitio = computed(() => isMine.value && !isClosed.value && ticket.value?.campo_fase === 'en_camino')
const canFinalizar = computed(() => isMine.value && !isClosed.value && ['en_sitio', 'en_camino', 'asignado'].includes(ticket.value?.campo_fase))

function mapsUrl() {
  const lat = ticket.value?.latitud
  const lng = ticket.value?.longitud
  if (!lat || !lng) return null
  return `https://www.google.com/maps?q=${lat},${lng}`
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await tecnicoApi.ticketShow(ticketId.value)
    ticket.value = data.data
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el ticket.'
  } finally {
    loading.value = false
  }
}

async function runAction(fn, msg) {
  actionLoading.value = true
  error.value = ''
  success.value = ''
  try {
    const { data } = await fn()
    ticket.value = data.data
    success.value = data.message ?? msg
    finalizarOpen.value = false
    resolucion.value = ''
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo completar la acción.'
  } finally {
    actionLoading.value = false
  }
}

function aceptar() {
  runAction(() => tecnicoApi.ticketAceptar(ticketId.value), 'Ticket aceptado.')
}

function enCamino() {
  if (!confirm('Se registrará que vas en camino. ¿Continuar?')) return
  runAction(() => tecnicoApi.ticketEnCamino(ticketId.value), 'En camino registrado.')
}

function enSitio() {
  runAction(() => tecnicoApi.ticketEnSitio(ticketId.value), 'Llegada registrada.')
}

function finalizar() {
  if (!resolucion.value.trim()) {
    error.value = 'Describe la resolución del ticket.'
    return
  }
  runAction(
    () => tecnicoApi.ticketFinalizar(ticketId.value, { resolucion: resolucion.value.trim() }),
    'Ticket finalizado.',
  )
}

onMounted(load)
</script>

<template>
  <div class="page-content tecnico-module">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <div>
        <button type="button" class="text-xs text-primary font-medium mb-1" @click="router.push('/tecnico/tickets')">
          ← Volver al listado
        </button>
        <h1 class="text-xl font-bold text-gray-900">{{ ticket?.numero ?? 'Ticket' }}</h1>
        <p v-if="ticket" class="text-sm text-gray-500">{{ ticket.asunto }}</p>
      </div>
      <div v-if="ticket" class="flex flex-wrap gap-2">
        <span class="text-[10px] px-2 py-1 rounded-full font-semibold" :class="ticketPrioridadBadge(ticket.prioridad).class">{{ ticket.prioridad_label }}</span>
        <span class="text-[10px] px-2 py-1 rounded-full font-semibold" :class="ticketEstadoBadge(ticket.estado).class">{{ ticket.estado_label }}</span>
        <span v-if="ticket.campo_fase_label" class="text-[10px] px-2 py-1 rounded-full bg-blue-50 text-blue-700 font-semibold">{{ ticket.campo_fase_label }}</span>
      </div>
    </div>

    <p v-if="error" class="alert-error mb-4">{{ error }}</p>
    <p v-if="success" class="alert-success mb-4">{{ success }}</p>

    <div v-if="loading" class="text-center py-12 text-gray-400">Cargando...</div>

    <template v-else-if="ticket">
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 space-y-4">
          <div class="card-compact">
            <h2 class="text-sm font-bold text-gray-900 mb-3">Cliente</h2>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
              <div><dt class="text-gray-500 text-xs">Nombre</dt><dd class="font-medium">{{ ticket.cliente }}</dd></div>
              <div><dt class="text-gray-500 text-xs">Documento</dt><dd class="font-mono">{{ ticket.documento ?? '—' }}</dd></div>
              <div><dt class="text-gray-500 text-xs">Teléfono</dt><dd><WhatsappPhoneLink v-if="ticket.telefono" :phone="ticket.telefono" /></dd></div>
              <div><dt class="text-gray-500 text-xs">Tipo</dt><dd>{{ ticket.tipo_label }}</dd></div>
              <div class="sm:col-span-2"><dt class="text-gray-500 text-xs">Dirección</dt><dd>{{ ticket.direccion ?? '—' }}</dd></div>
              <div><dt class="text-gray-500 text-xs">Programado</dt><dd>{{ ticket.fecha_atencion ? formatDateLima(ticket.fecha_atencion) : '—' }} {{ ticket.hora_atencion ?? '' }}</dd></div>
              <div><dt class="text-gray-500 text-xs">Asignado a</dt><dd>{{ ticket.assigned_to ?? 'Sin asignar' }}</dd></div>
            </dl>
            <p class="text-sm text-gray-700 mt-4 whitespace-pre-wrap">{{ ticket.descripcion || 'Sin descripción.' }}</p>
          </div>

          <div v-if="ticket.latitud && ticket.longitud" class="card-compact">
            <div class="flex items-center justify-between mb-2">
              <h2 class="text-sm font-bold text-gray-900">Ubicación</h2>
              <a v-if="mapsUrl()" :href="mapsUrl()" target="_blank" rel="noopener" class="text-xs text-primary font-medium">Abrir en Maps →</a>
            </div>
            <ProspectReadonlyMap :lat="String(ticket.latitud)" :lng="String(ticket.longitud)" class="h-48 rounded-xl overflow-hidden" />
          </div>

          <div class="card-compact">
            <h2 class="text-sm font-bold text-gray-900 mb-3">Historial</h2>
            <ul class="space-y-3">
              <li v-for="ev in ticket.timeline ?? []" :key="ev.id" class="text-sm border-l-2 border-gray-200 pl-3">
                <p class="font-medium text-gray-800">{{ ev.mensaje }}</p>
                <p class="text-[11px] text-gray-400 mt-0.5">{{ ev.user }} · {{ formatDateTimeLima(ev.created_at) }}</p>
              </li>
            </ul>
          </div>
        </div>

        <aside class="space-y-4">
          <div class="card-compact">
            <h2 class="text-sm font-bold text-gray-900 mb-3">Acciones</h2>
            <div class="space-y-2">
              <button v-if="isAvailable" type="button" class="btn-primary w-full !text-sm" :disabled="actionLoading" @click="aceptar">
                Aceptar ticket
              </button>
              <button v-if="canEnCamino" type="button" class="btn-primary w-full !text-sm" :disabled="actionLoading" @click="enCamino">
                En camino
              </button>
              <button v-if="canEnSitio" type="button" class="btn-secondary w-full !text-sm" :disabled="actionLoading" @click="enSitio">
                Llegué al sitio
              </button>
              <button v-if="canFinalizar" type="button" class="btn-primary w-full !text-sm !bg-green-600 hover:!bg-green-700" :disabled="actionLoading" @click="finalizarOpen = true">
                Finalizar ticket
              </button>
              <p v-if="isClosed" class="text-xs text-gray-500">Ticket cerrado.</p>
            </div>
          </div>

          <div v-if="ticket.resolucion" class="card-compact">
            <h2 class="text-sm font-bold text-gray-900 mb-2">Resolución</h2>
            <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ ticket.resolucion }}</p>
          </div>
        </aside>
      </div>
    </template>

    <Teleport to="body">
      <div v-if="finalizarOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="finalizarOpen = false">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden">
          <div class="px-5 py-4 border-b"><h3 class="font-bold">Finalizar ticket</h3></div>
          <div class="p-5 space-y-3">
            <p class="text-sm text-gray-600">Describe qué se hizo para resolver el problema.</p>
            <textarea v-model="resolucion" rows="4" class="input resize-none" placeholder="Ej: Se reinició ONU, potencia OK, servicio restablecido..." />
          </div>
          <div class="px-5 py-3 border-t flex justify-end gap-2">
            <button type="button" class="btn-secondary !text-xs" @click="finalizarOpen = false">Cancelar</button>
            <button type="button" class="btn-primary !text-xs" :disabled="actionLoading" @click="finalizar">
              {{ actionLoading ? 'Guardando...' : 'Finalizar' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
