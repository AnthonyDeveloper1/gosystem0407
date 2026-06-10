<script setup>
import { ref, reactive, onMounted } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import billingApi from '@/services/billing'
import { useAuthStore } from '@/store/auth'
import { formatDateLima, formatDateTimeLima } from '@/utils/dateFormat'

const auth = useAuthStore()
const loading = ref(true)
const saving = ref(false)
const simulating = ref(false)
const processing = ref(false)
const error = ref('')
const success = ref('')
const proximoCiclo = ref(null)
const ultimaAuto = ref(null)

const form = reactive({
  modo_facturacion: 'prepago',
  dia_generacion_factura: 30,
  usar_ultimo_dia_si_no_existe: true,
  dia_inicio_periodo: 1,
  dia_limite_pago: 5,
  dia_corte: 6,
  dias_gracia: 5,
  hora_generacion: '09:00',
  hora_corte: '13:00',
  moneda: 'PEN',
  igv_porcentaje: 18,
  facturacion_automatica: false,
  corte_automatico: false,
  estado: 'activo',
})

function applyConfig(data) {
  if (!data) return
  Object.keys(form).forEach((k) => {
    if (data[k] !== undefined) form[k] = data[k]
  })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await billingApi.getConfig()
    applyConfig(data.data?.configuracion)
    proximoCiclo.value = data.data?.proximo_ciclo ?? null
    ultimaAuto.value = data.data?.configuracion?.ultima_generacion_automatica ?? null
  } catch {
    error.value = 'No se pudo cargar la configuración.'
  } finally {
    loading.value = false
  }
}

async function save() {
  if (!auth.isAdmin) return
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const { data } = await billingApi.saveConfig({ ...form })
    applyConfig(data.data)
    success.value = data.message ?? 'Configuración guardada.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo guardar.'
  } finally {
    saving.value = false
  }
}

async function restore() {
  if (!auth.isAdmin) return
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const { data } = await billingApi.restoreConfig()
    applyConfig(data.data)
    success.value = data.message ?? 'Valores restaurados.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo restaurar.'
  } finally {
    saving.value = false
  }
}

async function simulate() {
  simulating.value = true
  error.value = ''
  try {
    const now = new Date()
    const { data } = await billingApi.simularCiclo({ mes: now.getMonth() + 1, anio: now.getFullYear() })
    proximoCiclo.value = data.data
    success.value = 'Simulación del ciclo actual actualizada.'
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo simular.'
  } finally {
    simulating.value = false
  }
}

async function processNow() {
  if (!auth.isAdmin) return
  processing.value = true
  error.value = ''
  success.value = ''
  try {
    const { data } = await billingApi.procesarAhora()
    const r = data.data
    success.value = `${data.message ?? 'Proceso ejecutado.'} Creadas: ${r?.creadas ?? 0}. Omitidas: ${r?.omitidas ?? 0}.`
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo procesar la facturación.'
  } finally {
    processing.value = false
  }
}

const fmtDateTime = formatDateTimeLima
const fmt = formatDateLima

onMounted(load)
</script>

