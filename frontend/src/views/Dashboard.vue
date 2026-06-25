<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { ROLE_LABELS } from '@/lib/menu'
import api from '@/services/api'
import ventasApi from '@/services/ventas'

const router = useRouter()
const auth = useAuthStore()

const data = ref(null)
const loading = ref(true)
const ventasResumen = ref(null)

const showVentasAlerts = computed(() =>
  auth.hasRole(['admin', 'supervisor', 'atencion_cliente']),
)

const prospectosPendientesCount = computed(
  () => ventasResumen.value?.pendiente_validacion ?? 0,
)

const resumen = computed(() => data.value?.resumen ?? null)

async function loadVentasResumen() {
  if (!showVentasAlerts.value) {
    ventasResumen.value = null
    return
  }
  try {
    const { data: payload } = await ventasApi.resumen()
    ventasResumen.value = payload.data ?? payload
  } catch {
    ventasResumen.value = null
  }
}

async function loadDashboard() {
  loading.value = true
  try {
    const [res] = await Promise.all([
      api.get('/dashboard'),
      loadVentasResumen(),
    ])
    data.value = res.data
  } catch (e) {
    console.error('Dashboard load error:', e)
    data.value = null
  } finally {
    loading.value = false
  }
}

onMounted(loadDashboard)

const roleLabel = computed(
  () => ROLE_LABELS[auth.userRole] ?? auth.userRole ?? 'Usuario',
)

const actividadHoy = computed(() => {
  const items = resumen.value?.actividad_7_dias ?? []
  const last = items[items.length - 1]
  return {
    clientes: last?.clientes_registrados ?? 0,
    instalaciones: last?.instalaciones_completadas ?? 0,
  }
})

const topCards = computed(() => {
  const r = resumen.value
  if (!r) return []

  const total = r.total_clientes ?? 0
  const activos = r.clientes_activos ?? 0
  const pendientes = r.clientes_pendientes_instalacion ?? 0
  const hoy = actividadHoy.value

  return [
    {
      key: 'clientes',
      tone: 'teal',
      title: 'Clientes online',
      value: activos,
      sub: `Total registrados ${total}`,
      progress: total > 0 ? Math.round((activos / total) * 100) : 0,
      link: 'Ver clientes',
      to: '/clientes/activos',
      icon: 'users',
    },
    {
      key: 'actividad',
      tone: 'blue',
      title: 'Registros hoy',
      value: hoy.clientes,
      sub: `Instalaciones completadas ${r.instalaciones_completadas ?? 0}`,
      progress: Math.min(100, (hoy.clientes + hoy.instalaciones) * 10),
      link: 'Ver instalaciones',
      to: '/instalaciones',
      icon: 'cash',
    },
    {
      key: 'pendientes',
      tone: 'purple',
      title: 'Por instalar',
      value: pendientes,
      sub: `Programadas ${r.instalaciones_programadas ?? 0}`,
      progress: total > 0 ? Math.round((pendientes / total) * 100) : 0,
      link: 'Ver solicitudes',
      to: '/instalaciones',
      icon: 'invoice',
    },
    {
      key: 'tickets',
      tone: 'dark',
      title: 'Ticket soporte',
      value: r.tickets?.en_proceso ?? 0,
      sub: `Total abiertos ${r.tickets?.total_abiertos ?? 0}`,
      progress: Math.min(100, (r.tickets?.total_abiertos ?? 0) * 5),
      link: 'Ver tickets',
      to: '/atencion/tickets',
      icon: 'ticket',
    },
  ]
})

const chartData = computed(() => resumen.value?.actividad_7_dias ?? [])

const chartMaxY = computed(() => {
  let max = 5
  chartData.value.forEach((d) => {
    max = Math.max(max, d.clientes_registrados ?? 0, d.instalaciones_completadas ?? 0)
  })
  return max
})

