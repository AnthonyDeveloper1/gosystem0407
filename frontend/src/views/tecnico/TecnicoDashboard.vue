<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import tecnicoApi from '@/services/tecnico'
import InstallationStatusBadge from '@/components/instalaciones/InstallationStatusBadge.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import { useAuthStore } from '@/store/auth'
import { formatDateLima, LIMA_TIMEZONE } from '@/utils/dateFormat'
import { displayInstallationEstado } from '@/lib/installationBuckets'
import { navigateToInstalacionFase } from '@/composables/useTecnicoNavigation'

const auth = useAuthStore()
const router = useRouter()
const loading = ref(true)
const error = ref('')

const inst = ref({
  asignadas_hoy: 0,
  pendientes: 0,
  en_camino: 0,
  en_proceso: 0,
  observadas: 0,
  finalizadas_dia: 0,
})
const altas = ref({ disponibles: 0, asignadas_a_mi: 0 })
const tickets = ref({ activos: 0, disponibles: 0, resueltos_mes: 0 })
const proximasInst = ref([])
const ticketsActivos = ref([])

const firstName = computed(() => {
  const name = auth.user?.name?.trim()
  if (!name) return 'Técnico'
  const n = name.split(' ')[0]
  return n.charAt(0).toUpperCase() + n.slice(1)
})

const greeting = computed(() => {
  const hour = Number(
    new Intl.DateTimeFormat('en-US', {
      hour: 'numeric',
      hour12: false,
      timeZone: LIMA_TIMEZONE,
    }).format(new Date()),
  )
  if (hour >= 5 && hour < 12) return `Buenos días, ${firstName.value}`
  if (hour >= 12 && hour < 19) return `Buenas tardes, ${firstName.value}`
  return `Buenas noches, ${firstName.value}`
})

const fechaHoy = computed(() =>
  new Intl.DateTimeFormat('es-PE', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
    timeZone: LIMA_TIMEZONE,
  }).format(new Date()),
)

const enCurso = computed(() => (inst.value.en_camino ?? 0) + (inst.value.en_proceso ?? 0))

const instHighlights = computed(() => [
  { label: 'Hoy', value: inst.value.asignadas_hoy ?? 0, tone: 'blue' },
  { label: 'En curso', value: enCurso.value, tone: 'indigo' },
  { label: 'Listas hoy', value: inst.value.finalizadas_dia ?? 0, tone: 'green' },
])

const instChips = computed(() => [
  { label: 'Pendientes', value: inst.value.pendientes ?? 0 },
  { label: 'En camino', value: inst.value.en_camino ?? 0 },
  { label: 'En proceso', value: inst.value.en_proceso ?? 0 },
  { label: 'Observadas', value: inst.value.observadas ?? 0 },
])

const ticketHighlights = computed(() => [
  { label: 'Activos', value: tickets.value.activos ?? 0, tone: 'violet' },
  { label: 'Libres', value: tickets.value.disponibles ?? 0, tone: 'orange' },
  { label: 'Mes', value: tickets.value.resueltos_mes ?? 0, tone: 'green' },
])

function displayEstado(row) {
  return displayInstallationEstado(row)
}

function estadoPriority(row) {
  const order = {
    'En camino': 0,
    'En proceso': 1,
    Observado: 2,
    Programada: 3,
    Pendiente: 4,
  }
  return order[displayEstado(row)] ?? 9
}

function rowCodigo(row) {
  return row.codigo ?? row.installation?.codigo ?? null
}

function rowOt(row) {
  return row.ot_code ?? row.installation?.ot_code ?? null
}

function rowFecha(row) {
  const f = row.installation?.fecha_programada ?? row.installation?.fecha
  return f ? formatDateLima(f) : null
}