<template>
  <div class="page-content">
    <ModuleHeader eyebrow="Facturación" title="Configuración" subtitle="Parámetros globales del ciclo prepago mensual.">
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" :disabled="loading" @click="load">Actualizar</button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error">{{ error }}</div>
    <div v-if="success" class="alert-success">{{ success }}</div>

    <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando...</div>

    <template v-else>
      <div v-if="proximoCiclo" class="bill-preview mb-3">
        <p class="text-[11px] font-semibold uppercase tracking-wide text-primary mb-1">Próximo ciclo simulado</p>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 text-xs">
          <div><span class="text-gray-500 block">Generación</span>{{ fmt(proximoCiclo.fecha_generacion) }}</div>
          <div><span class="text-gray-500 block">Periodo</span>{{ proximoCiclo.periodo_label }}</div>
          <div><span class="text-gray-500 block">Límite pago</span>{{ fmt(proximoCiclo.fecha_limite_pago) }}</div>
          <div><span class="text-gray-500 block">Corte</span>{{ fmt(proximoCiclo.fecha_corte) }}</div>
        </div>
      </div>

      <form class="card-compact" @submit.prevent="save">
        <div class="bill-form-grid">
          <div>
            <label class="bill-label">Modo de facturación</label>
            <select v-model="form.modo_facturacion" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin">
              <option value="prepago">Prepago</option>
              <option value="postpago">Postpago</option>
            </select>
          </div>
          <div>
            <label class="bill-label">Día generación factura</label>
            <input v-model.number="form.dia_generacion_factura" type="number" min="1" max="31" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
          </div>
          <div class="flex items-end">
            <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer pb-1.5">
              <input v-model="form.usar_ultimo_dia_si_no_existe" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" :disabled="!auth.isAdmin" />
              Último día si no existe el día
            </label>
          </div>
          <div>
            <label class="bill-label">Día inicio periodo cobrado</label>
            <input v-model.number="form.dia_inicio_periodo" type="number" min="1" max="31" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
          </div>
          <div>
            <label class="bill-label">Día límite de pago</label>
            <input v-model.number="form.dia_limite_pago" type="number" min="1" max="31" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
          </div>
          <div>
            <label class="bill-label">Día de corte</label>
            <input v-model.number="form.dia_corte" type="number" min="1" max="31" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
          </div>
          <div>
            <label class="bill-label">Días de gracia</label>
            <input v-model.number="form.dias_gracia" type="number" min="0" max="31" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
          </div>
          <div>
            <label class="bill-label">Hora generación</label>
            <input v-model="form.hora_generacion" type="time" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
          </div>
          <div>
            <label class="bill-label">Hora corte (futuro)</label>
            <input v-model="form.hora_corte" type="time" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
          </div>
          <div>
            <label class="bill-label">Moneda</label>
            <input v-model="form.moneda" type="text" class="input !py-1.5 !text-sm" disabled />
          </div>
          <div>
            <label class="bill-label">IGV (%)</label>
            <input v-model.number="form.igv_porcentaje" type="number" step="0.01" min="0" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin" />
          </div>
          <div class="flex items-end">
            <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer pb-1.5">
              <input v-model="form.facturacion_automatica" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" :disabled="!auth.isAdmin" />
              Facturación automática
            </label>
          </div>
          <div class="flex items-end">
            <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer pb-1.5">
              <input v-model="form.corte_automatico" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" :disabled="!auth.isAdmin" />
              Corte automático (futuro)
            </label>
          </div>
          <div>
            <label class="bill-label">Estado</label>
            <select v-model="form.estado" class="input !py-1.5 !text-sm" :disabled="!auth.isAdmin">
              <option value="activo">Activo</option>
              <option value="inactivo">Inactivo</option>
            </select>
          </div>
        </div>

        <p class="text-[11px] text-gray-400 mt-3 border-t border-gray-100 pt-3">
          Prepago: la factura del día 30 (o último día del mes) corresponde al servicio del mes siguiente. Gracia del 1 al 5; corte el día 6.
        </p>
        <p v-if="form.facturacion_automatica" class="text-[11px] text-gray-500 mt-2">
          Scheduler: <code class="text-primary">billing:process-auto</code> cada minuto.
          Última generación automática: {{ fmtDateTime(ultimaAuto) }}.
          En desarrollo ejecute <code>php artisan schedule:work</code>.
        </p>

        <div class="flex flex-wrap gap-2 mt-3">
          <button v-if="auth.isAdmin" type="submit" class="btn-primary !text-xs !py-2 !px-4" :disabled="saving">{{ saving ? 'Guardando...' : 'Guardar configuración' }}</button>
          <button v-if="auth.isAdmin" type="button" class="btn-secondary !text-xs" :disabled="saving" @click="restore">Restaurar valores</button>
          <button type="button" class="btn-secondary !text-xs" :disabled="simulating" @click="simulate">Simular próximo ciclo</button>
          <button v-if="auth.isAdmin" type="button" class="btn-primary !text-xs !py-2 !px-4" :disabled="processing" @click="processNow">
            {{ processing ? 'Procesando...' : 'Procesar ahora' }}
          </button>
        </div>
      </form>
    </template>
  </div>
</template>

<style scoped>
.bill-form-grid {
  @apply grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3;
}
.bill-label {
  @apply block text-[11px] font-medium text-gray-600 mb-1;
}
.bill-preview {
  @apply bg-white rounded-2xl border border-primary/15 shadow-sm p-3;
}
</style>