const chartPoints = computed(() => {
  const w = 100
  const h = 100
  const n = chartData.value.length
  if (n < 2) return { clientes: '', instalaciones: '' }

  const step = w / (n - 1)
  const toY = (v) => h - (v / chartMaxY.value) * h

  const clientesPts = chartData.value.map((d, i) => {
    const x = i * step
    const y = toY(d.clientes_registrados ?? 0)
    return `${x},${y}`
  }).join(' ')

  const instPts = chartData.value.map((d, i) => {
    const x = i * step
    const y = toY(d.instalaciones_completadas ?? 0)
    return `${x},${y}`
  }).join(' ')

  return { clientes: clientesPts, instalaciones: instPts }
})

const donutStats = computed(() => {
  const items = chartData.value
  let clientes = 0
  let instalaciones = 0
  items.forEach((d) => {
    clientes += d.clientes_registrados ?? 0
    instalaciones += d.instalaciones_completadas ?? 0
  })
  const total = clientes + instalaciones
  const pctClientes = total > 0 ? Math.round((clientes / total) * 100) : 0
  return { clientes, instalaciones, total, pctClientes }
})

const systemSummary = computed(() => {
  const r = resumen.value
  if (!r) return []

  const routersOff = Math.max(0, (r.total_routers ?? 0) - (r.routers_activos ?? 0))

  return [
    { label: 'Routers activos', value: r.routers_activos ?? 0, color: 'teal' },
    { label: 'Routers desconectados', value: routersOff, color: 'red' },
    { label: 'Clientes activos', value: r.clientes_activos ?? 0, color: 'green' },
    { label: 'Por instalar', value: r.clientes_pendientes_instalacion ?? 0, color: 'pink' },
    { label: 'Instalaciones completadas', value: r.instalaciones_completadas ?? 0, color: 'teal' },
    { label: 'Instalaciones pendientes', value: r.instalaciones_programadas ?? 0, color: 'green' },
    ...(showVentasAlerts.value
      ? [{ label: 'Prospectos por validar', value: prospectosPendientesCount.value, color: 'orange' }]
      : []),
    { label: 'Staff activo', value: r.staff_activo ?? 0, color: 'purple' },
  ]
})

const recentClients = computed(() => resumen.value?.ultimos_clientes ?? [])

const recentInstallations = computed(() => resumen.value?.ultimas_instalaciones ?? [])

function relativeTime(iso) {
  if (!iso) return '—'
  const diff = Date.now() - new Date(iso).getTime()
  const mins = Math.floor(diff / 60000)
  if (mins < 1) return 'Hace un momento'
  if (mins < 60) return `Hace ${mins} min`
  const hrs = Math.floor(mins / 60)
  if (hrs < 24) return `Hace ${hrs} hora${hrs > 1 ? 's' : ''}`
  const days = Math.floor(hrs / 24)
  return `Hace ${days} día${days > 1 ? 's' : ''}`
}

function formatEstado(estado) {
  const map = {
    activo: 'Activo',
    pendiente_instalacion: 'Pendiente',
    programada: 'Programada',
    en_proceso: 'En proceso',
    instalada: 'Instalada',
    suspendido: 'Suspendido',
    moroso: 'Moroso',
  }
  return map[estado] ?? estado ?? '—'
}

function go(path) {
  if (path) router.push(path)
}
</script>

