<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { ROLE_LABELS } from '@/lib/menu'
import api from '@/services/api'

const router = useRouter()
const auth = useAuthStore()

const data = ref(null)
const loading = ref(true)

const resumen = computed(() => data.value?.resumen ?? null)

async function loadDashboard() {
  loading.value = true
  try {
    const res = await api.get('/dashboard')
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
  padding-bottom: 1rem;
}

.isp-dash__welcome {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 1rem;
}

.isp-dash__welcome-title {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 400;
  color: #94a3b8;
}

.isp-dash__welcome-role {
  font-weight: 600;
  color: #64748b;
}

.isp-dash__refresh {
  font-size: 0.75rem;
  padding: 0.35rem 0.75rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.375rem;
  background: #fff;
  color: #475569;
  cursor: pointer;
}

.isp-dash__refresh:hover:not(:disabled) {
  background: #f8fafc;
}

.isp-dash__loading,
.isp-dash__error {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 4rem 1rem;
  color: #64748b;
}

/* ── Métricas superiores ── */
.isp-dash__metrics {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 0.75rem;
  margin-bottom: 0.75rem;
}

@media (min-width: 1024px) {
  .isp-dash__metrics {
    grid-template-columns: repeat(4, 1fr);
  }
}

.isp-metric {
  position: relative;
  overflow: hidden;
  border-radius: 0.25rem;
  padding: 1rem 1rem 0.65rem;
  min-height: 9.5rem;
  color: #fff;
}

.isp-metric--teal { background: linear-gradient(135deg, #1bbc9b 0%, #16a085 100%); }
.isp-metric--blue { background: linear-gradient(135deg, #3598dc 0%, #2573a7 100%); }
.isp-metric--purple { background: linear-gradient(135deg, #8e44ad 0%, #71368a 100%); }
.isp-metric--dark { background: linear-gradient(135deg, #3c454c 0%, #2d353c 100%); }

.isp-metric__watermark {
  position: absolute;
  right: 0.75rem;
  top: 50%;
  transform: translateY(-50%);
  opacity: 0.12;
  width: 4.5rem;
  height: 4.5rem;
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
  letter-spacing: 0.06em;
  text-transform: uppercase;
  opacity: 0.9;
}

.isp-metric__value {
  margin: 0.35rem 0 0;
  font-size: 2.25rem;
  font-weight: 300;
  line-height: 1;
}

.isp-metric__sub {
  margin: 0.35rem 0 0.5rem;
  font-size: 0.75rem;
  opacity: 0.85;
}

.isp-metric__bar {
  height: 3px;
  background: rgba(255, 255, 255, 0.25);
  border-radius: 2px;
  overflow: hidden;
}

.isp-metric__bar-fill {
  height: 100%;
  background: rgba(255, 255, 255, 0.85);
  border-radius: 2px;
  transition: width 0.4s ease;
}

.isp-metric__link {
  display: block;
  width: 100%;
  margin-top: 0.5rem;
  padding: 0.45rem 0;
  border: 0;
  border-top: 1px solid rgba(255, 255, 255, 0.2);
  background: transparent;
  color: #fff;
  font-size: 0.75rem;
  text-align: right;
  cursor: pointer;
  opacity: 0.9;
}

.isp-metric__link:hover {
  opacity: 1;
  text-decoration: underline;
}

/* ── Fila analítica oscura ── */
.isp-dash__analytics {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.75rem;
  margin-bottom: 0.75rem;
}

@media (min-width: 1200px) {
  .isp-dash__analytics {
    grid-template-columns: 2fr 1fr 1fr;
  }
}

.isp-dark-card {
  background: #2d353c;
  border-radius: 0.25rem;
  color: #e2e8f0;
  padding: 0.875rem;
  min-height: 16rem;
}

.isp-dark-card__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.75rem;
}

.isp-dark-card__head h2 {
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 600;
  color: #fff;
}

.isp-dark-card__head p {
  margin: 0.15rem 0 0;
  font-size: 0.6875rem;
  color: #94a3b8;
}

.isp-dark-card__title-only {
  margin: 0 0 0.75rem;
  font-size: 0.9375rem;
  font-weight: 600;
  color: #fff;
}

.isp-dark-card__empty {
  text-align: center;
  padding: 3rem 1rem;
  color: #64748b;
  font-size: 0.8125rem;
}

.isp-chart-legend {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.6875rem;
  color: #94a3b8;
}

.isp-chart-legend span {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
}

.dot {
  display: inline-block;
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 9999px;
}

.dot--teal { background: #1bbc9b; }
.dot--blue { background: #3598dc; }

.isp-line-chart {
  position: relative;
  height: 11rem;
}

.isp-line-chart__svg {
  width: 100%;
  height: calc(100% - 1.25rem);
}

.isp-line-chart__line {
  fill: none;
  stroke-width: 2;
  vector-effect: non-scaling-stroke;
}

.isp-line-chart__line--teal { stroke: #1bbc9b; }
.isp-line-chart__line--blue { stroke: #3598dc; }

.isp-line-chart__labels {
  display: flex;
  justify-content: space-between;
  margin-top: 0.35rem;
  font-size: 0.5625rem;
  color: #64748b;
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
  font-size: 1.5rem;
  font-weight: 300;
  color: #fff;
}

.isp-donut__label {
  margin: 0.15rem 0 0.75rem;
  font-size: 0.6875rem;
  color: #94a3b8;
}

.isp-donut__ring {
  --pct: 50;
  width: 7.5rem;
  height: 7.5rem;
  border-radius: 50%;
  background: conic-gradient(
    #3598dc 0% calc(var(--pct) * 1%),
    #1bbc9b calc(var(--pct) * 1%) 100%
  );
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 0.75rem;
}

.isp-donut__center {
  width: 5rem;
  height: 5rem;
  border-radius: 50%;
  background: #2d353c;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  line-height: 1.2;
}

.isp-donut__center strong {
  font-size: 1.125rem;
  color: #fff;
}

.isp-donut__center span {
  font-size: 0.5625rem;
  color: #94a3b8;
  letter-spacing: 0.04em;
}

.isp-donut__legend {
  list-style: none;
  margin: 0;
  padding: 0;
  width: 100%;
  font-size: 0.6875rem;
  color: #cbd5e1;
}

.isp-donut__legend li {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  margin-bottom: 0.25rem;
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
  gap: 0.35rem;
  padding: 0.4rem 0;
  border-bottom: 1px solid rgba(255, 255, 255, 0.06);
  font-size: 0.75rem;
}

.isp-sys-list__num {
  color: #64748b;
  width: 1.25rem;
  flex-shrink: 0;
}

.isp-sys-list__label {
  flex: 1;
  color: #cbd5e1;
}

.isp-sys-list__badge {
  min-width: 1.75rem;
  height: 1.75rem;
  border-radius: 9999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.6875rem;
  font-weight: 700;
  color: #fff;
}

.isp-sys-list__badge--teal { background: #1bbc9b; }
.isp-sys-list__badge--red { background: #e74c3c; }
.isp-sys-list__badge--green { background: #27ae60; }
.isp-sys-list__badge--pink { background: #e91e8c; }
.isp-sys-list__badge--purple { background: #8e44ad; }

/* ── Tablas inferiores ── */
.isp-dash__bottom {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.75rem;
}

@media (min-width: 1024px) {
  .isp-dash__bottom {
    grid-template-columns: 2fr 1fr;
  }
}

.isp-table-card {
  border-radius: 0.25rem;
  overflow: hidden;
  background: #fff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
}

.isp-table-card__head {
  background: #2d353c;
  color: #fff;
  font-size: 0.8125rem;
  font-weight: 600;
  padding: 0.55rem 0.875rem;
}

.isp-table-card__body {
  padding: 0;
}

.isp-table-card__body--list {
  padding: 0.5rem 0.875rem 0.75rem;
}

.isp-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8125rem;
}

.isp-table thead th {
  text-align: left;
  padding: 0.5rem 0.875rem;
  background: #f8fafc;
  color: #64748b;
  font-weight: 600;
  font-size: 0.75rem;
  border-bottom: 1px solid #e2e8f0;
}

.isp-table tbody td {
  padding: 0.5rem 0.875rem;
  border-bottom: 1px solid #f1f5f9;
  color: #334155;
}

.isp-table tbody tr:hover {
  background: #f8fafc;
}

.isp-table-card__empty {
  text-align: center;
  padding: 2rem 1rem;
  color: #94a3b8;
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
  padding: 0.4rem 0;
  border-bottom: 1px solid #f1f5f9;
}

.isp-recent-list__name {
  font-size: 0.8125rem;
  font-weight: 500;
  color: #334155;
}

.isp-recent-list__meta {
  font-size: 0.6875rem;
  color: #94a3b8;
}

.isp-table-card__footer-link {
  display: block;
  width: 100%;
  margin-top: 0.5rem;
  padding: 0.35rem 0;
  border: 0;
  background: transparent;
  color: #3598dc;
  font-size: 0.8125rem;
  text-align: center;
  cursor: pointer;
}

.isp-table-card__footer-link:hover {
  text-decoration: underline;
}
</style>
