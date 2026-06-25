<script setup>
const props = defineProps({
  steps: { type: Array, required: true },
  current: { type: Number, required: true },
  /** compact = pills (instalaciones); bar = bloques horizontales (registro cliente) */
  variant: { type: String, default: 'compact' },
})

const emit = defineEmits(['go'])

function stepState(index) {
  if (props.current === index) return 'active'
  if (props.current > index) return 'completed'
  return 'pending'
}

function canGoTo(index) {
  return index <= props.current
}
</script>

<template>
  <!-- Variante barra profesional (registro cliente) -->
  <div v-if="variant === 'bar'" class="wizard-stepper-bar mb-4">
    <div class="wizard-stepper-bar__track" role="list" aria-label="Pasos del registro">
      <button
        v-for="(step, i) in steps"
        :key="step.key"
        type="button"
        role="listitem"
        :class="[
          'wizard-stepper-bar__step',
          `wizard-stepper-bar__step--${stepState(i)}`,
          { 'wizard-stepper-bar__step--clickable': canGoTo(i) },
        ]"
        :disabled="!canGoTo(i)"
        :aria-current="current === i ? 'step' : undefined"
        @click="canGoTo(i) && emit('go', i)"
      >
        <span class="wizard-stepper-bar__indicator" aria-hidden="true">
          <svg
            v-if="stepState(i) === 'completed'"
            class="wizard-stepper-bar__check"
            viewBox="0 0 20 20"
            fill="currentColor"
          >
            <path
              fill-rule="evenodd"
              d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
              clip-rule="evenodd"
            />
          </svg>
          <span v-else class="wizard-stepper-bar__number">{{ i + 1 }}</span>
        </span>
        <span class="wizard-stepper-bar__text">
          <span class="wizard-stepper-bar__title">{{ step.label }}</span>
          <span v-if="step.subtitle" class="wizard-stepper-bar__subtitle">{{ step.subtitle }}</span>
        </span>
      </button>
    </div>
  </div>

  <!-- Variante compacta (instalaciones y otros) -->
  <div v-else class="mb-4">
    <div class="flex items-center gap-1 overflow-x-auto pb-1">
      <template v-for="(step, i) in steps" :key="step.key">
        <button
          type="button"
          :class="[
            'flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-colors',
            current === i ? 'bg-primary text-white' : current > i ? 'bg-primary/10 text-primary' : 'bg-gray-100 text-gray-500',
          ]"
          @click="emit('go', i)"
        >
          <span :class="['w-5 h-5 rounded-full flex items-center justify-center text-[10px] font-bold', current === i ? 'bg-white/20' : 'bg-white border border-gray-200 text-gray-600']">{{ i + 1 }}</span>
          {{ step.label }}
        </button>
        <span v-if="i < steps.length - 1" class="text-gray-300 hidden sm:inline">›</span>
      </template>
    </div>
  </div>
</template>

<style scoped>
.wizard-stepper-bar {
  background: var(--go-surface);
  border: 1px solid var(--go-border);
  border-radius: var(--go-radius-lg);
  box-shadow: var(--tech-shadow-panel);
  overflow: hidden;
}

.wizard-stepper-bar__track {
  display: flex;
  width: 100%;
  overflow-x: auto;
  scrollbar-width: thin;
  scrollbar-color: #cbd5e1 transparent;
}

.wizard-stepper-bar__track::-webkit-scrollbar {
  height: 4px;
}

.wizard-stepper-bar__step:not(:last-child) {
  border-right: 1px solid var(--go-border);
}

.wizard-stepper-bar__step {
  flex: 1 1 0;
  min-width: 140px;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border: none;
  border-bottom: 3px solid transparent;
  background: var(--go-surface-soft);
  text-align: left;
  cursor: default;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.wizard-stepper-bar__step--clickable:not(:disabled) {
  cursor: pointer;
}

.wizard-stepper-bar__step--clickable:not(:disabled):hover {
  filter: brightness(0.98);
}

.wizard-stepper-bar__step:disabled {
  cursor: default;
}

/* Pendiente */
.wizard-stepper-bar__step--pending {
  background: var(--go-surface-soft);
  border-bottom-color: transparent;
}

.wizard-stepper-bar__step--pending .wizard-stepper-bar__indicator {
  background: var(--go-surface);
  border: 1px solid var(--go-border);
  color: var(--go-text-muted);
}

.wizard-stepper-bar__step--pending .wizard-stepper-bar__title {
  color: var(--go-text);
  font-weight: 500;
}

.wizard-stepper-bar__step--pending .wizard-stepper-bar__subtitle {
  color: var(--go-text-faint);
}

/* Activo */
.wizard-stepper-bar__step--active {
  background: var(--go-primary-soft);
  border-bottom-color: var(--go-primary);
}

.wizard-stepper-bar__step--active .wizard-stepper-bar__indicator {
  background: var(--go-primary);
  border: none;
  color: #ffffff;
  box-shadow: 0 0 0 3px var(--go-primary-glow);
}

.wizard-stepper-bar__step--active .wizard-stepper-bar__title {
  color: var(--go-primary-deep);
  font-weight: 700;
}

.wizard-stepper-bar__step--active .wizard-stepper-bar__subtitle {
  color: var(--go-text-muted);
}

/* Completado */
.wizard-stepper-bar__step--completed {
  background: color-mix(in srgb, var(--go-success) 8%, var(--go-surface));
  border-bottom-color: var(--go-success);
}

.wizard-stepper-bar__step--completed .wizard-stepper-bar__indicator {
  background: var(--go-success);
  border: none;
  color: #ffffff;
}

.wizard-stepper-bar__step--completed .wizard-stepper-bar__title {
  color: color-mix(in srgb, var(--go-success) 85%, var(--go-text));
  font-weight: 600;
}

.wizard-stepper-bar__step--completed .wizard-stepper-bar__subtitle {
  color: var(--go-text-muted);
}

.wizard-stepper-bar__indicator {
  flex-shrink: 0;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 700;
  line-height: 1;
}

.wizard-stepper-bar__check {
  width: 14px;
  height: 14px;
}

.wizard-stepper-bar__number {
  line-height: 1;
}

.wizard-stepper-bar__text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.wizard-stepper-bar__title {
  font-size: 13px;
  line-height: 1.25;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.wizard-stepper-bar__subtitle {
  font-size: 11px;
  line-height: 1.3;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

@media (max-width: 640px) {
  .wizard-stepper-bar__step {
    min-width: 120px;
    padding: 12px 12px;
  }

  .wizard-stepper-bar__title {
    font-size: 12px;
  }

  .wizard-stepper-bar__subtitle {
    font-size: 10px;
  }
}
</style>
