<script setup>
defineProps({
  modelValue: { type: [String, Number], default: '' },
  label: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  id: { type: String, default: '' },
})

defineEmits(['update:modelValue'])
</script>

<template>
  <label class="go-select-field">
    <span v-if="label" class="go-select-field__label">{{ label }}</span>
    <select
      :id="id"
      :value="modelValue"
      :disabled="disabled"
      class="go-select-field__control"
      @change="$emit('update:modelValue', $event.target.value)"
    >
      <slot />
    </select>
  </label>
</template>

<style scoped>
.go-select-field {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.go-select-field__label {
  font-size: var(--fs-label);
  font-weight: 600;
  color: var(--isp-text);
}

.go-select-field__control {
  height: 2rem;
  padding: 0 0.625rem;
  border: 1px solid var(--input-border);
  border-radius: 0.4375rem;
  font-size: var(--fs-input);
  color: var(--isp-text);
  background: #fff;
}

.go-select-field__control:focus {
  outline: none;
  border-color: var(--isp-primary);
  box-shadow: 0 0 0 2px rgba(30, 144, 255, 0.12);
}
</style>
