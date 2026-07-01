import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/services/api'
import {
  clearAuthStorage,
  persistStoredToken,
  readCachedUser,
  readStoredToken,
  writeCachedUser,
} from '@/utils/authStorage'

function isUnauthorizedError(error) {
  return error?.response?.status === 401
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(readStoredToken())
  const user = ref(readCachedUser(token.value))

  const isAuthenticated = computed(() => Boolean(token.value && user.value))
  const userRole = computed(() => user.value?.role ?? null)
  const isAdmin = computed(() => user.value?.role === 'admin')
  const isVendedora = computed(() => user.value?.role === 'vendedora')
  const isSupervisor = computed(() => user.value?.role === 'supervisor')
  const isAtencionCliente = computed(() => user.value?.role === 'atencion_cliente')
  const isTecnico = computed(() => user.value?.role === 'tecnico')
  const homePath = computed(() => {
    if (isVendedora.value) return '/ventas'
    if (isTecnico.value) return '/tecnico'
    return '/dashboard'
  })

  function syncFromStorage() {
    const storedToken = readStoredToken()
    if (!storedToken) {
      if (token.value || user.value) {
        token.value = null
        user.value = null
      }
      return
    }

    token.value = storedToken
    if (!user.value) {
      user.value = readCachedUser(storedToken)
    }
  }

  function clearSession() {
    token.value = null
    user.value = null
    clearAuthStorage()
  }

  async function login(loginValue, password, remember = true) {
    const { data } = await api.post('/login', { login: loginValue, password })
    persistStoredToken(data.token, remember)
    token.value = data.token
    user.value = data.user
    writeCachedUser(data.user)
    return data.user
  }

  async function logout() {
    try {
      await api.post('/logout')
    } finally {
      clearSession()
    }
  }

  async function fetchUser({ soft = false } = {}) {
    syncFromStorage()

    if (!token.value) {
      if (!soft) clearSession()
      return null
    }

    try {
      const { data } = await api.get('/me')
      user.value = data
      writeCachedUser(data)
      return data
    } catch (error) {
      if (isUnauthorizedError(error)) {
        clearSession()
        return null
      }

      if (!soft) {
        throw error
      }

      return user.value
    }
  }

  function hasRole(roles) {
    if (!user.value) return false
    return Array.isArray(roles)
      ? roles.includes(user.value.role)
      : user.value.role === roles
  }

  return {
    user,
    token,
    isAuthenticated,
    userRole,
    isAdmin,
    isVendedora,
    isSupervisor,
    isAtencionCliente,
    isTecnico,
    homePath,
    login,
    logout,
    fetchUser,
    hasRole,
    clearSession,
    syncFromStorage,
  }
})
