<script setup>
/**
 * Ventana estilo MikroWISP — envoltorio visual reutilizable.
 * Uso opcional; la mayoría de vistas ya usan ModuleHeader + card-table
 * que el tema global estiliza automáticamente.
 */
defineProps({
  title: { type: String, required: true },
})
</script>

<template>
  <div class="isp-window">
    <header class="isp-window__header">
      <h2 class="isp-window__title">{{ title }}</h2>
      <div class="isp-window__header-right">
        <div v-if="$slots.actions" class="module-header__actions">
          <slot name="actions" />
        </div>
        <div class="isp-window__controls" aria-hidden="true">
          <span class="isp-window__ctrl">
            <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
          </span>
          <span class="isp-window__ctrl">
            <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
            </svg>
          </span>
        </div>
      </div>
    </header>
    <div v-if="$slots.toolbar" class="toolbar-go isp-window__toolbar">
      <slot name="toolbar" />
    </div>
    <div class="isp-window__body">
      <slot />
    </div>
  </div>
</template>

<style scoped>
.isp-window {
  background: #fff;
  border: 1px solid var(--mw-window-border, #d2d6de);
  border-radius: var(--mw-radius, 3px);
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
  overflow: hidden;
}

.isp-window__body {
  background: #fff;
}

.isp-window__toolbar {
  border-bottom: 1px solid var(--mw-table-border, #f4f4f4);
}

.isp-window__header-right {
  display: flex;
  align-items: center;
  gap: 6px;
}
</style>
