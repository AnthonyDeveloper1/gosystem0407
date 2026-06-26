<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import tecnicoApi from '@/services/tecnico'
import clientsApi from '@/services/clients'
import { useAuthStore } from '@/store/auth'
import InstallationStatusBadge from '@/components/instalaciones/InstallationStatusBadge.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import { formatDateLima } from '@/utils/dateFormat'

const auth = useAuthStore()
const loading = ref(true)
const recentLoading = ref(true)
const error = ref('')
const stats = ref({
  asignadas_hoy: 0,
  pendientes: 0,
  en_camino: 0,
  en_proceso: 0,
  observadas: 0,
  finalizadas_dia: 0,
})
const altasSummary = ref({
  disponibles: 0,
  asignadas_a_mi: 0,
  en_proceso: 0,
})
const ticketSummary = ref({ activos: 0, disponibles: 0 })
const profileStats = ref(null)
const recentItems = ref([])

const firstName = computed(() => auth.user?.name?.split(' ')[0] ?? 'técnico')
const initials = computed(() => auth.user?.name?.charAt(0)?.toUpperCase() ?? 'T')

const kpiCards = [
  { key: 'asignadas_hoy', label: 'Asignadas hoy', hint: 'Programadas para hoy', tone: 'sky' },
  { key: 'pendientes', label: 'Pendientes', hint: 'Por iniciar', tone: 'amber' },
  { key: 'en_camino', label: 'En camino', hint: 'Cliente notificado', tone: 'blue' },
  { key: 'en_proceso', label: 'En proceso', hint: 'Levantamiento activo', tone: 'indigo' },
  { key: 'observadas', label: 'Observadas', hint: 'Requieren atención', tone: 'orange' },
  { key: 'finalizadas_dia', label: 'Finalizadas hoy', hint: 'Completadas hoy', tone: 'green' },
]

const quickActions = [
  {
    to: '/tecnico/solicitar-altas',
    title: 'Solicitar Altas',
    desc: 'Ver altas libres y tomarlas a tu cargo',
    countKey: 'disponibles',
    countSource: 'altas',
    border: 'border-orange-500',
    countClass: 'text-orange-600',
  },
  {
    to: '/tecnico/instalaciones',
    title: 'Mis Instalaciones',
    desc: 'Instalaciones asignadas a ti',
    countKey: 'asignadas_a_mi',
    countSource: 'altas',
    border: 'border-primary',
    countClass: 'text-primary',
  },
  {
    to: '/tecnico/tickets',
    title: 'Tickets',
    desc: 'Soporte técnico en campo',
    countKey: 'activos',
    countSource: 'tickets',
    border: 'border-violet-500',
    countClass: 'text-violet-600',
  },
  {
    to: '/tecnico/perfil',
    title: 'Mi perfil',
    desc: 'Datos, contraseña y actividad',
    countKey: null,
    border: 'border-slate-400',
    countClass: 'text-slate-500',
    staticLabel: 'Cuenta',
  },
]

function displayEstado(row) {
  const inst = row.installation
  const estado = inst?.estado ?? row.estado ?? ''
  const map = {
    pendiente: 'Pendiente',
    programada: 'Programada',
    en_camino: 'En camino',
    en_proceso: 'En proceso',
    observado: 'Observado',
    finalizado: 'Finalizado',
    completado: 'Completada',
    cancelado: 'Cancelada',
  }
  return map[estado] ?? estado ?? '—'
}

function actionCount(action) {
  if (action.staticLabel) return action.staticLabel
  if (action.countSource === 'altas') {
    return altasSummary.value[action.countKey] ?? 0
  }
  if (action.countSource === 'tickets') {
    return ticketSummary.value[action.countKey] ?? 0
  }
  return stats.value[action.countKey] ?? 0
}

