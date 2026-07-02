<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { useAtencionCountersStore } from '@/store/atencionCounters'
import { useBrandingStore } from '@/store/branding'
import { getMenuForUser, ROLE_LABELS } from '@/lib/menu'
import installationsApi from '@/services/installations'
import MenuItem from './MenuItem.vue'
import PwaInstallSection from '@/components/pwa/PwaInstallSection.vue'

defineProps({ open: Boolean })
defineEmits(['close'])

const route = useRoute()
const auth = useAuthStore()
const atencionCounters = useAtencionCountersStore()
const brandingStore = useBrandingStore()
const pendingInstallCount = ref(0)

const canSeeOfficeAlerts = computed(() =>
  auth.isAuthenticated && auth.hasRole(['admin', 'supervisor', 'atencion_cliente']),
)

atencionCounters.setCanPoll(() =>
  auth.isAuthenticated && auth.hasRole(['admin', 'supervisor', 'atencion_cliente']),
)

const menuSections = computed(() => {
  const sections = getMenuForUser(auth)
  if (!canSeeOfficeAlerts.value) return sections

  const prospectBadge = formatBadge(atencionCounters.prospectosPendientes)

  return sections.map((section) => {
    if (section.id !== 'ventas' || !section.children?.length) return section

    const children = section.children.map((child) => {
      if (child.id !== 'prospectos_pendientes' || !prospectBadge) return child
      return { ...child, badge: prospectBadge }
    })

    return { ...section, children }
  })
})

const userRoleLabel = computed(
  () => ROLE_LABELS[auth.userRole] ?? auth.userRole ?? 'Usuario',
)

const sidebarCoverUrl = computed(() => brandingStore.sidebarCoverUrl)

const sidebarUserStyle = computed(() => {
  if (!sidebarCoverUrl.value) return undefined
  return { backgroundImage: `url(${sidebarCoverUrl.value})` }
})

function formatBadge(count) {
  if (!count || count <= 0) return null
  return count > 99 ? '99+' : String(count)
}

async function loadPendingInstallCount() {
  if (!canSeeOfficeAlerts.value) return
  try {
    const { data } = await installationsApi.summary()
    pendingInstallCount.value = data.data?.pendientes_count ?? 0
  } catch {
    pendingInstallCount.value = 0
  }
}

onMounted(() => {
  loadPendingInstallCount()
})

watch(
  canSeeOfficeAlerts,
  (enabled) => {
    if (enabled) {
      atencionCounters.startPolling()
    } else {
      atencionCounters.stopPolling()
    }
  },
  { immediate: true },
)

onUnmounted(() => {
  atencionCounters.stopPolling()
})

watch(
  () => route.path,
  (path) => {
    if (path.startsWith('/instalaciones')) loadPendingInstallCount()
    if (canSeeOfficeAlerts.value && (path.startsWith('/ventas') || path === '/dashboard')) {
      atencionCounters.refresh()
    }
  },
)

function isActive(path) {
  if (!path) return false
  return route.path === path || (path !== '/' && route.path.startsWith(path + '/'))
}

function isMenuItemActive(item) {
  if (item.to && isActive(item.to)) return true
  if (!item.children?.length) return false
  return item.children.some((child) => isMenuItemActive(child))
}

function isSectionActive(section) {
  if (section.to && isActive(section.to)) return true
  if (section.children?.some((child) => isMenuItemActive(child))) return true
  if (section.id === 'instalaciones' && route.path.startsWith('/instalaciones')) return true
  if (section.id === 'gestion_red' && route.path.startsWith('/network')) return true
  if (section.id === 'general') {
    return (
      route.path === '/ajustes'
      || route.path.startsWith('/configuracion')
      || route.path.startsWith('/ajustes/')
      || route.path.startsWith('/admin/usuarios')
      || route.path.startsWith('/mikrotik')
    )
  }
  return false
}

function sectionBadge(section) {
  if (section.id === 'instalaciones' && pendingInstallCount.value > 0) {
    return formatBadge(pendingInstallCount.value)
  }
  if (section.id === 'ventas' && atencionCounters.prospectosPendientes > 0) {
    return formatBadge(atencionCounters.prospectosPendientes)
  }
  return null
}
</script>

