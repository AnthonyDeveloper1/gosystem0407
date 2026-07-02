<script setup>
import { computed } from 'vue'
import { useBrandingStore } from '@/store/branding'

const brandingStore = useBrandingStore()
const appName = computed(() => brandingStore.pwaAppName || brandingStore.companyName)
</script>

<template>
  <div class="pwa-ios-card" role="region" aria-label="Instalar en iPhone">
    <p class="pwa-ios-card__title">📱 Instalar en iPhone</p>
    <ol class="pwa-ios-card__steps">
      <li>Pulsa <strong>Compartir</strong> en Safari.</li>
      <li>Selecciona <strong>Agregar a pantalla de inicio</strong>.</li>
      <li>Confirma el nombre <strong>{{ appName }}</strong> y presiona <strong>Agregar</strong>.</li>
    </ol>
    <p class="pwa-status pwa-status--info">Al abrir el ícono entrarás directo al login del sistema.</p>
  </div>
</template>