async function loadRecent() {
  recentLoading.value = true
  try {
    const { data } = await clientsApi.list()
    recentItems.value = (data.data ?? []).slice(0, 5)
  } catch {
    recentItems.value = []
  } finally {
    recentLoading.value = false
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [resumenRes, altasRes, perfilRes, ticketsRes] = await Promise.all([
      tecnicoApi.resumen(),
      tecnicoApi.listAltasDisponibles().catch(() => ({ data: { data: { summary: {} } } })),
      tecnicoApi.perfil().catch(() => ({ data: { data: null } })),
      tecnicoApi.ticketsResumen().catch(() => ({ data: { data: {} } })),
    ])
    stats.value = { ...stats.value, ...(resumenRes.data.data ?? {}) }
    altasSummary.value = {
      ...altasSummary.value,
      ...(altasRes.data?.data?.summary ?? {}),
    }
    ticketSummary.value = ticketsRes.data?.data ?? ticketSummary.value
    profileStats.value = perfilRes.data?.data ?? null
    await loadRecent()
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
    <header class="tecnico-dash__header">
      <div class="tecnico-dash__header-main">
        <div class="tecnico-dash__avatar">{{ initials }}</div>
        <div>
          <p class="tecnico-dash__eyebrow">Portal técnico · GO Fibra</p>
          <h1 class="tecnico-dash__title">Hola, {{ firstName }}</h1>
          <p class="tecnico-dash__subtitle">
            DNI {{ auth.user?.dni ?? '—' }}
            <span class="text-gray-300 mx-1">·</span>
            {{ profileStats?.stats?.activas ?? 0 }} instalaciones activas
          </p>
        </div>
      </div>
      <RouterLink to="/tecnico/perfil" class="tecnico-dash__profile-btn">
        Mi perfil
      </RouterLink>
    </header>

    <p v-if="error" class="alert-error">{{ error }}</p>

    <div v-if="loading" class="tecnico-loading">Cargando dashboard...</div>

    <template v-else>
      <section class="tecnico-dash-hero" aria-labelledby="tecnico-hero-title">
        <div class="tecnico-dash-hero__badge">Hoy</div>
        <h2 id="tecnico-hero-title" class="tecnico-dash-hero__title">Tu jornada de instalaciones</h2>
        <p class="tecnico-dash-hero__text">
          Solicita altas libres, atiende tus instalaciones asignadas y finaliza levantamientos desde el portal.
        </p>
        <div class="tecnico-dash-hero__metrics">
          <div class="tecnico-dash-hero__metric tecnico-dash-hero__metric--blue">
            <span class="tecnico-dash-hero__metric-value">{{ stats.asignadas_hoy ?? 0 }}</span>
            <span class="tecnico-dash-hero__metric-label">Asignadas hoy</span>
          </div>
          <div class="tecnico-dash-hero__metric tecnico-dash-hero__metric--green">
            <span class="tecnico-dash-hero__metric-value">{{ stats.finalizadas_dia ?? 0 }}</span>
            <span class="tecnico-dash-hero__metric-label">Finalizadas</span>
          </div>
          <div class="tecnico-dash-hero__metric tecnico-dash-hero__metric--amber">
            <span class="tecnico-dash-hero__metric-value">{{ altasSummary.disponibles ?? 0 }}</span>
            <span class="tecnico-dash-hero__metric-label">Altas libres</span>
          </div>
        </div>
      </section>

      <section class="tecnico-dash__actions" aria-label="Accesos rápidos">
        <RouterLink
          v-for="action in quickActions"
          :key="action.to"
          :to="action.to"
          class="tecnico-dash__action-card card-compact border-l-4"
          :class="action.border"
        >
          <div class="flex items-start justify-between gap-2">
            <div>
              <p class="text-sm font-bold text-gray-900">{{ action.title }}</p>
              <p class="text-xs text-gray-500 mt-1">{{ action.desc }}</p>
            </div>
            <span class="text-xl font-bold" :class="action.countClass">
              {{ actionCount(action) }}
            </span>
          </div>
          <p class="text-[11px] text-primary mt-2 font-medium">Abrir →</p>
        </RouterLink>
      </section>

      <section class="tecnico-dash__kpis" aria-label="Indicadores del día">
        <div
          v-for="card in kpiCards"
          :key="card.key"
          class="tecnico-dash__kpi card-compact"
          :class="`tecnico-dash__kpi--${card.tone}`"
        >
          <p class="tecnico-dash__kpi-label">{{ card.label }}</p>
          <p class="tecnico-dash__kpi-value">{{ stats[card.key] ?? 0 }}</p>
          <p class="tecnico-dash__kpi-hint">{{ card.hint }}</p>
        </div>
      </section>

      <section class="tecnico-dash__recent card-compact">
        <div class="tecnico-dash__recent-head">
          <div>
            <h2 class="tecnico-dash__recent-title">Instalaciones recientes</h2>
            <p class="tecnico-dash__recent-sub">Últimas asignadas a tu bandeja</p>
          </div>
          <RouterLink to="/tecnico/instalaciones" class="text-xs font-medium text-primary hover:underline">
            Ver todas →
          </RouterLink>
        </div>

        <div v-if="recentLoading" class="tecnico-loading py-6">Cargando...</div>

        <div v-else-if="!recentItems.length" class="tecnico-dash__recent-empty">
          <p>No tienes instalaciones asignadas todavía.</p>
          <RouterLink to="/tecnico/solicitar-altas" class="btn-primary !text-xs !py-2 !px-4 mt-3 inline-flex">
            Ir a Solicitar Altas
          </RouterLink>
        </div>

        <ul v-else class="tecnico-dash__recent-list">
          <li v-for="row in recentItems" :key="row.id">
            <RouterLink :to="`/tecnico/instalaciones/${row.id}/evidencias`" class="tecnico-dash__recent-item">
              <div class="tecnico-dash__recent-item-main">
                <p class="tecnico-dash__recent-name">{{ row.nombre_razon_social }}</p>
                <p class="tecnico-dash__recent-meta flex flex-wrap items-center gap-1">
                  <InstallationCodeBadge :codigo="row.codigo ?? `#${row.id}`" :ot-code="row.ot_code" />
                  <span v-if="row.plan"> · {{ row.plan }}</span>
                </p>
              </div>
              <div class="tecnico-dash__recent-item-side">
                <InstallationStatusBadge :label="displayEstado(row)" />
                <span class="tecnico-dash__recent-date">
                  {{ row.programada ? formatDateLima(row.programada) : '—' }}
                </span>
              </div>
            </RouterLink>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>

<style scoped>
.tecnico-loading {
  @apply text-center py-10 text-sm text-gray-400;
}

.tecnico-dash__header {
  @apply flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5;
}

.tecnico-dash__header-main {
  @apply flex items-center gap-3;
}

.tecnico-dash__avatar {
  @apply w-12 h-12 rounded-2xl flex items-center justify-center text-lg font-bold text-white shrink-0;
  background: linear-gradient(135deg, #2563eb, #1e40af);
}

.tecnico-dash__eyebrow {
  @apply text-[11px] font-semibold uppercase tracking-wider text-primary mb-0.5;
}

.tecnico-dash__title {
  @apply text-xl sm:text-2xl font-bold text-gray-900 leading-tight;
}

.tecnico-dash__subtitle {
  @apply text-sm text-gray-500 mt-0.5;
}

.tecnico-dash__profile-btn {
  @apply inline-flex items-center justify-center px-4 py-2 rounded-xl text-sm font-semibold
    border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 transition-colors shrink-0;
}

.tecnico-dash-hero {
  @apply relative overflow-hidden rounded-2xl p-5 sm:p-6 mb-4 text-white;
  background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 55%, #3b82f6 100%);
}

.tecnico-dash-hero__badge {
  @apply inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider mb-3;
  background: rgba(255, 255, 255, 0.2);
}

.tecnico-dash-hero__title {
  @apply text-lg sm:text-xl font-bold mb-1;
}

.tecnico-dash-hero__text {
  @apply text-sm text-blue-100 max-w-xl mb-5;
}

.tecnico-dash-hero__metrics {
  @apply grid grid-cols-3 gap-3;
}

.tecnico-dash-hero__metric {
  @apply rounded-xl px-3 py-3 text-center;
  background: rgba(255, 255, 255, 0.12);
  backdrop-filter: blur(4px);
}

.tecnico-dash-hero__metric-value {
  @apply block text-2xl font-bold;
}

.tecnico-dash-hero__metric-label {
  @apply block text-[10px] uppercase tracking-wide text-blue-100 mt-0.5;
}

.tecnico-dash__actions {
  @apply grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 mb-4;
}

.tecnico-dash__action-card {
  @apply border-l-4 hover:shadow-md transition-shadow block;
}

.tecnico-dash__kpis {
  @apply grid grid-cols-2 lg:grid-cols-3 gap-3 mb-4;
}

.tecnico-dash__kpi-label {
  @apply text-xs text-gray-500 mb-1;
}

.tecnico-dash__kpi-value {
  @apply text-2xl font-bold text-gray-900;
}

.tecnico-dash__kpi-hint {
  @apply text-[10px] text-gray-400 mt-1;
}

.tecnico-dash__kpi--sky { @apply border-t-2 border-sky-400; }
.tecnico-dash__kpi--amber { @apply border-t-2 border-amber-400; }
.tecnico-dash__kpi--blue { @apply border-t-2 border-blue-500; }
.tecnico-dash__kpi--indigo { @apply border-t-2 border-indigo-500; }
.tecnico-dash__kpi--orange { @apply border-t-2 border-orange-500; }
.tecnico-dash__kpi--green { @apply border-t-2 border-green-500; }

.tecnico-dash__recent-head {
  @apply flex items-start justify-between gap-3 mb-4;
}

.tecnico-dash__recent-title {
  @apply text-sm font-bold text-gray-900;
}

.tecnico-dash__recent-sub {
  @apply text-xs text-gray-500 mt-0.5;
}

.tecnico-dash__recent-empty {
  @apply text-center py-8 text-sm text-gray-500;
}

.tecnico-dash__recent-list {
  @apply divide-y divide-gray-100;
}

.tecnico-dash__recent-item {
  @apply flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 py-3
    hover:bg-gray-50 -mx-2 px-2 rounded-xl transition-colors;
}

.tecnico-dash__recent-name {
  @apply text-sm font-semibold text-gray-900;
}

.tecnico-dash__recent-meta {
  @apply text-[11px] text-gray-500 mt-0.5;
}

.tecnico-dash__recent-item-side {
  @apply flex items-center gap-3 shrink-0;
}

.tecnico-dash__recent-date {
  @apply text-[11px] text-gray-400 font-mono;
}
</style>
