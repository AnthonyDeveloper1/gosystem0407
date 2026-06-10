<script setup>
defineProps({
  title: { type: String, default: '' },
  variant: {
    type: String,
    default: 'ghost',
    validator: (v) => ['ghost', 'primary', 'danger'].includes(v),
  },
  disabled: { type: Boolean, default: false },
})
</script>

<template>
  <button
    type="button"
    :title="title"
    :aria-label="title || undefined"
    :disabled="disabled"
    :class="['go-icon-btn', `go-icon-btn--${variant}`]"
  >
    <slot />
  </button>
</template>

<style scoped>
.go-icon-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  border: 0;
  border-radius: 0.4375rem;
  background: transparent;
  color: var(--isp-text-muted);
  cursor: pointer;
  transition: background-color 0.15s, color 0.15s;
}

.go-icon-btn:hover:not(:disabled) {
  background: #f1f5f9;
  color: var(--isp-text);
}

.go-icon-btn--primary:hover:not(:disabled) {
  background: rgba(30, 144, 255, 0.1);
  color: var(--isp-primary);
}

.go-icon-btn--danger:hover:not(:disabled) {
  background: #fef2f2;
  color: #dc2626;
}

.go-icon-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
</style>
