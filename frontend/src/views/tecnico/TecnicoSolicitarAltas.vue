<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import TecnicoAltaCard from '@/components/tecnico/TecnicoAltaCard.vue'
import tecnicoApi from '@/services/tecnico'
import {
  MOTIVO_ATENCION_OPCIONES,
  buildMotivoAtencion,
} from '@/utils/tecnicoAltaCard'
import { useGoToast } from '@/composables/useGoToast'
import { navigateToInstalacionFase } from '@/composables/useTecnicoNavigation'

const goToast = useGoToast()
const router = useRouter()

const activeTab = ref('disponibles')
const loading = ref(true)
const claiming = ref(false)
const error = ref('')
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
const motivoSeleccionado = ref('')
const notaOpcional = ref('')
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

function rowTitleLocal(row) {
  return row.referencia_corta
    || row.zona
    || row.direccion_corta
    || row.nombre_razon_social
    || 'Instalación pendiente'
}

function cardHint(row) {
  if (activeTab.value === 'mis_solicitudes' && row.solicitud_motivo && row.solicitud_estado === 'pending') {
    return row.solicitud_motivo
  }
  if (activeTab.value === 'mis_solicitudes' && row.solicitud_review_note) {
    return row.solicitud_review_note
  }
  return ''
}

function cardHintRejected(row) {
  return Boolean(activeTab.value === 'mis_solicitudes' && row.solicitud_review_note)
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
  motivoSeleccionado.value = ''
  notaOpcional.value = ''
  motivoError.value = ''
  modalOpen.value = true
}

function closeModal() {
  if (claiming.value) return
  modalOpen.value = false
  selectedRow.value = null
  motivoSeleccionado.value = ''
  notaOpcional.value = ''
  motivoError.value = ''
}

function selectMotivo(key) {
  motivoSeleccionado.value = key
  motivoError.value = ''
}

async function confirmSolicitar() {
  if (!selectedRow.value || claiming.value) return
  if (!motivoSeleccionado.value) {
    motivoError.value = 'Elige el motivo por el cual puedes atender esta instalación.'
    return
  }
  const text = buildMotivoAtencion(motivoSeleccionado.value, notaOpcional.value)
  if (text.length < 5) {
    motivoError.value = 'No se pudo armar el motivo. Intenta de nuevo.'
    return
  }
  claiming.value = true
  motivoError.value = ''
  error.value = ''
  try {
    await tecnicoApi.solicitarAlta(selectedRow.value.installation_id, { motivo: text })
    goToast.success('Solicitud enviada. Pendiente de aprobación.')
    modalOpen.value = false
    selectedRow.value = null
    motivoSeleccionado.value = ''
    notaOpcional.value = ''
    motivoError.value = ''
    activeTab.value = 'mis_solicitudes'
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo solicitar la alta.')
  } finally {
    claiming.value = false
  }
}

function onCardAction(row) {
  if (activeTab.value === 'disponibles') {
    openSolicitar(row)
    return
  }
  if (row.puede_instalar) {
    const clientId = row.client_id ?? row.id
    navigateToInstalacionFase(clientId, router)
  }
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
  <div class="page-content tecnico-module tecnico-module--wide" data-module="app">
    <ModuleHeader
      eyebrow="Portal técnico"
      title="Solicitar Altas"
      subtitle="Altas libres — solicítalas y oficina las aprueba antes de asignarlas"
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

    <div class="tecnico-portal-search">
      <input
        v-model="search"
        type="search"
        class="input"
        placeholder="Buscar OT, zona, referencia o plan…"
        @input="onSearchInput"
      />
    </div>

    <div class="section-card tecnico-altas-panel">
      <div class="tecnico-altas-panel__head">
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

      <div v-else class="tecnico-alta-cards">
        <TecnicoAltaCard
          v-for="row in rows"
          :key="row.installation_id"
          :row="row"
          :variant="activeTab === 'disponibles' ? 'disponible' : 'asignada'"
          :estado-fallback="activeTab === 'disponibles' ? 'Disponible' : 'Asignada'"
          :hint="cardHint(row)"
          :hint-rejected="cardHintRejected(row)"
          :action-label="activeTab === 'disponibles' ? 'Solicitar' : (row.puede_instalar ? 'Ir a instalar' : '')"
          :action-secondary="activeTab !== 'disponibles'"
          :show-action="activeTab === 'disponibles' || row.puede_instalar"
          @action="onCardAction"
        />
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
            Indica el motivo por el cual puedes atender esta instalación. Oficina revisará tu solicitud.
          </p>
          <p v-if="selectedRow" class="text-xs text-gray-500 mb-3 bg-slate-50 rounded-lg px-3 py-2">
            <span class="font-medium">
              <InstallationCodeBadge :codigo="selectedRow.codigo" :ot-code="selectedRow.ot_code" />
            </span>
            <span v-if="rowTitleLocal(selectedRow)"> — {{ rowTitleLocal(selectedRow) }}</span>
          </p>

          <label class="block text-xs font-medium text-gray-700 mb-1.5">Motivo por el cual puedes atenderla *</label>
          <div class="tecnico-disponibilidad-grid mb-3">
            <button
              v-for="opt in MOTIVO_ATENCION_OPCIONES"
              :key="opt.key"
              type="button"
              class="tecnico-disponibilidad-btn"
              :class="{ 'tecnico-disponibilidad-btn--active': motivoSeleccionado === opt.key }"
              @click="selectMotivo(opt.key)"
            >
              <span class="tecnico-disponibilidad-btn__label">{{ opt.label }}</span>
              <span class="tecnico-disponibilidad-btn__hint">{{ opt.hint }}</span>
            </button>
          </div>

          <label class="block text-xs font-medium text-gray-700 mb-1">Nota opcional</label>
          <input
            v-model="notaOpcional"
            type="text"
            class="input !py-1.5 !text-sm w-full"
            placeholder="Ej.: Detalle adicional para oficina…"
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

<style scoped>
.tecnico-altas-panel {
  padding: 0.625rem;
}

.tecnico-altas-panel__head {
  margin-bottom: 0.5rem;
  padding-bottom: 0.5rem;
  border-bottom: 1px solid var(--go-border, #e5e7eb);
}
</style>
