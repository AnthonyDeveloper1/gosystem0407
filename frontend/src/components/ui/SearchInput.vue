<script setup>
defineProps({
  modelValue: { type: String, default: '' },
  placeholder: { type: String, default: 'Buscar...' },
})

defineEmits(['update:modelValue'])
</script>

<template>
  <label class="go-search">
    <svg class="go-search__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
    </svg>
    <input
      type="search"
      :value="modelValue"
      :placeholder="placeholder"
      class="go-search__input"
      autocomplete="off"
      @input="$emit('update:modelValue', $event.target.value)"
    />
  </label>
</template>

<style scoped>
.go-search {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  height: 2rem;
  padding: 0 0.55rem;
  border: 1px solid var(--input-border);
  border-radius: 0.4375rem;
  background: #fff;
  min-width: 10rem;
}

.go-search:focus-within {
  border-color: var(--isp-primary);
  box-shadow: 0 0 0 2px rgba(30, 144, 255, 0.1);
}

.go-search__icon {
  width: 0.875rem;
  height: 0.875rem;
  color: var(--isp-text-muted);
  flex-shrink: 0;
}

.go-search__input {
  flex: 1;
  min-width: 0;
  border: 0;
  outline: none;
  background: transparent;
  font-size: 0.8125rem;
  color: var(--isp-text);
}

.go-search__input::placeholder {
  color: var(--isp-text-muted);
}
</style>
