<script setup>
defineProps({
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  compact: { type: Boolean, default: true },
  padding: { type: Boolean, default: true },
})
</script>

<template>
  <article :class="['go-card', compact && 'go-card--compact', !padding && 'go-card--flush']">
    <header v-if="title || $slots.header" class="go-card__head">
      <slot name="header">
        <div>
          <h3 v-if="title" class="go-card__title">{{ title }}</h3>
          <p v-if="subtitle" class="go-card__subtitle">{{ subtitle }}</p>
        </div>
      </slot>
      <div v-if="$slots.actions" class="go-card__actions">
        <slot name="actions" />
      </div>
    </header>
    <div class="go-card__body">
      <slot />
    </div>
  </article>
</template>

<style scoped>
.go-card {
  background: var(--surface-card);
  border: 1px solid var(--border-card);
  border-radius: 0.75rem;
  box-shadow: var(--shadow-card);
}

.go-card--compact .go-card__head {
  padding: 0.5rem 0.75rem;
}

.go-card--compact .go-card__body {
  padding: 0.75rem;
}

.go-card--flush .go-card__body {
  padding: 0;
}

.go-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.625rem 0.875rem;
  border-bottom: 1px solid var(--border-card);
  background: var(--header-section-bg);
}

.go-card__title {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--isp-text);
}

.go-card__subtitle {
  margin: 0.1rem 0 0;
  font-size: 0.6875rem;
  color: var(--isp-text-muted);
}

.go-card__body {
  padding: 0.875rem;
}
</style>
