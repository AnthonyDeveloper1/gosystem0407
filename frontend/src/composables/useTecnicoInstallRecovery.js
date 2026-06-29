import installationsApi from '@/services/installations'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'

export function isTransientNetworkError(e) {
  const code = e?.code
  const status = e?.response?.status
  const msg = String(e?.message ?? '').toLowerCase()

  if (code === 'ECONNABORTED' || msg.includes('timeout')) return true
  if (msg.includes('network error') || !e?.response) return true
  if (status === 502 || status === 503 || status === 504 || status === 524) return true

  return false
}

export function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

/**
 * Tras un error de red, verifica si la instalación ya quedó completada en servidor.
 */
export async function verifyInstallationCompleted(clientId) {
  try {
    const { data: body } = await tecnicoInstalacion.fase(clientId)
    const payload = body?.data ?? body

    if (payload?.fase === 'completada') {
      return { completed: true, payload }
    }

    const { data: clientRes } = await installationsApi.show(clientId)
    const client = clientRes?.data ?? clientRes

    if (client?.installation?.estado === 'completado' || client?.estado === 'activo') {
      return { completed: true, client, payload }
    }

    return { completed: false, client, payload }
  } catch {
    return { completed: false }
  }
}

/**
 * Tras timeout en preinstalar, verifica si la ONU ya quedó autorizada.
 */
export async function verifyPreinstalacionReady(clientId) {
  try {
    const { data: body } = await tecnicoInstalacion.fase(clientId)
    const payload = body?.data ?? body
    const ready = payload?.fase === 'preinstalada'
      || payload?.fase === 'completada'
      || Boolean(payload?.preinstalacion?.ready)

    return { ready, payload }
  } catch {
    return { ready: false }
  }
}

/**
 * Tras error al marcar evidencias, verifica si el servidor ya las registró.
 */
export async function verifyEvidenciasReady(clientId) {
  try {
    const { data: body } = await tecnicoInstalacion.evidenciasStatus(clientId)
    const status = body?.data ?? body
    return Boolean(status?.ready_for_onu ?? status?.checks?.ready)
  } catch {
    return false
  }
}

/**
 * Reintenta verificación con esperas breves (útil con datos móviles lentos).
 */
export async function pollUntil(checkFn, { attempts = 3, delayMs = 2000 } = {}) {
  for (let i = 0; i < attempts; i += 1) {
    const result = await checkFn()
    if (result) return result
    if (i < attempts - 1) {
      await sleep(delayMs)
    }
  }
  return null
}
