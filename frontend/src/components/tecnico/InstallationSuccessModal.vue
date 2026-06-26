<script setup>
import { computed } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  message: { type: String, default: 'Instalación realizada correctamente.' },
  summary: { type: Array, default: () => [] },
})

const emit = defineEmits(['close', 'continue'])

const displaySteps = computed(() => {
  const preferred = [
  { key: 'provision_mikrotik_rb', label: 'MikroTik', fallback: 'mikrotik' },
  { key: 'provision_smartolt_wan', label: 'SmartOLT', fallback: 'smartolt' },
  { key: 'activar', label: 'Activar cliente', fallback: 'activar' },
  ]

  const rows = props.summary ?? []
  return preferred.map((pref) => {
    const match = rows.find((row) => {
      const key = String(row.key ?? '')
      return key === pref.key
        || key.includes(pref.fallback)
        || String(row.label ?? '').toLowerCase().includes(pref.fallback)
    })

    return {
      key: pref.key,
      label: pref.label,
      ok: match ? Boolean(match.ok) : true,
      detail: match?.detail ?? 'Completado',
    }
  })
})
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-4 bg-black/45"
      @click.self="emit('close')"
    >
      <div class="w-full max-w-md rounded-2xl bg-white shadow-xl border border-gray-100 overflow-hidden">
        <div class="px-5 pt-5 pb-4 border-b border-gray-100 bg-green-50">
          <p class="text-lg font-semibold text-green-900">Instalación realizada correctamente</p>
          <p class="text-sm text-green-800/90 mt-1">{{ message }}</p>
        </div>

        <ul class="divide-y divide-gray-100">
          <li
            v-for="step in displaySteps"
            :key="step.key"
            class="flex items-start gap-3 px-5 py-3 text-sm"
          >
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
          <button type="button" class="btn-primary w-full" @click="emit('continue')">
            Continuar
          </button>
          <button type="button" class="btn-secondary w-full" @click="emit('close')">
            Cerrar
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