<template>
  <div class="isp-dash">
    <header class="isp-dash__welcome">
      <h1 class="isp-dash__welcome-title">
        Bienvenido <span class="isp-dash__welcome-role">{{ roleLabel }}</span>
      </h1>
      <button
        type="button"
        class="isp-dash__refresh"
        :disabled="loading"
        @click="loadDashboard"
      >
        {{ loading ? 'Actualizando...' : 'Actualizar' }}
      </button>
    </header>

    <div v-if="loading" class="isp-dash__loading">
      <svg class="animate-spin h-8 w-8 text-white" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
      </svg>
    </div>

    <template v-else-if="resumen">
      <section
        v-if="showVentasAlerts && prospectosPendientesCount > 0"
        class="isp-dash__ventas-alert"
      >
        <div class="isp-dash__ventas-alert-copy">
          <p class="isp-dash__ventas-alert-kicker">Ventas · Atención requerida</p>
          <p class="isp-dash__ventas-alert-title">
            {{ prospectosPendientesCount }} prospecto{{ prospectosPendientesCount === 1 ? '' : 's' }}
            pendiente{{ prospectosPendientesCount === 1 ? '' : 's' }} de validación
          </p>
          <p class="isp-dash__ventas-alert-sub">
            Revise y valide los prospectos registrados por vendedoras.
          </p>
        </div>
        <button type="button" class="isp-dash__ventas-alert-btn" @click="go('/ventas/validacion/pendientes')">
          Revisar prospectos
        </button>
      </section>

      <!-- Fila superior: 4 tarjetas de color -->
      <section class="isp-dash__metrics">
        <article
          v-for="card in topCards"
          :key="card.key"
          :class="['isp-metric', `isp-metric--${card.tone}`]"
        >
          <div class="isp-metric__watermark" aria-hidden="true">
            <svg v-if="card.icon === 'users'" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
            <svg v-else-if="card.icon === 'cash'" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10 10-4.5 10-10S17.5 2 12 2zm1 17h-2v-2h2v2zm0-4h-2V7h2v8z"/></svg>
            <svg v-else-if="card.icon === 'invoice'" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6c-1.1 0-2 .9-2 2v16c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
            <svg v-else viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
          </div>
          <p class="isp-metric__title">{{ card.title }}</p>
          <p class="isp-metric__value">{{ card.value }}</p>
          <p class="isp-metric__sub">{{ card.sub }}</p>
          <div class="isp-metric__bar">
            <div class="isp-metric__bar-fill" :style="{ width: `${card.progress}%` }" />
          </div>
          <button type="button" class="isp-metric__link" @click="go(card.to)">
            {{ card.link }} →
          </button>
        </article>
      </section>

      <!-- Fila media: gráfico + donut + resumen -->
      <section class="isp-dash__analytics">
        <div class="isp-dark-card isp-dark-card--chart">
          <div class="isp-dark-card__head">
            <div>
              <h2>Actividad clientes</h2>
              <p>Últimos 7 días</p>
            </div>
            <div class="isp-chart-legend">
              <span><i class="dot dot--teal" /> Registros</span>
              <span><i class="dot dot--blue" /> Instalaciones</span>
            </div>
          </div>
          <div class="isp-line-chart">
            <svg v-if="chartData.length" viewBox="0 0 100 100" preserveAspectRatio="none" class="isp-line-chart__svg">
              <polyline
                v-if="chartPoints.instalaciones"
                :points="chartPoints.instalaciones"
                class="isp-line-chart__line isp-line-chart__line--blue"
              />
              <polyline
                v-if="chartPoints.clientes"
                :points="chartPoints.clientes"
                class="isp-line-chart__line isp-line-chart__line--teal"
              />
            </svg>
            <div v-else class="isp-dark-card__empty">Sin datos de actividad</div>
            <div v-if="chartData.length" class="isp-line-chart__labels">
              <span v-for="day in chartData" :key="day.fecha">{{ day.label }}</span>
            </div>
          </div>
        </div>

        <div class="isp-dark-card isp-dark-card--donut">
          <p class="isp-donut__total">{{ donutStats.total }}</p>
          <p class="isp-donut__label">Total actividad 7 días</p>
          <div class="isp-donut__ring" :style="{ '--pct': donutStats.pctClientes }">
            <div class="isp-donut__center">
              <strong>{{ donutStats.pctClientes }}%</strong>
              <span>REGISTROS</span>
            </div>
          </div>
          <ul class="isp-donut__legend">
            <li><i class="dot dot--blue" /> {{ donutStats.clientes }} Registros</li>
            <li><i class="dot dot--teal" /> {{ donutStats.instalaciones }} Instalaciones</li>
          </ul>
        </div>

        <div class="isp-dark-card isp-dark-card--summary">
          <h2 class="isp-dark-card__title-only">Resumen del sistema</h2>
          <ul class="isp-sys-list">
            <li v-for="(row, idx) in systemSummary" :key="row.label">
              <span class="isp-sys-list__num">{{ idx + 1 }}.</span>
              <span class="isp-sys-list__label">{{ row.label }}</span>
              <span :class="['isp-sys-list__badge', `isp-sys-list__badge--${row.color}`]">
                {{ row.value }}
              </span>
            </li>
          </ul>
        </div>
      </section>

      <!-- Fila inferior: tablas -->
      <section class="isp-dash__bottom">
        <div class="isp-table-card isp-table-card--wide">
          <div class="isp-table-card__head">Últimos clientes registrados</div>
          <div class="isp-table-card__body">
            <table v-if="recentClients.length" class="isp-table">
              <thead>
                <tr>
                  <th>Cliente</th>
                  <th>Plan</th>
                  <th>Estado</th>
                  <th>Tiempo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in recentClients" :key="row.id">
                  <td>{{ row.nombre ?? '—' }}</td>
                  <td>{{ row.plan ?? '—' }}</td>
                  <td>{{ formatEstado(row.estado) }}</td>
                  <td>{{ relativeTime(row.fecha) }}</td>
                </tr>
              </tbody>
            </table>
            <p v-else class="isp-table-card__empty">Sin registros recientes.</p>
          </div>
        </div>

        <div class="isp-table-card">
          <div class="isp-table-card__head">Últimas instalaciones</div>
          <div class="isp-table-card__body isp-table-card__body--list">
            <ul v-if="recentInstallations.length" class="isp-recent-list">
              <li v-for="row in recentInstallations" :key="row.id">
                <span class="isp-recent-list__name">{{ row.cliente ?? '—' }}</span>
                <span class="isp-recent-list__meta">{{ row.tecnico ?? 'Sin técnico' }}</span>
              </li>
            </ul>
            <p v-else class="isp-table-card__empty">Sin instalaciones recientes.</p>
            <button type="button" class="isp-table-card__footer-link" @click="go('/instalaciones')">
              Ver todos →
            </button>
          </div>
        </div>
      </section>
    </template>

    <div v-else class="isp-dash__error">
      <p>No se pudo cargar el panel.</p>
      <button type="button" @click="loadDashboard">Reintentar</button>
    </div>
  </div>
