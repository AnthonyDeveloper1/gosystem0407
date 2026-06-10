<script setup>
const props = defineProps({
  title: { type: String, required: true },
  value: { type: String, default: '—' },
  subtitle: { type: String, default: '' },
  icon: { type: String, default: 'calendar' },
  variant: {
    type: String,
    default: 'blue',
    validator: (v) => ['blue', 'orange', 'green', 'red', 'cyan', 'purple'].includes(v),
  },
})

const ICONS = {
  calendar:
    'M8 2v4 M16 2v4 M3 10h18 M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
  'file-text':
    'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z M14 2v6h6 M16 13H8 M16 17H8 M10 9H8',
  message: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
  ban: 'M18 6L6 18 M6 6l12 12',
  wallet:
    'M21 12V7H5a2 2 0 0 1 0-4h14v4 M3 5v14a2 2 0 0 0 2 2h16v-5 M18 12a2 2 0 1 0 0 4h4v-4z',
  chart: 'M18 20V10 M12 20V4 M6 20v-6',
}
</script>

<template>
  <div class="notification-summary-card" :class="`notification-summary-card--${variant}`">
    <div class="notification-summary-card__icon-wrap" aria-hidden="true">
      <svg
        class="notification-summary-card__icon"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path :d="ICONS[icon] ?? ICONS.calendar" />
      </svg>
    </div>
    <div class="notification-summary-card__body min-w-0">
      <p class="notification-summary-card__datetime">{{ value }}</p>
      <p class="notification-summary-card__event">{{ title }}</p>
      <p v-if="subtitle" class="notification-summary-card__subtitle">{{ subtitle }}</p>
    </div>
  </div>
</template>

<style scoped>
.notification-summary-card {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  width: 100%;
  min-height: 64px;
  padding: 12px 14px;
  border-radius: 11px;
  border: none;
  color: #ffffff;
  box-shadow: 0 4px 14px rgba(15, 23, 42, 0.18);
  transition: transform 0.15s ease, box-shadow 0.15s ease;
  align-self: start;
}

.notification-summary-card:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 18px rgba(15, 23, 42, 0.22);
}

.notification-summary-card__icon-wrap {
  flex-shrink: 0;
  width: 2.125rem;
  height: 2.125rem;
  border-radius: 0.5rem;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(255, 255, 255, 0.22);
  color: #ffffff;
}

.notification-summary-card__icon {
  width: 18px;
  height: 18px;
}

.notification-summary-card__body {
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 0.15rem;
  overflow: hidden;
  flex: 1;
  min-width: 0;
}

.notification-summary-card__datetime {
  margin: 0;
  font-size: 14px;
  font-weight: 700;
  line-height: 1.25;
  color: #ffffff;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.notification-summary-card__event {
  margin: 0;
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  line-height: 1.25;
  color: rgba(255, 255, 255, 0.9);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.notification-summary-card__subtitle {
  margin: 0;
  font-size: 11px;
  line-height: 1.3;
  color: rgba(255, 255, 255, 0.82);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Día de pago */
.notification-summary-card--blue {
  background: linear-gradient(135deg, #1e90ff 0%, #2da8ff 100%);
}

/* Crear factura */
.notification-summary-card--orange {
  background: linear-gradient(135deg, #f59e0b 0%, #fb923c 100%);
}

/* Recordatorio / aviso pantalla */
.notification-summary-card--green {
  background: linear-gradient(135deg, #14b8a6 0%, #10b981 100%);
}

/* Próximo corte */
.notification-summary-card--red {
  background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);
}

/* Deuda actual */
.notification-summary-card--cyan {
  background: linear-gradient(135deg, #2563eb 0%, #3b82f6 100%);
}

/* Saldo / estado */
.notification-summary-card--purple {
  background: linear-gradient(135deg, #c026d3 0%, #ec4899 100%);
}
</style>
