<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import ventasApi from '@/services/ventas'
import salesGoalsApi from '@/services/salesGoals'
import salesRiskApi from '@/services/salesRisk'
import { riskClientsTotal } from '@/utils/salesRiskDisplay'
import { useAuthStore } from '@/store/auth'
import { ventasEstadoBadgeClass, ventasEstadoLabel } from '@/utils/ventasDisplay'
import { formatDateLima, formatDateTimeLima } from '@/utils/dateFormat'

const auth = useAuthStore()
const loading = ref(true)
const recentLoading = ref(true)
const error = ref('')
const stats = ref({
  registrados_mes: 0,
  pendiente_validacion: 0,
  observados: 0,
  convertidos: 0,
  rechazados: 0,
  instalados: 0,
})
const recentItems = ref([])
const goalProgress = ref(null)
const goalLoading = ref(false)
const riskTotal = ref(0)
const riskLoading = ref(false)

const firstName = computed(() => auth.user?.name?.split(' ')[0] ?? 'vendedora')

const hasGoalConfig = computed(() => goalProgress.value?.configurado === true)

const goalPeriodLabel = computed(() => {
  const g = goalProgress.value
  if (!g?.fecha_inicio_periodo || !g?.fecha_fin_periodo) return ''
  return `${formatDateLima(g.fecha_inicio_periodo)} — ${formatDateLima(g.fecha_fin_periodo)}`
})

const goalMinimaPct = computed(() => goalProgress.value?.progreso_minima_pct ?? 0)

const goalBonoPct = computed(() => goalProgress.value?.progreso_bono_pct ?? 0)

const kpiCards = [
  {
    key: 'registrados_mes',
    label: 'Registrados este mes',
    hint: 'Prospectos captados',
    tone: 'registrados',
    icon: 'capture',
  },
  {
    key: 'pendiente_validacion',
    label: 'Pendientes',
    hint: 'Esperando validación',
    tone: 'pendiente',
    icon: 'clock',
  },
  {
    key: 'observados',
    label: 'Observados',
    hint: 'Requieren corrección',
    tone: 'observado',
    icon: 'alert',
  },
  {
    key: 'rechazados',
    label: 'Rechazados',
    hint: 'No aprobados',
    tone: 'rechazado',
    icon: 'reject',
  },
  {
    key: 'convertidos',
    label: 'Finalizados',
    hint: 'Ya pasaron a cliente',
    tone: 'finalizado',
    icon: 'check',
  },
  {
    key: 'instalados',
    label: 'Instalados',
    hint: 'En instalación o activos',
    tone: 'instalado',
    icon: 'signal',
  },
]

async function loadStats() {
  const { data } = await ventasApi.resumen()
  stats.value = { ...stats.value, ...(data.data ?? {}) }
}

async function loadRecent() {
  recentLoading.value = true
  try {
    const { data } = await ventasApi.list()
    recentItems.value = (data.data ?? []).slice(0, 5)
  } catch {
    recentItems.value = []
  } finally {
    recentLoading.value = false
  }
}

async function loadGoalProgress() {
  if (!auth.isVendedora) return
  goalLoading.value = true
  try {
    const { data } = await salesGoalsApi.getProgress()
    goalProgress.value = data.data ?? null
  } catch {
    goalProgress.value = null
  } finally {
    goalLoading.value = false
  }
}

