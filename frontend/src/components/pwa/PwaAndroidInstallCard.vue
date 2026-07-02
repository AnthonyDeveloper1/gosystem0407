<script setup>
import { computed } from 'vue'
import { useBrandingStore } from '@/store/branding'

const brandingStore = useBrandingStore()
const appName = computed(() => brandingStore.pwaAppName || brandingStore.companyName)
</script>

<template>
  <div class="pwa-android-card" role="region" aria-label="Instalar en Android">
    <p class="pwa-android-card__title">📲 Instalar en Android</p>
    <ol class="pwa-android-card__steps">
      <li>Toca el menú <strong>⋮</strong> de Chrome (arriba a la derecha).</li>
      <li>Selecciona <strong>Instalar aplicación</strong> o <strong>Agregar a pantalla de inicio</strong>.</li>
      <li>En el cuadro <strong>Instalar aplicación</strong>, confirma el nombre <strong>{{ appName }}</strong> y toca <strong>Instalar</strong>.</li>
      <li>El ícono quedará en tu pantalla de inicio como acceso directo al login.</li>
    </ol>
    <p class="pwa-status pwa-status--info">Al abrir el ícono entrarás directo al login del sistema.</p>
  </div>
</template>

<style scoped>
.pwa-android-card__title {
  font-size: 0.88rem;
  font-weight: 700;
  color: #1e3a8a;
  margin: 0 0 0.5rem;
}

.pwa-android-card__steps {
  margin: 0 0 0 1.1rem;
  padding: 0;
  font-size: 0.82rem;
  color: #334155;
  display: grid;
  gap: 0.35rem;
}
</style>
