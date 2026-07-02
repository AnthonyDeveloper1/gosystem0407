import { computed } from 'vue'

function normalizeBaseUrl(value) {
  if (!value || typeof value !== 'string') return ''
  return value.trim().replace(/\/$/, '')
}

const configuredBaseUrl = normalizeBaseUrl(import.meta.env.VITE_PUBLIC_ACCESS_URL)
const productionBaseUrl = normalizeBaseUrl(import.meta.env.VITE_PRODUCTION_URL)

export function useAccessUrl() {
  const runtimeOrigin = computed(() => {
    if (typeof window === 'undefined') return ''
    return window.location.origin
  })

  const isLocalhostContext = computed(() => /localhost|127\.0\.0\.1/i.test(runtimeOrigin.value))

  const localLoginUrl = computed(() => {
    if (configuredBaseUrl) return `${configuredBaseUrl}/login`
    if (!isLocalhostContext.value) return `${runtimeOrigin.value}/login`
    return ''
  })

  const productionLoginUrl = computed(() => {
    if (!productionBaseUrl) return ''
    return `${productionBaseUrl}/login`
  })

  const loginUrl = computed(() => {
    if (localLoginUrl.value) return localLoginUrl.value
    if (productionLoginUrl.value) return productionLoginUrl.value
    if (runtimeOrigin.value) return `${runtimeOrigin.value}/login`
    return '/login'
  })

  const shareLabel = computed(() => {
    if (configuredBaseUrl) return 'Enlace para celular y otros dispositivos (misma red WiFi)'
    if (!isLocalhostContext.value) return 'Enlace de acceso al login'
    return 'Enlace para celular (configure VITE_PUBLIC_ACCESS_URL con la IP de su PC)'
  })

  async function copyLoginUrl() {
    try {
      await navigator.clipboard.writeText(loginUrl.value)
      return true
    } catch {
      return false
    }
  }

  return {
    loginUrl,
    localLoginUrl,
    productionLoginUrl,
    isLocalhostContext,
    shareLabel,
    copyLoginUrl,
  }
}
