import { useToast } from 'primevue/usetoast'

const TOAST_GROUP = 'go'

export function extractApiMessage(e, fallback = null) {
  const data = e?.response?.data
  if (typeof data?.message === 'string' && data.message.trim()) {
    return data.message.trim()
  }
  if (data?.errors) {
    const flat = Object.values(data.errors).flat().filter(Boolean)
    if (flat.length) return flat.join(' ')
  }
  if (typeof e?.message === 'string' && e.message.trim() && e.message !== 'Network Error') {
    return e.message.trim()
  }
  return fallback
}

/**
 * Notificaciones flotantes GO (esquina superior derecha).
 */
export function useGoToast() {
  const toast = useToast()

  function push(severity, detail, summary, life) {
    if (!detail) return
    toast.add({
      severity,
      summary,
      detail: String(detail),
      life,
      group: TOAST_GROUP,
    })
  }

  function success(detail, summary = '¡Operación exitosa!') {
    push('success', detail, summary, 4500)
  }

  function error(detail, summary = 'Error') {
    push('error', detail, summary, 6000)
  }

  function info(detail, summary = 'Información') {
    push('info', detail, summary, 4000)
  }

  function warn(detail, summary = 'Atención') {
    push('warn', detail, summary, 5000)
  }

  function apiError(e, fallback = 'Ocurrió un error.') {
    const detail = extractApiMessage(e, fallback)
    error(detail)
    return detail
  }

  return { success, error, info, warn, apiError, extractApiMessage }
}
