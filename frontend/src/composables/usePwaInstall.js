import { computed, onMounted } from 'vue'
import { storeToRefs } from 'pinia'
import { useBrandingStore } from '@/store/branding'
import { usePwaInstallStore } from '@/store/pwaInstall'

/**
 * Composable de instalación PWA.
 * Delega estado global al store para compartir deferredPrompt entre componentes.
 */
export function usePwaInstall() {
  const brandingStore = useBrandingStore()
  const pwa = usePwaInstallStore()
  const pwaRefs = storeToRefs(pwa)

  onMounted(() => {
    pwa.bindWindowEvents()
    pwa.refreshInstalledState()
  })

  const hasPwaIcon = computed(() => Boolean(brandingStore.pwaIconUrl))
  const pwaReady = computed(() => Boolean(brandingStore.pwaReady ?? brandingStore.pwaIconUrl))

  const showInstallButton = computed(() => {
    if (!pwaReady.value) return false
    if (pwa.isInstalledState) return false
    if (pwa.isIosSafari) return false
    return pwa.canInstall
  })

  const showIosCard = computed(() => {
    if (!pwaReady.value) return false
    if (pwa.isInstalledState) return false
    return pwa.isIosSafari
  })

  const showInstalledMessage = computed(() => pwa.isInstalledState)

  const showMissingIconWarning = computed(() => !pwaReady.value)

  return {
    ...pwaRefs,
    buttonLabel: pwa.buttonLabel,
    statusMessage: pwa.statusMessage,
    installApp: pwa.installApp,
    refreshInstalledState: pwa.refreshInstalledState,
    dismissBanner: pwa.dismissBanner,
    hasPwaIcon,
    pwaReady,
    showInstallButton,
    showIosCard,
    showInstalledMessage,
    showMissingIconWarning,
  }
}
