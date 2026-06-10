<script setup>
import { computed } from 'vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import WhatsappPhoneLink from '@/components/ui/WhatsappPhoneLink.vue'
import { serviceBadge, displayVal, formatDoc } from '@/utils/clientDisplay'

const props = defineProps({
  client: { type: Object, required: true },
})

const estado = computed(() => serviceBadge(props.client))

const routerLabel = computed(() => displayVal(props.client?.router?.name))

const clientId = computed(() => displayVal(props.client?.servicio ?? props.client?.usuario_pppoe ?? props.client?.codigo))

const password = computed(() => displayVal(props.client?.mikrotik_password))

const identificacion = computed(() => formatDoc(props.client))

const ubicacionLabel = computed(() => {
  const lat = props.client?.latitud
  const lng = props.client?.longitud
  if (lat != null && lng != null && lat !== '' && lng !== '') {
    return `Coordenadas: ${lat}, ${lng}`
  }
  return 'Sin ubicación registrada'
})
</script>

<template>
  <SectionCard title="Datos del cliente" icon="user" body-class="!p-0">
    <div class="client-data-form">
      <!-- Estado -->
      <div class="client-data-form__field client-data-form__field--badge">
        <label class="client-data-form__label">Estado</label>
        <div class="client-data-form__control">
          <span :class="['client-data-form__badge', estado.cls]">{{ estado.label }}</span>
        </div>
      </div>

      <!-- Conectado al Router(s) -->
      <div class="client-data-form__field">
        <label class="client-data-form__label">Conectado al Router(s)</label>
        <input type="text" class="client-data-form__input" :value="routerLabel" readonly tabindex="-1" />
      </div>

      <!-- ID -->
      <div class="client-data-form__field">
        <label class="client-data-form__label">ID</label>
        <input type="text" class="client-data-form__input" :value="clientId" readonly tabindex="-1" />
      </div>

      <!-- Contraseña -->
      <div class="client-data-form__field">
        <label class="client-data-form__label">Contraseña</label>
        <div class="client-data-form__input-wrap">
          <input
            type="password"
            class="client-data-form__input client-data-form__input--icon"
            :value="password === '—' ? '' : password"
            readonly
            tabindex="-1"
            autocomplete="off"
          />
          <span class="client-data-form__input-icon" aria-hidden="true" title="Contraseña">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
          </span>
        </div>
      </div>

      <!-- N° Identificación -->
      <div class="client-data-form__field">
        <label class="client-data-form__label">N° Identificación</label>
        <div class="client-data-form__input-wrap">
          <input
            type="text"
            class="client-data-form__input client-data-form__input--icon"
            :value="identificacion"
            readonly
            tabindex="-1"
          />
          <button type="button" class="client-data-form__input-btn" tabindex="-1" aria-label="Buscar identificación">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
          </button>
        </div>
      </div>

      <!-- Cliente -->
      <div class="client-data-form__field client-data-form__field--wide">
        <label class="client-data-form__label">Cliente</label>
        <input
          type="text"
          class="client-data-form__input"
          :value="displayVal(client.nombre_razon_social)"
          readonly
          tabindex="-1"
        />
      </div>

      <!-- Dirección Principal -->
      <div class="client-data-form__field client-data-form__field--wide">
        <label class="client-data-form__label">Dirección Principal</label>
        <input
          type="text"
          class="client-data-form__input"
          :value="displayVal(client.direccion)"
          readonly
          tabindex="-1"
        />
      </div>

      <!-- Teléfono fijo -->
      <div class="client-data-form__field">
        <label class="client-data-form__label">Teléfono fijo</label>
        <input
          type="text"
          class="client-data-form__input"
          :value="displayVal(client.telefono_2)"
          readonly
          tabindex="-1"
        />
      </div>

      <!-- Teléfono móvil -->
      <div class="client-data-form__field">
        <label class="client-data-form__label">Teléfono móvil</label>
        <div class="client-data-form__input client-data-form__input--static">
          <WhatsappPhoneLink v-if="client.telefono_1" :phone="client.telefono_1" />
          <span v-else class="text-gray-400">—</span>
        </div>
      </div>

      <!-- E-mail -->
      <div class="client-data-form__field client-data-form__field--wide">
        <label class="client-data-form__label">E-mail</label>
        <input type="text" class="client-data-form__input" :value="displayVal(client.email)" readonly tabindex="-1" />
      </div>

      <!-- Ubicación -->
      <div class="client-data-form__field client-data-form__field--wide">
        <label class="client-data-form__label">Ubicación</label>
        <select class="client-data-form__input client-data-form__select" disabled>
          <option>{{ ubicacionLabel }}</option>
        </select>
      </div>

      <!-- N° Código de pago -->
      <div class="client-data-form__field client-data-form__field--wide">
        <label class="client-data-form__label">N° Código de pago</label>
        <input
          type="text"
          class="client-data-form__input"
          :value="displayVal(client.codigo_pago)"
          readonly
          tabindex="-1"
        />
        <p class="client-data-form__hint">Código de referencia para pagos y conciliación del cliente.</p>
      </div>
    </div>
  </SectionCard>
