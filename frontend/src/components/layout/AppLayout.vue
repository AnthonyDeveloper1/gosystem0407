<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import Sidebar from './Sidebar.vue'
import Topbar from './Topbar.vue'
import PwaInstallBottomBanner from '@/components/pwa/PwaInstallBottomBanner.vue'
import { useBrandingStore } from '@/store/branding'
import { useAuthStore } from '@/store/auth'

const route = useRoute()
const auth = useAuthStore()
const sidebarOpen = ref(false)
const brandingStore = useBrandingStore()

const isTecnicoShell = computed(() =>
  auth.isTecnico && (route.path === '/tecnico' || route.path.startsWith('/tecnico/')),
)

onMounted(() => {
  brandingStore.loadBranding()
})
</script>

<template>
  <div class="isp-shell" :class="{ 'isp-shell--tecnico': isTecnicoShell }">
    <Transition name="fade">
      <div
        v-if="sidebarOpen"
        class="isp-shell__overlay fixed inset-0 z-30 bg-black/50 lg:hidden"
        @click="sidebarOpen = false"
      />
    </Transition>

    <Sidebar :open="sidebarOpen" @close="sidebarOpen = false" />

    <div class="isp-shell__main">
      <Topbar @toggle-sidebar="sidebarOpen = !sidebarOpen" />
      <main class="isp-shell__content">
        <RouterView v-slot="{ Component }">
          <Transition name="page">
            <component :is="Component" :key="route.path" />
          </Transition>
        </RouterView>
      </main>
    </div>

    <PwaInstallBottomBanner />
  </div>
</template>

<style scoped>
.isp-shell {
  display: flex;
  height: 100vh;
  height: 100dvh;
  overflow: hidden;
  background: var(--isp-page-bg);
}

.isp-shell__main {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-width: 0;
  min-height: 0;
}

.isp-shell__content {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: var(--app-main-padding-block) var(--app-main-padding-inline);
  background: var(--isp-page-bg);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.2s;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

.page-enter-active,
.page-leave-active {
  transition: opacity 0.12s ease, transform 0.12s ease;
}

.page-enter-from {
  opacity: 0;
  transform: translateY(6px);
}

.page-leave-to {
  opacity: 0;
}
</style>
