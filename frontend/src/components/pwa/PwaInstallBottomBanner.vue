<script setup>
import { computed, onUnmounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useBrandingStore } from '@/store/branding'
import { usePwaInstallStore } from '@/store/pwaInstall'
import PwaIosInstallCard from '@/components/pwa/PwaIosInstallCard.vue'
import PwaAndroidInstallCard from '@/components/pwa/PwaAndroidInstallCard.vue'

const brandingStore = useBrandingStore()
const pwaStore = usePwaInstallStore()
const {
  showBottomBanner,
  isIosSafari,
  isAndroid,
  isMobile,
  canInstall,
  isBusy,
  installState,
} = storeToRefs(pwaStore)

const showIosHelp = ref(false)
const showAndroidHelp = ref(false)

const appName = computed(() => brandingStore.pwaAppName || brandingStore.companyName)
const iconUrl = computed(() => {
  if (brandingStore.pwaIconUrl || brandingStore.pwaIcon192Url) {
    return brandingStore.pwaIcon192Url || brandingStore.pwaIconUrl
  }
  return brandingStore.loginBrandLogoUrl || brandingStore.loginLogoUrl
})

const visible = computed(() => showBottomBanner.value)

const installLabel = computed(() => {
  if (installState.value === 'preparing') return 'Preparando...'
  if (installState.value === 'installing') return 'Instalando...'
  return 'Instalar'
})

function syncBodyPadding(show) {
  if (typeof document === 'undefined') return
  document.body.classList.toggle('pwa-banner-open', show)
}

watch(visible, syncBodyPadding, { immediate: true })

onUnmounted(() => syncBodyPadding(false))

async function handleInstall() {
  closeSheets()

  if (isIosSafari.value) {
    showIosHelp.value = true
    return
  }

  if (canInstall.value && !isBusy.value) {
    const ok = await pwaStore.installApp()
    if (ok) {
      pwaStore.dismissBanner()
    }
    return
  }

  if (isAndroid.value || isMobile.value) {
    showAndroidHelp.value = true
  }
}

function handleClose(event) {
  event?.stopPropagation?.()
  event?.preventDefault?.()
  closeSheets()
  pwaStore.dismissBanner()
}

function closeSheets() {
  showIosHelp.value = false
  showAndroidHelp.value = false
}
</script>

<template>
  <Teleport to="body">
    <Transition name="pwa-banner-slide">
      <aside
        v-if="visible"
        class="pwa-bottom-banner"
        role="dialog"
        aria-label="Instalar aplicación"
      >
        <button
          type="button"
          class="pwa-bottom-banner__close"
          aria-label="Cerrar"
          @click.stop.prevent="handleClose"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>

        <div class="pwa-bottom-banner__icon">
          <img v-if="iconUrl" :src="iconUrl" :alt="appName" />
          <span v-else>{{ appName.slice(0, 2).toUpperCase() }}</span>
        </div>

        <div class="pwa-bottom-banner__text">
          <p class="pwa-bottom-banner__title">{{ appName }}</p>
          <p class="pwa-bottom-banner__subtitle">
            <span class="pwa-bottom-banner__dot" aria-hidden="true" />
            App disponible · Sin Play Store ni APK
          </p>
        </div>

        <button
          type="button"
          class="pwa-bottom-banner__install"
          :disabled="isBusy"
          @click.stop="handleInstall"
        >
          {{ installLabel }}
        </button>
      </aside>
    </Transition>

    <Transition name="pwa-banner-fade">
      <div v-if="showIosHelp" class="pwa-bottom-banner__ios-sheet" @click.self="closeSheets">
        <div class="pwa-bottom-banner__ios-card">
          <PwaIosInstallCard />
          <button type="button" class="pwa-bottom-banner__ios-close" @click="closeSheets">Cerrar</button>
        </div>
      </div>
    </Transition>

    <Transition name="pwa-banner-fade">
      <div v-if="showAndroidHelp" class="pwa-bottom-banner__ios-sheet" @click.self="closeSheets">
        <div class="pwa-bottom-banner__ios-card">
          <PwaAndroidInstallCard />
          <button type="button" class="pwa-bottom-banner__ios-close" @click="closeSheets">Cerrar</button>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
