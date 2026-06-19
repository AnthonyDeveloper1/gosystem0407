<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import tecnicoApi from '@/services/tecnico'
import { formatDateLima } from '@/utils/dateFormat'

const router = useRouter()

const activeTab = ref('disponibles')
const loading = ref(true)
const claiming = ref(false)
const error = ref('')
const successMsg = ref('')
const search = ref('')
const rows = ref([])
const summary = ref({
  disponibles: 0,
  mis_pendientes: 0,
  asignadas_a_mi: 0,
  en_proceso: 0,
  rechazadas: 0,
})

const modalOpen = ref(false)
const selectedRow = ref(null)
const motivo = ref('')
const motivoError = ref('')

const tabs = [
  { key: 'disponibles', label: 'Disponibles' },
  { key: 'mis_solicitudes', label: 'Mis solicitudes' },
]

const kpiCards = computed(() => [
  { key: 'disponibles', label: 'Disponibles', tone: 'text-orange-600 border-t-orange-500' },
  { key: 'mis_pendientes', label: 'Mis pendientes', tone: 'text-amber-600 border-t-amber-500' },
  { key: 'asignadas_a_mi', label: 'Asignadas a mí', tone: 'text-primary border-t-primary' },
  { key: 'rechazadas', label: 'Rechazadas', tone: 'text-red-600 border-t-red-500' },
])

function formatProgramada(row) {
  if (!row.programada) return '—'
  const date = formatDateLima(row.programada)
  return row.programada_hora ? `${date} ${row.programada_hora}` : date
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = { search: search.value.trim() || undefined }
    const { data } = activeTab.value === 'disponibles'
      ? await tecnicoApi.listAltasDisponibles(params)
      : await tecnicoApi.listMisSolicitudesAltas(params)
    const payload = data.data ?? {}
    rows.value = payload.items ?? []
    summary.value = { ...summary.value, ...(payload.summary ?? {}) }
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar las altas.'
    rows.value = []
  } finally {
    loading.value = false
  }
}

function openSolicitar(row) {
  selectedRow.value = row
  motivo.value = ''
  motivoError.value = ''
  modalOpen.value = true
}

function closeModal() {
  if (claiming.value) return
  modalOpen.value = false
  selectedRow.value = null
  motivo.value = ''
  motivoError.value = ''
}

async function confirmSolicitar() {
  if (!selectedRow.value || claiming.value) return
  const text = motivo.value.trim()
  if (text.length < 5) {
    motivoError.value = 'Indique un motivo de al menos 5 caracteres.'
    return
  }
  claiming.value = true
  motivoError.value = ''
  error.value = ''
  try {
    await tecnicoApi.solicitarAlta(selectedRow.value.installation_id, { motivo: text })
    successMsg.value = 'Alta asignada correctamente. Ya está en Mis Instalaciones.'
    closeModal()
    activeTab.value = 'mis_solicitudes'
    await load()
    setTimeout(() => {
      router.push('/tecnico/instalaciones')
    }, 1500)
  } catch (e) {
    motivoError.value = e.response?.data?.message ?? 'No se pudo solicitar la alta.'
  } finally {
    claiming.value = false
  }
}

function goToInstalacion(row) {
  router.push(`/tecnico/instalaciones/${row.client_id}/atender`)
}

let searchTimer = null
function onSearchInput() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(load, 350)
}

watch(activeTab, () => {
  load()
})

