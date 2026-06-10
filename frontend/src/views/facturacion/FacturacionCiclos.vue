<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import CycleSummaryBoxes from '@/components/facturacion/CycleSummaryBoxes.vue'
import billingApi from '@/services/billing'
import { useAuthStore } from '@/store/auth'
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
const configSuccess = ref('')
const processSuccess = ref('')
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
  configSuccess.value = ''
  try {
    const { data } = await billingApi.saveConfig(buildPoliticaSavePayload())
    if (!data?.success || !data?.data) {
      error.value = data?.message ?? 'El servidor no confirmó el guardado.'
      return
    }
    syncConfigFromData(data.data)
    configSuccess.value = data.message ?? 'Política comercial guardada.'
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo guardar la política comercial.')
  } finally {
    savingConfig.value = false
  }
}

async function saveConfig() {
  if (!auth.isAdmin) return
  savingConfig.value = true
  error.value = ''
  configSuccess.value = ''
  try {
    const { data } = await billingApi.saveConfig(buildConfigSavePayload())
    if (!data?.success || !data?.data) {
      error.value = data?.message ?? 'El servidor no confirmó el guardado.'
      return
    }
    syncConfigFromData(data.data)
    configSuccess.value = data.message ?? 'Configuración general guardada.'
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo guardar la configuración general.')
  } finally {
    savingConfig.value = false
  }
}

async function runProcess() {
  if (!auth.isAdmin) return
  processing.value = true
  error.value = ''
  processSuccess.value = ''
  try {
    const { data } = await billingApi.procesarAhora({ ciclo: processChoice.value })
    if (!data?.success) {
      error.value = data?.message ?? 'No se pudo procesar la facturación.'
      return
    }
    const r = data.data ?? {}
    if (!r.ejecutado) {
      error.value = r.motivo ?? 'No se ejecutó ningún ciclo.'
      return
    }
    processModalOpen.value = false
    processSuccess.value = `${data.message ?? 'Proceso ejecutado.'} Creadas: ${r.creadas ?? 0}. Omitidas: ${r.omitidas ?? 0}.`
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo procesar la facturación.')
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
      error.value = data?.message ?? 'El servidor no confirmó el guardado.'
      return false
    }
    applyCycleUpdate(data.data)
    sinCiclosActivos.value = ciclosActivosCount.value === 0
    if (showGuide) {
      openGuideFromSaved(data.data)
    } else {
      configSuccess.value = `Ciclo «${data.data.nombre}» actualizado (${data.data.estado === 'activo' ? 'Activo' : 'Inactivo'}).`
    }
    return true
  } catch (e) {
    error.value = extractSaveError(e)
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
    error.value = 'No hay datos del ciclo para guardar.'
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
      error.value = data?.message ?? 'No se pudo eliminar.'
      return
    }
    ciclos.value = ciclos.value.filter((c) => c.id !== cycle.id)
    delete editForms[cycle.id]
    deleteModal.value = null
    configSuccess.value = 'Ciclo eliminado.'
    sinCiclosActivos.value = ciclosActivosCount.value === 0
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo eliminar el ciclo.')
  } finally {
    togglingId.value = null
  }
}

