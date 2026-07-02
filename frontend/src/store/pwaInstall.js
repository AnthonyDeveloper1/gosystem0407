import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

/** Detecta si la app ya corre como PWA instalada (sin barra del navegador). */
export function detectStandaloneMode() {
  if (typeof window === 'undefined') return false
  return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true
}

/** iPhone / iPad con Safari. */
export function detectIosSafari() {
  if (typeof navigator === 'undefined') return false
  const ua = navigator.userAgent
  const isIos = /iphone|ipad|ipod/i.test(ua) && !window.MSStream
  const isSafari = /safari/i.test(ua) && !/crios|fxios|edgios/i.test(ua)
  return isIos && isSafari
}

/** Detecta dispositivo móvil (teléfono / tablet). */
export function detectMobileDevice() {
  if (typeof navigator === 'undefined') return false
  const ua = navigator.userAgent
  if (/android|iphone|ipad|ipod/i.test(ua)) return true
  if (typeof window !== 'undefined' && window.matchMedia('(max-width: 768px)').matches) return true
  return false
}

let listenersBound = false

const BANNER_DISMISS_KEY = 'pwa-install-banner-dismissed'

/**
 * Store global PWA: un solo deferredPrompt compartido entre todos los componentes.
 * Estados: idle | preparing | installing | installed | error
 */
export const usePwaInstallStore = defineStore('pwaInstall', () => {
  const deferredPrompt = ref(null)
  const installState = ref('idle')
  const installError = ref('')
  const isInstalled = ref(false)
  const canInstall = ref(false)
  const isIosSafari = ref(false)
  const isAndroid = ref(false)
  const isMobile = ref(false)
  const bannerDismissed = ref(false)

  const isBusy = computed(() => ['preparing', 'installing'].includes(installState.value))
  const isInstalledState = computed(() => installState.value === 'installed' || isInstalled.value)

  const showBottomBanner = computed(() => {
    if (isInstalledState.value) return false
    if (bannerDismissed.value) return false
    if (isMobile.value) return true
    return canInstall.value || isIosSafari.value
  })

  const buttonLabel = computed(() => {
    if (installState.value === 'preparing') return 'Preparando instalación...'
    if (installState.value === 'installing') return 'Instalando...'
    if (isInstalledState.value) return 'Aplicación instalada'
    return 'Agregar acceso directo'
  })

  const statusMessage = computed(() => {
    if (installState.value === 'preparing') return 'Preparando instalación...'
    if (installState.value === 'installing') return 'Instalando...'
    if (installState.value === 'installed' || isInstalled.value) return 'Aplicación instalada correctamente.'
    if (installState.value === 'error') return installError.value || 'No fue posible instalar la aplicación.'
    return ''
  })

  function bindWindowEvents() {
    if (listenersBound || typeof window === 'undefined') return
    listenersBound = true

    loadBannerDismissed()
    isIosSafari.value = detectIosSafari()
    isAndroid.value = /android/i.test(navigator.userAgent)
    isMobile.value = detectMobileDevice()
    isInstalled.value = detectStandaloneMode()
    if (isInstalled.value) installState.value = 'installed'

    window.addEventListener('beforeinstallprompt', onBeforeInstallPrompt)
    window.addEventListener('appinstalled', onAppInstalled)
  }

  function onBeforeInstallPrompt(event) {
    event.preventDefault()
    deferredPrompt.value = event
    canInstall.value = true
    installError.value = ''
    if (installState.value === 'error') installState.value = 'idle'
    if (isMobile.value && bannerDismissed.value) {
      clearBannerDismissed()
    }
  }

  function onAppInstalled() {
    deferredPrompt.value = null
    canInstall.value = false
    isInstalled.value = true
    installState.value = 'installed'
    installError.value = ''
    bannerDismissed.value = true
  }

  function refreshInstalledState() {
    isInstalled.value = detectStandaloneMode()
    if (isInstalled.value) installState.value = 'installed'
  }

  function dismissBanner() {
    bannerDismissed.value = true
    try {
      localStorage.setItem(BANNER_DISMISS_KEY, '1')
    } catch {
      // ignore
    }
  }

  function loadBannerDismissed() {
    try {
      bannerDismissed.value = localStorage.getItem(BANNER_DISMISS_KEY) === '1'
    } catch {
      bannerDismissed.value = false
    }
  }

  function clearBannerDismissed() {
    bannerDismissed.value = false
    try {
      localStorage.removeItem(BANNER_DISMISS_KEY)
    } catch {
      // ignore
    }
  }

  /**
   * Dispara el diálogo nativo de instalación (Chrome Android, Edge, etc.).
   * No usa modales personalizados en Android.
   */
  async function installApp() {
    refreshInstalledState()
    if (isInstalledState.value) return true

    if (!deferredPrompt.value) {
      return false
    }

    installState.value = 'preparing'
    installError.value = ''

    await new Promise((resolve) => window.setTimeout(resolve, 300))
    installState.value = 'installing'

    try {
      await deferredPrompt.value.prompt()
      const { outcome } = await deferredPrompt.value.userChoice
      deferredPrompt.value = null
      canInstall.value = false

      if (outcome === 'accepted') {
        isInstalled.value = true
        installState.value = 'installed'
        return true
      }

      installState.value = 'idle'
      return false
    } catch {
      installState.value = 'error'
      installError.value = 'No fue posible instalar la aplicación.'
      return false
    }
  }

  return {
    deferredPrompt,
    installState,
    installError,
    isInstalled,
    canInstall,
    isIosSafari,
    isAndroid,
    isMobile,
    bannerDismissed,
    showBottomBanner,
    isBusy,
    isInstalledState,
    buttonLabel,
    statusMessage,
    bindWindowEvents,
    refreshInstalledState,
    installApp,
    dismissBanner,
    clearBannerDismissed,
  }
})
