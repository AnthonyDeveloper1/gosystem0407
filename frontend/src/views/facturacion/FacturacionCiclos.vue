<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import CycleSummaryBoxes from '@/components/facturacion/CycleSummaryBoxes.vue'
import billingApi from '@/services/billing'
import { useAuthStore } from '@/store/auth'
import { useGoToast } from '@/composables/useGoToast'
import {
  computeCyclePreview,
  defaultCycleForm,
  buildCyclePayload,
} from '@/utils/billingCyclePreview'
import { formatDateLima } from '@/utils/dateFormat'

const auth = useAuthStore()
const fmt = formatDateLima
const loading = ref(true)
const savingId = ref(null)
const savingConfig = ref(false)
const creating = ref(false)
const simulating = ref(false)
const processing = ref(false)
const error = ref('')
const ciclos = ref([])
const editForms = reactive({})
const createModalOpen = ref(false)
const createForm = reactive(defaultCycleForm({
  nombre: 'Nuevo ciclo',
  codigo: 'CICLO_NUEVO',
  dia_pago: 20,
}))
const configForm = reactive({
  modo_facturacion: 'prepago',
  moneda: 'PEN',
  igv_porcentaje: 18,
  facturacion_automatica: false,
  corte_automatico: false,
  estado: 'activo',
  max_servicios_por_abonado: 2,
})
const processModalOpen = ref(false)
const processChoice = ref('all')
const simForm = reactive({
  ciclo_id: null,
  mes: new Date().getMonth() + 1,
  anio: new Date().getFullYear(),
})
const simResult = ref(null)
const guideModal = ref(null)
const sinCiclosActivos = ref(false)
const inactivateModal = ref(null)
const deleteModal = ref(null)
const togglingId = ref(null)
const pendingSaveCycle = ref(null)
const selectedCycleId = ref(null)

const CREAR_FACTURA_OPTIONS = [
  { value: 'mismo_dia', label: 'Mismo día' },
  { value: '1_dia', label: '1 día antes' },
  { value: '3_dias', label: '3 días antes' },
  { value: '5_dias', label: '5 días antes' },
  { value: '7_dias', label: '7 días antes' },
  { value: 'personalizado', label: 'Personalizado' },
]

const CORTE_OPTIONS = [
  { value: 'al_vencer', label: 'Al vencer' },
  { value: 'despues_gracia', label: 'Después de días de gracia' },
  { value: 'un_mes_vencido', label: '1 mes vencido' },
  { value: 'manual', label: 'Manual' },
  { value: 'no_aplicar', label: 'No aplicar corte' },
]

/** Orden solo visual en Facturación maestro: Ciclo 30 arriba, Ciclo 15 abajo */
const CICLOS_ORDEN_PANTALLA = ['CICLO_30', 'CICLO_15']

const ciclosOrdenadosVista = computed(() => {
  return [...ciclos.value].sort((a, b) => {
    const ia = CICLOS_ORDEN_PANTALLA.indexOf(a.codigo)
    const ib = CICLOS_ORDEN_PANTALLA.indexOf(b.codigo)
    const pa = ia === -1 ? 99 : ia
    const pb = ib === -1 ? 99 : ib
    if (pa !== pb) return pa - pb
    return String(a.nombre ?? '').localeCompare(String(b.nombre ?? ''), 'es')
  })
})

const ciclosActivos = computed(() => ciclos.value.filter((c) => c.estado === 'activo'))

const ciclosActivosCount = computed(() => ciclosActivos.value.length)

const selectedCycle = computed(() =>
  ciclosOrdenadosVista.value.find((c) => c.id === selectedCycleId.value) ?? null,
)

const selectedCycleForm = computed(() =>
  selectedCycle.value ? editForms[selectedCycle.value.id] ?? null : null,
)

const ciclosActivosParaSimular = computed(() => ciclosActivos.value)

const processOptions = computed(() => {
  const items = ciclosActivos.value.map((c) => ({
    value: c.codigo,
    label: `Procesar ${c.nombre}`,
  }))
  items.push({ value: 'all', label: 'Procesar todos los ciclos activos' })
  return items
})

function cycleEstado(cycle) {
  return editForms[cycle.id]?.estado ?? cycle.estado
}

function cycleIsInactive(cycle) {
  return cycleEstado(cycle) !== 'activo'
}

function cycleEstadoBadge(cycle) {
  return cycleIsInactive(cycle) ? 'badge-inactive' : 'badge-green'
}

function cycleEstadoLabel(cycle) {
  return cycleIsInactive(cycle) ? 'Inactivo' : 'Activo'
}

function selectCycle(cycle) {
  selectedCycleId.value = cycle?.id ?? null
}

function cycleCrearFacturaLabel(cycle) {
  const form = editForms[cycle.id]
  const modo = form?.crear_factura_modo ?? cycle.crear_factura_modo
  return CREAR_FACTURA_OPTIONS.find((o) => o.value === modo)?.label ?? modo ?? '—'
}

function cycleDiaPago(cycle) {
  const form = editForms[cycle.id]
  return form?.dia_pago ?? cycle.dia_pago ?? cycle.dia_generacion_factura ?? '—'
}

function cycleDiasGracia(cycle) {
  const form = editForms[cycle.id]
  return form?.dias_gracia ?? cycle.dias_gracia ?? 0
}

function activateSelectedCycle() {
  if (!selectedCycle.value || !cycleIsInactive(selectedCycle.value)) return
  requestToggleEstado(selectedCycle.value)
}

function inactivateSelectedCycle() {
  if (!selectedCycle.value || cycleIsInactive(selectedCycle.value)) return
  requestToggleEstado(selectedCycle.value)
}

function saveSelectedCycle() {
  if (!selectedCycle.value) return
  requestSaveCycle(selectedCycle.value)
}

const createPreview = computed(() => computeCyclePreview(createForm))

const emptyPreview = {
  fecha_pago_label: '—',
  fecha_crear_label: '—',
  fecha_corte_label: '—',
  periodo_label: '—',
  gracia_label: '—',
}

