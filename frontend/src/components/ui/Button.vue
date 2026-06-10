<script setup>
defineProps({
  variant: {
    type: String,
    default: 'primary',
    validator: (v) => ['primary', 'secondary', 'ghost', 'danger'].includes(v),
  },
  size: {
    type: String,
    default: 'md',
    validator: (v) => ['sm', 'md'].includes(v),
  },
  type: { type: String, default: 'button' },
  disabled: { type: Boolean, default: false },
})
</script>

<template>
  <button
    :type="type"
    :disabled="disabled"
    :class="['go-btn', `go-btn--${variant}`, `go-btn--${size}`]"
  >
    <slot />
  </button>
</template>

<style scoped>
.go-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.375rem;
  border-radius: 0.5rem;
  font-weight: 600;
  transition: background-color 0.15s, color 0.15s, border-color 0.15s, opacity 0.15s;
  cursor: pointer;
  border: 1px solid transparent;
}

.go-btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.go-btn--sm {
  font-size: 0.75rem;
  padding: 0.35rem 0.65rem;
}

.go-btn--md {
  font-size: 0.8125rem;
  padding: 0.5rem 0.875rem;
}

.go-btn--primary {
  background: var(--isp-primary);
  color: #fff;
}

.go-btn--primary:hover:not(:disabled) {
  background: #1878d8;
}

.go-btn--secondary {
  background: #fff;
  color: var(--isp-text);
  border-color: var(--border-card);
}

.go-btn--secondary:hover:not(:disabled) {
  background: #f8fafc;
}

.go-btn--ghost {
  background: transparent;
  color: var(--isp-text-muted);
}

.go-btn--ghost:hover:not(:disabled) {
  background: #f1f5f9;
  color: var(--isp-text);
}

.go-btn--danger {
  background: #fef2f2;
  color: #dc2626;
  border-color: #fecaca;
}
</style>
