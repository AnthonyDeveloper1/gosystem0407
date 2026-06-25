<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import Panel from '@/components/ui/Panel.vue'
import GoBadge from '@/components/ui/Badge.vue'

const route = useRoute()

const title = computed(() => route.meta.placeholderTitle ?? route.meta.title ?? 'Módulo')
const description = computed(
  () => route.meta.placeholderDescription ?? 'Sección en preparación para el sistema GO Systems ISP.',
)
</script>

<template>
  <div class="page-content isp-module-page" data-module="app">
    <Panel :title="title" :subtitle="description" class="isp-window-panel">
      <template #actions>
        <GoBadge variant="warning">Pendiente</GoBadge>
      </template>

      <div class="placeholder-module">
        <div class="placeholder-module__icon" aria-hidden="true">
          <svg class="w-10 h-10" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
          </svg>
        </div>
        <p class="placeholder-module__status">Módulo pendiente de implementación</p>
        <p class="placeholder-module__hint">
          La funcionalidad de backend y APIs no ha sido conectada aún. Esta vista es solo maquetación visual.
        </p>
        <button type="button" class="btn-secondary !text-sm opacity-60 cursor-not-allowed" disabled>
          Próximamente
        </button>
      </div>

      <div class="card-table mt-4">
        <table class="compact-table">
          <thead>
            <tr>
              <th>Referencia</th>
              <th>Estado</th>
              <th>Notas</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="text-sm text-gray-500" colspan="3">Sin registros — módulo no implementado</td>
            </tr>
          </tbody>
        </table>
      </div>
    </Panel>
  </div>
</template>

<style scoped>
.placeholder-module {
  text-align: center;
  padding: 2rem 1rem;
}

.placeholder-module__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 4rem;
  height: 4rem;
  border-radius: 1rem;
  background: var(--isp-bg-muted);
  color: var(--isp-text-muted);
  margin-bottom: 1rem;
}

.placeholder-module__status {
  font-size: 1rem;
  font-weight: 600;
  color: var(--isp-text);
  margin: 0 0 0.5rem;
}

.placeholder-module__hint {
  font-size: 0.8125rem;
  color: var(--isp-text-muted);
  max-width: 28rem;
  margin: 0 auto 1.25rem;
}
</style>