function cyclePreview(cycleId) {
  const form = editForms[cycleId]
  if (form) return computeCyclePreview(form)
  const c = ciclos.value.find((x) => x.id === cycleId)
  if (c?.resumen_preview) {
    return {
      fecha_pago_label: c.resumen_preview.fecha_pago_label ?? '—',
      fecha_crear_label: c.resumen_preview.fecha_crear_label ?? '—',
      fecha_corte_label: c.resumen_preview.fecha_corte_label ?? '—',
      periodo_label: c.resumen_preview.periodo_label ?? '—',
      gracia_label: c.resumen_preview.gracia_label ?? '—',
    }
  }
  return emptyPreview
}

function cycleHelpText(cycle) {
  const dia = cycle.dia_pago ?? cycle.dia_generacion_factura
  if (cycle.codigo === 'CICLO_15') return 'Instalaciones del día 1 al 15.'
  if (cycle.codigo === 'CICLO_30') return 'Instalaciones del día 16 al último día del mes.'
  return `Día de pago: ${dia}`
}

function closeGuide() {
  guideModal.value = null
}

function openGuideFromSaved(cycle) {
  const p = cyclePreview(cycle.id)
  guideModal.value = {
    title: `${cycle.nombre} guardado correctamente`,
    details: [
      { label: 'Día de pago / vencimiento', value: p.fecha_pago_label },
      { label: 'Crear factura', value: p.fecha_crear_label },
      { label: 'Periodo facturado', value: p.periodo_label },
      { label: 'Días de gracia', value: p.gracia_label },
      { label: 'Fecha de corte estimada', value: p.fecha_corte_label },
      { label: 'Tipo facturación', value: cycle.tipo_facturacion === 'postpago' ? 'Postpago' : 'Prepago' },
      { label: 'IGV', value: `${cycle.igv_porcentaje}%` },
    ],
  }
}

function syncFormFromCycle(c) {
  if (!c?.id) return
  editForms[c.id] = defaultCycleForm(c)
}

function extractSaveError(err) {
  const body = err.response?.data
  if (!body) return 'No se pudo guardar el ciclo.'
  if (body.message) return body.message
  if (body.errors) {
    const first = Object.values(body.errors).flat()[0]
    if (first) return first
  }
  return 'No se pudo guardar el ciclo.'
}

function extractApiError(err, fallback) {
  const body = err.response?.data
  if (!body) return fallback
  if (body.message) return body.message
  if (body.errors) {
    const first = Object.values(body.errors).flat()[0]
    if (first) return first
  }
  return fallback
}

function syncConfigFromData(data) {
  if (!data) return
  configForm.modo_facturacion = data.modo_facturacion ?? 'prepago'
  configForm.moneda = data.moneda ?? 'PEN'
  configForm.igv_porcentaje = data.igv_porcentaje ?? 18
  configForm.facturacion_automatica = Boolean(data.facturacion_automatica)
  configForm.corte_automatico = Boolean(data.corte_automatico)
  configForm.estado = data.estado ?? 'activo'
  const maxSvc = Number(data.max_servicios_por_abonado ?? 2)
  configForm.max_servicios_por_abonado = Number.isFinite(maxSvc) ? Math.min(10, Math.max(1, maxSvc)) : 2
}

function buildConfigSavePayload() {
  return {
    modo_facturacion: configForm.modo_facturacion,
    moneda: configForm.moneda,
    igv_porcentaje: Number(configForm.igv_porcentaje),
    facturacion_automatica: Boolean(configForm.facturacion_automatica),
    corte_automatico: false,
    estado: configForm.estado,
  }
}

function openProcessModal() {
  if (!processOptions.value.length) {
    error.value = 'No hay ciclos activos para procesar.'
    return
  }
  processChoice.value = processOptions.value[0]?.value ?? 'all'
  processModalOpen.value = true
}

function closeProcessModal() {
  if (processing.value) return
  processModalOpen.value = false
}

function openCreateModal() {
  Object.assign(createForm, defaultCycleForm({
    nombre: 'Nuevo ciclo',
    codigo: `CICLO_${Date.now().toString().slice(-4)}`,
    dia_pago: 20,
  }))
  createModalOpen.value = true
}

function closeCreateModal() {
  if (creating.value) return
  createModalOpen.value = false
}

function initForms(list) {
  list.forEach((c) => syncFormFromCycle(c))
}

function applyCycleUpdate(updated) {
  if (!updated?.id) return
  const idx = ciclos.value.findIndex((c) => c.id === updated.id)
  if (idx !== -1) {
    ciclos.value[idx] = updated
  } else {
    ciclos.value.push(updated)
  }
  syncFormFromCycle(updated)
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await billingApi.getCiclos()
    ciclos.value = data.data?.ciclos ?? []
    sinCiclosActivos.value = Boolean(data.data?.sin_ciclos_activos)
    syncConfigFromData(data.data?.configuracion)
    initForms(ciclos.value)
    const firstActive = ciclosActivos.value[0]
    if (firstActive) {
      simForm.ciclo_id = firstActive.id
    } else {
      simForm.ciclo_id = null
    }
  } catch {
    error.value = 'No se pudieron cargar los ciclos.'
  } finally {
    loading.value = false
  }
}

function buildPoliticaSavePayload() {
  const max = Number(configForm.max_servicios_por_abonado)
  return {
    max_servicios_por_abonado: Number.isFinite(max) ? Math.min(10, Math.max(1, Math.round(max))) : 2,
  }
}

async function savePoliticaComercial() {
  if (!auth.isAdmin) return
  savingConfig.value = true
  error.value = ''
  try {
    const { data } = await billingApi.saveConfig(buildPoliticaSavePayload())
    if (!data?.success || !data?.data) {
      goToast.error(data?.message ?? 'El servidor no confirmó el guardado.')
      return
    }
    syncConfigFromData(data.data)
    goToast.success(data.message ?? 'Política comercial guardada.')
  } catch (e) {
    goToast.apiError(e, 'No se pudo guardar la política comercial.')
  } finally {
    savingConfig.value = false
  }
}

