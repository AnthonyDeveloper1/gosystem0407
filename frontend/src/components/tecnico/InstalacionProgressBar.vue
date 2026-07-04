<script setup>
defineProps({
  progress: { type: Number, default: 0 },
  label: { type: String, default: '' },
  visible: { type: Boolean, default: false },
  variant: {
    type: String,
    default: 'default',
    validator: (v) => ['default', 'preinstalar', 'potencia', 'finalizar'].includes(v),
  },
})
</script>

<template>
  <div
    v-if="visible"
    class="inst-fase-progress"
    :class="`inst-fase-progress--${variant}`"
    role="status"
    aria-live="polite"
  >
    <p v-if="label" class="inst-fase-progress__label">{{ label }}</p>
    <div
      class="inst-fase-progress__track"
      role="progressbar"
      :aria-valuenow="Math.round(progress)"
      aria-valuemin="0"
      aria-valuemax="100"
      :aria-label="label || 'Procesando'"
    >
      <div
        class="inst-fase-progress__fill"
        :style="{ width: `${Math.max(0, Math.min(100, progress))}%` }"
      />
    </div>
    <p class="inst-fase-progress__hint">Procesando, espere un momento…</p>
  </div>
</template>
