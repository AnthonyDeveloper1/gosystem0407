<script setup>
defineProps({
  variant: {
    type: String,
    default: 'neutral',
    validator: (v) =>
      ['neutral', 'primary', 'success', 'warning', 'danger', 'info', 'accent'].includes(v),
  },
  size: {
    type: String,
    default: 'sm',
    validator: (v) => ['xs', 'sm'].includes(v),
  },
})
</script>

<template>
  <span :class="['go-badge', `go-badge--${variant}`, `go-badge--${size}`]">
    <slot />
  </span>
</template>

<style scoped>
.go-badge {
  display: inline-flex;
  align-items: center;
  border-radius: 0.375rem;
  font-weight: 600;
  line-height: 1.2;
  white-space: nowrap;
}

.go-badge--xs {
  font-size: 0.625rem;
  padding: 0.125rem 0.375rem;
}

.go-badge--sm {
  font-size: var(--fs-badge);
  padding: 0.15rem 0.45rem;
}

.go-badge--neutral {
  background: #f3f4f6;
  color: #4b5563;
  border: 1px solid #e5e7eb;
}

.go-badge--primary {
  background: rgba(30, 144, 255, 0.1);
  color: #1e90ff;
  border: 1px solid rgba(30, 144, 255, 0.25);
}

.go-badge--success {
  background: rgba(0, 169, 157, 0.1);
  color: #00a99d;
  border: 1px solid rgba(0, 169, 157, 0.25);
}

.go-badge--warning {
  background: #fffbeb;
  color: #b45309;
  border: 1px solid #fde68a;
}

.go-badge--danger {
  background: #fef2f2;
  color: #dc2626;
  border: 1px solid #fecaca;
}

.go-badge--info {
  background: #eff6ff;
  color: #2563eb;
  border: 1px solid #bfdbfe;
}

.go-badge--accent {
  background: rgba(236, 72, 153, 0.1);
  color: #ec4899;
  border: 1px solid rgba(236, 72, 153, 0.25);
}
</style>
