<script setup>
import { computed } from 'vue'
import { getInstallationStatusBadgeClass } from '@/utils/installationStatusBadge'

const props = defineProps({
  label: { type: String, required: true },
})

const badgeClass = computed(() => getInstallationStatusBadgeClass(props.label))
</script>

<template>
  <span :class="badgeClass">{{ label }}</span>
</template>

<style scoped>
.inst-status-badge {
  display: inline-flex;
  align-items: center;
  width: fit-content;
  border-radius: 6px;
  padding: 3px 8px;
  font-size: 12px;
  font-weight: 600;
  line-height: 1.25;
  white-space: nowrap;
}

.inst-status-badge--programada {
  background: #fef3c7;
  color: #92400e;
  border: 1px solid #fcd34d;
}

.inst-status-badge--completada {
  background: #dcfce7;
  color: #166534;
  border: 1px solid #86efac;
}

.inst-status-badge--rechazada {
  background: #fee2e2;
  color: #991b1b;
  border: 1px solid #fca5a5;
}

.inst-status-badge--pendiente {
  background: #e0f2fe;
  color: #075985;
  border: 1px solid #7dd3fc;
}

.inst-status-badge--en_camino {
  background: #e0f2fe;
  color: #0369a1;
  border: 1px solid #7dd3fc;
}

.inst-status-badge--en_proceso {
  background: #ede9fe;
  color: #5b21b6;
  border: 1px solid #c4b5fd;
}

.inst-status-badge--observado {
  background: #ffedd5;
  color: #9a3412;
  border: 1px solid #fdba74;
}

.inst-status-badge--finalizado {
  background: #dcfce7;
  color: #166534;
  border: 1px solid #86efac;
}

.inst-status-badge--cancelada,
.inst-status-badge--neutral {
  background: #f1f5f9;
  color: #475569;
  border: 1px solid #e2e8f0;
}
</style>
