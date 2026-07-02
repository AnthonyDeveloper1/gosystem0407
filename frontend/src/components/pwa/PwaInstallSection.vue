<script setup>
import { computed } from 'vue'
import { useBrandingStore } from '@/store/branding'
import { usePwaInstall } from '@/composables/usePwaInstall'
import PwaInstallButton from '@/components/pwa/PwaInstallButton.vue'
import PwaIosInstallCard from '@/components/pwa/PwaIosInstallCard.vue'

const props = defineProps({
  variant: {
    type: String,
    default: 'settings',
    validator: (v) => ['settings', 'sidebar', 'compact'].includes(v),
  },
})

const brandingStore = useBrandingStore()
const {
  pwaReady,
  showInstallButton,
  showIosCard,
  showInstalledMessage,
  showMissingIconWarning,
} = usePwaInstall()

const appName = computed(() => brandingStore.pwaAppName || brandingStore.companyName)

const sectionClass = computed(() => {
  if (props.variant === 'sidebar') return 'pwa-section pwa-section--sidebar'
  if (props.variant === 'compact') return 'pwa-section pwa-section--compact'
  return 'pwa-section'
})

const visible = computed(() => {
  if (props.variant === 'sidebar') {
    if (!pwaReady.value) return false
    if (showInstalledMessage.value) return false
    return showInstallButton.value || showIosCard.value
  }
  if (showMissingIconWarning.value && props.variant === 'settings') return true
  if (showInstalledMessage.value) return true
  if (showInstallButton.value) return true
  if (showIosCard.value) return true
  if (props.variant === 'settings') return true
  return false
})
</script>

<template>
  <section v-if="visible" :class="sectionClass">
    <template v-if="variant === 'settings'">
      <div class="pwa-preview-row">
        <div class="pwa-preview-row__icon">
          <img v-if="brandingStore.pwaIconUrl" :src="brandingStore.pwaIconUrl" :alt="appName" />
          <span v-else>{{ appName.slice(0, 2).toUpperCase() }}</span>
        </div>
        <div>
          <p class="pwa-section__title">Agregar acceso directo</p>
          <p class="pwa-section__desc">
            Instala <strong>{{ appName }}</strong> en tu celular con el ícono configurado. Abrirá el login sin barra del navegador.
          </p>
        </div>
      </div>
    </template>

    <template v-else-if="variant === 'sidebar'">
      <p class="pwa-section__title">Acceso directo</p>
      <p class="pwa-section__desc">Instala la app en tu celular.</p>
    </template>

    <div v-if="showMissingIconWarning" class="pwa-warning">
      Suba un ícono PWA (512×512) arriba antes de instalar el acceso directo.
    </div>

    <template v-else>
      <PwaInstallButton :variant="variant === 'sidebar' ? 'sidebar' : 'default'" />

      <PwaIosInstallCard v-if="showIosCard" class="mt-3" />

      <p v-if="showInstalledMessage && !showInstallButton && !showIosCard" class="pwa-status pwa-status--success">
        ✅ La aplicación ya está instalada.
      </p>
    </template>
  </section>
</template>

<style scoped>
.mt-3 {
  margin-top: 0.75rem;
}
</style>