</template>

<style scoped>
.isp-dash {
  --dash-page-bg: var(--go-bg);
  --dash-panel: #26313b;
  --dash-panel-inner: #2a3440;
  --dash-border: #3a4653;
  --dash-text: #ffffff;
  --dash-text-muted: #b8c4d2;
  --dash-teal: var(--go-cyan);
  --dash-teal-dark: #00a3bf;
  --dash-blue: var(--go-primary);
  --dash-blue-dark: var(--go-primary-deep);
  --dash-purple: var(--go-violet);
  --dash-purple-dark: #5b21b6;
  --dash-slate: #2e3640;
  --dash-slate-light: #3d4a57;

  padding: 1rem;
  margin: -0.25rem -0.125rem 1rem;
  border-radius: 0.5rem;
  background: var(--dash-page-bg);
}

.isp-dash__welcome {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 1.125rem;
}

.isp-dash__welcome-title {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 400;
  color: #5c6b7a;
}

.isp-dash__welcome-role {
  font-weight: 700;
  color: #2e3640;
}

.isp-dash__refresh {
  font-size: 0.75rem;
  padding: 0.4rem 0.875rem;
  border: 1px solid #d0dae6;
  border-radius: 0.5rem;
  background: #fff;
  color: #3d4f61;
  cursor: pointer;
  box-shadow: 0 1px 2px rgba(38, 49, 59, 0.06);
  transition: border-color 0.15s, box-shadow 0.15s;
}

.isp-dash__refresh:hover:not(:disabled) {
  border-color: var(--dash-blue);
  box-shadow: 0 2px 8px rgba(59, 149, 242, 0.12);
}

.isp-dash__loading,
.isp-dash__error {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 4rem 1rem;
  color: #5c6b7a;
}