<template>
  <aside
    :class="[
      'isp-sidebar',
      'fixed left-0 top-0 bottom-0 z-40 flex flex-col',
      'transition-transform duration-300 ease-in-out',
      'lg:relative lg:translate-x-0 lg:z-auto lg:flex-shrink-0',
      open ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
    ]"
  >
    <div class="isp-sidebar__logo">
      <div class="isp-sidebar__logo-mark" aria-hidden="true">
        <img
          v-if="brandingStore.sidebarMarkLogoUrl"
          :src="brandingStore.sidebarMarkLogoUrl"
          alt=""
          class="isp-sidebar__logo-img"
        />
        <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
          <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
        </svg>
      </div>
      <div class="isp-sidebar__logo-text">
        <p class="isp-sidebar__logo-title">{{ brandingStore.companyName }}</p>
        <p class="isp-sidebar__logo-sub">& Technology</p>
      </div>
      <button
        type="button"
        class="isp-sidebar__close lg:hidden"
        aria-label="Cerrar menú"
        @click="$emit('close')"
      >
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
        </svg>
      </button>
    </div>

    <div
      class="isp-sidebar__user"
      :class="{ 'isp-sidebar__user--cover': !!sidebarCoverUrl }"
      :style="sidebarUserStyle"
    >
      <div v-if="sidebarCoverUrl" class="isp-sidebar__user-overlay" aria-hidden="true" />
      <div class="isp-sidebar__user-content">
        <div class="isp-sidebar__avatar">
          {{ auth.user?.name?.charAt(0)?.toUpperCase() }}
        </div>
        <div class="isp-sidebar__user-meta">
          <p class="isp-sidebar__user-name" :title="auth.user?.name">
            {{ auth.user?.name || 'Usuario' }}
          </p>
          <p class="isp-sidebar__user-role">{{ userRoleLabel }}</p>
        </div>
      </div>
    </div>

    <nav class="isp-sidebar__nav">
      <MenuItem
        v-for="section in menuSections"
        :key="section.id"
        :section="section"
        :is-active="isActive"
        :is-section-active="isSectionActive"
        :badge="sectionBadge(section)"
        @navigate="$emit('close')"
      />
    </nav>

    <PwaInstallSection variant="sidebar" />

    <div class="isp-sidebar__footer">
      <p>v1.0.0 — GO Systems ISP</p>
    </div>
  </aside>
</template>

<style scoped>
.isp-sidebar {
  width: var(--isp-sidebar-width, 15rem);
  max-width: var(--isp-sidebar-width, 15rem);
  background: var(--isp-sidebar-bg);
  border-right: 1px solid rgba(255, 255, 255, 0.06);
}

.isp-sidebar__logo {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.75rem 0.75rem 0.65rem;
  border-bottom: 1px solid rgba(255, 255, 255, 0.06);
  flex-shrink: 0;
}

.isp-sidebar__logo-mark {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  border-radius: 0.5rem;
  background: linear-gradient(145deg, rgba(22, 119, 255, 0.2) 0%, rgba(255, 43, 133, 0.15) 100%);
  color: var(--go-primary);
  border: 1px solid rgba(22, 119, 255, 0.25);
  flex-shrink: 0;
  overflow: hidden;
}

.isp-sidebar__logo-img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  padding: 0.15rem;
  background: #fff;
}

.isp-sidebar__logo-title {
  margin: 0;
  font-size: 0.875rem;
  font-weight: 700;
  color: #fff;
  line-height: 1.1;
}

.isp-sidebar__logo-sub {
  margin: 0;
  font-size: 0.625rem;
  color: #9aa8b5;
  line-height: 1.1;
}

.isp-sidebar__close {
  margin-left: auto;
  color: #aeb8c3;
  background: transparent;
  border: 0;
  cursor: pointer;
}

.isp-sidebar__user {
  position: relative;
  min-height: 5.5rem;
  border-bottom: 1px solid rgba(255, 255, 255, 0.06);
  background: rgba(255, 255, 255, 0.03);
  flex-shrink: 0;
}

.isp-sidebar__user--cover {
  background-size: cover;
  background-position: center;
}

.isp-sidebar__user-overlay {
  position: absolute;
  inset: 0;
  background: rgba(0, 0, 0, 0.35);
}

.isp-sidebar__user-content {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 0.55rem;
  padding: 0.65rem 0.75rem;
}

.isp-sidebar__avatar {
  width: 2rem;
  height: 2rem;
  border-radius: 9999px;
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
  font-size: 0.8125rem;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  box-shadow: 0 0 0 2px rgba(22, 119, 255, 0.35);
}

.isp-sidebar__user-meta {
  min-width: 0;
}

.isp-sidebar__user-name {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #fff;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.isp-sidebar__user-role {
  margin: 0.15rem 0 0;
  font-size: 0.6875rem;
  color: #aeb8c3;
}

.isp-sidebar__nav {
  flex: 1;
  overflow-y: auto;
  padding: 0.5rem 0.45rem;
}

.isp-sidebar__footer {
  flex-shrink: 0;
  padding: 0.45rem 0.75rem;
  border-top: 1px solid rgba(255, 255, 255, 0.06);
}

.isp-sidebar__footer p {
  margin: 0;
  text-align: center;
  font-size: 0.625rem;
  color: #9aa8b5;
}
</style>
