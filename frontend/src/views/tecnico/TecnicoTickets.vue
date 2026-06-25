<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import tecnicoApi from '@/services/tecnico'
import { ticketEstadoBadge, ticketPrioridadBadge } from '@/utils/ticketDisplay'
import { formatDateLima } from '@/utils/dateFormat'

const router = useRouter()
const activeTab = ref('activos')
const loading = ref(true)
const error = ref('')
const search = ref('')
const rows = ref([])
const summary = ref({
  activos: 0,
  disponibles: 0,
  resueltos_mes: 0,
  promedio_horas: null,
})

const tabs = [
  { key: 'activos', label: 'Mis activos' },
  { key: 'disponibles', label: 'Disponibles' },
  { key: 'historial', label: 'Historial' },
]

const kpiCards = computed(() => [
  { key: 'activos', label: 'Activos', tone: 'text-primary border-t-primary' },
  { key: 'disponibles', label: 'Disponibles', tone: 'text-orange-600 border-t-orange-500' },
  { key: 'resueltos_mes', label: 'Resueltos mes', tone: 'text-green-600 border-t-green-500' },
  { key: 'promedio_horas', label: 'Prom. horas', tone: 'text-indigo-600 border-t-indigo-500', suffix: 'h' },
])

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = { search: search.value.trim() || undefined }
    let res
    if (activeTab.value === 'disponibles') {
      res = await tecnicoApi.ticketsDisponibles(params)
    } else if (activeTab.value === 'historial') {
      res = await tecnicoApi.ticketsHistorial(params)
    } else {
      res = await tecnicoApi.ticketsActivos(params)
    }
    const payload = res.data.data ?? {}
    rows.value = payload.items ?? []
    summary.value = { ...summary.value, ...(payload.summary ?? summary.value) }
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar los tickets.'
    rows.value = []
  } finally {
    loading.value = false
  }
}

function kpiValue(key) {
  const v = summary.value[key]
  if (key === 'promedio_horas') return v != null ? v : '—'
  return v ?? 0
}

function openTicket(row) {
  router.push(`/tecnico/tickets/${row.id}`)
}

watch(activeTab, load)
watch(search, () => {
  clearTimeout(load._t)
  load._t = setTimeout(load, 300)
})

onMounted(load)
</script>

<template>
  <div class="page-content tecnico-module" data-module="app">
    <ModuleHeader
      eyebrow="Portal técnico"
      title="Tickets de soporte"
      subtitle="Atiende tickets asignados o toma los disponibles"
    >
      <template #actions>
        <RouterLink to="/tecnico/inicio" class="btn-secondary !text-xs">Dashboard</RouterLink>
      </template>
    </ModuleHeader>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
      <div
        v-for="card in kpiCards"
        :key="card.key"
        class="card-compact border-t-4"
        :class="card.tone"
      >
        <p class="text-[10px] uppercase tracking-wide text-gray-500">{{ card.label }}</p>
        <p class="text-2xl font-bold text-gray-900 mt-1">
          {{ kpiValue(card.key) }}<span v-if="card.suffix && summary[card.key] != null" class="text-sm font-medium text-gray-500">{{ card.suffix }}</span>
        </p>
      </div>
    </div>

    <div class="flex flex-wrap gap-2 mb-4">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        class="px-4 py-2 rounded-xl text-sm font-medium border transition-colors"
        :class="activeTab === tab.key ? 'bg-primary text-white border-primary' : 'bg-white text-gray-600 border-gray-200'"
        @click="activeTab = tab.key"
      >
        {{ tab.label }}
      </button>
    </div>

    <div class="filters-bar mb-4">
      <input v-model="search" type="search" class="input flex-1" placeholder="Buscar cliente, DNI, N° ticket..." />
    </div>

    <p v-if="error" class="alert-error mb-4">{{ error }}</p>

    <div class="card-table">
      <div v-if="loading" class="text-center py-12 text-gray-400 text-sm">Cargando tickets...</div>

      <div v-else-if="!rows.length" class="text-center py-12 text-gray-500 text-sm">
        No hay tickets en esta bandeja.
      </div>

      <div v-else class="divide-y divide-gray-100">
        <button
          v-for="row in rows"
          :key="row.id"
          type="button"
          class="w-full text-left px-4 py-3 hover:bg-gray-50 transition-colors"
          @click="openTicket(row)"
        >
          <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2 mb-1">
                <span class="font-mono text-xs font-bold text-gray-700">{{ row.numero }}</span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-semibold" :class="ticketPrioridadBadge(row.prioridad).class">
                  {{ row.prioridad_label }}
                </span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-semibold" :class="ticketEstadoBadge(row.estado).class">
                  {{ row.estado_label }}
                </span>
                <span v-if="row.campo_fase_label" class="text-[10px] px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-semibold">
                  {{ row.campo_fase_label }}
                </span>
              </div>
              <p class="text-sm font-semibold text-gray-900 truncate">{{ row.cliente }}</p>
              <p class="text-xs text-gray-500 mt-0.5">{{ row.tipo_label }} · {{ row.asunto }}</p>
              <p class="text-[11px] text-gray-400 mt-1">
                {{ row.documento ?? '—' }}
                <span v-if="row.telefono"> · {{ row.telefono }}</span>
                <span v-if="row.fecha_atencion"> · {{ row.fecha_atencion_label ?? formatDateLima(row.fecha_atencion) }}</span>
              </p>
            </div>
            <div class="shrink-0 text-right">
              <span v-if="activeTab === 'disponibles'" class="text-xs font-medium text-orange-600">Tomar →</span>
              <span v-else class="text-xs font-medium text-primary">Ver →</span>
            </div>
          </div>
        </button>
      </div>
    </div>
  </div>
</template>