/* ── Métricas superiores ── */
.isp-dash__metrics {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 0.875rem;
  margin-bottom: 0.875rem;
}

@media (min-width: 1024px) {
  .isp-dash__metrics {
    grid-template-columns: repeat(4, 1fr);
  }
}

.isp-metric {
  position: relative;
  overflow: hidden;
  border-radius: 0.625rem;
  padding: 1.05rem 1.05rem 0.7rem;
  min-height: 9.75rem;
  color: var(--dash-text);
  box-shadow: 0 8px 22px rgba(38, 49, 59, 0.14);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.isp-metric:hover {
  transform: translateY(-2px);
  box-shadow: 0 12px 28px rgba(38, 49, 59, 0.18);
}

.isp-metric--teal {
  background: linear-gradient(145deg, var(--dash-teal) 0%, var(--dash-teal-dark) 100%);
}

.isp-metric--blue {
  background: linear-gradient(145deg, var(--dash-blue) 0%, var(--dash-blue-dark) 100%);
}

.isp-metric--purple {
  background: linear-gradient(145deg, var(--dash-purple) 0%, var(--dash-purple-dark) 100%);
}

.isp-metric--dark {
  background: linear-gradient(145deg, var(--dash-slate-light) 0%, var(--dash-slate) 100%);
}

.isp-metric__watermark {
  position: absolute;
  right: 0.65rem;
  top: 50%;
  transform: translateY(-50%);
  opacity: 0.16;
  width: 4.75rem;
  height: 4.75rem;
  pointer-events: none;
}

.isp-metric__watermark svg {
  width: 100%;
  height: 100%;
}

.isp-metric__title {
  margin: 0;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.07em;
  text-transform: uppercase;
  opacity: 0.95;
}

.isp-metric__value {
  margin: 0.4rem 0 0;
  font-size: 2.35rem;
  font-weight: 600;
  line-height: 1;
  letter-spacing: -0.02em;
}

.isp-metric__sub {
  margin: 0.4rem 0 0.55rem;
  font-size: 0.75rem;
  opacity: 0.92;
}

.isp-metric__bar {
  height: 4px;
  background: rgba(255, 255, 255, 0.22);
  border-radius: 4px;
  overflow: hidden;
}

.isp-metric__bar-fill {
  height: 100%;
  background: rgba(255, 255, 255, 0.92);
  border-radius: 4px;
  transition: width 0.4s ease;
}

.isp-metric__link {
  display: block;
  width: 100%;
  margin-top: 0.55rem;
  padding: 0.5rem 0;
  border: 0;
  border-top: 1px solid rgba(255, 255, 255, 0.22);
  background: transparent;
  color: var(--dash-text);
  font-size: 0.75rem;
  font-weight: 500;
  text-align: right;
  cursor: pointer;
  opacity: 0.95;
}

.isp-metric__link:hover {
  opacity: 1;
  text-decoration: underline;
}

/* ── Fila analítica oscura ── */
.isp-dash__analytics {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.875rem;
  margin-bottom: 0.875rem;
}

@media (min-width: 1200px) {
  .isp-dash__analytics {
    grid-template-columns: 2fr 1fr 1fr;
  }
}

.isp-dark-card {
  background: var(--dash-panel);
  border: 1px solid var(--dash-border);
  border-radius: 0.625rem;
  color: var(--dash-text-muted);
  padding: 1rem;
  min-height: 16rem;
  box-shadow: 0 6px 20px rgba(15, 23, 42, 0.12);
}

.isp-dark-card__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.875rem;
  padding-bottom: 0.65rem;
  border-bottom: 1px solid var(--dash-border);
}

.isp-dark-card__head h2 {
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 600;
  color: var(--dash-text);
}

.isp-dark-card__head p {
  margin: 0.2rem 0 0;
  font-size: 0.6875rem;
  color: var(--dash-text-muted);
}

.isp-dark-card__title-only {
  margin: 0 0 0.875rem;
  padding-bottom: 0.65rem;
  font-size: 0.9375rem;
  font-weight: 600;
  color: var(--dash-text);
  border-bottom: 1px solid var(--dash-border);
}

