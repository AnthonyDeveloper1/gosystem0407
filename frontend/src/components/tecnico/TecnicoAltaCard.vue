<script setup>
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import { formatDateLima } from '@/utils/dateFormat'
import {
  rowEstadoLabel,
  rowEstadoBadgeClass,
  cardRefLine,
  cardZonaLine,
} from '@/utils/tecnicoAltaCard'

const props = defineProps({
  row: { type: Object, required: true },
  variant: { type: String, default: 'asignada' },
  estadoFallback: { type: String, default: 'Asignada' },
  hint: { type: String, default: '' },
  hintRejected: { type: Boolean, default: false },
  actionLabel: { type: String, default: '' },
  actionSecondary: { type: Boolean, default: false },
  showAction: { type: Boolean, default: true },
  isTicket: { type: Boolean, default: false },
})

defineEmits(['action'])

function formatProgramada(row) {
  if (!row.programada) return '—'
  const date = formatDateLima(row.programada)
  return row.programada_hora ? `${date} ${row.programada_hora}` : date
}

function formatTurno(row) {
  return row.turno_label ?? row.turno ?? null
}

const variantClass = {
  disponible: 'tecnico-alta-card--disponible',
  asignada: 'tecnico-alta-card--asignada',
  neutral: 'tecnico-alta-card--neutral',
}
</script>

<template>
  <article
    class="tecnico-alta-card"
    :class="variantClass[variant] ?? variantClass.asignada"
  >
    <div class="tecnico-alta-card__head">
      <div class="tecnico-alta-card__ot">
        <InstallationCodeBadge
          v-if="!isTicket && !row._isTicket"
          :codigo="row.codigo"
          :ot-code="row.ot_code"
        />
        <span v-else class="tecnico-alta-card__ticket-num">{{ row.codigo }}</span>
      </div>
      <span :class="rowEstadoBadgeClass(row, estadoFallback)">
        {{ rowEstadoLabel(row, estadoFallback) }}
      </span>
    </div>

    <p v-if="cardRefLine(row)" class="tecnico-alta-card__ref">{{ cardRefLine(row) }}</p>

    <dl class="tecnico-alta-card__meta">
      <div class="tecnico-alta-card__meta-row">
        <div>
          <dt>{{ isTicket || row._isTicket ? 'Atención' : 'Programada' }}</dt>
          <dd class="tecnico-alta-card__date">{{ formatProgramada(row) }}</dd>
        </div>
        <div v-if="formatTurno(row)">
          <dt>{{ isTicket || row._isTicket ? 'Tipo' : 'Turno' }}</dt>
          <dd>{{ formatTurno(row) }}</dd>
        </div>
      </div>
      <div v-if="row.tecnologia_label || row.tecnologia" class="tecnico-alta-card__meta-wide">
        <dt>{{ isTicket || row._isTicket ? 'Prioridad' : 'Tecnología' }}</dt>
        <dd>{{ row.tecnologia_label ?? row.tecnologia }}</dd>
      </div>
      <div v-if="cardZonaLine(row)" class="tecnico-alta-card__meta-wide">
        <dt>{{ isTicket || row._isTicket ? 'Contacto / asunto' : 'Zona / dirección' }}</dt>
        <dd class="tecnico-alta-card__truncate" :title="cardZonaLine(row)">{{ cardZonaLine(row) }}</dd>
      </div>
      <div v-if="row.campo_fase_label" class="tecnico-alta-card__meta-wide">
        <dt>Fase campo</dt>
        <dd>{{ row.campo_fase_label }}</dd>
      </div>
    </dl>

    <p v-if="hint" class="tecnico-alta-card__hint" :class="{ 'tecnico-alta-card__hint--rejected': hintRejected }">
      {{ hint }}
    </p>

    <div v-if="showAction && actionLabel" class="tecnico-alta-card__foot">
      <button
        type="button"
        class="tecnico-alta-card__action-btn"
        :class="{ 'tecnico-alta-card__action-btn--secondary': actionSecondary }"
        @click="$emit('action', row)"
      >
        {{ actionLabel }}
      </button>
    </div>
  </article>
</template>

