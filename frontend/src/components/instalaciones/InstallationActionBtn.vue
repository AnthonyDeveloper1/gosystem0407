<script setup>
defineProps({
  label: { type: String, required: true },
  variant: {
    type: String,
    default: 'ficha',
    validator: (v) => ['ficha', 'atender', 'reprogramar', 'rechazar', 'cancelar', 'eliminar'].includes(v),
  },
  disabled: { type: Boolean, default: false },
})

defineEmits(['click'])
</script>

<template>
  <button
    type="button"
    :class="['action-btn', `action-btn--${variant}`]"
    :disabled="disabled"
    @click="$emit('click')"
  >
    <slot />
    <span>{{ label }}</span>
  </button>
</template>
