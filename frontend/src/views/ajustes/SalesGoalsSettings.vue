<script setup>
import { computed, onMounted, ref } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import salesGoalsApi from '@/services/salesGoals'
import { useAuthStore } from '@/store/auth'
import { currentMonthBoundsLima, formatDateLima } from '@/utils/dateFormat'

const auth = useAuthStore()
const loading = ref(true)
const saving = ref(false)
const saveMsg = ref('')
const saveError = ref('')

const form = ref({
  meta_minima_clientes: 9,
  pago_meta_minima: 1130,
  meta_bono_clientes: 14,
  pago_meta_bono: 1650,
  fecha_inicio_periodo: '',
  fecha_fin_periodo: '',
})

const periodoEfectivo = ref({ inicio: '', fin: '' })
const usaMesActual = ref(true)

const canEdit = computed(() => auth.isAdmin)

const periodoEfectivoLabel = computed(() => {
  if (!periodoEfectivo.value.inicio || !periodoEfectivo.value.fin) return '—'
  return `${formatDateLima(periodoEfectivo.value.inicio)} — ${formatDateLima(periodoEfectivo.value.fin)}`
})

function applyData(data) {
  const month = currentMonthBoundsLima()
  form.value = {
    meta_minima_clientes: data.meta_minima_clientes ?? 9,
    pago_meta_minima: data.pago_meta_minima ?? 0,
    meta_bono_clientes: data.meta_bono_clientes ?? 14,
    pago_meta_bono: data.pago_meta_bono ?? 0,
    fecha_inicio_periodo: data.fecha_inicio_periodo ?? '',
    fecha_fin_periodo: data.fecha_fin_periodo ?? '',
  }
  usaMesActual.value = data.usa_mes_actual ?? (!data.fecha_inicio_periodo && !data.fecha_fin_periodo)
  periodoEfectivo.value = {
    inicio: data.periodo_inicio_efectivo ?? month.inicio,
    fin: data.periodo_fin_efectivo ?? month.fin,
  }
}

function useCurrentMonth() {
  const month = currentMonthBoundsLima()
  form.value.fecha_inicio_periodo = month.inicio
  form.value.fecha_fin_periodo = month.fin
  usaMesActual.value = false
}

function useAutomaticMonth() {
  form.value.fecha_inicio_periodo = ''
  form.value.fecha_fin_periodo = ''
  usaMesActual.value = true
  const month = currentMonthBoundsLima()
  periodoEfectivo.value = { inicio: month.inicio, fin: month.fin }
}

function validateForm() {
  if (form.value.meta_minima_clientes < 1) {
    return 'La meta mínima de clientes debe ser mayor a 0.'
  }
  if (form.value.meta_bono_clientes < form.value.meta_minima_clientes) {
    return 'La meta bono debe ser mayor o igual a la meta mínima.'
  }
  if (form.value.pago_meta_minima < 0 || form.value.pago_meta_bono < 0) {
    return 'Los pagos deben ser mayores o iguales a 0.'
  }
  if (form.value.fecha_inicio_periodo && form.value.fecha_fin_periodo) {
    if (form.value.fecha_fin_periodo < form.value.fecha_inicio_periodo) {
      return 'La fecha fin no puede ser anterior a la fecha inicio.'
    }
  }
  return ''
}

onMounted(async () => {
  try {
    const { data } = await salesGoalsApi.getSettings()
    applyData(data.data ?? {})
  } catch {
    saveError.value = 'No se pudo cargar la configuración de metas.'
  } finally {
    loading.value = false
  }
})