<style scoped>
.tecnico-alta-card {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
  width: 100%;
  padding: 0.625rem 0.625rem 0.5rem 0.75rem;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: var(--go-radius-md, 0.5rem);
  background: var(--go-surface, #fff);
  box-shadow: none;
}

.tecnico-alta-card--disponible {
  border-left: 3px solid #f97316;
  background: linear-gradient(90deg, #fff7ed 0%, var(--go-surface, #fff) 12%);
}

.tecnico-alta-card--asignada {
  border-left: 3px solid var(--go-primary, #2563eb);
}

.tecnico-alta-card--neutral {
  border-left: 3px solid #94a3b8;
}

.tecnico-alta-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.375rem;
}

.tecnico-alta-card__ot {
  flex: 1;
  min-width: 0;
}

.tecnico-alta-card__ot :deep(.installation-ot-badge),
.tecnico-alta-card__ot :deep(.font-mono) {
  font-size: 0.75rem;
  padding: 0.125rem 0.5rem;
  line-height: 1.25;
  font-weight: 600;
}

.tecnico-alta-card__ticket-num {
  font-family: ui-monospace, monospace;
  font-size: 0.75rem;
  font-weight: 700;
  color: var(--go-text, #111827);
}

.tecnico-alta-card__ref {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--go-text, #111827);
  line-height: 1.25;
  display: -webkit-box;
  -webkit-line-clamp: 1;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.tecnico-alta-card__badge {
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  border-radius: 9999px;
  border: 1px solid transparent;
  padding: 0.1rem 0.375rem;
  font-size: 0.625rem;
  font-weight: 600;
  line-height: 1.15;
}

.tecnico-alta-card__badge--disponible {
  color: #b45309;
  background: #fffbeb;
  border-color: #fde68a;
}

.tecnico-alta-card__badge--asignada {
  color: #15803d;
  background: #f0fdf4;
  border-color: #bbf7d0;
}

.tecnico-alta-card__badge--pendiente {
  color: #b45309;
  background: #fffbeb;
  border-color: #fde68a;
}

.tecnico-alta-card__badge--rechazada {
  color: #b91c1c;
  background: #fef2f2;
  border-color: #fecaca;
}

.tecnico-alta-card__badge--neutral {
  color: #4b5563;
  background: #f3f4f6;
  border-color: #e5e7eb;
}

.tecnico-alta-card__meta {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.2rem 0.625rem;
  margin: 0;
}

.tecnico-alta-card__meta-row {
  grid-column: 1 / -1;
  display: grid;
  grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
  gap: 0.2rem 0.625rem;
}

.tecnico-alta-card__meta dt {
  font-size: 0.625rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: var(--go-text-muted, #6b7280);
  line-height: 1.1;
}

.tecnico-alta-card__meta dd {
  margin: 0;
  font-size: 0.75rem;
  color: var(--go-text, #111827);
  line-height: 1.25;
  word-break: break-word;
}

.tecnico-alta-card__meta-wide {
  grid-column: 1 / -1;
}

.tecnico-alta-card__date {
  font-size: 0.6875rem;
  color: var(--go-text-muted, #6b7280);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.tecnico-alta-card__truncate {
  display: -webkit-box;
  -webkit-line-clamp: 1;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.tecnico-alta-card__hint {
  margin: 0;
  padding: 0.35rem 0.5rem;
  border-radius: var(--go-radius-sm, 0.375rem);
  background: #fff7ed;
  border: 1px solid #fed7aa;
  font-size: 0.6875rem;
  line-height: 1.3;
  color: #9a3412;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.tecnico-alta-card__hint--rejected {
  background: #fef2f2;
  border-color: #fecaca;
  color: #991b1b;
}

.tecnico-alta-card__foot {
  display: flex;
  justify-content: flex-end;
  padding-top: 0;
  margin-top: 0.125rem;
}

.tecnico-alta-card__action-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 1.625rem;
  padding: 0.2rem 0.625rem;
  border: none;
  border-radius: var(--go-radius-sm, 0.375rem);
  background: var(--go-primary, #2563eb);
  color: #fff;
  font-size: 0.6875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.18s ease, transform 0.12s ease;
}

.tecnico-alta-card__action-btn:hover {
  background: color-mix(in srgb, var(--go-primary, #2563eb) 88%, #000);
}

.tecnico-alta-card__action-btn:active {
  transform: scale(0.98);
}

.tecnico-alta-card__action-btn--secondary {
  background: #fff;
  color: var(--go-primary, #2563eb);
  border: 1px solid color-mix(in srgb, var(--go-primary, #2563eb) 35%, #e5e7eb);
}

.tecnico-alta-card__action-btn--secondary:hover {
  background: #eff6ff;
}

@media (min-width: 640px) {
  .tecnico-alta-card {
    gap: 0.5rem;
    padding: 0.75rem 0.875rem 0.625rem 1rem;
    border-radius: var(--go-radius-lg, 0.75rem);
    box-shadow: var(--go-shadow-card, 0 1px 2px rgba(16, 36, 62, 0.04));
    height: 100%;
  }

  .tecnico-alta-card--disponible {
    border-left-width: 4px;
  }

  .tecnico-alta-card__ref {
    font-size: 0.875rem;
  }

  .tecnico-alta-card__badge {
    padding: 0.15rem 0.45rem;
    font-size: 0.6875rem;
  }

  .tecnico-alta-card__meta {
    gap: 0.3rem 0.75rem;
  }

  .tecnico-alta-card__meta dd {
    font-size: 0.8125rem;
  }

  .tecnico-alta-card__action-btn {
    min-height: 1.875rem;
    padding: 0.3rem 0.75rem;
    font-size: 0.75rem;
  }
}
</style>
