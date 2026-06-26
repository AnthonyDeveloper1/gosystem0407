<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import tecnicoApi from '@/services/tecnico'
import { formatDateLima } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'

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

function rowEstadoLabel(row) {
  return row.solicitud_estado_label
    ?? row.client_estado_label
    ?? row.estado_label
    ?? (activeTab.value === 'disponibles' ? 'Disponible' : 'Asignada')
}

function rowEstadoBadgeClass(row) {
  const status = row.solicitud_estado
  if (status === 'pending') return 'tecnico-alta-card__badge tecnico-alta-card__badge--pendiente'
  if (status === 'approved') return 'tecnico-alta-card__badge tecnico-alta-card__badge--asignada'
  if (status === 'rejected') return 'tecnico-alta-card__badge tecnico-alta-card__badge--rechazada'
  const label = rowEstadoLabel(row)
  if (label === 'Disponible') return 'tecnico-alta-card__badge tecnico-alta-card__badge--disponible'
  return 'tecnico-alta-card__badge tecnico-alta-card__badge--neutral'
}

function rowTitle(row) {
  return row.referencia_corta
    || row.zona
    || row.direccion_corta
    || row.nombre_razon_social
    || 'Instalación pendiente'
}

function formatTurno(row) {
  return row.turno_label ?? row.turno ?? null
}

function cardRefLine(row) {
  return row.referencia_corta?.trim()
    || row.direccion_corta?.trim()
    || row.zona?.trim()
    || null
}

function cardZonaLine(row) {
  const ref = cardRefLine(row)
  const zona = row.zona?.trim() || ''
  const dir = row.direccion_corta?.trim() || ''
  if (zona && zona !== ref) return zona
  if (dir && dir !== ref) return dir
  return null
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
    goToast.success('Solicitud enviada. Pendiente de aprobación.')
    closeModal()
    activeTab.value = 'mis_solicitudes'
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo solicitar la alta.')
  } finally {
    claiming.value = false
  }
}

