<script setup>
import { usePwaInstall } from '@/composables/usePwaInstall'

const props = defineProps({
  variant: {
    type: String,
    default: 'default',
    validator: (v) => ['default', 'sidebar'].includes(v),
  },
})

const {
  installApp,
  isBusy,
  isInstalledState,
  showInstallButton,
  buttonLabel,
  statusMessage,
  installState,
} = usePwaInstall()

async function handleClick() {
  if (isBusy.value || isInstalledState.value) return
  await installApp()
}
</script>

<template>
  <button
    v-if="showInstallButton"
    type="button"
    class="pwa-install-btn"
    :class="{
      'pwa-install-btn--installed': isInstalledState,
      'pwa-install-btn--sidebar': variant === 'sidebar',
    }"
    :disabled="isBusy || isInstalledState"
    @click="handleClick"
  >
    <span v-if="!isInstalledState" aria-hidden="true">📲</span>
    <span v-else aria-hidden="true">✅</span>
    {{ buttonLabel }}
  </button>

  <p
    v-if="statusMessage && (installState !== 'idle' || isInstalledState)"
    class="pwa-status"
    :class="{
      'pwa-status--success': installState === 'installed' || isInstalledState,
      'pwa-status--error': installState === 'error',
    }"
  >
    <template v-if="installState === 'installed' || isInstalledState">✔ {{ statusMessage }}</template>
    <template v-else-if="installState === 'error'">{{ statusMessage }}</template>
    <template v-else>{{ statusMessage }}</template>
  </p>
</template>
