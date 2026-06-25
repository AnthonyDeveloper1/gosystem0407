<script setup>
import { computed } from 'vue'
import { clientInitials, serviceBadge, conexionBadge } from '@/utils/clientDisplay'

const props = defineProps({
  client: { type: Object, required: true },
})

const initials = computed(() => clientInitials(props.client.nombre_razon_social))

const codeLabel = computed(() => {
  const c = props.client
  return c.codigo_pago ? `#${c.codigo_pago}` : c.codigo ?? `ID ${c.id}`
})

const service = computed(() => serviceBadge(props.client))
const conexion = computed(() => conexionBadge(props.client))
</script>

<template>
  <header class="client-detail-header">
    <div class="client-detail-header__main">
      <div class="client-detail-header__avatar" aria-hidden="true">{{ initials }}</div>
      <div class="client-detail-header__info min-w-0">
        <h1 class="client-detail-header__name">{{ client.nombre_razon_social || '—' }}</h1>
        <p class="client-detail-header__code">{{ codeLabel }}</p>
        <div class="client-detail-header__badges">
          <span :class="['badge', service.cls]">{{ service.label }}</span>
          <span :class="['badge', conexion.cls]">{{ conexion.label }}</span>
        </div>
      </div>
    </div>
    <div v-if="$slots.actions" class="client-detail-header__actions">
      <slot name="actions" />
    </div>
  </header>
</template>

<style scoped>
.client-detail-header {
  @apply flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4
         p-5 rounded-2xl border bg-white;
  border-color: var(--border-card);
  box-shadow: var(--shadow-card);
}

.client-detail-header__main {
  @apply flex items-start gap-4 min-w-0;
}

.client-detail-header__avatar {
  @apply w-14 h-14 rounded-full flex items-center justify-center shrink-0
         text-base font-bold text-primary;
  background: linear-gradient(135deg, var(--go-primary-soft), color-mix(in srgb, var(--go-primary) 8%, white));
  border: 1px solid color-mix(in srgb, var(--go-primary) 22%, var(--go-border));
}

.client-detail-header__name {
  @apply text-lg font-bold text-slate-900 leading-tight truncate;
}

.client-detail-header__code {
  @apply text-sm font-mono text-gray-500 mt-0.5;
}

.client-detail-header__badges {
  @apply flex flex-wrap items-center gap-1.5 mt-2;
}

.client-detail-header__actions {
  @apply flex flex-wrap items-center gap-2 shrink-0;
}

.badge {
  @apply inline-flex px-2 py-0.5 rounded text-[11px] font-medium;
}

.badge-green {
  @apply bg-green-50 text-green-700 border border-green-100;
}

.badge-amber {
  @apply bg-amber-50 text-amber-700 border border-amber-100;
}

.badge-red {
  @apply bg-red-50 text-red-700 border border-red-100;
}

.badge-neutral {
  @apply bg-gray-50 text-gray-600 border border-gray-100;
}
</style>
