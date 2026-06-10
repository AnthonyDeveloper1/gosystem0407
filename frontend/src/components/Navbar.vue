<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'

defineEmits(['toggle-sidebar'])

const router = useRouter()
const auth = useAuthStore()
const loggingOut = ref(false)
const globalSearch = ref('')

async function handleLogout() {
  loggingOut.value = true
  try {
    await auth.logout()
    router.push('/login')
  } finally {
    loggingOut.value = false
  }
}
</script>

<template>
  <header class="app-header">
    <div class="app-header__inner">
      <div class="app-header__left">
        <button
          type="button"
          class="app-header__menu-btn"
          aria-label="Abrir menú"
          @click="$emit('toggle-sidebar')"
        >
          <svg class="app-header__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
        </button>

        <div class="app-header__brand">
          <div class="app-header__logo" aria-hidden="true">
            <svg class="app-header__logo-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
            </svg>
          </div>
          <div class="app-header__brand-text">
            <p class="app-header__brand-title">GO Systems</p>
            <p class="app-header__brand-subtitle">& Technology</p>
          </div>
        </div>
      </div>

      <div class="app-header__right">
        <label class="app-header__search">
          <svg class="app-header__search-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          <input
            v-model="globalSearch"
            type="search"
            class="app-header__search-input"
            placeholder="Buscar cliente..."
            autocomplete="off"
            aria-label="Búsqueda de clientes"
          />
        </label>

        <div class="app-header__actions-divider" aria-hidden="true" />

        <button
          type="button"
          class="app-header__icon-btn"
          title="Notificaciones"
          aria-label="Notificaciones"
        >
          <svg class="app-header__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="2"
              d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"
            />
          </svg>
        </button>

        <button
          type="button"
          class="app-header__icon-btn app-header__icon-btn--logout"
          :disabled="loggingOut"
          title="Cerrar sesión"
          aria-label="Cerrar sesión"
          @click="handleLogout"
        >
          <svg v-if="!loggingOut" class="app-header__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="2"
              d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"
            />
          </svg>
          <svg v-else class="app-header__icon app-header__icon--spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
          </svg>
        </button>
      </div>
    </div>
  </header>
</template>

<style scoped>
.app-header {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  height: var(--app-header-height);
  background: #fff;
  border-bottom: 1px solid #e8edf3;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
  z-index: 50;
}

.app-header__inner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  height: 100%;
  max-width: 100%;
  padding: 0 0.75rem;
}

@media (min-width: 768px) {
  .app-header__inner {
    padding: 0 1rem;
    gap: 0.875rem;
  }
}

@media (min-width: 1024px) {
  .app-header__inner {
    padding: 0 1.25rem;
  }
}

.app-header__left {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  flex-shrink: 0;
  min-width: 0;
}

.app-header__brand {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
}

.app-header__logo {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 1.875rem;
  height: 1.875rem;
  border-radius: 0.5rem;
  background: rgba(255, 0, 128, 0.07);
  box-shadow: 0 0 0 1px rgba(255, 0, 128, 0.08);
  flex-shrink: 0;
}

.app-header__logo-icon {
  width: 1rem;
  height: 1rem;
  color: var(--color-primary, #ff0080);
}

.app-header__brand-title {
  margin: 0;
  font-size: 0.875rem;
  font-weight: 700;
  line-height: 1.1;
  color: #0f172a;
  letter-spacing: -0.01em;
}

.app-header__brand-subtitle {
  margin: 0;
  font-size: 0.625rem;
  line-height: 1.1;
  color: #94a3b8;
}

.app-header__search {
  display: none;
  align-items: center;
  gap: 0.35rem;
  width: 9rem;
  height: 1.875rem;
  padding: 0 0.55rem;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  background: #f8fafc;
  flex-shrink: 0;
  transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
}

@media (min-width: 640px) {
  .app-header__search {
    display: flex;
    width: 10.5rem;
  }
}

@media (min-width: 1024px) {
  .app-header__search {
    width: 13.75rem;
  }
}

@media (min-width: 1280px) {
  .app-header__search {
    width: 17.5rem;
  }
}

.app-header__search:focus-within {
  border-color: #cbd5e1;
  background: #fff;
  box-shadow: 0 0 0 2px rgba(255, 0, 128, 0.06);
}

.app-header__search-icon {
  width: 0.8125rem;
  height: 0.8125rem;
  color: #94a3b8;
  flex-shrink: 0;
}

.app-header__search-input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: none;
  background: transparent;
  font-size: 0.75rem;
  color: #334155;
}

.app-header__search-input::placeholder {
  color: #94a3b8;
}

.app-header__right {
  display: flex;
  align-items: center;
  gap: 0.25rem;
  flex-shrink: 0;
  margin-left: auto;
}

@media (min-width: 640px) {
  .app-header__right {
    gap: 0.375rem;
  }
}

@media (min-width: 1024px) {
  .app-header__right {
    gap: 0.5rem;
  }
}

.app-header__actions-divider {
  display: none;
  width: 1px;
  height: 1.25rem;
  margin: 0 0.1rem;
  background: #e8edf3;
  flex-shrink: 0;
}

@media (min-width: 640px) {
  .app-header__actions-divider {
    display: block;
  }
}

.app-header__icon {
  width: 1.0625rem;
  height: 1.0625rem;
}

.app-header__icon--spin {
  animation: app-header-spin 0.8s linear infinite;
}

@keyframes app-header-spin {
  to {
    transform: rotate(360deg);
  }
}

.app-header__menu-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  border: 0;
  border-radius: 0.4375rem;
  background: transparent;
  color: #94a3b8;
  flex-shrink: 0;
  transition: color 0.15s ease, background-color 0.15s ease;
}

.app-header__menu-btn:hover {
  color: #475569;
  background: #f1f5f9;
}

@media (min-width: 1024px) {
  .app-header__menu-btn {
    display: none;
  }
}

.app-header__icon-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  border: 0;
  border-radius: 0.4375rem;
  background: transparent;
  color: #94a3b8;
  transition: color 0.15s ease, background-color 0.15s ease;
}

.app-header__icon-btn:hover:not(:disabled) {
  color: #475569;
  background: #f1f5f9;
}

.app-header__icon-btn--logout:hover:not(:disabled) {
  color: #dc2626;
  background: #fef2f2;
}

.app-header__icon-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

@media (max-width: 639px) {
  .app-header__brand-subtitle {
    display: none;
  }
}
</style>
