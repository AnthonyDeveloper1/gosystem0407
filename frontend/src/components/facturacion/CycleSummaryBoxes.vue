<script setup>
import { computed } from 'vue'
import NotificationSummaryCard from '@/components/clientes/NotificationSummaryCard.vue'

const props = defineProps({
  preview: {
    type: Object,
    required: true,
  },
  attenuated: {
    type: Boolean,
    default: false,
  },
})

const cards = computed(() => [
  {
    id: 'pago',
    title: 'Día de pago / vencimiento',
    value: props.preview.fecha_pago_label ?? '—',
    subtitle: 'Día de pago',
    variant: 'blue',
    icon: 'calendar',
  },
  {
    id: 'crear',
    title: 'Crear factura',
    value: props.preview.fecha_crear_label ?? '—',
    subtitle: 'Crear factura',
    variant: 'orange',
    icon: 'file-text',
  },
  {
    id: 'corte',
    title: 'Fecha de corte estimada',
    value: props.preview.fecha_corte_label ?? '—',
    subtitle: 'Próximo corte',
    variant: 'red',
    icon: 'ban',
  },
  {
    id: 'periodo',
    title: 'Periodo facturado',
    value: props.preview.periodo_label ?? '—',
    subtitle: 'Periodo',
    variant: 'cyan',
    icon: 'chart',
  },
  {
    id: 'gracia',
    title: 'Días de gracia',
    value: props.preview.gracia_label ?? '—',
    subtitle: 'Gracia',
    variant: 'purple',
    icon: 'wallet',
  },
])
</script>

<template>
  <div class="cycle-summary-grid" :class="{ 'cycle-summary-grid--attenuated': attenuated }">
    <NotificationSummaryCard
      v-for="card in cards"
      :key="card.id"
      :title="card.title"
      :value="card.value"
      :subtitle="card.subtitle"
      :icon="card.icon"
      :variant="card.variant"
    />
  </div>
</template>

<style scoped>
.cycle-summary-grid {
  display: grid;
  grid-template-columns: repeat(1, minmax(0, 1fr));
  gap: 12px;
  margin-top: 0.75rem;
  align-items: stretch;
}

@media (min-width: 640px) {
  .cycle-summary-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (min-width: 1024px) {
  .cycle-summary-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (min-width: 1280px) {
  .cycle-summary-grid {
    grid-template-columns: repeat(5, minmax(0, 1fr));
  }
}

.cycle-summary-grid--attenuated {
  opacity: 0.55;
  filter: grayscale(0.35);
}

.cycle-summary-grid--attenuated :deep(.notification-summary-card:hover) {
  transform: none;
  box-shadow: 0 4px 14px rgba(15, 23, 42, 0.18);
}
</style>