.isp-dark-card__empty {
  text-align: center;
  padding: 3rem 1rem;
  color: var(--dash-text-muted);
  font-size: 0.8125rem;
}

.isp-chart-legend {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  font-size: 0.6875rem;
  color: var(--dash-text-muted);
}

.isp-chart-legend span {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
}

.dot {
  display: inline-block;
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 9999px;
  flex-shrink: 0;
}

.dot--teal { background: var(--dash-teal); }
.dot--blue { background: var(--dash-blue); }

.isp-line-chart {
  position: relative;
  height: 11.5rem;
  padding: 0.25rem 0;
}

.isp-line-chart__svg {
  width: 100%;
  height: calc(100% - 1.35rem);
}

.isp-line-chart__line {
  fill: none;
  stroke-width: 2.5;
  vector-effect: non-scaling-stroke;
  filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.25));
}

.isp-line-chart__line--teal { stroke: var(--dash-teal); }
.isp-line-chart__line--blue { stroke: var(--dash-blue); }

.isp-line-chart__labels {
  display: flex;
  justify-content: space-between;
  margin-top: 0.4rem;
  font-size: 0.625rem;
  font-weight: 500;
  color: var(--dash-text-muted);
}

/* Donut */
.isp-dark-card--donut {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}

.isp-donut__total {
  margin: 0;
  font-size: 1.625rem;
  font-weight: 600;
  color: var(--dash-text);
}

.isp-donut__label {
  margin: 0.2rem 0 0.875rem;
  font-size: 0.6875rem;
  color: var(--dash-text-muted);
}

.isp-donut__ring {
  --pct: 50;
  width: 7.75rem;
  height: 7.75rem;
  border-radius: 50%;
  background: conic-gradient(
    var(--dash-blue) 0% calc(var(--pct) * 1%),
    var(--dash-teal) calc(var(--pct) * 1%) 100%
  );
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 0.875rem;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.2);
}

.isp-donut__center {
  width: 5.1rem;
  height: 5.1rem;
  border-radius: 50%;
  background: var(--dash-panel-inner);
  border: 1px solid var(--dash-border);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  line-height: 1.2;
}

.isp-donut__center strong {
  font-size: 1.125rem;
  color: var(--dash-text);
}

.isp-donut__center span {
  font-size: 0.5625rem;
  color: var(--dash-text-muted);
  letter-spacing: 0.05em;
}

.isp-donut__legend {
  list-style: none;
  margin: 0;
  padding: 0;
  width: 100%;
  font-size: 0.6875rem;
  color: var(--dash-text-muted);
}

.isp-donut__legend li {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  margin-bottom: 0.3rem;
}

/* Resumen sistema */
.isp-sys-list {
  list-style: none;
  margin: 0;
  padding: 0;
}

.isp-sys-list li {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.45rem 0;
  border-bottom: 1px solid var(--dash-border);
  font-size: 0.75rem;
}

.isp-sys-list li:last-child {
  border-bottom: 0;
}

.isp-sys-list__num {
  color: var(--go-text-faint);
  width: 1.25rem;
  flex-shrink: 0;
  font-weight: 600;
}

.isp-sys-list__label {
  flex: 1;
  color: var(--dash-text-muted);
}

.isp-sys-list__badge {
  min-width: 1.85rem;
  height: 1.85rem;
  padding: 0 0.35rem;
  border-radius: 9999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.6875rem;
  font-weight: 700;
  color: var(--dash-text);
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
}