function requestDelete(cycle) {
  if (!cycle.puede_eliminarse) {
    error.value = 'No se puede eliminar este ciclo porque tiene clientes o facturas asociadas. Puedes inactivarlo.'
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
      error.value = data?.message ?? 'No se pudo crear el ciclo.'
      return
    }
    applyCycleUpdate(data.data)
    createModalOpen.value = false
    configSuccess.value = `Ciclo "${data.data.nombre}" creado correctamente.`
    openGuideFromSaved(data.data)
  } catch (e) {
    error.value = extractSaveError(e)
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
    error.value = e.response?.data?.message ?? 'No se pudo simular.'
  } finally {
    simulating.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Ajustes"
      title="Facturación maestro"
      subtitle="Configuración central de ciclos, reglas y parámetros de facturación."
    >
      <template #actions>
        <button v-if="auth.isAdmin" type="button" class="btn-primary !text-xs !py-2 !px-3" @click="openCreateModal">
          + Nuevo ciclo
        </button>
        <button type="button" class="btn-secondary !text-xs" :disabled="loading" @click="load">Actualizar</button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error">{{ error }}</div>
    <div v-if="configSuccess" class="alert-success">{{ configSuccess }}</div>
    <div v-if="processSuccess" class="alert-success">{{ processSuccess }}</div>
    <div v-if="!loading && sinCiclosActivos" class="alert-error !bg-amber-50 !border-amber-200 !text-amber-900">
      No hay ciclos activos. La facturación automática no podrá generar facturas hasta que actives al menos un ciclo.
    </div>
    <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando...</div>

    <template v-else>
      <section class="section-card mb-3">
        <div class="card-header-go">
          <h2 class="card-header-go__title">Configuración general</h2>
          <span :class="['badge text-[10px]', configForm.estado === 'activo' ? 'badge-primary' : 'badge-neutral']">
            {{ configForm.estado === 'activo' ? 'Activo' : 'Inactivo' }}
          </span>
        </div>
        <form class="card-compact__body space-y-3" @submit.prevent="saveConfig">
          <div class="config-grid">
            <div>
              <label class="bill-label">Modo de facturación</label>
              <select v-model="configForm.modo_facturacion" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin">
                <option value="prepago">Prepago</option>
                <option value="postpago">Postpago</option>
              </select>
            </div>
            <div>
              <label class="bill-label">Moneda</label>
              <input v-model="configForm.moneda" type="text" class="input !py-1.5 !text-sm bg-gray-50" disabled />
            </div>
            <div>
              <label class="bill-label">IGV por defecto (%)</label>
              <input v-model.number="configForm.igv_porcentaje" type="number" step="0.01" min="0" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
            </div>
            <div>
              <label class="bill-label">Estado</label>
              <select v-model="configForm.estado" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin">
                <option value="activo">Activo</option>
                <option value="inactivo">Inactivo</option>
              </select>
            </div>
            <div class="config-toggle">
              <label class="bill-label">Facturación automática</label>
              <label class="toggle-row">
                <input v-model="configForm.facturacion_automatica" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" :disabled="!auth.isAdmin" />
                <span>{{ configForm.facturacion_automatica ? 'ON' : 'OFF' }}</span>
              </label>
            </div>
            <div class="config-toggle">
              <label class="bill-label">Corte automático futuro</label>
              <div class="toggle-row text-gray-400">
                <input type="checkbox" disabled class="rounded border-gray-200 opacity-50" />
                <span>Próximamente</span>
              </div>
            </div>
          </div>
          <div v-if="auth.isAdmin" class="flex flex-wrap gap-2 pt-1 border-t border-gray-100">
            <button type="submit" class="btn-primary !text-xs !py-2 !px-4 inline-flex items-center gap-1.5" :disabled="savingConfig">
              {{ savingConfig ? 'Guardando...' : 'Guardar configuración general' }}
            </button>
            <button type="button" class="btn-secondary !text-xs !py-2 !px-4" @click="openProcessModal">Procesar ahora</button>
          </div>
        </form>
      </section>

      <section class="section-card mb-3">
        <div class="card-header-go">
          <div>
            <h2 class="card-header-go__title">Política comercial</h2>
            <p class="card-header-go__subtitle">Configuración global del sistema (no depende de ciclos).</p>
          </div>
        </div>
        <form class="card-compact__body space-y-3" @submit.prevent="savePoliticaComercial">
          <div class="max-w-xs">
            <label class="bill-label">Máximo de servicios por abonado</label>
            <select
              v-model.number="configForm.max_servicios_por_abonado"
              class="input !py-1.5 !text-sm"
              :disabled="!auth.isAdmin"
            >
              <option v-for="n in 10" :key="n" :value="n">{{ n }}</option>
            </select>
            <p class="text-[11px] text-gray-500 mt-1 leading-snug">
              Define cuántos servicios puede tener como máximo un mismo abonado/documento.
              Este límite se aplica al registrar nuevos servicios para un mismo DNI/RUC.
            </p>
          </div>
          <div v-if="auth.isAdmin" class="flex flex-wrap gap-2 pt-1 border-t border-gray-100">
            <button type="submit" class="btn-primary !text-xs !py-2 !px-4" :disabled="savingConfig">
              {{ savingConfig ? 'Guardando...' : 'Guardar cambios' }}
            </button>
          </div>
        </form>
      </section>

      <div class="space-y-3 mb-3">
        <section
          v-for="cycle in ciclosOrdenadosVista"
          :key="cycle.id"
          class="cycle-card section-card"
          :class="{ 'cycle-card--inactive': cycleIsInactive(cycle) }"
        >
          <div class="card-header-go" :class="{ 'card-header-go--muted': cycleIsInactive(cycle) }">
            <div>
              <h2 class="card-header-go__title">{{ editForms[cycle.id]?.nombre ?? cycle.nombre }}</h2>
              <p class="card-header-go__subtitle" :class="{ '!text-primary': !cycleIsInactive(cycle) }">{{ cycleHelpText(cycle) }}</p>
              <p class="card-header-go__meta">{{ editForms[cycle.id]?.codigo ?? cycle.codigo }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <span :class="['badge text-[10px]', cycleEstadoBadge(cycle)]">{{ cycleEstadoLabel(cycle) }}</span>
              <button
                v-if="auth.isAdmin"
                type="button"
                class="btn-secondary !text-[10px] !py-1 !px-2"
                :disabled="togglingId === cycle.id"
                @click="requestToggleEstado(cycle)"
              >
                {{ cycleIsInactive(cycle) ? 'Activar' : 'Inactivar' }}
              </button>
            </div>
          </div>

          <form v-if="auth.isAdmin && editForms[cycle.id]" class="cycle-form cycle-card__body" @submit.prevent="requestSaveCycle(cycle)">
            <div
              v-if="cycleIsInactive(cycle)"
              class="cycle-inactive-banner"
              role="status"
            >
              Este ciclo está inactivo. Actívelo para editar su configuración y usarlo en la generación de facturas.
            </div>

            <fieldset :disabled="cycleIsInactive(cycle)" class="cycle-form-fieldset border-0 p-0 m-0 min-w-0">
              <div class="cycle-form-grid">
                <div>
                  <label class="bill-label">Nombre del ciclo</label>
                  <input v-model="editForms[cycle.id].nombre" type="text" class="input !py-1.5 !text-sm" />
                </div>
                <div>
                  <label class="bill-label">Código interno</label>
                  <input v-model="editForms[cycle.id].codigo" type="text" class="input !py-1.5 !text-sm font-mono" :disabled="cycle.es_principal" />
                </div>
                <div>
                  <label class="bill-label">Tipo de facturación</label>
                  <select v-model="editForms[cycle.id].tipo_facturacion" class="input !py-1.5 !text-sm">
                    <option value="prepago">Prepago / Adelantado</option>
                    <option value="postpago">Postpago / Vencido</option>
                  </select>
                </div>
                <div>
                  <label class="bill-label">Día de pago / vencimiento</label>
                  <input v-model.number="editForms[cycle.id].dia_pago" type="number" min="1" max="31" class="input !py-1.5 !text-sm" />
                </div>
                <div class="flex items-end pb-1">
                  <label class="flex items-center gap-2 text-xs text-gray-700" :class="cycleIsInactive(cycle) ? 'cursor-not-allowed' : 'cursor-pointer'">
                    <input v-model="editForms[cycle.id].usar_ultimo_dia_si_no_existe" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" />
                    Último día si no existe
                  </label>
                </div>
                <div>
                  <label class="bill-label">Crear factura</label>
                  <select v-model="editForms[cycle.id].crear_factura_modo" class="input !py-1.5 !text-sm">
                    <option v-for="o in CREAR_FACTURA_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
                  </select>
                </div>
                <div v-if="editForms[cycle.id].crear_factura_modo === 'personalizado'">
                  <label class="bill-label">Días personalizados</label>
                  <input v-model.number="editForms[cycle.id].crear_factura_dias_personalizado" type="number" min="0" max="60" class="input !py-1.5 !text-sm" />
                </div>
                <div>
                  <label class="bill-label">Días de gracia</label>
                  <input v-model.number="editForms[cycle.id].dias_gracia" type="number" min="0" max="31" class="input !py-1.5 !text-sm" />
                </div>
                <div>
                  <label class="bill-label">Aplicar corte</label>
                  <select v-model="editForms[cycle.id].aplicar_corte" class="input !py-1.5 !text-sm">
                    <option v-for="o in CORTE_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
                  </select>
                </div>
                <div>
                  <label class="bill-label">Bajar velocidad</label>
                  <select v-model="editForms[cycle.id].bajar_velocidad" class="input !py-1.5 !text-sm">
                    <option :value="false">Desactivar</option>
                    <option :value="true">Activar</option>
                  </select>
                </div>
                <div>
                  <label class="bill-label">Tipo impuesto</label>
                  <select v-model="editForms[cycle.id].tipo_impuesto" class="input !py-1.5 !text-sm">
                    <option value="incluido">Impuesto incluido</option>
                    <option value="adicional">Impuesto adicional</option>
                    <option value="sin_impuesto">Sin impuesto</option>
                  </select>
                </div>
                <div>
                  <label class="bill-label">IGV (%)</label>
                  <input v-model.number="editForms[cycle.id].igv_porcentaje" type="number" step="0.01" class="input !py-1.5 !text-sm" />
                </div>
                <div>
                  <label class="bill-label">Impuesto 1 (%)</label>
                  <input v-model="editForms[cycle.id].impuesto_1" type="number" step="0.01" class="input !py-1.5 !text-sm" placeholder="Opcional" />
                </div>
                <div>
                  <label class="bill-label">Impuesto 2 (%)</label>
                  <input v-model="editForms[cycle.id].impuesto_2" type="number" step="0.01" class="input !py-1.5 !text-sm" placeholder="Opcional" />
                </div>
                <div>
                  <label class="bill-label">Impuesto 3 (%)</label>
                  <input v-model="editForms[cycle.id].impuesto_3" type="number" step="0.01" class="input !py-1.5 !text-sm" placeholder="Opcional" />
                </div>
                <div>
                  <label class="bill-label">Moneda</label>
                  <input v-model="editForms[cycle.id].moneda" type="text" class="input !py-1.5 !text-sm bg-gray-50" disabled />
                </div>
                <div>
                  <label class="bill-label">Hora generación</label>
                  <input v-model="editForms[cycle.id].hora_generacion" type="time" class="input !py-1.5 !text-sm" />
                </div>
                <div>
                  <label class="bill-label">Estado</label>
                  <select v-model="editForms[cycle.id].estado" class="input !py-1.5 !text-sm">
                    <option value="activo">Activo</option>
                    <option value="inactivo">Inactivo</option>
                  </select>
                </div>
              </div>

              <p class="text-[11px] text-gray-500 mt-2">
                Clientes asignados: {{ cycle.clientes_asignados }} ·
                {{ cycleIsInactive(cycle) ? 'Vista informativa (ciclo inactivo).' : 'Vista previa en tiempo real según los valores del formulario.' }}
              </p>

              <CycleSummaryBoxes :preview="cyclePreview(cycle.id)" :attenuated="cycleIsInactive(cycle)" />
            </fieldset>

            <div class="flex flex-wrap justify-end gap-2 pt-3 border-t border-gray-100 mt-3">
              <button
                v-if="cycle.puede_eliminarse"
                type="button"
                class="btn-secondary !text-xs !text-red-700 !border-red-200"
                :disabled="togglingId === cycle.id"
                @click="requestDelete(cycle)"
              >
                Eliminar
              </button>
              <button
                type="submit"
                class="btn-primary !text-xs !py-2 !px-4 inline-flex items-center gap-1.5"
                :disabled="savingId === cycle.id || cycleIsInactive(cycle)"
                :title="cycleIsInactive(cycle) ? 'Active el ciclo para guardar cambios' : undefined"
              >
                <svg v-if="savingId === cycle.id" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                </svg>
                {{ savingId === cycle.id ? 'Guardando...' : 'Guardar cambios' }}
              </button>
            </div>
          </form>

          <div v-else class="cycle-card__body">
            <div
              v-if="cycleIsInactive(cycle)"
              class="cycle-inactive-banner mb-2"
              role="status"
            >
              Este ciclo está inactivo. Actívelo para editar su configuración y usarlo en la generación de facturas.
            </div>
            <CycleSummaryBoxes
              :preview="cycle.resumen_preview ?? cyclePreview(cycle.id)"
              :attenuated="cycleIsInactive(cycle)"
            />
          </div>
        </section>
      </div>

      <div class="card-compact max-w-md">
        <h3 class="text-sm font-bold text-gray-900 mb-2">Simular periodo</h3>
        <div class="grid grid-cols-3 gap-2">
          <div class="col-span-3">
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
          <div class="col-span-2">
            <label class="bill-label">Año</label>
            <input v-model.number="simForm.anio" type="number" min="2020" max="2100" class="input !py-1.5 !text-sm" />
          </div>
        </div>
        <button type="button" class="btn-secondary !text-xs mt-2" :disabled="simulating" @click="simulate">
          {{ simulating ? 'Calculando...' : 'Simular' }}
        </button>
        <div v-if="simResult" class="mt-3 text-xs space-y-1 bg-primary/5 border border-primary/10 rounded-lg p-2">
          <p><strong>{{ simResult.ciclo_nombre }}</strong> — {{ simResult.mes_facturacion }}</p>
          <p>Generación: {{ fmt(simResult.fecha_generacion) }}</p>
          <p>Periodo: {{ simResult.periodo_label }}</p>
        </div>
      </div>
    </template>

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
.badge-inactive { @apply bg-red-50 text-red-700 border border-red-200 font-semibold; }
.config-grid { @apply grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-x-3 gap-y-2; }
.config-toggle { @apply min-w-0; }
.toggle-row { @apply flex items-center gap-2 text-xs text-gray-700 h-[34px]; }
.cycle-card {
  @apply rounded-2xl overflow-hidden;
  background-color: var(--surface-card);
  border: 1px solid var(--border-card);
  box-shadow: var(--shadow-card);
}
.cycle-card--inactive {
  @apply border-gray-200 shadow-none;
  background-color: #f8fafc;
}
.cycle-card--inactive .card-header-go__title {
  @apply text-gray-600;
}
.cycle-card--inactive .cycle-form-fieldset:disabled {
  @apply opacity-90;
}
.cycle-card__body {
  @apply p-4;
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
</style>
