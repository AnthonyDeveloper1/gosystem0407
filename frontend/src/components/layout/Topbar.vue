<script setup>
import { computed, ref, onMounted, onUnmounted, watch } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import SearchInput from '@/components/ui/SearchInput.vue'
import IconButton from '@/components/ui/IconButton.vue'
import salesRiskApi from '@/services/salesRisk'
import { riskClientsTotal, riskNotificationText } from '@/utils/salesRiskDisplay'

defineEmits(['toggle-sidebar'])

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const loggingOut = ref(false)
const globalSearch = ref('')

const notificationsOpen = ref(false)
const notificationsLoading = ref(false)
const riskItems = ref([])
const riskTotal = ref(0)
const notificationsRoot = ref(null)

const pageTitle = computed(() => route.meta?.title ?? '')
const showRiskNotifications = computed(() => auth.isVendedora)

async function loadRiskNotifications() {
  if (!auth.isVendedora) {
    riskItems.value = []
    riskTotal.value = 0
    return
  }

  notificationsLoading.value = true
  try {
    const { data } = await salesRiskApi.list()
    const payload = data.data ?? {}
    riskItems.value = payload.items ?? []
    riskTotal.value = riskClientsTotal(payload)
  } catch {
    riskItems.value = []
    riskTotal.value = 0
  } finally {
    notificationsLoading.value = false
  }
}

function toggleNotifications() {
  notificationsOpen.value = !notificationsOpen.value
  if (notificationsOpen.value) {
    loadRiskNotifications()
  }
}

function closeNotifications() {
  notificationsOpen.value = false
}

function onDocumentClick(event) {
  if (!notificationsOpen.value) return
  if (notificationsRoot.value?.contains(event.target)) return
  closeNotifications()
}

function goToRiskList() {
  closeNotifications()
  router.push('/ventas/en-riesgo')
}

async function handleLogout() {
  loggingOut.value = true
  try {
    await auth.logout()
    router.push('/login')
  } finally {
    loggingOut.value = false
  }
}

watch(() => auth.isVendedora, (isVendedora) => {
  if (isVendedora) {
    loadRiskNotifications()
  } else {
    riskItems.value = []
    riskTotal.value = 0
    closeNotifications()
  }
})

watch(() => route.path, () => {
  if (auth.isVendedora) {
    loadRiskNotifications()
  }
})

onMounted(() => {
  document.addEventListener('click', onDocumentClick)
  if (auth.isVendedora) {
    loadRiskNotifications()
  }
})

onUnmounted(() => {
  document.removeEventListener('click', onDocumentClick)
})
</script>

<template>
  <header class="isp-topbar">
    <div class="isp-topbar__left">
      <button
        type="button"
        class="isp-topbar__menu-btn"
        aria-label="Abrir menú"
        @click="$emit('toggle-sidebar')"
      >
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
        </svg>
      </button>
      <div class="isp-topbar__breadcrumb">
        <span class="isp-topbar__app">GO Systems ISP</span>
        <span v-if="pageTitle" class="isp-topbar__sep">/</span>
        <span v-if="pageTitle" class="isp-topbar__page">{{ pageTitle }}</span>
      </div>
    </div>

    <div class="isp-topbar__right">
      <SearchInput
        v-model="globalSearch"
        placeholder="Buscar cliente..."
        class="hidden sm:block"
      />

      <div class="isp-topbar__divider hidden sm:block" aria-hidden="true" />

      <div
        v-if="showRiskNotifications"
        ref="notificationsRoot"
        class="isp-topbar__notifications"
      >
        <button
          type="button"
          class="isp-topbar__bell-btn"
          title="Notificaciones"
          aria-label="Notificaciones"
          :aria-expanded="notificationsOpen"
          @click.stop="toggleNotifications"
        >
          <svg class="w-[1.05rem] h-[1.05rem]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
          </svg>
          <span v-if="riskTotal > 0" class="isp-topbar__bell-badge">{{ riskTotal }}</span>
        </button>

        <div v-if="notificationsOpen" class="isp-topbar__notifications-panel">
          <div class="isp-topbar__notifications-head">
            <span>Notificaciones</span>
            <span v-if="riskTotal > 0" class="isp-topbar__notifications-count">{{ riskTotal }}</span>
          </div>

          <div v-if="notificationsLoading" class="isp-topbar__notifications-empty">
            Cargando...
          </div>

          <div v-else-if="!riskItems.length" class="isp-topbar__notifications-empty">
            No tienes clientes en riesgo.
          </div>

          <ul v-else class="isp-topbar__notifications-list">
            <li v-for="item in riskItems" :key="`${item.prospect_id}-${item.client_id}`">
              <RouterLink
                to="/ventas/en-riesgo"
                class="isp-topbar__notification-item"
                @click="closeNotifications"
              >
                {{ riskNotificationText(item) }}
              </RouterLink>
            </li>
          </ul>

          <button
            v-if="riskItems.length"
            type="button"
            class="isp-topbar__notifications-footer"
            @click="goToRiskList"
          >
            Ver todos en riesgo
          </button>
        </div>
      </div>

      <IconButton v-else title="Notificaciones">
        <svg class="w-[1.05rem] h-[1.05rem]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
        </svg>
      </IconButton>

      <IconButton title="Ayuda">
        <svg class="w-[1.05rem] h-[1.05rem]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
      </IconButton>

      <IconButton
        variant="danger"
        :title="loggingOut ? 'Cerrando sesión...' : 'Cerrar sesión'"
        :disabled="loggingOut"
        @click="handleLogout"
      >
        <svg v-if="!loggingOut" class="w-[1.05rem] h-[1.05rem]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
        </svg>
        <svg v-else class="w-[1.05rem] h-[1.05rem] animate-spin" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
        </svg>
      </IconButton>
    </div>
  </header>
