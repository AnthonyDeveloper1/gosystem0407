<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import pppoePlansApi from '@/services/pppoePlans'
import settingsApi from '@/services/settings'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const router = useRouter()

const routers = ref([])
const plans = ref([])
const loading = ref(true)
const error = ref('')

const selectedRouterId = ref(null)
const selectedPlanId = ref(null)
const routerSearch = ref('')

const tecnologiaLabel = { pppoe: 'PPPoE', simple_queue: 'Simple Queue' }
const estadoClass = { activo: 'bg-green-100 text-green-700', inactivo: 'bg-gray-100 text-gray-600' }
const MAX_USUARIOS = 270

function normalizeId(id) {
  if (id === null || id === undefined || id === '') return null
  const n = Number(id)
  return Number.isNaN(n) ? id : n
}

function sameId(a, b) {
  return normalizeId(a) === normalizeId(b)
}

function formatMoney(v) {
  return Number(v ?? 0).toFixed(2)
}

function routerEstadoLabel(r) {
  return r?.is_active === false ? 'Inactivo' : 'Activo'
}

function routerEstadoClass(r) {
  return r?.is_active === false
    ? 'tech-badge tech-badge--muted'
    : 'tech-badge tech-badge--success'
}

function planSpeedLabel(plan) {
  const text = `${plan?.nombre ?? ''} ${plan?.perfil_mikrotik ?? ''}`
  const match = text.match(/(\d+)\s*\/\s*(\d+)/)
  if (match) return `${match[2]} / ${match[1]} Mbps`
  const single = text.match(/(\d+)\s*(?:mbps|mb\/s|m)\b/i)
  if (single) return `${single[1]} / — Mbps`
  return '—'
}

function planUsageCount(plan) {
  return Math.max(0, Number(plan?.usage_count ?? 0))
}

function planUsagePercent(plan) {
  const count = planUsageCount(plan)
  if (count <= 0) return 0
  const percent = (count / MAX_USUARIOS) * 100
  return Math.min(100, percent)
}

function planUsageBarWidth(plan) {
  const percent = planUsagePercent(plan)
  if (percent <= 0) return 0
  return Math.max(percent, 2.5)
}

const primaryRouterId = computed(() => {
  if (!routers.value.length) return null
  return normalizeId(routers.value[0].id)
})

const selectedRouter = computed(() =>
  routers.value.find((r) => sameId(r.id, selectedRouterId.value)) ?? null,
)

const selectedPlan = computed(() =>
  plans.value.find((p) => sameId(p.id, selectedPlanId.value)) ?? null,
)

const filteredRouters = computed(() => {
  const q = routerSearch.value.trim().toLowerCase()
  if (!q) return routers.value
  return routers.value.filter((r) =>
    r.name?.toLowerCase().includes(q)
    || r.host?.toLowerCase().includes(q),
  )
})

const filteredPlans = computed(() => {
  if (!selectedRouterId.value) return []
  const rid = normalizeId(selectedRouterId.value)
  const primary = primaryRouterId.value
  return plans.value.filter((plan) => {
    const planRouterId = normalizeId(plan.router_id)
    if (planRouterId === rid) return true
    if (planRouterId == null && rid === primary) return true
    return false
  })
})

function selectRouter(r) {
  selectedRouterId.value = normalizeId(r.id)
  selectedPlanId.value = null
}

function selectPlan(plan) {
  selectedPlanId.value = normalizeId(plan.id)
}

function goNewPlan() {
  const query = selectedRouterId.value ? { router_id: String(selectedRouterId.value) } : {}
  router.push({ path: '/configuracion/routers/catalogos/planes/nuevo', query })
}

function editSelectedPlan() {
  if (!selectedPlan.value) return
  router.push(`/configuracion/routers/catalogos/planes/${selectedPlan.value.id}/editar`)
}

async function removeSelectedPlan() {
  if (!selectedPlan.value) return
  await removePlan(selectedPlan.value)
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [routersRes, plansRes] = await Promise.all([
      settingsApi.getRouters(),
      pppoePlansApi.list(),
    ])
    routers.value = routersRes.data ?? []
    plans.value = plansRes.data?.data ?? []
  } catch {
    error.value = 'No se pudieron cargar routers y planes.'
  } finally {
    loading.value = false
  }
}

async function toggleEstado(plan) {
  const nuevo = plan.estado === 'activo' ? 'inactivo' : 'activo'
  try {
    await pppoePlansApi.update(plan.id, { estado: nuevo })
    goToast.success(`Plan ${nuevo === 'activo' ? 'activado' : 'desactivado'}.`)
    await load()
    if (selectedRouterId.value) {
      selectedRouterId.value = normalizeId(selectedRouterId.value)
    }
  } catch (e) {
    goToast.apiError(e, 'Error al actualizar.')
  }
}

