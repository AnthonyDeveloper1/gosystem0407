import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import ventasApi from '@/services/ventas'
import { mapProspectToNotification } from '@/utils/atencionNotifications'

const POLL_MS = 60_000
const OFFICE_ROLES = ['admin', 'supervisor', 'atencion_cliente']

export const useAtencionCountersStore = defineStore('atencionCounters', () => {
  const counters = ref(null)
  const notifications = ref({ total: 0, items: [] })
  const loading = ref(false)
  let pollTimer = null
  let active = false
  let canPoll = () => false

  const prospectosPendientes = computed(() => counters.value?.prospectos_pendientes ?? 0)
  const notificationTotal = computed(() => notifications.value?.total ?? prospectosPendientes.value)

  function setCanPoll(checker) {
    canPoll = typeof checker === 'function' ? checker : () => false
  }

  function isPollingAllowed() {
    return active && canPoll()
  }

  async function fetchCounters() {
    const { data } = await ventasApi.resumen()
    const summary = data.data ?? data
    counters.value = {
      prospectos_pendientes: summary.pendiente_validacion ?? 0,
      prospectos_observados_corregidos: summary.observados ?? 0,
      instalaciones_pendientes: 0,
      pagos_pendientes: 0,
    }
    return counters.value
  }

  async function fetchNotifications() {
    const { data } = await ventasApi.list({
      estados: ['pendiente_validacion', 'en_registro'],
    })
    const rows = data.data ?? []
    const items = rows.map(mapProspectToNotification)
    notifications.value = { total: items.length, items }
    return notifications.value
  }

  async function refresh() {
    if (!isPollingAllowed()) return null
    loading.value = true
    try {
      return await Promise.all([fetchCounters(), fetchNotifications()])
    } catch {
      counters.value = counters.value ?? {
        prospectos_pendientes: 0,
        prospectos_observados_corregidos: 0,
        instalaciones_pendientes: 0,
        pagos_pendientes: 0,
      }
      notifications.value = notifications.value ?? { total: 0, items: [] }
      return null
    } finally {
      loading.value = false
    }
  }

  function startPolling() {
    active = true
    stopPollingTimer()
    if (!canPoll()) return
    refresh()
    pollTimer = window.setInterval(() => {
      refresh()
    }, POLL_MS)
  }

  function stopPollingTimer() {
    if (pollTimer) {
      window.clearInterval(pollTimer)
      pollTimer = null
    }
  }

  function stopPolling() {
    active = false
    stopPollingTimer()
  }

  async function forceRefresh() {
    loading.value = true
    try {
      return await Promise.all([fetchCounters(), fetchNotifications()])
    } catch {
      return null
    } finally {
      loading.value = false
    }
  }

  function reset() {
    stopPolling()
    counters.value = null
    notifications.value = { total: 0, items: [] }
    loading.value = false
  }

  return {
    OFFICE_ROLES,
    counters,
    notifications,
    loading,
    prospectosPendientes,
    notificationTotal,
    setCanPoll,
    fetchCounters,
    fetchNotifications,
    refresh,
    forceRefresh,
    startPolling,
    stopPolling,
    reset,
  }
})