function goToInstalacion(row) {
  router.push(`/tecnico/instalaciones/${row.client_id}/evidencias`)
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
  <div class="page-content" data-module="app">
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

    <div class="filters-bar mb-4">
      <input
        v-model="search"
        type="search"
        class="input !py-2"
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
        <article
          v-for="row in rows"
          :key="row.installation_id"
          class="tecnico-alta-card"
          :class="activeTab === 'disponibles' ? 'tecnico-alta-card--disponible' : 'tecnico-alta-card--asignada'"
        >
          <div class="tecnico-alta-card__head">
            <div class="tecnico-alta-card__ot">
              <InstallationCodeBadge :codigo="row.codigo" :ot-code="row.ot_code" />
            </div>
            <span :class="rowEstadoBadgeClass(row)">{{ rowEstadoLabel(row) }}</span>
          </div>

          <p v-if="cardRefLine(row)" class="tecnico-alta-card__ref">{{ cardRefLine(row) }}</p>

          <dl class="tecnico-alta-card__meta">
            <div class="tecnico-alta-card__meta-row">
              <div>
                <dt>Programada</dt>
                <dd class="tecnico-alta-card__date">{{ formatProgramada(row) }}</dd>
              </div>
              <div v-if="formatTurno(row)">
                <dt>Turno</dt>
                <dd>{{ formatTurno(row) }}</dd>
              </div>
            </div>
            <div v-if="row.tecnologia_label || row.tecnologia" class="tecnico-alta-card__meta-wide">
              <dt>Tecnología</dt>
              <dd>{{ row.tecnologia_label ?? row.tecnologia }}</dd>
            </div>
            <div v-if="cardZonaLine(row)" class="tecnico-alta-card__meta-wide">
              <dt>Zona / dirección</dt>
              <dd class="tecnico-alta-card__truncate" :title="cardZonaLine(row)">{{ cardZonaLine(row) }}</dd>
            </div>
          </dl>

          <p
            v-if="activeTab === 'mis_solicitudes' && row.solicitud_motivo && row.solicitud_estado === 'pending'"
            class="tecnico-alta-card__hint"
          >
            {{ row.solicitud_motivo }}
          </p>
          <p
            v-if="activeTab === 'mis_solicitudes' && row.solicitud_review_note"
            class="tecnico-alta-card__hint tecnico-alta-card__hint--rejected"
          >
            {{ row.solicitud_review_note }}
          </p>

          <div class="tecnico-alta-card__foot">
            <button
              v-if="activeTab === 'disponibles'"
              type="button"
              class="tecnico-alta-card__action-btn"
              @click="openSolicitar(row)"
            >
              Solicitar
            </button>
            <button
              v-else-if="row.puede_instalar"
              type="button"
              class="tecnico-alta-card__action-btn tecnico-alta-card__action-btn--secondary"
              @click="goToInstalacion(row)"
            >
              Ir a instalar
            </button>
          </div>
        </article>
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
            Indica brevemente por qué deseas tomar esta alta. Oficina revisará tu solicitud antes de asignarla.
          </p>
          <p v-if="selectedRow" class="text-xs text-gray-500 mb-3 bg-slate-50 rounded-lg px-3 py-2">
            <span class="font-medium"><InstallationCodeBadge :codigo="selectedRow.codigo" :ot-code="selectedRow.ot_code" /></span>
            <span v-if="rowTitle(selectedRow)"> — {{ rowTitle(selectedRow) }}</span>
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

<style scoped>
.tecnico-altas-panel {
  padding: 0.625rem;
}

.tecnico-altas-panel__head {
  margin-bottom: 0.5rem;
  padding-bottom: 0.5rem;
  border-bottom: 1px solid var(--go-border, #e5e7eb);
}

/* Dimensiones alineadas con .ventas-seller-card (ventas.css) */
.tecnico-alta-cards {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.tecnico-alta-card {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
  width: 100%;
  padding: 0.625rem 0.625rem 0.5rem 0.75rem;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: var(--go-radius-md, 0.5rem);
  background: var(--go-surface, #fff);
  box-shadow: none;
}

.tecnico-alta-card--disponible {
  border-left: 3px solid #f97316;
  background: linear-gradient(90deg, #fff7ed 0%, var(--go-surface, #fff) 12%);
}

.tecnico-alta-card--asignada {
  border-left: 3px solid var(--go-primary, #2563eb);
}

.tecnico-alta-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.375rem;
}

.tecnico-alta-card__ot {
  flex: 1;
  min-width: 0;
}

.tecnico-alta-card__ot :deep(.installation-ot-badge),
.tecnico-alta-card__ot :deep(.font-mono) {
  font-size: 0.75rem;
  padding: 0.125rem 0.5rem;
  line-height: 1.25;
  font-weight: 600;
}

.tecnico-alta-card__ref {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--go-text, #111827);
  line-height: 1.25;
  display: -webkit-box;
  -webkit-line-clamp: 1;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.tecnico-alta-card__badge {
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  border-radius: 9999px;
  border: 1px solid transparent;
  padding: 0.1rem 0.375rem;
  font-size: 0.625rem;
  font-weight: 600;
  line-height: 1.15;
}

.tecnico-alta-card__badge--disponible {
  color: #b45309;
  background: #fffbeb;
  border-color: #fde68a;
}

.tecnico-alta-card__badge--asignada {
  color: #15803d;
  background: #f0fdf4;
  border-color: #bbf7d0;
}

.tecnico-alta-card__badge--pendiente {
  color: #b45309;
  background: #fffbeb;
  border-color: #fde68a;
}

.tecnico-alta-card__badge--rechazada {
  color: #b91c1c;
  background: #fef2f2;
  border-color: #fecaca;
}

.tecnico-alta-card__badge--neutral {
  color: #4b5563;
  background: #f3f4f6;
  border-color: #e5e7eb;
}

.tecnico-alta-card__meta {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.2rem 0.625rem;
  margin: 0;
}

.tecnico-alta-card__meta-row {
  grid-column: 1 / -1;
  display: grid;
  grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
  gap: 0.2rem 0.625rem;
}

.tecnico-alta-card__meta dt {
  font-size: 0.625rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: var(--go-text-muted, #6b7280);
  line-height: 1.1;
}

.tecnico-alta-card__meta dd {
  margin: 0;
  font-size: 0.75rem;
  color: var(--go-text, #111827);
  line-height: 1.25;
  word-break: break-word;
}

.tecnico-alta-card__meta-wide {
  grid-column: 1 / -1;
}

.tecnico-alta-card__date {
  font-size: 0.6875rem;
  color: var(--go-text-muted, #6b7280);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.tecnico-alta-card__truncate {
  display: -webkit-box;
  -webkit-line-clamp: 1;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.tecnico-alta-card__hint {
  margin: 0;
  padding: 0.35rem 0.5rem;
  border-radius: var(--go-radius-sm, 0.375rem);
  background: #fff7ed;
  border: 1px solid #fed7aa;
  font-size: 0.6875rem;
  line-height: 1.3;
  color: #9a3412;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.tecnico-alta-card__hint--rejected {
  background: #fef2f2;
  border-color: #fecaca;
  color: #991b1b;
}

.tecnico-alta-card__foot {
  display: flex;
  justify-content: flex-end;
  padding-top: 0;
  margin-top: 0.125rem;
}

.tecnico-alta-card__action-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 1.625rem;
  padding: 0.2rem 0.625rem;
  border: none;
  border-radius: var(--go-radius-sm, 0.375rem);
  background: var(--go-primary, #2563eb);
  color: #fff;
  font-size: 0.6875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.18s ease, transform 0.12s ease;
}

.tecnico-alta-card__action-btn:hover {
  background: color-mix(in srgb, var(--go-primary, #2563eb) 88%, #000);
}

.tecnico-alta-card__action-btn:active {
  transform: scale(0.98);
}

.tecnico-alta-card__action-btn--secondary {
  background: #fff;
  color: var(--go-primary, #2563eb);
  border: 1px solid color-mix(in srgb, var(--go-primary, #2563eb) 35%, #e5e7eb);
}

.tecnico-alta-card__action-btn--secondary:hover {
  background: #eff6ff;
}

@media (min-width: 640px) {
  .tecnico-alta-cards {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(18rem, 1fr));
    gap: 0.625rem;
  }

  .tecnico-alta-card {
    gap: 0.5rem;
    padding: 0.75rem 0.875rem 0.625rem 1rem;
    border-radius: var(--go-radius-lg, 0.75rem);
    box-shadow: var(--go-shadow-card, 0 1px 2px rgba(16, 36, 62, 0.04));
    height: 100%;
  }

  .tecnico-alta-card--disponible {
    border-left-width: 4px;
  }

  .tecnico-alta-card__ref {
    font-size: 0.875rem;
  }

  .tecnico-alta-card__badge {
    padding: 0.15rem 0.45rem;
    font-size: 0.6875rem;
  }

  .tecnico-alta-card__meta {
    gap: 0.3rem 0.75rem;
  }

  .tecnico-alta-card__meta dd {
    font-size: 0.8125rem;
  }

  .tecnico-alta-card__action-btn {
    min-height: 1.875rem;
    padding: 0.3rem 0.75rem;
    font-size: 0.75rem;
  }
}
</style>
