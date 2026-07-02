import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import brandingApi from '@/services/branding'
import { resolveStorageUrl } from '@/lib/resolveStorageUrl'

const DEFAULT_LOGIN_TITLE = 'Iniciar sesión'
const DEFAULT_LOGIN_SUBTITLE = 'Accede a tu panel administrativo'

const DEFAULT_COMPANY = {
  trade_name: 'GO Systems',
  legal_name: '',
  ruc: '',
  address: '',
  country: 'Perú',
  country_code: 'PE',
  timezone: 'America/Lima',
  locale: 'es',
  currency: 'PEN',
  currency_symbol: 'S/',
  phone_code: '+51',
  phone: '',
  email: '',
  block_country_login: true,
  portal_name: 'GO Systems',
  pwa_app_name: 'GO Systems',
  pwa_theme_color: '#1677ff',
  messaging_include_corporate: false,
  messaging_include_personal: false,
}

export const useBrandingStore = defineStore('branding', () => {
  const sidebarCoverUrl = ref(null)
  const loginTitle = ref(DEFAULT_LOGIN_TITLE)
  const loginSubtitle = ref(DEFAULT_LOGIN_SUBTITLE)
  const loginLogoUrl = ref(null)
  const loginBrandLogoUrl = ref(null)
  const erpLogoUrl = ref(null)
  const portalLogoUrl = ref(null)
  const pwaIconUrl = ref(null)
  const pwaIcon192Url = ref(null)
  const pwaReady = ref(false)
  const company = ref({ ...DEFAULT_COMPANY })
  const loaded = ref(false)

  const displayLoginTitle = computed(() => loginTitle.value || DEFAULT_LOGIN_TITLE)
  const displayLoginSubtitle = computed(() => loginSubtitle.value || DEFAULT_LOGIN_SUBTITLE)
  const companyName = computed(() => company.value.trade_name || DEFAULT_COMPANY.trade_name)
  const sidebarMarkLogoUrl = computed(() => erpLogoUrl.value || loginBrandLogoUrl.value || loginLogoUrl.value)
  const portalName = computed(() => company.value.portal_name || company.value.trade_name || DEFAULT_COMPANY.trade_name)
  const pwaAppName = computed(() => company.value.pwa_app_name || company.value.trade_name || DEFAULT_COMPANY.pwa_app_name)

  function applyData(data) {
    sidebarCoverUrl.value = resolveStorageUrl(data?.sidebar_cover_url)
    loginTitle.value = data?.login_title || DEFAULT_LOGIN_TITLE
    loginSubtitle.value = data?.login_subtitle || DEFAULT_LOGIN_SUBTITLE
    loginLogoUrl.value = resolveStorageUrl(data?.login_logo_url)
    loginBrandLogoUrl.value = resolveStorageUrl(data?.login_brand_logo_url)
    erpLogoUrl.value = resolveStorageUrl(data?.erp_logo_url)
    portalLogoUrl.value = resolveStorageUrl(data?.portal_logo_url)
    pwaIconUrl.value = resolveStorageUrl(data?.pwa_icon_url)
    pwaIcon192Url.value = resolveStorageUrl(data?.pwa_icon_192_url) || resolveStorageUrl(data?.pwa_icon_url)
    pwaReady.value = Boolean(data?.pwa_ready ?? data?.pwa_icon_url)
    company.value = {
      ...DEFAULT_COMPANY,
      trade_name: data?.trade_name ?? DEFAULT_COMPANY.trade_name,
      legal_name: data?.legal_name ?? '',
      ruc: data?.ruc ?? '',
      address: data?.address ?? '',
      country: data?.country ?? DEFAULT_COMPANY.country,
      country_code: data?.country_code ?? DEFAULT_COMPANY.country_code,
      timezone: data?.timezone ?? DEFAULT_COMPANY.timezone,
      locale: data?.locale ?? DEFAULT_COMPANY.locale,
      currency: data?.currency ?? DEFAULT_COMPANY.currency,
      currency_symbol: data?.currency_symbol ?? DEFAULT_COMPANY.currency_symbol,
      phone_code: data?.phone_code ?? DEFAULT_COMPANY.phone_code,
      phone: data?.phone ?? '',
      email: data?.email ?? '',
      block_country_login: Boolean(data?.block_country_login ?? true),
      portal_name: data?.portal_name ?? DEFAULT_COMPANY.portal_name,
      pwa_app_name: data?.pwa_app_name ?? DEFAULT_COMPANY.pwa_app_name,
      pwa_theme_color: data?.pwa_theme_color ?? DEFAULT_COMPANY.pwa_theme_color,
      messaging_include_corporate: Boolean(data?.messaging_include_corporate),
      messaging_include_personal: Boolean(data?.messaging_include_personal),
    }
    loaded.value = true
    applyDocumentBranding()
  }

  function applyDocumentBranding() {
    if (typeof document === 'undefined') return
    const appName = pwaAppName.value || companyName.value
    document.title = `${companyName.value} — GO Systems`
    let themeMeta = document.querySelector('meta[name="theme-color"]')
    if (!themeMeta) {
      themeMeta = document.createElement('meta')
      themeMeta.setAttribute('name', 'theme-color')
      document.head.appendChild(themeMeta)
    }
    themeMeta.setAttribute('content', company.value.pwa_theme_color || '#1677ff')

    const cacheVersion = [pwaIconUrl.value, pwaIcon192Url.value, loginBrandLogoUrl.value, loginLogoUrl.value]
      .map((url) => {
        const match = String(url || '').match(/[?&]v=(\d+)/)
        return match?.[1] ?? null
      })
      .find(Boolean) || String(Date.now())

    let manifestLink = document.querySelector('link[rel="manifest"]')
    if (!manifestLink) {
      manifestLink = document.createElement('link')
      manifestLink.setAttribute('rel', 'manifest')
      document.head.appendChild(manifestLink)
    }
    manifestLink.setAttribute('href', `/api/manifest.webmanifest?v=${cacheVersion}`)

    const appleTitle = document.querySelector('meta[name="apple-mobile-web-app-title"]')
    if (appleTitle) {
      appleTitle.setAttribute('content', appName)
    }

    let appleCapable = document.querySelector('meta[name="apple-mobile-web-app-capable"]')
    if (!appleCapable) {
      appleCapable = document.createElement('meta')
      appleCapable.setAttribute('name', 'apple-mobile-web-app-capable')
      document.head.appendChild(appleCapable)
    }
    appleCapable.setAttribute('content', 'yes')

    let appleStatus = document.querySelector('meta[name="apple-mobile-web-app-status-bar-style"]')
    if (!appleStatus) {
      appleStatus = document.createElement('meta')
      appleStatus.setAttribute('name', 'apple-mobile-web-app-status-bar-style')
      document.head.appendChild(appleStatus)
    }
    appleStatus.setAttribute('content', 'default')

    const touchIconUrl = pwaIcon192Url.value || pwaIconUrl.value
    if (touchIconUrl) {
      let appleTouch = document.querySelector('link[rel="apple-touch-icon"]')
      if (!appleTouch) {
        appleTouch = document.createElement('link')
        appleTouch.setAttribute('rel', 'apple-touch-icon')
        document.head.appendChild(appleTouch)
      }
      appleTouch.setAttribute('href', touchIconUrl)

      let favicon = document.querySelector('link[rel="icon"]')
      if (!favicon) {
        favicon = document.createElement('link')
        favicon.setAttribute('rel', 'icon')
        document.head.appendChild(favicon)
      }
      favicon.setAttribute('href', touchIconUrl)
    }
  }

  async function loadBranding({ force = false } = {}) {
    if (loaded.value && !force) return
    try {
      const { data } = await brandingApi.get()
      applyData(data.data ?? data)
    } catch {
      if (!loaded.value) {
        sidebarCoverUrl.value = null
        loginTitle.value = DEFAULT_LOGIN_TITLE
        loginSubtitle.value = DEFAULT_LOGIN_SUBTITLE
        loginLogoUrl.value = null
        loginBrandLogoUrl.value = null
        erpLogoUrl.value = null
        portalLogoUrl.value = null
        pwaIconUrl.value = null
        pwaIcon192Url.value = null
        pwaReady.value = false
        company.value = { ...DEFAULT_COMPANY }
        loaded.value = true
      }
    }
  }

  function setSidebarCoverUrl(url) {
    sidebarCoverUrl.value = url || null
    loaded.value = true
  }

  function setLoginBranding({ title, subtitle, logoUrl } = {}) {
    if (title !== undefined) loginTitle.value = title || DEFAULT_LOGIN_TITLE
    if (subtitle !== undefined) loginSubtitle.value = subtitle || DEFAULT_LOGIN_SUBTITLE
    if (logoUrl !== undefined) loginLogoUrl.value = logoUrl || null
    loaded.value = true
  }

  return {
    sidebarCoverUrl,
    loginTitle,
    loginSubtitle,
    loginLogoUrl,
    loginBrandLogoUrl,
    erpLogoUrl,
    portalLogoUrl,
    pwaIconUrl,
    pwaIcon192Url,
    pwaReady,
    company,
    displayLoginTitle,
    displayLoginSubtitle,
    companyName,
    sidebarMarkLogoUrl,
    portalName,
    pwaAppName,
    loaded,
    loadBranding,
    applyData,
    applyDocumentBranding,
    setSidebarCoverUrl,
    setLoginBranding,
  }
})