async function saveConfig(successMessage = 'Configuración general guardada.') {
  if (!auth.isAdmin) return false
  savingConfig.value = true
  error.value = ''
  try {
    const { data } = await billingApi.saveConfig(buildConfigSavePayload())
    if (!data?.success || !data?.data) {
      goToast.error(data?.message ?? 'El servidor no confirmó el guardado.')
      return false
    }
    syncConfigFromData(data.data)
    goToast.success(data.message ?? successMessage)
    return true
  } catch (e) {
    goToast.apiError(e, 'No se pudo guardar la configuración general.')
    return false
  } finally {
    savingConfig.value = false
  }
}

async function setFacturacionAutomatica(enabled) {
  if (!auth.isAdmin || savingConfig.value) return
  const next = Boolean(enabled)
  const previous = Boolean(configForm.facturacion_automatica)
  if (previous === next) return

  configForm.facturacion_automatica = next
  const ok = await saveConfig(
    next
      ? 'Facturación automática activada.'
      : 'Facturación automática desactivada.',
  )
  if (!ok) {
    configForm.facturacion_automatica = previous
  }
}

async function runProcess() {
  if (!auth.isAdmin) return
  processing.value = true
  error.value = ''
  try {
    const { data } = await billingApi.procesarAhora({ ciclo: processChoice.value })
    if (!data?.success) {
      goToast.error(data?.message ?? 'No se pudo procesar la facturación.')
      return
    }
    const r = data.data ?? {}
    if (!r.ejecutado) {
      goToast.warn(r.motivo ?? 'No se ejecutó ningún ciclo.')
      return
    }
    processModalOpen.value = false
    goToast.success(`${data.message ?? 'Proceso ejecutado.'} Creadas: ${r.creadas ?? 0}. Omitidas: ${r.omitidas ?? 0}.`)
  } catch (e) {
    goToast.apiError(e, 'No se pudo procesar la facturación.')
  } finally {
    processing.value = false
  }
}

async function persistCycle(cycle, payload, { showGuide = true } = {}) {
  savingId.value = cycle.id
  togglingId.value = cycle.id
  error.value = ''
  try {
    const { data } = await billingApi.updateCiclo(cycle.id, payload)
    if (!data?.success || !data?.data) {
      goToast.error(data?.message ?? 'El servidor no confirmó el guardado.')
      return false
    }
    applyCycleUpdate(data.data)
    sinCiclosActivos.value = ciclosActivosCount.value === 0
    if (showGuide) {
      openGuideFromSaved(data.data)
    } else {
      goToast.success(`Ciclo «${data.data.nombre}» actualizado (${data.data.estado === 'activo' ? 'Activo' : 'Inactivo'}).`)
    }
    return true
  } catch (e) {
    goToast.error(extractSaveError(e))
    return false
  } finally {
    savingId.value = null
    togglingId.value = null
  }
}

function requestSaveCycle(cycle) {
  if (!auth.isAdmin) return
  if (cycleIsInactive(cycle)) return
  const form = editForms[cycle.id]
  if (!form) {
    goToast.error('No hay datos del ciclo para guardar.')
    return
  }
  const wasActive = cycle.estado === 'activo'
  const goingInactive = form.estado === 'inactivo' && wasActive
  if (goingInactive && cycle.clientes_asignados > 0) {
    pendingSaveCycle.value = cycle
    inactivateModal.value = { mode: 'save', cycle, clientes: cycle.clientes_asignados }
    return
  }
  persistCycle(cycle, buildCyclePayload(form))
}

async function confirmInactivateAnyway() {
  const modal = inactivateModal.value
  if (!modal?.cycle) return
  const cycle = modal.cycle
  inactivateModal.value = null
  pendingSaveCycle.value = null

  if (modal.mode === 'toggle') {
    const payload = buildCyclePayload({ ...editForms[cycle.id], estado: 'inactivo' })
    await persistCycle(cycle, payload, { showGuide: false })
    return
  }

  const form = editForms[cycle.id]
  if (form) {
    await persistCycle(cycle, buildCyclePayload(form), { showGuide: true })
  }
}

function requestToggleEstado(cycle) {
  if (!auth.isAdmin || togglingId.value) return
  const current = editForms[cycle.id]?.estado ?? cycle.estado
  const next = current === 'activo' ? 'inactivo' : 'activo'

  if (next === 'activo') {
    editForms[cycle.id].estado = 'activo'
    persistCycle(cycle, buildCyclePayload(editForms[cycle.id]), { showGuide: false })
    return
  }

  if (cycle.clientes_asignados > 0) {
    inactivateModal.value = { mode: 'toggle', cycle, clientes: cycle.clientes_asignados }
    return
  }

  editForms[cycle.id].estado = 'inactivo'
  persistCycle(cycle, buildCyclePayload(editForms[cycle.id]), { showGuide: false })
}

async function deleteCycle(cycle) {
  if (!auth.isAdmin) return
  togglingId.value = cycle.id
  error.value = ''
  try {
    const { data } = await billingApi.deleteCiclo(cycle.id)
    if (!data?.success) {
      goToast.error(data?.message ?? 'No se pudo eliminar.')
      return
    }
    ciclos.value = ciclos.value.filter((c) => c.id !== cycle.id)
    delete editForms[cycle.id]
    if (selectedCycleId.value === cycle.id) {
      selectedCycleId.value = null
    }
    deleteModal.value = null
    goToast.success('Ciclo eliminado.')
    sinCiclosActivos.value = ciclosActivosCount.value === 0
  } catch (e) {
    goToast.apiError(e, 'No se pudo eliminar el ciclo.')
  } finally {
    togglingId.value = null
  }
}

