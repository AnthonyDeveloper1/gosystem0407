<script setup>
defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  columns: { type: Number, default: 2 },
})
</script>

<template>
  <section class="form-section">
    <header class="form-section__head">
      <h3 class="form-section__title">{{ title }}</h3>
      <p v-if="subtitle" class="form-section__subtitle">{{ subtitle }}</p>
    </header>
    <div
      class="form-section__grid"
      :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
    >
      <slot />
    </div>
  </section>
</template>

<style scoped>
.form-section {
  background: var(--surface-card);
  border: 1px solid var(--border-card);
  border-radius: 0.75rem;
  overflow: hidden;
  margin-bottom: 0.75rem;
}

.form-section__head {
  padding: 0.5rem 0.75rem;
  border-bottom: 1px solid var(--border-card);
  background: var(--header-section-bg);
}

.form-section__title {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--isp-text);
}

.form-section__subtitle {
  margin: 0.15rem 0 0;
  font-size: 0.6875rem;
  color: var(--isp-text-muted);
}

.form-section__grid {
  display: grid;
  gap: 0.625rem 0.75rem;
  padding: 0.75rem;
}

@media (max-width: 768px) {
  .form-section__grid {
    grid-template-columns: 1fr !important;
  }
}
</style>
