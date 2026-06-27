<script setup>
import { computed } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  message: { type: String, default: 'Instalación realizada correctamente.' },
  summary: { type: Array, default: () => [] },
})

const emit = defineEmits(['close', 'continue'])

const STEP_DEFS = [
  {
    key: 'mikrotik',
    label: 'MikroTik',
    successDetail: 'Registrado correctamente',
    match: (row) => {
      const key = String(row.key ?? '')
      return key === 'mikrotik' || key.includes('mikrotik')
    },
  },
  {
    key: 'sistema_principal',
    label: 'Sistema principal',
    successDetail: 'Cliente activado correctamente',
    match: (row) => {
      const key = String(row.key ?? '')
      const label = String(row.label ?? '').toLowerCase()
      return key === 'activar' || label.includes('activar cliente')
    },
  },
  {
    key: 'smartolt',
    label: 'SmartOLT',
    successDetail: 'Configurado correctamente',
    match: (row) => {
      const key = String(row.key ?? '')
      const label = String(row.label ?? '').toLowerCase()
      if (key.includes('mikrotik')) return false
      if (key === 'aprovisionar' || key.startsWith('provision_')) return true
      return ['mgmt_ip_dhcp', 'enable_tr069', 'wan_pppoe', 'resync_config'].includes(key)
        || label.includes('onu')
        || label.includes('smartolt')
        || label.includes('ip de gestión')
        || label.includes('tr069')
    },
  },
]

function resolveStep(def, rows) {
  const matched = rows.filter(def.match)
  if (!matched.length) {
    return { key: def.key, label: def.label, ok: true, detail: def.successDetail }
  }

  const blocking = matched.filter((row) => !row.optional)
  const relevant = blocking.length ? blocking : matched
  const ok = relevant.every((row) => Boolean(row.ok))
  const failed = relevant.find((row) => !row.ok)
  const optionalPending = matched.filter((row) => row.optional && !row.ok)

  let detail = def.successDetail
  if (!ok) {
    detail = failed?.detail ?? 'No se completó'
  } else if (optionalPending.length) {
    detail = `${def.successDetail} (sincronización opcional pendiente)`
  }

  return { key: def.key, label: def.label, ok, detail }
}

const displaySteps = computed(() => {
  const rows = Array.isArray(props.summary) ? props.summary : []
  return STEP_DEFS.map((def) => resolveStep(def, rows))
})

const allStepsOk = computed(() => displaySteps.value.every((step) => step.ok))
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-4 bg-black/45"
      @click.self="emit('close')"
    >
      <div class="w-full max-w-md rounded-2xl bg-white shadow-xl border border-gray-100 overflow-hidden">
        <div class="px-5 pt-5 pb-4 border-b border-gray-100" :class="allStepsOk ? 'bg-green-50' : 'bg-amber-50'">
          <p class="text-lg font-semibold" :class="allStepsOk ? 'text-green-900' : 'text-amber-900'">
            {{ allStepsOk ? 'Instalación realizada correctamente' : 'Instalación con observaciones' }}
          </p>
          <p class="text-sm mt-1" :class="allStepsOk ? 'text-green-800/90' : 'text-amber-800/90'">
            {{ allStepsOk ? 'MikroTik, sistema principal y SmartOLT quedaron listos.' : message }}
          </p>
        </div>

        <ul class="divide-y divide-gray-100">
          <li v-for="step in displaySteps" :key="step.key" class="flex items-start gap-3 px-5 py-3 text-sm">
            <span
              class="mt-0.5 shrink-0 w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold"
              :class="step.ok ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
            >
              {{ step.ok ? '✓' : '✗' }}
            </span>
            <span>
              <span class="font-medium text-gray-900">{{ step.label }}</span>
              <span class="block text-xs text-gray-500 mt-0.5">{{ step.detail }}</span>
            </span>
          </li>
        </ul>

        <div class="px-5 py-4 flex flex-col gap-2 bg-gray-50">
          <button type="button" class="btn-primary w-full" @click="emit('continue')">Continuar</button>
          <button type="button" class="btn-secondary w-full" @click="emit('close')">Cerrar</button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
