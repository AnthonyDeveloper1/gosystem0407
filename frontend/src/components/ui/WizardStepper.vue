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
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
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

.wizard-stepper-bar__step {
  flex: 1 1 0;
  min-width: 140px;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 14px 16px;
  border: none;
  border-bottom: 3px solid transparent;
  background: #f8fafc;
  text-align: left;
  cursor: default;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.wizard-stepper-bar__step:not(:last-child) {
  border-right: 1px solid #e2e8f0;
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
  background: #f8fafc;
  border-bottom-color: transparent;
}

.wizard-stepper-bar__step--pending .wizard-stepper-bar__indicator {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  color: #64748b;
}

.wizard-stepper-bar__step--pending .wizard-stepper-bar__title {
  color: #475569;
  font-weight: 500;
}

.wizard-stepper-bar__step--pending .wizard-stepper-bar__subtitle {
  color: #94a3b8;
}

/* Activo */
.wizard-stepper-bar__step--active {
  background: #fff0f7;
  border-bottom-color: #ff007f;
}

.wizard-stepper-bar__step--active .wizard-stepper-bar__indicator {
  background: #ff007f;
  border: none;
  color: #ffffff;
  box-shadow: 0 0 0 3px rgba(255, 0, 127, 0.15);
}

.wizard-stepper-bar__step--active .wizard-stepper-bar__title {
  color: #9d174d;
  font-weight: 700;
}

.wizard-stepper-bar__step--active .wizard-stepper-bar__subtitle {
  color: #be185d;
}

/* Completado */
.wizard-stepper-bar__step--completed {
  background: #f0fdf4;
  border-bottom-color: #86efac;
}

.wizard-stepper-bar__step--completed .wizard-stepper-bar__indicator {
  background: #16a34a;
  border: none;
  color: #ffffff;
}

.wizard-stepper-bar__step--completed .wizard-stepper-bar__title {
  color: #15803d;
  font-weight: 600;
}

.wizard-stepper-bar__step--completed .wizard-stepper-bar__subtitle {
  color: #16a34a;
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