async function openInstalacion(clientId) {
  await navigateToInstalacionFase(clientId, router)
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [resumenRes, altasRes, ticketsRes, activosRes, instRes] = await Promise.all([
      tecnicoApi.resumen(),
      tecnicoApi.listAltasDisponibles().catch(() => ({ data: { data: { summary: {} } } })),
      tecnicoApi.ticketsResumen().catch(() => ({ data: { data: {} } })),
      tecnicoApi.ticketsActivos().catch(() => ({ data: { data: { items: [] } } })),
      tecnicoApi.listInstalaciones().catch(() => ({ data: { data: [] } })),
    ])

    inst.value = { ...inst.value, ...(resumenRes.data?.data ?? {}) }
    altas.value = { ...altas.value, ...(altasRes.data?.data?.summary ?? {}) }
    tickets.value = { ...tickets.value, ...(ticketsRes.data?.data ?? {}) }
    ticketsActivos.value = (activosRes.data?.data?.items ?? []).slice(0, 3)

    const clients = instRes.data?.data ?? []
    proximasInst.value = [...clients]
      .filter((r) => !['Finalizado', 'Completada', 'Instalada', 'Rechazada', 'Cancelada'].includes(displayEstado(r)))
      .sort((a, b) => estadoPriority(a) - estadoPriority(b))
      .slice(0, 3)
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el resumen.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content tecnico-module tecnico-dash" data-module="app">
    <header class="tecnico-dash__head">
      <div class="min-w-0">
        <h1 class="tecnico-dash__greeting">{{ greeting }}</h1>
        <p class="tecnico-dash__date">{{ fechaHoy }}</p>
      </div>
      <RouterLink to="/tecnico/perfil" class="tecnico-dash__avatar" :title="auth.user?.name">
        {{ auth.user?.name?.charAt(0)?.toUpperCase() ?? 'T' }}
      </RouterLink>
    </header>

    <p v-if="error" class="alert-error !text-xs !py-2">{{ error }}</p>
    <div v-if="loading" class="tecnico-dash__loading">Cargando…</div>

    <div v-else class="tecnico-dash__grid">
      <!-- Instalaciones -->
      <section class="tecnico-dash__panel tecnico-dash__panel--inst">
        <div class="tecnico-dash__panel-bar" />
        <div class="tecnico-dash__panel-inner">
          <div class="tecnico-dash__panel-top">
            <h2 class="tecnico-dash__panel-title">Instalaciones</h2>
            <RouterLink to="/tecnico/instalaciones" class="tecnico-dash__panel-link">Ver todas</RouterLink>
          </div>

          <div class="tecnico-dash__highlights">
            <div
              v-for="item in instHighlights"
              :key="item.label"
              class="tecnico-dash__highlight"
              :class="`tecnico-dash__highlight--${item.tone}`"
            >
              <span class="tecnico-dash__highlight-val">{{ item.value }}</span>
              <span class="tecnico-dash__highlight-lbl">{{ item.label }}</span>
            </div>
          </div>

          <div class="tecnico-dash__chips">
            <span v-for="chip in instChips" :key="chip.label" class="tecnico-dash__chip">
              {{ chip.label }} <strong>{{ chip.value }}</strong>
            </span>
          </div>

          <div class="tecnico-dash__actions">
            <RouterLink to="/tecnico/solicitar-altas" class="tecnico-dash__btn tecnico-dash__btn--altas">
              Solicitar altas
              <span v-if="altas.disponibles" class="tecnico-dash__btn-badge">{{ altas.disponibles }}</span>
            </RouterLink>
            <RouterLink to="/tecnico/instalaciones" class="tecnico-dash__btn tecnico-dash__btn--ghost">
              Mis {{ altas.asignadas_a_mi ?? 0 }} asignadas
            </RouterLink>
          </div>

          <div v-if="proximasInst.length" class="tecnico-dash__list-wrap">
            <p class="tecnico-dash__list-title">Próximas en tu bandeja</p>
            <ul class="tecnico-dash__list">
              <li v-for="row in proximasInst" :key="row.id">
                <button type="button" class="tecnico-dash__list-item" @click="openInstalacion(row.id)">
                  <div class="tecnico-dash__list-main">
                    <InstallationCodeBadge :codigo="rowCodigo(row)" :ot-code="rowOt(row)" />
                    <span class="tecnico-dash__list-name">{{ row.nombre_razon_social }}</span>
                  </div>
                  <div class="tecnico-dash__list-side">
                    <InstallationStatusBadge :label="displayEstado(row)" />
                    <span v-if="rowFecha(row)" class="tecnico-dash__list-date">{{ rowFecha(row) }}</span>
                  </div>
                </button>
              </li>
            </ul>
          </div>
        </div>
      </section>

      <!-- Tickets -->
      <section class="tecnico-dash__panel tecnico-dash__panel--tkt">
        <div class="tecnico-dash__panel-bar" />
        <div class="tecnico-dash__panel-inner">
          <div class="tecnico-dash__panel-top">
            <h2 class="tecnico-dash__panel-title">Tickets</h2>
            <RouterLink to="/tecnico/tickets" class="tecnico-dash__panel-link">Ver bandeja</RouterLink>
          </div>

          <div class="tecnico-dash__highlights">
            <div
              v-for="item in ticketHighlights"
              :key="item.label"
              class="tecnico-dash__highlight"
              :class="`tecnico-dash__highlight--${item.tone}`"
            >
              <span class="tecnico-dash__highlight-val">{{ item.value }}</span>
              <span class="tecnico-dash__highlight-lbl">{{ item.label }}</span>
            </div>
          </div>

          <RouterLink
            v-if="tickets.disponibles"
            to="/tecnico/tickets"
            class="tecnico-dash__alert"
          >
            {{ tickets.disponibles }} ticket{{ tickets.disponibles === 1 ? '' : 's' }} disponible{{ tickets.disponibles === 1 ? '' : 's' }} para tomar
          </RouterLink>

          <div v-if="ticketsActivos.length" class="tecnico-dash__list-wrap">
            <p class="tecnico-dash__list-title">Tus tickets activos</p>
            <ul class="tecnico-dash__list">
              <li v-for="tkt in ticketsActivos" :key="tkt.id">
                <RouterLink :to="`/tecnico/tickets/${tkt.id}`" class="tecnico-dash__list-item">
                  <div class="tecnico-dash__list-main">
                    <span class="tecnico-dash__tkt-num">{{ tkt.numero }}</span>
                    <span class="tecnico-dash__list-name">{{ tkt.cliente }}</span>
                  </div>
                  <div class="tecnico-dash__list-side">
                    <span class="tecnico-dash__tkt-estado">{{ tkt.estado_label }}</span>
                  </div>
                </RouterLink>
              </li>
            </ul>
          </div>

          <p v-else-if="!tickets.disponibles" class="tecnico-dash__empty">
            Sin tickets activos por ahora.
          </p>
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.tecnico-dash {
  max-width: 42rem;
  margin-inline: auto;
}

@media (min-width: 1024px) {
  .tecnico-dash {
    max-width: none;
  }
}

.tecnico-dash__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 1rem;
}