async function loadRiskTotal() {
  if (!auth.isVendedora) return
  riskLoading.value = true
  try {
    const { data } = await salesRiskApi.list()
    riskTotal.value = riskClientsTotal(data.data)
  } catch {
    riskTotal.value = 0
  } finally {
    riskLoading.value = false
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    await Promise.all([loadStats(), loadRecent(), loadGoalProgress(), loadRiskTotal()])
  } catch {
    error.value = 'No se pudo cargar el resumen de ventas.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content ventas-module" data-module="ventas ventas-dash">
    <header class="ventas-dash__header">
      <div class="ventas-dash__header-text">
        <p class="ventas-dash__eyebrow">Ventas</p>
        <h1 class="ventas-dash__title">Dashboard ventas</h1>
        <p class="ventas-dash__subtitle">Resumen de tu gestión comercial</p>
      </div>
      <p class="ventas-dash__greeting">Hola, {{ firstName }}</p>
    </header>

    <p v-if="error" class="alert-error">{{ error }}</p>

    <div v-if="loading" class="ventas-op-loading">Cargando dashboard...</div>

    <template v-else>
      <section class="ventas-dash-hero" aria-labelledby="ventas-hero-title">
        <div class="ventas-dash-hero__badge">Este mes</div>
        <h2 id="ventas-hero-title" class="ventas-dash-hero__title">Tu avance comercial del mes</h2>
        <p class="ventas-dash-hero__text">
          Sigue registrando prospectos para aumentar tus ventas.
        </p>
        <div class="ventas-dash-hero__metrics">
          <div class="ventas-dash-hero__metric ventas-dash-hero__metric--blue">
            <span class="ventas-dash-hero__metric-value">{{ stats.registrados_mes ?? 0 }}</span>
            <span class="ventas-dash-hero__metric-label">Registrados</span>
          </div>
          <div class="ventas-dash-hero__metric ventas-dash-hero__metric--green">
            <span class="ventas-dash-hero__metric-value">{{ stats.convertidos ?? 0 }}</span>
            <span class="ventas-dash-hero__metric-label">Finalizados</span>
          </div>
          <div class="ventas-dash-hero__metric ventas-dash-hero__metric--amber">
            <span class="ventas-dash-hero__metric-value">{{ stats.pendiente_validacion ?? 0 }}</span>
            <span class="ventas-dash-hero__metric-label">Pendientes</span>
          </div>
        </div>
      </section>

      <section
        v-if="auth.isVendedora"
        class="ventas-dash-goal"
        aria-labelledby="ventas-goal-title"
      >
        <div v-if="goalLoading" class="ventas-op-loading">Cargando avance de meta...</div>

        <template v-else-if="hasGoalConfig">
          <div class="ventas-dash-goal__head">
            <div>
              <h2 id="ventas-goal-title" class="ventas-dash-goal__title">Avance de meta</h2>
              <p class="ventas-dash-goal__subtitle">
                Periodo {{ goalPeriodLabel }}
                <span v-if="goalProgress.usa_mes_actual" class="text-gray-400">(mes en curso)</span>
              </p>
            </div>
            <div class="ventas-dash-goal__pago">
              <span class="ventas-dash-goal__pago-label">Pago estimado</span>
              <span
                class="ventas-dash-goal__pago-value"
                :class="{ 'ventas-dash-goal__pago-value--muted': goalProgress.nivel_meta === 'ninguno' }"
              >
                {{ goalProgress.pago_estimado_label }}
              </span>
            </div>
          </div>

          <div class="ventas-dash-goal__metrics">
            <div class="ventas-dash-goal__metric">
              <span class="ventas-dash-goal__metric-value">{{ goalProgress.finalizados_periodo }}</span>
              <span class="ventas-dash-goal__metric-label">Finalizados del periodo</span>
            </div>
            <div class="ventas-dash-goal__metric">
              <span class="ventas-dash-goal__metric-value">
                {{ goalProgress.finalizados_periodo }} / {{ goalProgress.meta_minima_clientes }}
              </span>
              <span class="ventas-dash-goal__metric-label">Meta mínima</span>
            </div>
            <div class="ventas-dash-goal__metric">
              <span class="ventas-dash-goal__metric-value">
                {{ goalProgress.finalizados_periodo }} / {{ goalProgress.meta_bono_clientes }}
              </span>
              <span class="ventas-dash-goal__metric-label">Meta bono</span>
            </div>
          </div>

          <div class="ventas-dash-goal__progress-wrap">
            <div class="ventas-dash-goal__progress-head">
              <span>Progreso hacia meta mínima</span>
              <span>{{ goalMinimaPct }}%</span>
            </div>
            <div
              class="ventas-dash-goal__progress-track"
              role="progressbar"
              :aria-valuenow="goalMinimaPct"
              aria-valuemin="0"
              aria-valuemax="100"
            >
              <div
                class="ventas-dash-goal__progress-bar ventas-dash-goal__progress-bar--minima"
                :style="{ width: `${goalMinimaPct}%` }"
              />
            </div>
          </div>

          <div class="ventas-dash-goal__progress-wrap">
            <div class="ventas-dash-goal__progress-head">
              <span>Progreso hacia meta bono</span>
              <span>{{ goalBonoPct }}%</span>
            </div>
            <div
              class="ventas-dash-goal__progress-track"
              role="progressbar"
              :aria-valuenow="goalBonoPct"
              aria-valuemin="0"
              aria-valuemax="100"
            >
              <div
                class="ventas-dash-goal__progress-bar"
                :style="{ width: `${goalBonoPct}%` }"
              />
            </div>
          </div>
        </template>

        <div v-else class="ventas-dash-goal__empty">
          <h2 id="ventas-goal-title" class="ventas-dash-goal__title">Avance de meta</h2>
          <p class="ventas-dash-goal__empty-text">No hay metas configuradas para este periodo.</p>
        </div>
      </section>

      <section
        v-if="auth.isVendedora"
        class="ventas-dash-risk"
        aria-labelledby="ventas-risk-title"
      >
        <RouterLink to="/ventas/en-riesgo" class="ventas-dash-risk-card">
          <div class="ventas-dash-risk-card__icon" aria-hidden="true">
            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 5c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
            </svg>
          </div>
          <div class="ventas-dash-risk-card__body">
            <h2 id="ventas-risk-title" class="ventas-dash-risk-card__label">En riesgo</h2>
            <p class="ventas-dash-risk-card__value">
              {{ riskLoading ? '…' : riskTotal }}
            </p>
          </div>
        </RouterLink>
      </section>

      <section class="ventas-dash-kpi" aria-labelledby="ventas-kpi-title">
        <h2 id="ventas-kpi-title" class="ventas-dash-kpi__title">Métricas comerciales</h2>
        <div class="ventas-dash-kpi__grid">
          <article
            v-for="card in kpiCards"
            :key="card.key"
            :class="['ventas-dash-kpi-card', `ventas-dash-kpi-card--${card.tone}`]"
          >
            <div class="ventas-dash-kpi-card__icon" aria-hidden="true">
              <svg v-if="card.icon === 'capture'" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
              </svg>
              <svg v-else-if="card.icon === 'clock'" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <svg v-else-if="card.icon === 'alert'" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <svg v-else-if="card.icon === 'reject'" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <svg v-else-if="card.icon === 'check'" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <svg v-else fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01M4.222 12.404a9.5 9.5 0 0115.556 0M2 8.404a14.5 14.5 0 0120 0" />
              </svg>
            </div>
            <div class="ventas-dash-kpi-card__body">
              <p class="ventas-dash-kpi-card__label">{{ card.label }}</p>
              <p class="ventas-dash-kpi-card__value">{{ stats[card.key] ?? 0 }}</p>
              <p class="ventas-dash-kpi-card__hint">{{ card.hint }}</p>
            </div>
          </article>
        </div>
      </section>

      <section class="ventas-dash-recent section-card" aria-labelledby="ventas-recent-title">
        <div class="card-header-go ventas-dash-recent__head">
          <div>
            <h2 id="ventas-recent-title" class="card-header-go__title">Actividad reciente</h2>
            <p class="ventas-dash-recent__subtitle">Últimos prospectos que registraste</p>
          </div>
          <RouterLink to="/ventas/mis-prospectos" class="ventas-dash-recent__link">
            Ver mis ventas
          </RouterLink>
        </div>

        <div class="ventas-dash-recent__body">
          <div v-if="recentLoading" class="ventas-op-loading">Cargando actividad...</div>

          <p v-else-if="recentItems.length === 0" class="ventas-dash-recent__empty">
            Aún no tienes prospectos registrados. Comienza captando tu primer prospecto.
          </p>

          <div v-else class="ventas-dash-recent__table-wrap">
            <table class="ventas-dash-recent__table">
              <thead>
                <tr>
                  <th>Nombre</th>
                  <th>DNI</th>
                  <th>Estado</th>
                  <th>Fecha</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in recentItems" :key="row.id">
                  <td class="ventas-dash-recent__name">{{ row.nombre_completo }}</td>
                  <td class="ventas-dash-recent__dni">{{ row.dni }}</td>
                  <td>
                    <span :class="ventasEstadoBadgeClass(row.estado)">
                      {{ ventasEstadoLabel(row) }}
                    </span>
                  </td>
                  <td class="ventas-dash-recent__date">{{ formatDateTimeLima(row.created_at) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>
