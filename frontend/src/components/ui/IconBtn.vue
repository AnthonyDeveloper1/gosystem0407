<script setup>
import { computed } from 'vue'

const props = defineProps({
  title: { type: String, required: true },
  variant: { type: String, default: 'muted' },
  disabled: { type: Boolean, default: false },
})

const cls = computed(() => {
  const base = 'icon-btn'
  const variants = {
    muted: 'icon-btn-muted',
    primary: 'icon-btn-primary',
    danger: 'icon-btn-danger',
    success: 'icon-btn-success',
    warning: 'icon-btn-warning',
  }
  return [base, variants[props.variant] ?? variants.muted]
})
</script>

<template>
  <button type="button" :class="cls" :title="title" :disabled="disabled">
    <slot />
  </button>
</template>