.tecnico-dash__greeting {
  font-size: 1.25rem;
  font-weight: 700;
  color: var(--go-text, #111827);
  line-height: 1.2;
}

.tecnico-dash__date {
  margin-top: 0.125rem;
  font-size: 0.75rem;
  color: #9ca3af;
  text-transform: capitalize;
}

.tecnico-dash__avatar {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 2.25rem;
  height: 2.25rem;
  border-radius: 9999px;
  background: linear-gradient(135deg, #2563eb, #1d4ed8);
  color: #fff;
  font-size: 0.8125rem;
  font-weight: 700;
  flex-shrink: 0;
  box-shadow: 0 2px 8px rgba(37, 99, 235, 0.25);
}

.tecnico-dash__loading {
  text-align: center;
  padding: 2.5rem 0;
  font-size: 0.8125rem;
  color: #9ca3af;
}

.tecnico-dash__grid {
  display: grid;
  gap: 0.75rem;
}

@media (min-width: 1024px) {
  .tecnico-dash__grid {
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
    align-items: start;
  }
}

.tecnico-dash__panel {
  position: relative;
  border-radius: 0.875rem;
  border: 1px solid #e5e7eb;
  background: #fff;
  overflow: hidden;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
}

.tecnico-dash__panel-bar {
  height: 3px;
}

.tecnico-dash__panel--inst .tecnico-dash__panel-bar {
  background: linear-gradient(90deg, #4f46e5, #2563eb, #0ea5e9);
}

.tecnico-dash__panel--tkt .tecnico-dash__panel-bar {
  background: linear-gradient(90deg, #6366f1, #7c3aed, #8b5cf6);
}

.tecnico-dash__panel-inner {
  padding: 0.75rem 0.875rem 0.875rem;
}

.tecnico-dash__panel-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.625rem;
}

.tecnico-dash__panel-title {
  font-size: 0.875rem;
  font-weight: 700;
  color: #111827;
}

.tecnico-dash__panel-link {
  font-size: 0.6875rem;
  font-weight: 600;
  color: var(--go-primary, #2563eb);
}

.tecnico-dash__highlights {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 0.375rem;
  margin-bottom: 0.5rem;
}

.tecnico-dash__highlight {
  text-align: center;
  padding: 0.5rem 0.25rem;
  border-radius: 0.5rem;
  background: #f9fafb;
  border: 1px solid #f3f4f6;
}

.tecnico-dash__highlight-val {
  display: block;
  font-size: 1.125rem;
  font-weight: 800;
  line-height: 1;
  color: #111827;
}

.tecnico-dash__highlight-lbl {
  display: block;
  margin-top: 0.125rem;
  font-size: 0.5625rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: #9ca3af;
}

.tecnico-dash__highlight--blue .tecnico-dash__highlight-val { color: #2563eb; }
.tecnico-dash__highlight--indigo .tecnico-dash__highlight-val { color: #4f46e5; }
.tecnico-dash__highlight--green .tecnico-dash__highlight-val { color: #16a34a; }
.tecnico-dash__highlight--violet .tecnico-dash__highlight-val { color: #7c3aed; }
.tecnico-dash__highlight--orange .tecnico-dash__highlight-val { color: #ea580c; }

.tecnico-dash__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem;
  margin-bottom: 0.625rem;
}

.tecnico-dash__chip {
  font-size: 0.625rem;
  color: #6b7280;
  background: #f3f4f6;
  border-radius: 9999px;
  padding: 0.2rem 0.5rem;
}

.tecnico-dash__chip strong {
  color: #374151;
  font-weight: 700;
}

.tecnico-dash__actions {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.375rem;
  margin-bottom: 0.625rem;
}

.tecnico-dash__btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.375rem;
  padding: 0.5rem 0.625rem;
  border-radius: 0.5rem;
  font-size: 0.75rem;
  font-weight: 600;
  text-align: center;
  transition: opacity 0.15s ease;
}

.tecnico-dash__btn--altas {
  background: #eef2ff;
  color: #4338ca;
  border: 1px solid #c7d2fe;
}

.tecnico-dash__btn--ghost {
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
}

.tecnico-dash__btn-badge {
  min-width: 1.125rem;
  height: 1.125rem;
  padding: 0 0.3rem;
  border-radius: 9999px;
  background: #f97316;
  color: #fff;
  font-size: 0.625rem;
  font-weight: 700;
  line-height: 1.125rem;
}

.tecnico-dash__alert {
  display: block;
  margin-bottom: 0.5rem;
  padding: 0.45rem 0.625rem;
  border-radius: 0.5rem;
  background: #fff7ed;
  border: 1px solid #fed7aa;
  font-size: 0.6875rem;
  font-weight: 600;
  color: #c2410c;
  text-align: center;
}

.tecnico-dash__list-wrap {
  border-top: 1px solid #f3f4f6;
  padding-top: 0.5rem;
}

.tecnico-dash__list-title {
  font-size: 0.625rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #9ca3af;
  margin-bottom: 0.375rem;
}

.tecnico-dash__list {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.tecnico-dash__list-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  width: 100%;
  padding: 0.45rem 0.5rem;
  border-radius: 0.5rem;
  background: #fafafa;
  border: 1px solid transparent;
  transition: background 0.12s ease, border-color 0.12s ease;
  text-align: left;
  cursor: pointer;
}

.tecnico-dash__list-item:hover {
  background: #f3f4f6;
  border-color: #e5e7eb;
}

.tecnico-dash__list-main {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  min-width: 0;
  flex: 1;
}

.tecnico-dash__list-name {
  font-size: 0.75rem;
  font-weight: 600;
  color: #111827;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.tecnico-dash__list-side {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 0.125rem;
  flex-shrink: 0;
}

.tecnico-dash__list-date {
  font-size: 0.5625rem;
  color: #9ca3af;
  font-family: ui-monospace, monospace;
}

.tecnico-dash__tkt-num {
  font-family: ui-monospace, monospace;
  font-size: 0.6875rem;
  font-weight: 700;
  color: #6b7280;
  flex-shrink: 0;
}

.tecnico-dash__tkt-estado {
  font-size: 0.5625rem;
  font-weight: 600;
  color: #7c3aed;
  background: #f5f3ff;
  padding: 0.1rem 0.35rem;
  border-radius: 9999px;
}

.tecnico-dash__empty {
  font-size: 0.75rem;
  color: #9ca3af;
  text-align: center;
  padding: 0.75rem 0;
}

.tecnico-dash__list-main :deep(.installation-ot-badge),
.tecnico-dash__list-main :deep(.font-mono) {
  font-size: 0.625rem;
  padding: 0.05rem 0.35rem;
}
</style>