onMounted(load)
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Portal técnico"
      title="Solicitar Altas"
      subtitle="Altas libres — solicítalas y quedan asignadas a tu cuenta de inmediato"
    >
      <template #actions>
        <RouterLink to="/tecnico/instalaciones" class="btn-secondary !text-xs">
          Mis instalaciones
        </RouterLink>
        <button type="button" class="btn-secondary !text-xs" :disabled="loading" @click="load">
          {{ loading ? 'Actualizando…' : 'Actualizar' }}
        </button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error mb-4">{{ error }}</div>
    <div v-if="successMsg" class="alert-success mb-4">{{ successMsg }}</div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
      <div
        v-for="card in kpiCards"
        :key="card.key"
        class="card-compact border-t-4 text-center"
        :class="card.tone.split(' ').slice(1).join(' ')"
      >
        <p class="text-2xl font-bold" :class="card.tone.split(' ')[0]">{{ summary[card.key] ?? 0 }}</p>
        <p class="text-[10px] uppercase tracking-wide text-gray-500 mt-1">{{ card.label }}</p>
      </div>
    </div>

    <div class="flex flex-wrap gap-2 mb-4">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        class="px-3 py-1.5 rounded-lg text-xs font-medium border transition-colors"
        :class="activeTab === tab.key
          ? 'bg-primary text-white border-primary'
          : 'bg-white text-gray-600 border-gray-200 hover:border-gray-300'"
        @click="activeTab = tab.key"
      >
        {{ tab.label }}
        <span
          v-if="tab.key === 'disponibles' && summary.disponibles"
          class="ml-1 inline-flex min-w-[1.1rem] justify-center rounded-full px-1 text-[10px]"
          :class="activeTab === tab.key ? 'bg-white/20' : 'bg-orange-100 text-orange-700'"
        >
          {{ summary.disponibles }}
        </span>
        <span
          v-if="tab.key === 'mis_solicitudes' && summary.asignadas_a_mi"
          class="ml-1 inline-flex min-w-[1.1rem] justify-center rounded-full px-1 text-[10px]"
          :class="activeTab === tab.key ? 'bg-white/20' : 'bg-blue-100 text-blue-700'"
        >
          {{ summary.asignadas_a_mi }}
        </span>
      </button>
    </div>

    <div class="filters-bar mb-4">
      <input
        v-model="search"
        type="search"
        class="input !py-2"
        placeholder="Nombre, DNI, teléfono, N° suscripción…"
        @input="onSearchInput"
      />
    </div>

    <div class="card-table">
      <div class="toolbar-go toolbar-go--in-card">
        <div>
          <h2 class="text-sm font-bold text-slate-800">
            {{ activeTab === 'disponibles' ? 'Altas disponibles' : 'Mis solicitudes / asignadas' }}
          </h2>
          <p class="text-[11px] text-slate-500 mt-0.5">
            {{ activeTab === 'disponibles'
              ? `${rows.length} alta(s) sin técnico asignado`
              : `${rows.length} alta(s) tomadas por ti` }}
          </p>
        </div>
      </div>

      <div v-if="loading" class="text-center py-12 text-gray-400 text-sm">Cargando altas…</div>

      <div v-else-if="!rows.length" class="text-center py-12 text-gray-500 text-sm space-y-3">
        <p>
          {{ activeTab === 'disponibles'
            ? 'No hay altas libres. Pide a oficina que registre pre-altas sin técnico asignado.'
            : 'Aún no has solicitado altas. Ve a la pestaña Disponibles.' }}
        </p>
        <RouterLink
          v-if="activeTab === 'mis_solicitudes'"
          to="/tecnico/solicitar-altas"
          class="btn-primary !text-xs inline-flex"
          @click="activeTab = 'disponibles'"
        >
          Ver disponibles
        </RouterLink>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>#SUS</th>
              <th>Cliente</th>
              <th>Plan</th>
              <th>Tecnología</th>
              <th>Programada</th>
              <th>Estado</th>
              <th v-if="activeTab === 'mis_solicitudes'">Motivo</th>
              <th>Acción</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.installation_id">
              <td class="font-mono text-xs">{{ row.codigo }}</td>
              <td>
                <p class="font-medium text-gray-900">{{ row.nombre_razon_social }}</p>
                <p class="text-[11px] text-gray-500">{{ row.documento }} · {{ row.telefono_1 || '—' }}</p>
              </td>
              <td>{{ row.plan?.nombre ?? '—' }}</td>
              <td>{{ row.tecnologia_label ?? row.tecnologia ?? '—' }}</td>
              <td class="text-xs">{{ formatProgramada(row) }}</td>
              <td>
                <span
                  class="inline-flex rounded-full border px-2 py-0.5 text-[10px] font-medium"
                  :class="activeTab === 'disponibles'
                    ? 'text-amber-700 bg-amber-50 border-amber-100'
                    : 'text-green-700 bg-green-50 border-green-100'"
                >
                  {{ row.solicitud_estado_label ?? row.client_estado_label ?? row.estado_label ?? 'Disponible' }}
                </span>
              </td>
              <td v-if="activeTab === 'mis_solicitudes'" class="text-xs max-w-[12rem] truncate" :title="row.solicitud_motivo">
                {{ row.solicitud_motivo || '—' }}
              </td>
              <td>
                <button
                  v-if="activeTab === 'disponibles'"
                  type="button"
                  class="btn-primary !text-[10px] !px-2.5 !py-1"
                  @click="openSolicitar(row)"
                >
                  Solicitar
                </button>
                <button
                  v-else
                  type="button"
                  class="btn-secondary !text-[10px] !px-2.5 !py-1"
                  @click="goToInstalacion(row)"
                >
                  Ir a instalar
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <Teleport to="body">
      <div
        v-if="modalOpen"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40"
        @click.self="closeModal"
      >
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 w-full max-w-md p-5">
          <h3 class="text-sm font-bold text-gray-900 mb-1">Solicitar alta</h3>
          <p class="text-xs text-gray-600 mb-3">
            Indica brevemente por qué deseas tomar esta alta. Quedará asignada a tu cuenta al confirmar.
          </p>
          <p v-if="selectedRow" class="text-xs text-gray-500 mb-3 bg-slate-50 rounded-lg px-3 py-2">
            <span class="font-medium">{{ selectedRow.codigo }}</span> — {{ selectedRow.nombre_razon_social }}
          </p>
          <label class="block text-xs font-medium text-gray-700 mb-1">Motivo *</label>
          <textarea
            v-model="motivo"
            rows="4"
            class="input !py-2 !text-sm resize-none w-full"
            placeholder="Ejemplo: Estoy cerca de la zona, puedo atenderla ahora…"
          />
          <p v-if="motivoError" class="text-xs text-red-600 mt-2">{{ motivoError }}</p>
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="btn-secondary !text-xs" :disabled="claiming" @click="closeModal">
              Cancelar
            </button>
            <button type="button" class="btn-primary !text-xs" :disabled="claiming" @click="confirmSolicitar">
              {{ claiming ? 'Enviando…' : 'Enviar solicitud' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
