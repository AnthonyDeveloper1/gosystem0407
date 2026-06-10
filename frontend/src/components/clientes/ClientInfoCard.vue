<script setup>
import SectionCard from '@/components/ui/SectionCard.vue'

defineProps({
  title: { type: String, default: 'Datos del cliente' },
  fields: { type: Array, required: true },
})
</script>

<template>
  <SectionCard :title="title" icon="user">
    <dl class="client-info-card__grid">
      <div v-for="field in fields" :key="field.label" class="client-info-card__item">
        <dt class="client-info-card__label">{{ field.label }}</dt>
        <dd class="client-info-card__value">
          <slot v-if="field.slot" :name="field.slot" />
          <span v-else-if="field.badge" :class="['badge', field.badge.cls]">{{ field.badge.label }}</span>
          <span v-else>{{ field.value }}</span>
        </dd>
      </div>
    </dl>
  </SectionCard>
</template>

<style scoped>
.client-info-card__grid {
  @apply grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3;
}

.client-info-card__label {
  @apply text-[11px] font-medium text-gray-500 uppercase tracking-wide;
}

.client-info-card__value {
  @apply text-sm text-slate-800 mt-0.5 break-words;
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
