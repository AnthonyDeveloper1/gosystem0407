<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import ticketsApi from '@/services/tickets'
import { ticketEstadoBadge, ticketPrioridadBadge, formatAntiguedad } from '@/utils/ticketDisplay'
import { formatDateTimeLima } from '@/utils/dateFormat'

const props = defineProps({
  clientId: { type: [String, Number], required: true },
})

const router = useRouter()

const items = ref([])
const loading = ref(true)
const error = ref('')

function estadoBadge(estado) {
  return ticketEstadoBadge(estado)
}

function prioridadBadge(prioridad) {
  return ticketPrioridadBadge(prioridad)
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await ticketsApi.forClient(props.clientId)
    items.value = data?.data ?? []
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el historial de tickets.'
    items.value = []
  } finally {
    loading.value = false
  }
}

function goDetalle(row) {
  router.push({ name: 'TicketDetalle', params: { id: row.id } })
}

function goNuevo() {
  router.push({ name: 'TicketNuevo', query: { client_id: String(props.clientId) } })
}

onMounted(load)
</script>

<template>
  <div class="section-card">
    <header class="section-card-header">
      <div class="section-card-header__main">
        <SectionHeaderIcon title="Tickets de soporte" />
        <h3 class="section-card-title">Tickets de soporte</h3>
      </div>
      <button type="button" class="btn-primary !text-xs" @click="goNuevo">Nuevo ticket</button>
    </header>

    <div class="section-card-body">
      <div v-if="error" class="alert-error mb-3">{{ error }}</div>
      <div v-if="loading" class="text-gray-400 py-6 text-center text-sm">Cargando tickets...</div>

      <div v-else-if="!items.length" class="text-center py-8 text-gray-400 text-sm">
        No hay tickets registrados para este cliente.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-xs text-gray-500 border-b">
              <th class="py-2 pr-3">N°</th>
              <th class="py-2 pr-3">Asunto</th>
              <th class="py-2 pr-3">Tipo</th>
              <th class="py-2 pr-3">Prioridad</th>
              <th class="py-2 pr-3">Estado</th>
              <th class="py-2 pr-3">Antigüedad</th>
              <th class="py-2">Creado</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in items"
              :key="row.id"
              class="border-b border-gray-50 hover:bg-slate-50 cursor-pointer"
              @click="goDetalle(row)"
            >
              <td class="py-2 pr-3 font-mono text-xs">{{ row.numero }}</td>
              <td class="py-2 pr-3">{{ row.asunto }}</td>
              <td class="py-2 pr-3">{{ row.tipo_label }}</td>
              <td class="py-2 pr-3">
                <span class="badge" :class="prioridadBadge(row.prioridad).cls">{{ prioridadBadge(row.prioridad).label }}</span>
              </td>
              <td class="py-2 pr-3">
                <span class="badge" :class="estadoBadge(row.estado).cls">{{ estadoBadge(row.estado).label }}</span>
              </td>
              <td class="py-2 pr-3 text-gray-500">{{ formatAntiguedad(row.antiguedad_horas) }}</td>
              <td class="py-2 text-gray-500 text-xs">{{ formatDateTimeLima(row.created_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