function requestDelete(cycle) {
  if (!cycle.puede_eliminarse) {
    goToast.warn('No se puede eliminar este ciclo porque tiene clientes o facturas asociadas. Puedes inactivarlo.')
    return
  }
  deleteModal.value = cycle
}

async function createCycle() {
  if (!auth.isAdmin) return
  creating.value = true
  error.value = ''
  try {
    const { data } = await billingApi.createCiclo(buildCyclePayload(createForm))
    if (!data?.success || !data?.data) {
      goToast.error(data?.message ?? 'No se pudo crear el ciclo.')
      return
    }
    applyCycleUpdate(data.data)
    createModalOpen.value = false
    goToast.success(`Ciclo "${data.data.nombre}" creado correctamente.`)
    openGuideFromSaved(data.data)
  } catch (e) {
    goToast.error(extractSaveError(e))
  } finally {
    creating.value = false
  }
}

async function simulate() {
  simulating.value = true
  error.value = ''
  try {
    const { data } = await billingApi.simularCiclo({
      ciclo_id: simForm.ciclo_id,
      mes: simForm.mes,
      anio: simForm.anio,
    })
    simResult.value = data.data
  } catch (e) {
    goToast.apiError(e, 'No se pudo simular.')
  } finally {
    simulating.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content tech-module billing-maestro" data-module="tech">
    <ModuleHeader
      eyebrow="Ajustes"
      title="Facturación maestro"
      subtitle="Configuración central de ciclos, reglas y parámetros de facturación."
    >
      <template #actions>
        <button v-if="auth.isAdmin" type="button" class="tech-btn tech-btn--primary" @click="openCreateModal">
          + Nuevo ciclo
        </button>
        <button type="button" class="tech-btn" :disabled="loading" @click="load">Actualizar</button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="tech-module__feedback tech-module__feedback--error">{{ error }}</div>
    <div v-if="!loading && sinCiclosActivos" class="tech-module__feedback tech-module__feedback--warn">
      No hay ciclos activos. La facturación automática no podrá generar facturas hasta que actives al menos un ciclo.
    </div>

    <div v-if="loading" class="billing-maestro__stack">
      <section class="billing-panel">
        <div class="billing-panel__body">
          <div class="tech-empty">Cargando configuración...</div>
        </div>
      </section>
    </div>

    <div v-else class="billing-maestro__stack">
      <div class="billing-top-row">
        <!-- Control de facturación -->
        <section class="billing-panel">
          <header class="billing-panel__head">
            <h2 class="billing-panel__title">Control de facturación</h2>
          </header>
          <div class="billing-panel__body">
            <div class="billing-control-row">
              <span class="bill-label !mb-0">Facturación automática</span>
              <span
                :class="[
                  'badge text-[10px]',
                  configForm.facturacion_automatica ? 'badge-green' : 'badge-red',
                ]"
              >
                {{ configForm.facturacion_automatica ? 'Activa' : 'Inactiva' }}
              </span>
            </div>
            <div v-if="auth.isAdmin" class="billing-control-actions">
              <button
                type="button"
                class="tech-btn tech-btn--primary"
                :disabled="savingConfig || configForm.facturacion_automatica"
                @click="setFacturacionAutomatica(true)"
              >
                Activar
              </button>
              <button
                type="button"
                class="tech-btn"
                :disabled="savingConfig || !configForm.facturacion_automatica"
                @click="setFacturacionAutomatica(false)"
              >
                Desactivar
              </button>
              <button type="button" class="tech-btn" @click="openProcessModal">
                Procesar ahora
              </button>
            </div>
          </div>
        </section>

        <!-- Política comercial -->
        <section class="billing-panel">
          <header class="billing-panel__head">
            <div>
              <h2 class="billing-panel__title">Política comercial</h2>
              <p class="billing-panel-sub">Límite global de servicios por abonado (no depende de ciclos).</p>
            </div>
          </header>
          <div class="billing-panel__body">
            <form class="billing-politica-row" @submit.prevent="savePoliticaComercial">
              <div class="billing-politica-field">
                <label class="bill-label">Máximo de servicios por abonado</label>
                <select
                  v-model.number="configForm.max_servicios_por_abonado"
                  class="input !py-1.5 !text-sm"
                  :disabled="!auth.isAdmin"
                >
                  <option v-for="n in 10" :key="n" :value="n">{{ n }}</option>
                </select>
              </div>
              <button
                v-if="auth.isAdmin"
                type="submit"
                class="tech-btn tech-btn--primary"
                :disabled="savingConfig"
              >
                {{ savingConfig ? 'Guardando...' : 'Guardar cambios' }}
              </button>
            </form>
          </div>
        </section>
      </div>

      <!-- Ciclos: lista -->
      <section class="billing-panel">
        <header class="billing-panel__head">
          <h2 class="billing-panel__title">Ciclos de facturación</h2>
          <div v-if="auth.isAdmin" class="billing-panel__actions">
            <button
              type="button"
              class="tech-btn tech-btn--primary"
              :disabled="!selectedCycle || !cycleIsInactive(selectedCycle) || togglingId === selectedCycle?.id"
              @click="activateSelectedCycle"
            >
              Activar
            </button>
            <button
              type="button"
              class="tech-btn"
              :disabled="!selectedCycle || cycleIsInactive(selectedCycle) || togglingId === selectedCycle?.id"
              @click="inactivateSelectedCycle"
            >
              Inactivar
            </button>
            <button
              type="button"
              class="tech-btn tech-btn--primary"
              :disabled="!selectedCycle || cycleIsInactive(selectedCycle) || savingId === selectedCycle?.id"
              @click="saveSelectedCycle"
            >
              {{ savingId === selectedCycle?.id ? 'Guardando...' : 'Guardar cambios' }}
            </button>
          </div>
        </header>
        <div class="billing-panel__body">
          <div v-if="!ciclosOrdenadosVista.length" class="tech-empty">
            No hay ciclos registrados.
          </div>
          <div v-else class="overflow-x-auto billing-cycles-table">
            <table class="tech-table">
              <thead>
                <tr>
                  <th class="w-8">#</th>
                  <th>Ciclo</th>
                  <th>Código</th>
                  <th>Día de pago</th>
                  <th>Crear factura</th>
                  <th>Días de gracia</th>
                  <th>Corte estimado</th>
                  <th>Estado</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(cycle, idx) in ciclosOrdenadosVista"
                  :key="cycle.id"
                  class="tech-row billing-cycle-row"
                  :class="{ 'tech-row--selected': selectedCycleId === cycle.id }"
                  @click="selectCycle(cycle)"
                >
                  <td class="tech-table__num">{{ idx + 1 }}</td>
                  <td class="font-medium">{{ editForms[cycle.id]?.nombre ?? cycle.nombre }}</td>
                  <td class="tech-table__mono">{{ editForms[cycle.id]?.codigo ?? cycle.codigo }}</td>
                  <td>{{ cycleDiaPago(cycle) }}</td>
                  <td>{{ cycleCrearFacturaLabel(cycle) }}</td>
                  <td>{{ cycleDiasGracia(cycle) }}</td>
                  <td class="text-xs text-gray-600">{{ cyclePreview(cycle.id).fecha_corte_label }}</td>
                  <td>
                    <span :class="['badge text-[10px]', cycleEstadoBadge(cycle)]">
                      {{ cycleEstadoLabel(cycle) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- Ciclos: detalle -->
      <section class="billing-panel billing-detail-panel">
        <header class="billing-panel__head">
          <div>
            <h2 class="billing-panel__title">
              {{ selectedCycle ? (selectedCycleForm?.nombre ?? selectedCycle.nombre) : 'Detalle del ciclo' }}
            </h2>
            <p v-if="selectedCycle" class="billing-panel-sub">
              {{ cycleHelpText(selectedCycle) }}
              · Clientes asignados: {{ selectedCycle.clientes_asignados }}
            </p>
          </div>
          <div v-if="auth.isAdmin && selectedCycle" class="billing-panel__actions">
            <button
              v-if="selectedCycle.puede_eliminarse"
              type="button"
              class="tech-btn tech-btn--danger"
              :disabled="togglingId === selectedCycle.id"
              @click="requestDelete(selectedCycle)"
            >
              Eliminar
            </button>
            <button
              type="button"
              class="tech-btn tech-btn--primary"
              :disabled="cycleIsInactive(selectedCycle) || savingId === selectedCycle.id"
              :title="cycleIsInactive(selectedCycle) ? 'Active el ciclo para guardar cambios' : undefined"
              @click="saveSelectedCycle"
            >
              {{ savingId === selectedCycle.id ? 'Guardando...' : 'Guardar cambios' }}
            </button>
          </div>
        </header>
        <div class="billing-panel__body billing-detail-body">
          <div v-if="!selectedCycle" class="tech-empty billing-detail-empty">
            Seleccione un ciclo para ver o editar su configuración.
          </div>

          <template v-else-if="auth.isAdmin && selectedCycleForm">
            <div
              v-if="cycleIsInactive(selectedCycle)"
              class="cycle-inactive-banner"
              role="status"
            >
              Este ciclo está inactivo. Actívelo para editar su configuración y usarlo en la generación de facturas.
            </div>

            <fieldset
              :disabled="cycleIsInactive(selectedCycle)"
              class="cycle-form-fieldset billing-detail-form border-0 p-0 m-0 min-w-0"
            >
              <div class="cycle-form-grid">
                <div>
                  <label class="bill-label">Nombre del ciclo</label>
                  <input v-model="selectedCycleForm.nombre" type="text" class="input !py-1.5 !text-sm" />
                </div>
                <div>
                  <label class="bill-label">Código interno</label>
                  <input
                    v-model="selectedCycleForm.codigo"
                    type="text"
                    class="input !py-1.5 !text-sm font-mono"
                    :disabled="selectedCycle.es_principal"
                  />
                </div>
                <div>
                  <label class="bill-label">Tipo de facturación</label>
                  <select v-model="selectedCycleForm.tipo_facturacion" class="input !py-1.5 !text-sm">
                    <option value="prepago">Prepago / Adelantado</option>
                    <option value="postpago">Postpago / Vencido</option>
                  </select>
                </div>
                <div>
                  <label class="bill-label">Día de pago / vencimiento</label>
                  <input v-model.number="selectedCycleForm.dia_pago" type="number" min="1" max="31" class="input !py-1.5 !text-sm" />
                </div>
                <div class="flex items-end pb-1">
                  <label
                    class="flex items-center gap-2 text-xs text-gray-700"
                    :class="cycleIsInactive(selectedCycle) ? 'cursor-not-allowed' : 'cursor-pointer'"
                  >
                    <input
                      v-model="selectedCycleForm.usar_ultimo_dia_si_no_existe"
                      type="checkbox"
                      class="rounded border-gray-300 text-primary accent-primary"
                    />
                    Último día si no existe
                  </label>
                </div>
                <div>
                  <label class="bill-label">Crear factura</label>
                  <select v-model="selectedCycleForm.crear_factura_modo" class="input !py-1.5 !text-sm">
                    <option v-for="o in CREAR_FACTURA_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
                  </select>
                </div>
                <div v-if="selectedCycleForm.crear_factura_modo === 'personalizado'">
                  <label class="bill-label">Días personalizados</label>
                  <input
                    v-model.number="selectedCycleForm.crear_factura_dias_personalizado"
                    type="number"
                    min="0"
                    max="60"
                    class="input !py-1.5 !text-sm"
                  />
                </div>
                <div>
                  <label class="bill-label">Días de gracia</label>
                  <input v-model.number="selectedCycleForm.dias_gracia" type="number" min="0" max="31" class="input !py-1.5 !text-sm" />
                </div>
                <div>
                  <label class="bill-label">Aplicar corte</label>
                  <select v-model="selectedCycleForm.aplicar_corte" class="input !py-1.5 !text-sm">
                    <option v-for="o in CORTE_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
                  </select>
                </div>
                <div>
                  <label class="bill-label">Bajar velocidad</label>
                  <select v-model="selectedCycleForm.bajar_velocidad" class="input !py-1.5 !text-sm">
                    <option :value="false">Desactivar</option>
                    <option :value="true">Activar</option>
                  </select>
                </div>
                <div>
                  <label class="bill-label">Tipo impuesto</label>
                  <select v-model="selectedCycleForm.tipo_impuesto" class="input !py-1.5 !text-sm">
                    <option value="incluido">Impuesto incluido</option>
                    <option value="adicional">Impuesto adicional</option>
                    <option value="sin_impuesto">Sin impuesto</option>
                  </select>
                </div>
                <div>
                  <label class="bill-label">IGV (%)</label>
                  <input
                    v-model.number="selectedCycleForm.igv_porcentaje"
                    type="number"
                    step="0.01"
                    class="input !py-1.5 !text-sm"
                    :class="{ 'bg-gray-50': selectedCycleForm.tipo_impuesto === 'sin_impuesto' }"
                    :disabled="selectedCycleForm.tipo_impuesto === 'sin_impuesto'"
                  />
                </div>
                <div>
                  <label class="bill-label">Impuesto 1 (%)</label>
                  <input
                    v-model="selectedCycleForm.impuesto_1"
                    type="number"
                    step="0.01"
                    class="input !py-1.5 !text-sm"
                    :class="{ 'bg-gray-50': selectedCycleForm.tipo_impuesto === 'sin_impuesto' }"
                    placeholder="Opcional"
                    :disabled="selectedCycleForm.tipo_impuesto === 'sin_impuesto'"
                  />
                </div>
                <div>
                  <label class="bill-label">Impuesto 2 (%)</label>
                  <input
                    v-model="selectedCycleForm.impuesto_2"
                    type="number"
                    step="0.01"
                    class="input !py-1.5 !text-sm"
                    :class="{ 'bg-gray-50': selectedCycleForm.tipo_impuesto === 'sin_impuesto' }"
                    placeholder="Opcional"
                    :disabled="selectedCycleForm.tipo_impuesto === 'sin_impuesto'"
                  />
                </div>
                <div>
                  <label class="bill-label">Impuesto 3 (%)</label>
                  <input
                    v-model="selectedCycleForm.impuesto_3"
                    type="number"
                    step="0.01"
                    class="input !py-1.5 !text-sm"
                    :class="{ 'bg-gray-50': selectedCycleForm.tipo_impuesto === 'sin_impuesto' }"
                    placeholder="Opcional"
                    :disabled="selectedCycleForm.tipo_impuesto === 'sin_impuesto'"
                  />
                </div>
                <div>
                  <label class="bill-label">Moneda</label>
                  <input v-model="selectedCycleForm.moneda" type="text" class="input !py-1.5 !text-sm bg-gray-50" disabled />
                </div>
                <div>
                  <label class="bill-label">Hora generación</label>
                  <input v-model="selectedCycleForm.hora_generacion" type="time" class="input !py-1.5 !text-sm" />
                </div>
                <div>
                  <label class="bill-label">Estado</label>
                  <select v-model="selectedCycleForm.estado" class="input !py-1.5 !text-sm">
                    <option value="activo">Activo</option>
                    <option value="inactivo">Inactivo</option>
                  </select>
                </div>
              </div>

              <CycleSummaryBoxes
                class="billing-preview-compact"
                :preview="cyclePreview(selectedCycle.id)"
                :attenuated="cycleIsInactive(selectedCycle)"
              />

              <div v-if="auth.isAdmin" class="billing-detail-footer">
                <button
                  type="button"
                  class="tech-btn tech-btn--primary"
                  :disabled="cycleIsInactive(selectedCycle) || savingId === selectedCycle.id"
                  :title="cycleIsInactive(selectedCycle) ? 'Active el ciclo para guardar cambios' : undefined"
                  @click="saveSelectedCycle"
                >
                  {{ savingId === selectedCycle.id ? 'Guardando...' : 'Guardar cambios' }}
                </button>
              </div>
            </fieldset>
          </template>

          <div v-else class="billing-detail-form">
            <CycleSummaryBoxes
              class="billing-preview-compact"
              :preview="selectedCycle.resumen_preview ?? cyclePreview(selectedCycle.id)"
              :attenuated="cycleIsInactive(selectedCycle)"
            />
          </div>
        </div>
      </section>

      <!-- Simular periodo -->
      <section class="billing-panel billing-sim-panel">
        <header class="billing-panel__head">
          <h2 class="billing-panel__title">Simular periodo</h2>
        </header>
        <div class="billing-panel__body">
          <div class="billing-sim-grid">
            <div>
              <label class="bill-label">Ciclo</label>
              <select v-model.number="simForm.ciclo_id" class="input !py-1.5 !text-sm" :disabled="!ciclosActivosParaSimular.length">
                <option v-for="c in ciclosActivosParaSimular" :key="c.id" :value="c.id">{{ c.nombre }}</option>
              </select>
              <p v-if="!ciclosActivosParaSimular.length" class="text-[11px] text-amber-700 mt-1">No hay ciclos activos para simular.</p>
            </div>
            <div>
              <label class="bill-label">Mes</label>
              <select v-model.number="simForm.mes" class="input !py-1.5 !text-sm">
                <option v-for="m in 12" :key="m" :value="m">{{ m }}</option>
              </select>
            </div>
            <div>
              <label class="bill-label">Año</label>
              <input v-model.number="simForm.anio" type="number" min="2020" max="2100" class="input !py-1.5 !text-sm" />
            </div>
            <div class="flex items-end">
              <button type="button" class="tech-btn" :disabled="simulating" @click="simulate">
                {{ simulating ? 'Calculando...' : 'Simular' }}
              </button>
            </div>
          </div>
          <div v-if="simResult" class="billing-sim-result">
            <p><strong>{{ simResult.ciclo_nombre }}</strong> — {{ simResult.mes_facturacion }}</p>
            <p>Generación: {{ fmt(simResult.fecha_generacion) }}</p>
            <p>Periodo: {{ simResult.periodo_label }}</p>
          </div>
        </div>
      </section>
    </div>

    <Teleport to="body">
      <div v-if="createModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4" @click.self="closeCreateModal">
        <div class="absolute inset-0 bg-black/40" />
        <div class="relative bg-white rounded-2xl border border-primary/15 shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
          <div class="px-5 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-bold text-gray-900">Nuevo ciclo de facturación</h3>
            <button type="button" class="text-gray-400" @click="closeCreateModal">✕</button>
          </div>
          <form class="px-5 py-4 space-y-3" @submit.prevent="createCycle">
            <div class="cycle-form-grid">
              <div>
                <label class="bill-label">Nombre</label>
                <input v-model="createForm.nombre" type="text" class="input !py-1.5 !text-sm" required />
              </div>
              <div>
                <label class="bill-label">Código</label>
                <input v-model="createForm.codigo" type="text" class="input !py-1.5 !text-sm font-mono" required />
              </div>
              <div>
                <label class="bill-label">Día de pago</label>
                <input v-model.number="createForm.dia_pago" type="number" min="1" max="31" class="input !py-1.5 !text-sm" />
              </div>
              <div>
                <label class="bill-label">Crear factura</label>
                <select v-model="createForm.crear_factura_modo" class="input !py-1.5 !text-sm">
                  <option v-for="o in CREAR_FACTURA_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
                </select>
              </div>
            </div>
            <CycleSummaryBoxes :preview="createPreview" />
            <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
              <button type="button" class="btn-secondary !text-xs" @click="closeCreateModal">Cancelar</button>
              <button type="submit" class="btn-primary !text-xs" :disabled="creating">{{ creating ? 'Creando...' : 'Crear ciclo' }}</button>
            </div>
          </form>
        </div>
      </div>

      <div v-if="processModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4" @click.self="closeProcessModal">
        <div class="absolute inset-0 bg-black/40" />
        <div class="relative bg-white rounded-2xl border border-primary/15 shadow-xl w-full max-w-md">
          <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-900">Procesar ahora</h3>
          </div>
          <div class="px-5 py-4 space-y-2">
            <label
              v-for="opt in processOptions"
              :key="opt.value"
              class="flex items-center gap-2 p-2.5 rounded-lg border cursor-pointer text-sm"
              :class="processChoice === opt.value ? 'border-primary/30 bg-primary/5' : 'border-gray-100'"
            >
              <input v-model="processChoice" type="radio" :value="opt.value" class="text-primary accent-primary" />
              {{ opt.label }}
            </label>
          </div>
          <div class="px-5 py-3 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" class="btn-secondary !text-xs" @click="closeProcessModal">Cancelar</button>
            <button type="button" class="btn-primary !text-xs" :disabled="processing" @click="runProcess">
              {{ processing ? 'Procesando...' : 'Ejecutar' }}
            </button>
          </div>
        </div>
      </div>

      <div v-if="inactivateModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="inactivateModal = null">
        <div class="bg-white rounded-2xl border border-amber-200 shadow-xl w-full max-w-md p-5">
          <h3 class="text-sm font-bold text-gray-900 mb-2">Inactivar ciclo</h3>
          <p class="text-sm text-gray-700 leading-relaxed">
            Este ciclo tiene <strong>{{ inactivateModal.clientes }}</strong> cliente(s) asignado(s).
            Al inactivarlo no se generarán nuevas facturas para esos clientes hasta reasignarlos a otro ciclo o reactivar este ciclo.
          </p>
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="btn-secondary !text-xs" @click="inactivateModal = null; pendingSaveCycle = null">Cancelar</button>
            <button type="button" class="btn-primary !text-xs" :disabled="togglingId" @click="confirmInactivateAnyway">Inactivar de todos modos</button>
          </div>
        </div>
      </div>

      <div v-if="deleteModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="deleteModal = null">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-xl w-full max-w-sm p-5">
          <h3 class="text-sm font-bold text-gray-900 mb-2">Eliminar ciclo</h3>
          <p class="text-sm text-gray-600">¿Eliminar «{{ deleteModal.nombre }}»? Esta acción no se puede deshacer.</p>
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="btn-secondary !text-xs" @click="deleteModal = null">Cancelar</button>
            <button type="button" class="btn-primary !text-xs !bg-red-600" :disabled="togglingId" @click="deleteCycle(deleteModal)">Eliminar</button>
          </div>
        </div>
      </div>

      <div v-if="guideModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" @click.self="closeGuide">
        <div class="absolute inset-0 bg-black/40" />
        <div class="relative bg-white rounded-2xl border border-primary/15 shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
          <div class="px-5 py-4 border-b border-gray-100 flex justify-between">
            <div>
              <p class="text-[10px] font-semibold uppercase tracking-wide text-primary mb-1">Guía del ciclo</p>
              <h3 class="text-base font-bold text-gray-900">{{ guideModal.title }}</h3>
            </div>
            <button type="button" class="text-gray-400" @click="closeGuide">✕</button>
          </div>
          <div class="px-5 py-4 text-sm space-y-2">
            <div v-for="item in guideModal.details" :key="item.label" class="flex gap-2 text-xs bg-gray-50 rounded-lg px-3 py-2 border border-gray-100">
              <span class="font-semibold text-gray-800 shrink-0">{{ item.label }}:</span>
              <span class="text-gray-600">{{ item.value }}</span>
            </div>
          </div>
          <div class="px-5 py-3 border-t border-gray-100 flex justify-end">
            <button type="button" class="btn-primary !text-xs !py-2 !px-5" @click="closeGuide">Entendido</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.bill-label { @apply block text-[11px] font-medium text-gray-600 mb-1; }
.badge { @apply inline-flex px-2 py-0.5 rounded-md font-medium; }
.badge-primary { @apply bg-primary-50 text-primary border border-primary-200; }
.badge-neutral { @apply bg-gray-50 text-gray-600 border border-gray-100; }
.badge-green { @apply bg-green-50 text-green-700 border border-green-200; }
.badge-red { @apply bg-red-50 text-red-700 border border-red-100; }
.badge-inactive { @apply bg-red-50 text-red-700 border border-red-200 font-semibold; }

/*
 * billing-panel: mismo look que tech-panel, pero SIN height/max-height/overflow
 * del CSS global NOC (que aplastaba el detalle del ciclo).
 */
.billing-maestro.tech-module {
  display: block !important;
  min-height: auto !important;
  height: auto !important;
  overflow: visible !important;
}

.billing-maestro__stack {
  display: flex;
  flex-direction: column;
  gap: 0.875rem;
  padding: 0 0.125rem 1.5rem;
  height: auto;
  min-height: auto;
}

.billing-top-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 0.875rem;
  align-items: stretch;
}

.billing-top-row > .billing-panel {
  min-width: 0;
  height: 100%;
}

.billing-control-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin-top: 0.75rem;
}

@media (max-width: 900px) {
  .billing-top-row {
    grid-template-columns: 1fr;
  }
}

.billing-panel {
  display: block;
  height: auto;
  max-height: none;
  min-height: 0;
  overflow: visible;
  background: var(--tech-surface, #fff);
  border: 1px solid var(--tech-border, #e5e7eb);
  border-radius: var(--tech-radius, 0.75rem);
  box-shadow: var(--tech-shadow-panel, 0 1px 3px rgba(15, 23, 42, 0.08));
}

.billing-panel::before {
  content: '';
  display: block;
  height: 3px;
  background: linear-gradient(90deg, var(--tech-primary-deep, #0a2d6b) 0%, var(--tech-primary, #2563eb) 55%, var(--tech-cyan, #06b6d4) 100%);
  border-radius: var(--tech-radius, 0.75rem) var(--tech-radius, 0.75rem) 0 0;
}

.billing-panel__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.55rem 0.85rem;
  background: linear-gradient(180deg, var(--go-primary-soft, #e8f1ff) 0%, color-mix(in srgb, var(--go-primary-soft, #e8f1ff) 70%, white) 100%);
  border-bottom: 1px solid var(--tech-border, #e5e7eb);
}

.billing-panel__title {
  margin: 0;
  font-size: 0.6875rem;
  font-weight: 800;
  letter-spacing: 0.07em;
  text-transform: uppercase;
  color: var(--tech-primary-deep, #0a2d6b);
}

.billing-panel__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.4rem;
}

.billing-panel__body {
  display: block;
  height: auto;
  max-height: none;
  min-height: 0;
  overflow: visible;
  padding: 0.85rem;
  background: var(--tech-surface, #fff);
}

.billing-detail-panel,
.billing-detail-body,
.billing-detail-form {
  height: auto;
  max-height: none;
  min-height: 0;
  overflow: visible;
}

.billing-detail-empty {
  min-height: 4.5rem;
}

.billing-detail-form {
  display: block;
  width: 100%;
}

.billing-detail-form .cycle-form-grid {
  margin-bottom: 0.75rem;
}

.billing-detail-footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
  padding-top: 0.75rem;
  margin-top: 0.75rem;
  border-top: 1px solid var(--tech-border, #e5e7eb);
}

.tech-module__feedback {
  margin-bottom: 0.75rem;
  border-radius: 0.75rem;
  padding: 0.65rem 0.85rem;
  font-size: 0.8125rem;
}

.tech-module__feedback--error {
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #991b1b;
}

.tech-module__feedback--warn {
  background: #fffbeb;
  border: 1px solid #fde68a;
  color: #92400e;
}

.billing-control-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
}

.billing-panel-sub {
  margin: 0.15rem 0 0;
  font-size: 0.75rem;
  color: #6b7280;
  line-height: 1.35;
}

.billing-politica-row {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 0.75rem;
}

.billing-politica-field {
  min-width: 12rem;
  max-width: 16rem;
}

.billing-cycle-row {
  cursor: pointer;
}

.billing-cycles-table :deep(.tech-row--selected td) {
  background: color-mix(in srgb, var(--go-primary, #2563eb) 10%, white);
}

.cycle-inactive-banner {
  @apply mb-3 rounded-lg border border-red-100 bg-red-50/80 px-3 py-2 text-[11px] leading-snug text-red-800;
}

.cycle-form-fieldset:disabled .bill-label {
  @apply text-gray-500;
}

.cycle-form-fieldset:disabled .input,
.cycle-form-fieldset:disabled select,
.cycle-form-fieldset:disabled input[type='time'],
.cycle-form-fieldset:disabled input[type='number'],
.cycle-form-fieldset:disabled input[type='text'] {
  @apply cursor-not-allowed bg-gray-100/90 border-gray-200 text-gray-600;
}

.cycle-form-grid {
  @apply grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-x-3 gap-y-2;
}

.billing-preview-compact {
  margin-top: 0.75rem;
}

.billing-preview-compact :deep(.cycle-summary-grid) {
  gap: 8px;
  margin-top: 0.5rem;
}

.billing-sim-panel {
  max-width: 40rem;
}

.billing-sim-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 0.7fr) minmax(0, 0.9fr) auto;
  gap: 0.75rem;
  align-items: end;
}

@media (max-width: 720px) {
  .billing-sim-grid {
    grid-template-columns: 1fr 1fr;
  }
}

.billing-sim-result {
  margin-top: 0.75rem;
  font-size: 0.75rem;
  line-height: 1.45;
  background: color-mix(in srgb, var(--go-primary, #2563eb) 6%, white);
  border: 1px solid color-mix(in srgb, var(--go-primary, #2563eb) 14%, #e5e7eb);
  border-radius: 0.5rem;
  padding: 0.55rem 0.7rem;
}
</style>
