<script setup>
import { computed } from 'vue'

const props = defineProps({
  lookup: { type: Object, required: true },
  loading: { type: Boolean, default: false },
  /** Oculta botones de Registrar cliente (prospecto, solo informativo). */
  showActions: { type: Boolean, default: true },
  /** prospect = textos para captación de prospecto */
  context: { type: String, default: 'wizard' },
})

const emit = defineEmits(['use-abonado', 'add-service', 'view-ficha'])

const limite = computed(() => props.lookup?.limite_servicios ?? null)

const puedeAgregar = computed(() => limite.value?.puede_agregar_servicio !== false)

const serviciosLabel = computed(() => {
  const total = limite.value?.total_servicios ?? props.lookup?.total_servicios ?? 0
  const max = limite.value?.max_servicios ?? '—'
  return `Servicios registrados: ${total} de ${max}`
})

const hintOk = computed(() => {
  if (props.context === 'prospect') {
    return limite.value?.motivo ?? 'Puede registrar un prospecto para un nuevo servicio en este abonado.'
  }
  return limite.value?.motivo ?? 'Puede agregar un nuevo servicio a este abonado.'
})

const hintLimit = computed(() => {
  return limite.value?.motivo
    ?? 'Este abonado ya tiene el máximo de servicios permitidos por la política comercial.'
})
</script>

<template>
  <div class="abonado-found-card">
    <div class="abonado-found-card__header">
      <div>
        <p class="abonado-found-card__eyebrow">Abonado encontrado en el sistema</p>
        <h4 class="abonado-found-card__name">{{ lookup.abonado?.nombre_razon_social }}</h4>
        <p class="abonado-found-card__meta">
          {{ lookup.abonado?.tipo_documento?.toUpperCase() }} {{ lookup.abonado?.documento }}
        </p>
        <p class="abonado-found-card__code">
          Código cliente: {{ lookup.abonado?.codigo }}
        </p>
        <p class="abonado-found-card__limit">{{ serviciosLabel }}</p>
        <span
          v-if="limite"
          class="abonado-found-card__badge"
          :class="puedeAgregar ? 'abonado-found-card__badge--ok' : 'abonado-found-card__badge--limit'"
        >
          {{ puedeAgregar ? 'Puede agregar nuevo servicio' : 'Límite alcanzado' }}
        </span>
      </div>
    </div>

    <div v-if="lookup.servicios?.length" class="abonado-found-card__services">
      <p class="abonado-found-card__services-title">Servicios actuales</p>
      <ul class="abonado-found-card__list">
        <li
          v-for="(svc, idx) in lookup.servicios"
          :key="svc.id"
          class="abonado-found-card__item"
        >
          <span class="abonado-found-card__item-num">{{ idx + 1 }}.</span>
          <span class="abonado-found-card__item-text">
            <strong>{{ svc.direccion || '—' }}</strong>
            · {{ svc.plan || 'Sin plan' }}
            · {{ svc.estado_label }}
            · {{ svc.conexion_label }}
            <span v-if="svc.ip_address"> · {{ svc.ip_address }}</span>
            <span v-if="svc.router"> · {{ svc.router }}</span>
          </span>
        </li>
      </ul>
    </div>

    <p v-if="puedeAgregar" class="abonado-found-card__hint abonado-found-card__hint--ok">
      {{ hintOk }}
    </p>
    <p v-else class="abonado-found-card__hint abonado-found-card__hint--limit">
      {{ hintLimit }}
    </p>

    <div v-if="showActions" class="abonado-found-card__actions">
      <button
        type="button"
        class="btn-primary !text-xs !py-1.5 !px-3"
        :disabled="loading || !puedeAgregar"
        @click="emit('add-service')"
      >
        Agregar nuevo servicio
      </button>
      <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="emit('use-abonado')">
        Usar este abonado
      </button>
      <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="emit('view-ficha')">
        Ver ficha del cliente
      </button>
    </div>
  </div>
</template>

<style scoped>
.abonado-found-card {
  border: 1px solid #bfdbfe;
  background: linear-gradient(135deg, #eff6ff 0%, #f0f9ff 100%);
  border-radius: 12px;
  padding: 14px 16px;
  margin-top: 8px;
}

.abonado-found-card__eyebrow {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: #1d4ed8;
  margin: 0 0 4px;
}

.abonado-found-card__name {
  font-size: 15px;
  font-weight: 700;
  color: #0f172a;
  margin: 0;
  line-height: 1.3;
}

.abonado-found-card__meta,
.abonado-found-card__code,
.abonado-found-card__limit {
  font-size: 11px;
  color: #475569;
  margin: 4px 0 0;
  line-height: 1.4;
}

.abonado-found-card__limit {
  font-weight: 600;
  color: #334155;
}

.abonado-found-card__badge {
  display: inline-block;
  margin-top: 8px;
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 4px 8px;
  border-radius: 6px;
}

.abonado-found-card__badge--ok {
  background: #dcfce7;
  color: #166534;
  border: 1px solid #86efac;
}

.abonado-found-card__badge--limit {
  background: #fee2e2;
  color: #991b1b;
  border: 1px solid #fca5a5;
}

.abonado-found-card__services {
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px solid #dbeafe;
}

.abonado-found-card__services-title {
  font-size: 11px;
  font-weight: 600;
  color: #334155;
  margin: 0 0 6px;
}

.abonado-found-card__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
  max-height: 140px;
  overflow-y: auto;
}

.abonado-found-card__item {
  display: flex;
  gap: 6px;
  font-size: 11px;
  color: #334155;
  line-height: 1.35;
}

.abonado-found-card__item-num {
  flex-shrink: 0;
  font-weight: 700;
  color: #64748b;
}

.abonado-found-card__hint {
  font-size: 11px;
  border-radius: 8px;
  padding: 8px 10px;
  margin: 12px 0 0;
  line-height: 1.4;
}

.abonado-found-card__hint--ok {
  color: #166534;
  background: #f0fdf4;
  border: 1px solid #bbf7d0;
}

.abonado-found-card__hint--limit {
  color: #991b1b;
  background: #fef2f2;
  border: 1px solid #fecaca;
}

.abonado-found-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 12px;
}
</style>
