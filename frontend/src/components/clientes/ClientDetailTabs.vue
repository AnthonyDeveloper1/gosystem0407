<script setup>
const props = defineProps({
  tabs: { type: Array, required: true },
  modelValue: { type: String, required: true },
})

const emit = defineEmits(['update:modelValue'])

function select(id) {
  emit('update:modelValue', id)
}
</script>

<template>
  <nav class="client-detail-tabs" aria-label="Secciones del cliente">
    <button
      v-for="tab in tabs"
      :key="tab.id"
      type="button"
      :class="['client-detail-tabs__btn', { 'client-detail-tabs__btn--active': modelValue === tab.id }]"
      @click="select(tab.id)"
    >
      {{ tab.label }}
    </button>
  </nav>
</template>

<style scoped>
.client-detail-tabs {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 0;
  width: 100%;
  padding: 6px 8px 0;
  overflow-x: auto;
  background: #171a1f;
  border-radius: 12px 12px 0 0;
  border: 1px solid #2a3038;
  border-bottom: none;
  scrollbar-width: thin;
  scrollbar-color: #4b5563 #171a1f;
}

.client-detail-tabs::-webkit-scrollbar {
  height: 6px;
}

.client-detail-tabs::-webkit-scrollbar-thumb {
  background: #4b5563;
  border-radius: 3px;
}

.client-detail-tabs__btn {
  margin: 0;
  padding: 10px 16px;
  border: none;
  border-radius: 8px 8px 0 0;
  background: transparent;
  color: #e5e7eb;
  font-size: 12px;
  font-weight: 500;
  line-height: 1.25;
  white-space: nowrap;
  cursor: pointer;
  transition: background 0.15s ease, color 0.15s ease;
}

.client-detail-tabs__btn:hover:not(.client-detail-tabs__btn--active) {
  background: rgba(255, 255, 255, 0.08);
  color: #ffffff;
}

.client-detail-tabs__btn--active {
  background: #ffffff;
  color: #111827;
  font-weight: 600;
  padding-top: 12px;
  padding-bottom: 11px;
  margin-bottom: -1px;
  position: relative;
  z-index: 1;
}

.client-detail-tabs__btn--active:hover {
  background: #ffffff;
  color: #111827;
}
</style>