.isp-sys-list__badge--teal { background: var(--dash-teal); }
.isp-sys-list__badge--red { background: var(--go-danger); }
.isp-sys-list__badge--green { background: var(--go-success); }
.isp-sys-list__badge--pink { background: var(--go-accent); }
.isp-sys-list__badge--purple { background: var(--dash-purple); }
.isp-sys-list__badge--orange { background: #f97316; }

.isp-dash__ventas-alert {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 0.875rem;
  padding: 0.875rem 1rem;
  border: 1px solid #fed7aa;
  border-left: 4px solid #f97316;
  border-radius: 0.625rem;
  background: linear-gradient(90deg, #fff7ed 0%, #fff 18%);
  box-shadow: 0 4px 14px rgba(249, 115, 22, 0.08);
}

.isp-dash__ventas-alert-copy {
  min-width: 0;
}

.isp-dash__ventas-alert-kicker {
  margin: 0;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #ea580c;
}

.isp-dash__ventas-alert-title {
  margin: 0.25rem 0 0;
  font-size: 0.9375rem;
  font-weight: 700;
  color: #9a3412;
}

.isp-dash__ventas-alert-sub {
  margin: 0.2rem 0 0;
  font-size: 0.75rem;
  color: #b45309;
}

.isp-dash__ventas-alert-btn {
  flex-shrink: 0;
  border: 0;
  border-radius: 0.5rem;
  padding: 0.5rem 0.875rem;
  background: var(--go-primary);
  color: #fff;
  font-size: 0.75rem;
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
}

.isp-dash__ventas-alert-btn:hover {
  background: color-mix(in srgb, var(--go-primary) 88%, #000);
}

@media (max-width: 640px) {
  .isp-dash__ventas-alert {
    flex-direction: column;
    align-items: stretch;
  }

  .isp-dash__ventas-alert-btn {
    width: 100%;
    text-align: center;
  }
}

/* ── Tablas inferiores ── */
.isp-dash__bottom {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.875rem;
}

@media (min-width: 1024px) {
  .isp-dash__bottom {
    grid-template-columns: 2fr 1fr;
  }
}

.isp-table-card {
  border-radius: var(--go-radius);
  overflow: hidden;
  background: var(--go-surface);
  border: 1px solid var(--go-border);
  box-shadow: var(--go-shadow-card);
}

.isp-table-card__head {
  background: var(--dash-panel);
  color: var(--dash-text);
  font-size: 0.8125rem;
  font-weight: 600;
  padding: 0.65rem 1rem;
  border-bottom: 1px solid var(--dash-border);
}

.isp-table-card__body {
  padding: 0;
}

.isp-table-card__body--list {
  padding: 0.55rem 1rem 0.8rem;
}

.isp-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8125rem;
}

.isp-table thead th {
  text-align: left;
  padding: 0.55rem 1rem;
  background: var(--go-primary-soft);
  color: var(--go-primary-deep);
  font-weight: 600;
  font-size: 0.75rem;
  border-bottom: 1px solid var(--go-border);
}

.isp-table tbody td {
  padding: 0.55rem 1rem;
  border-bottom: 1px solid var(--go-border);
  color: var(--go-text);
}

.isp-table tbody tr:hover {
  background: color-mix(in srgb, var(--go-primary) 4%, var(--go-surface));
}

.isp-table-card__empty {
  text-align: center;
  padding: 2rem 1rem;
  color: var(--go-text-faint);
  font-size: 0.8125rem;
  margin: 0;
}

.isp-recent-list {
  list-style: none;
  margin: 0;
  padding: 0;
}

.isp-recent-list li {
  display: flex;
  flex-direction: column;
  padding: 0.45rem 0;
  border-bottom: 1px solid var(--go-border);
}

.isp-recent-list li:last-child {
  border-bottom: 0;
}

.isp-recent-list__name {
  font-size: 0.8125rem;
  font-weight: 600;
  color: var(--go-text);
}

.isp-recent-list__meta {
  font-size: 0.6875rem;
  color: var(--go-text-faint);
}

.isp-table-card__footer-link {
  display: block;
  width: 100%;
  margin-top: 0.55rem;
  padding: 0.4rem 0;
  border: 0;
  background: transparent;
  color: var(--dash-blue);
  font-size: 0.8125rem;
  font-weight: 500;
  text-align: center;
  cursor: pointer;
}

.isp-table-card__footer-link:hover {
  color: var(--dash-blue-dark);
  text-decoration: underline;
}
</style>