</template>

<style scoped>
.client-data-form {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.4rem 0.75rem;
  padding: 0.625rem 0.75rem;
  background: #ffffff;
}

@media (min-width: 640px) {
  .client-data-form {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (min-width: 1280px) {
  .client-data-form {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

.client-data-form__field {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  min-width: 0;
}

.client-data-form__field--wide {
  grid-column: 1 / -1;
}

.client-data-form__field--badge .client-data-form__control {
  min-height: 30px;
  display: flex;
  align-items: center;
}

.client-data-form__label {
  font-size: 13px;
  font-weight: 600;
  color: #64748b;
  letter-spacing: 0.01em;
  line-height: 1.2;
}

.client-data-form__input {
  width: 100%;
  min-height: 30px;
  height: 30px;
  padding: 0.25rem 0.5rem;
  font-size: 13px;
  line-height: 1.35;
  color: #1e293b;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  outline: none;
}

.client-data-form__input:focus {
  border-color: #cbd5e1;
}

.client-data-form__input:read-only {
  cursor: default;
}

.client-data-form__input--static {
  display: flex;
  align-items: center;
  min-height: 30px;
  height: auto;
  background: #f8fafc;
}

.client-data-form__select {
  appearance: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 0.5rem center;
  padding-right: 1.75rem;
  color: #475569;
}

.client-data-form__input-wrap {
  position: relative;
  display: flex;
  align-items: stretch;
}

.client-data-form__input--icon {
  padding-right: 2.25rem;
}

.client-data-form__input-icon {
  position: absolute;
  right: 0;
  top: 0;
  bottom: 0;
  width: 2.25rem;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #94a3b8;
  pointer-events: none;
}

.client-data-form__input-icon svg {
  width: 15px;
  height: 15px;
}

.client-data-form__input-btn {
  position: absolute;
  right: 0;
  top: 0;
  bottom: 0;
  width: 2.25rem;
  display: flex;
  align-items: center;
  justify-content: center;
  border: none;
  background: transparent;
  color: #64748b;
  cursor: default;
  border-radius: 0 8px 8px 0;
}

.client-data-form__input-btn svg {
  width: 15px;
  height: 15px;
}

.client-data-form__hint {
  margin: 0.15rem 0 0;
  font-size: 10px;
  line-height: 1.35;
  color: #94a3b8;
}

.client-data-form__badge {
  display: inline-flex;
  align-items: center;
  padding: 0.2rem 0.55rem;
  border-radius: 6px;
  font-size: 11px;
  font-weight: 600;
}

.client-data-form__badge.badge-green {
  background: #f0fdf4;
  color: #15803d;
  border: 1px solid #bbf7d0;
}

.client-data-form__badge.badge-amber {
  background: #fffbeb;
  color: #b45309;
  border: 1px solid #fde68a;
}

.client-data-form__badge.badge-red {
  background: #fef2f2;
  color: #b91c1c;
  border: 1px solid #fecaca;
}

.client-data-form__badge.badge-neutral {
  background: #f3f4f6;
  color: #4b5563;
  border: 1px solid #e5e7eb;
}
</style>
