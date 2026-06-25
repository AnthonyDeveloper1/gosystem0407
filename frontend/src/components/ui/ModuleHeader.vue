<script setup>
defineProps({
  eyebrow: { type: String, default: '' },
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  variant: {
    type: String,
    default: 'default',
    validator: (v) => ['default', 'brand', 'noc'].includes(v),
  },
})
</script>

<template>
  <header
    class="module-header isp-window__header"
    :class="{
      'module-header--default': variant === 'default',
      'module-header--brand': variant === 'brand',
      'module-header--noc': variant === 'noc',
    }"
  >
    <div class="module-header__text min-w-0 isp-window__header-main">
      <p v-if="eyebrow" class="module-header__eyebrow">{{ eyebrow }}</p>
      <h1 class="module-header__title isp-window__title">{{ title }}</h1>
      <p v-if="subtitle" class="module-header__subtitle">{{ subtitle }}</p>
      <slot name="meta" />
    </div>
    <div class="isp-window__header-right">
      <div v-if="$slots.actions" class="module-header__actions">
        <slot name="actions" />
      </div>
      <div class="isp-window__controls" aria-hidden="true">
        <span class="isp-window__ctrl" title="Ventana">
          <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
        </span>
        <span class="isp-window__ctrl" title="Pantalla">
          <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
          </svg>
        </span>
      </div>
    </div>
  </header>
</template>

<style scoped>
.isp-window__header-main {
  flex: 1;
  min-width: 0;
}

.isp-window__header-right {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-shrink: 0;
}
</style>