async function removePlan(plan) {
  if (!confirm(`¿Eliminar el plan "${plan.nombre}"?`)) return
  try {
    await pppoePlansApi.remove(plan.id)
    goToast.success('Plan eliminado.')
    selectedPlanId.value = null
    await load()
    if (selectedRouterId.value) {
      selectedRouterId.value = normalizeId(selectedRouterId.value)
    }
  } catch (e) {
    goToast.apiError(e, 'Error al eliminar.')
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content tech-module plans-module" data-module="tech">
    <ModuleHeader
      eyebrow="Catálogos"
      title="Planes de Internet"
      subtitle="Planes de internet por router, velocidades, precios y perfiles de servicio."
    />

    <div v-if="error" class="tech-module__feedback tech-module__feedback--error">{{ error }}</div>

    <div v-if="loading" class="plans-module__stack">
      <div class="tech-panel">
        <div class="tech-panel__body">
          <div class="tech-empty">Cargando routers y planes...</div>
        </div>
      </div>
    </div>

    <div v-else class="plans-module__stack">
      <!-- Bloque 1: Routers -->
      <section class="tech-panel">
        <header class="tech-panel__head">
          <h2 class="tech-panel__title">Routers</h2>
          <div class="tech-panel__actions">
            <input
              v-model="routerSearch"
              type="text"
              class="tech-panel__search tech-input"
              placeholder="Buscar router..."
            />
          </div>
        </header>
        <div class="tech-panel__body">
          <div v-if="!filteredRouters.length" class="tech-empty">
            No hay routers registrados.
          </div>
          <div v-else class="overflow-x-auto">
            <table class="tech-table">
              <thead>
                <tr>
                  <th class="w-8">#</th>
                  <th>Nombre</th>
                  <th>IP Address</th>
                  <th>Estado</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(r, idx) in filteredRouters"
                  :key="r.id"
                  class="tech-row"
                  :class="{ 'tech-row--selected': sameId(selectedRouterId, r.id) }"
                  @click="selectRouter(r)"
                >
                  <td class="tech-table__num">{{ idx + 1 }}</td>
                  <td class="font-medium">{{ r.name }}</td>
                  <td class="tech-table__mono">{{ r.host }}</td>
                  <td>
                    <span :class="routerEstadoClass(r)">{{ routerEstadoLabel(r) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- Bloque 2: Planes -->
      <section class="tech-panel">
        <header class="tech-panel__head">
          <h2 class="tech-panel__title">Planes</h2>
          <div class="tech-panel__actions">
            <button
              type="button"
              class="tech-btn tech-btn--danger"
              :disabled="!selectedPlan"
              title="Eliminar el plan seleccionado"
              @click="removeSelectedPlan"
            >
              Eliminar
            </button>
            <button
              type="button"
              class="tech-btn"
              :disabled="!selectedPlan"
              title="Editar el plan seleccionado"
              @click="editSelectedPlan"
            >
              Editar
            </button>
            <button
              type="button"
              class="tech-btn tech-btn--primary"
              :disabled="!selectedRouterId"
              :title="selectedRouterId ? 'Registrar un plan para el router seleccionado' : 'Seleccione un router primero'"
              @click="goNewPlan"
            >
              Registrar
            </button>
          </div>
        </header>
        <div class="tech-panel__body">
          <div v-if="!selectedRouterId" class="tech-empty">
            Seleccione un router para ver sus planes.
          </div>
          <div v-else-if="!filteredPlans.length" class="tech-empty">
            <p>No hay planes para <strong>{{ selectedRouter?.name }}</strong>.</p>
            <button type="button" class="tech-btn tech-btn--primary mt-3" @click="goNewPlan">
              Registrar primer plan
            </button>
          </div>
          <div v-else class="overflow-x-auto plans-table">
            <table class="tech-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Plan</th>
                  <th>Tecnología</th>
                  <th>Perfil</th>
                  <th>Velocidad (↓/↑)</th>
                  <th class="text-right">Precio base</th>
                  <th class="text-right">IGV</th>
                  <th class="text-right">Total</th>
                  <th>Estado</th>
                  <th>Uso</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(plan, idx) in filteredPlans"
                  :key="plan.id"
                  class="tech-row plans-plan-row"
                  :class="{ 'tech-row--selected': sameId(selectedPlanId, plan.id) }"
                  @click="selectPlan(plan)"
                >
                  <td class="tech-table__num">{{ idx + 1 }}</td>
                  <td class="font-medium">{{ plan.nombre }}</td>
                  <td>{{ tecnologiaLabel[plan.tecnologia] ?? plan.tecnologia }}</td>
                  <td class="tech-table__mono">{{ plan.perfil_mikrotik }}</td>
                  <td class="text-xs text-gray-600">{{ planSpeedLabel(plan) }}</td>
                  <td class="text-right">S/ {{ formatMoney(plan.precio_base) }}</td>
                  <td class="text-right">{{ formatMoney(plan.igv_porcentaje) }}%</td>
                  <td class="text-right font-semibold">S/ {{ formatMoney(plan.precio_total) }}</td>
                  <td><span :class="['badge', estadoClass[plan.estado]]">{{ plan.estado }}</span></td>
                  <td class="plans-usage-cell">
                    <div class="plans-usage">
                      <span class="plans-usage__label">
                        Usuarios {{ planUsageCount(plan) }}/{{ MAX_USUARIOS }}
                      </span>
                      <div class="plans-usage__track" role="presentation" aria-hidden="true">
                        <div
                          class="plans-usage__fill"
                          :style="{ width: `${planUsageBarWidth(plan)}%` }"
                        />
                      </div>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.plans-module__stack {
  display: flex;
  flex-direction: column;
  gap: 0.875rem;
  padding: 0 0.125rem;
  flex: 1;
  min-height: 0;
}

.plans-plan-row {
  cursor: pointer;
}

.plans-table :deep(.tech-row--selected td) {
  background: color-mix(in srgb, var(--go-primary, #2563eb) 10%, white);
}

.plans-usage-cell {
  min-width: 7.5rem;
  vertical-align: middle;
}

.plans-usage {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.plans-usage__label {
  font-size: 0.6875rem;
  line-height: 1.2;
  color: #4b5563;
  white-space: nowrap;
}

.plans-usage__track {
  width: 100%;
  height: 7px;
  background: #e5e7eb;
  border-radius: 999px;
  overflow: hidden;
}

.plans-usage__fill {
  height: 100%;
  min-width: 0;
  border-radius: 999px;
  background: repeating-linear-gradient(
    -45deg,
    #e11d73,
    #e11d73 3px,
    #f472b6 3px,
    #f472b6 6px
  );
  transition: width 0.2s ease;
}
</style>