async function save() {
  if (!canEdit.value) return
  const validationError = validateForm()
  if (validationError) {
    saveError.value = validationError
    saveMsg.value = ''
    return
  }

  saving.value = true
  saveMsg.value = ''
  saveError.value = ''
  try {
    const payload = {
      meta_minima_clientes: Number(form.value.meta_minima_clientes),
      pago_meta_minima: Number(form.value.pago_meta_minima),
      meta_bono_clientes: Number(form.value.meta_bono_clientes),
      pago_meta_bono: Number(form.value.pago_meta_bono),
      fecha_inicio_periodo: form.value.fecha_inicio_periodo || null,
      fecha_fin_periodo: form.value.fecha_fin_periodo || null,
    }
    const { data } = await salesGoalsApi.saveSettings(payload)
    applyData(data.data ?? {})
    saveMsg.value = data.message ?? 'Cambios guardados.'
  } catch (error) {
    saveError.value = error.response?.data?.message ?? 'Error al guardar.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader
      eyebrow="Ajustes"
      title="Metas de ventas"
      subtitle="Configuración global de metas comerciales y pagos estimados para vendedoras."
    />

    <div v-if="loading" class="card-compact text-sm text-gray-500 py-8 text-center">
      Cargando configuración...
    </div>

    <div v-else class="section-card card-compact--stacked max-w-3xl">
      <div class="card-header-go">
        <div>
          <h2 class="card-header-go__title">Parámetros del periodo</h2>
          <p class="card-header-go__subtitle text-sm text-gray-500 mt-0.5">
            Periodo efectivo actual: {{ periodoEfectivoLabel }}
            <span v-if="usaMesActual" class="text-gray-400">(mes en curso, automático)</span>
          </p>
        </div>
      </div>

      <form class="p-4 pt-3 space-y-4" @submit.prevent="save">
        <div class="form-grid-2">
          <label class="form-field">
            <span class="form-label">Meta mínima de clientes</span>
            <input
              v-model.number="form.meta_minima_clientes"
              type="number"
              min="1"
              class="input"
              :disabled="!canEdit"
            />
          </label>
          <label class="form-field">
            <span class="form-label">Pago meta mínima (S/)</span>
            <input
              v-model.number="form.pago_meta_minima"
              type="number"
              min="0"
              step="0.01"
              class="input"
              :disabled="!canEdit"
            />
          </label>
          <label class="form-field">
            <span class="form-label">Meta bono de clientes</span>
            <input
              v-model.number="form.meta_bono_clientes"
              type="number"
              min="1"
              class="input"
              :disabled="!canEdit"
            />
          </label>
          <label class="form-field">
            <span class="form-label">Pago meta bono (S/)</span>
            <input
              v-model.number="form.pago_meta_bono"
              type="number"
              min="0"
              step="0.01"
              class="input"
              :disabled="!canEdit"
            />
          </label>
          <label class="form-field">
            <span class="form-label">Fecha inicio periodo</span>
            <input
              v-model="form.fecha_inicio_periodo"
              type="date"
              class="input"
              :disabled="!canEdit"
              placeholder="Vacío = primer día del mes"
            />
          </label>
          <label class="form-field">
            <span class="form-label">Fecha fin periodo</span>
            <input
              v-model="form.fecha_fin_periodo"
              type="date"
              class="input"
              :disabled="!canEdit"
              placeholder="Vacío = último día del mes"
            />
          </label>
        </div>

        <p class="text-xs text-gray-500">
          Si deja las fechas vacías, el periodo será automáticamente del primer al último día del mes en curso (hora Lima).
        </p>

        <div v-if="canEdit" class="flex flex-wrap gap-2">
          <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="useCurrentMonth">
            Establecer mes en curso
          </button>
          <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="useAutomaticMonth">
            Periodo automático (mes en curso)
          </button>
        </div>

        <p v-if="!canEdit" class="text-sm text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2">
          Solo el administrador puede modificar estas metas. Usted puede consultar la configuración vigente.
        </p>

        <p v-if="saveMsg" class="text-sm text-green-700">{{ saveMsg }}</p>
        <p v-if="saveError" class="text-sm text-red-600">{{ saveError }}</p>

        <div v-if="canEdit" class="flex justify-end pt-1 border-t border-gray-100">
          <button type="submit" class="btn-primary" :disabled="saving">
            {{ saving ? 'Guardando...' : 'Guardar cambios' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
