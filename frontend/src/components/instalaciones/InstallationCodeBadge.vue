<script setup>
defineProps({
  codigo: { type: String, default: '' },
  otCode: { type: String, default: null },
})

function isOt(value, otCode) {
  if (otCode) return true
  return typeof value === 'string' && value.startsWith('OT-')
}
</script>

<template>
  <span
    v-if="codigo"
    :class="isOt(codigo, otCode)
      ? 'installation-ot-badge'
      : 'font-mono text-xs text-gray-600'"
  >{{ codigo }}</span>
  <span v-else class="text-gray-400 text-xs">—</span>
</template>

<style scoped>
.installation-ot-badge {
  display: inline-flex;
  align-items: center;
  border-radius: 0.375rem;
  border: 1px solid color-mix(in srgb, var(--go-primary, #2563eb) 25%, transparent);
  background: color-mix(in srgb, var(--go-primary, #2563eb) 10%, transparent);
  padding: 0.125rem 0.5rem;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--go-primary, #2563eb);
  letter-spacing: 0.02em;
}
</style>
