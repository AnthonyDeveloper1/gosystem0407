<script setup>
defineProps({
  modelValue: { type: [String, Number], default: '' },
  label: { type: String, default: '' },
  type: { type: String, default: 'text' },
  placeholder: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  id: { type: String, default: '' },
})

defineEmits(['update:modelValue'])
</script>

<template>
  <label class="go-input-field">
    <span v-if="label" class="go-input-field__label">{{ label }}</span>
    <input
      :id="id"
      :type="type"
      :value="modelValue"
      :placeholder="placeholder"
      :disabled="disabled"
      class="go-input-field__control"
      @input="$emit('update:modelValue', $event.target.value)"
    />
  </label>
</template>

<style scoped>
.go-input-field {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.go-input-field__label {
  font-size: var(--fs-label);
  font-weight: 600;
  color: var(--isp-text);
}

.go-input-field__control {
  height: 2rem;
  padding: 0 0.625rem;
  border: 1px solid var(--input-border);
  border-radius: 0.4375rem;
  font-size: var(--fs-input);
  color: var(--isp-text);
  background: #fff;
  transition: border-color 0.15s, box-shadow 0.15s;
}

.go-input-field__control:focus {
  outline: none;
  border-color: var(--isp-primary);
  box-shadow: 0 0 0 2px rgba(30, 144, 255, 0.12);
}

.go-input-field__control:disabled {
  background: #f8fafc;
  cursor: not-allowed;
}
</style>