</template>

<style scoped>
.isp-topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  height: var(--isp-topbar-height, 3.25rem);
  padding: 0 0.75rem;
  background: var(--isp-topbar-bg);
  border-bottom: 1px solid #e8edf3;
  flex-shrink: 0;
  z-index: 20;
}

@media (min-width: 1024px) {
  .isp-topbar {
    padding: 0 1rem;
  }
}

.isp-topbar__left {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
}

.isp-topbar__menu-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  border: 0;
  border-radius: 0.4375rem;
  background: transparent;
  color: #94a3b8;
  cursor: pointer;
}

.isp-topbar__menu-btn:hover {
  background: #f1f5f9;
  color: #475569;
}

@media (min-width: 1024px) {
  .isp-topbar__menu-btn {
    display: none;
  }
}

.isp-topbar__breadcrumb {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  min-width: 0;
  font-size: 0.8125rem;
}

.isp-topbar__app {
  font-weight: 600;
  color: var(--isp-text-muted);
  white-space: nowrap;
}

.isp-topbar__sep {
  color: #cbd5e1;
}

.isp-topbar__page {
  font-weight: 600;
  color: var(--isp-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.isp-topbar__right {
  display: flex;
  align-items: center;
  gap: 0.25rem;
  margin-left: auto;
}

.isp-topbar__divider {
  width: 1px;
  height: 1.25rem;
  background: #e8edf3;
  margin: 0 0.15rem;
}

.isp-topbar__notifications {
  position: relative;
}

.isp-topbar__bell-btn {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  border: 0;
  border-radius: 0.4375rem;
  background: transparent;
  color: var(--isp-text-muted);
  cursor: pointer;
  transition: background-color 0.15s, color 0.15s;
}

.isp-topbar__bell-btn:hover {
  background: #f1f5f9;
  color: var(--isp-text);
}

.isp-topbar__bell-badge {
  position: absolute;
  top: 0.15rem;
  right: 0.15rem;
  min-width: 1rem;
  height: 1rem;
  padding: 0 0.2rem;
  border-radius: 999px;
  background: #dc2626;
  color: #fff;
  font-size: 0.625rem;
  font-weight: 700;
  line-height: 1rem;
  text-align: center;
}

.isp-topbar__notifications-panel {
  position: absolute;
  top: calc(100% + 0.35rem);
  right: 0;
  width: min(20rem, calc(100vw - 1.5rem));
  background: #fff;
  border: 1px solid #e8edf3;
  border-radius: 0.65rem;
  box-shadow: 0 10px 24px rgba(15, 23, 42, 0.12);
  z-index: 50;
  overflow: hidden;
}

.isp-topbar__notifications-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0.65rem 0.85rem;
  border-bottom: 1px solid #f1f5f9;
  font-size: 0.8125rem;
  font-weight: 600;
  color: var(--isp-text);
}

.isp-topbar__notifications-count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 1.25rem;
  height: 1.25rem;
  padding: 0 0.35rem;
  border-radius: 999px;
  background: #fee2e2;
  color: #dc2626;
  font-size: 0.6875rem;
}

.isp-topbar__notifications-empty {
  padding: 0.85rem;
  font-size: 0.75rem;
  color: #64748b;
}

.isp-topbar__notifications-list {
  list-style: none;
  margin: 0;
  padding: 0.25rem 0;
  max-height: 16rem;
  overflow-y: auto;
}

.isp-topbar__notification-item {
  display: block;
  padding: 0.6rem 0.85rem;
  font-size: 0.75rem;
  line-height: 1.35;
  color: #334155;
  text-decoration: none;
  transition: background-color 0.15s;
}

.isp-topbar__notification-item:hover {
  background: #fff5f5;
  color: #b91c1c;
}

.isp-topbar__notifications-footer {
  width: 100%;
  border: 0;
  border-top: 1px solid #f1f5f9;
  background: #fafafa;
  padding: 0.55rem 0.85rem;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--isp-primary, #1e90ff);
  cursor: pointer;
  text-align: left;
}

.isp-topbar__notifications-footer:hover {
  background: #f1f5f9;
}
</style>
