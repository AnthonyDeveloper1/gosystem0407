<script setup>
defineProps({
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  compact: { type: Boolean, default: false },
})
</script>

<template>
  <section :class="['isp-panel', compact && 'isp-panel--compact']">
    <header v-if="title || $slots.actions" class="isp-panel__head">
      <div class="isp-panel__titles">
        <h1 v-if="title" class="isp-panel__title">{{ title }}</h1>
        <p v-if="subtitle" class="isp-panel__subtitle">{{ subtitle }}</p>
      </div>
      <div v-if="$slots.actions" class="isp-panel__actions">
        <slot name="actions" />
      </div>
    </header>
    <div class="isp-panel__body">
      <slot />
    </div>
  </section>
</template>

<style scoped>
.isp-panel {
  background: var(--surface-card);
  border: 1px solid var(--border-card);
  border-radius: 0.75rem;
  box-shadow: var(--shadow-card);
  overflow: hidden;
}

.isp-panel--compact .isp-panel__head {
  padding: 0.5rem 0.75rem;
}

.isp-panel--compact .isp-panel__body {
  padding: 0.75rem;
}

.isp-panel__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.625rem 0.875rem;
  border-bottom: 1px solid var(--border-card);
  background: var(--header-section-bg);
}

.isp-panel__title {
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 700;
  color: var(--isp-text);
}

.isp-panel__subtitle {
  margin: 0.15rem 0 0;
  font-size: 0.75rem;
  color: var(--isp-text-muted);
}

.isp-panel__body {
  padding: 0.875rem;
}
</style>
