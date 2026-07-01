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

function buildPreinstaladaPayload(clientId, payload, preinstalacion = null) {
  return {
    ready: true,
    payload: {
      fase: payload?.fase ?? 'preinstalada',
      path: payload?.path ?? `/tecnico/instalaciones/${clientId}/instalar`,
      preinstalacion: preinstalacion ?? payload?.preinstalacion ?? null,
    },
  }
}

export async function checkPreinstalacionReadyFast(clientId) {
  try {
    const { data: body } = await tecnicoInstalacion.fase(clientId)
    const payload = body?.data ?? body
    const ready = payload?.fase === 'preinstalada'
      || payload?.fase === 'completada'
      || Boolean(payload?.preinstalacion?.ready)

    if (!ready) {
      return { ready: false, payload }
    }

    return buildPreinstaladaPayload(clientId, payload)
  } catch {
    return { ready: false }
  }
}

export async function verifyPreinstalacionReady(clientId, sn = null, cachedFasePayload = null) {
  if (cachedFasePayload) {
    const ready = cachedFasePayload.fase === 'preinstalada'
      || cachedFasePayload.fase === 'completada'
      || Boolean(cachedFasePayload.preinstalacion?.ready)

    if (ready) {
      return buildPreinstaladaPayload(clientId, cachedFasePayload)
    }
  }

  const fast = await checkPreinstalacionReadyFast(clientId)
  if (fast.ready) {
    return fast
  }

  try {
    const { data: clientRes } = await installationsApi.show(clientId)
    const client = clientRes?.data ?? clientRes
    const smartolt = client?.installation?.smartolt ?? {}
    if (smartolt.authorized && smartolt.sn) {
      return buildPreinstaladaPayload(clientId, cachedFasePayload ?? { fase: 'preinstalada' }, {
        ready: true,
        smartolt_sn: smartolt.sn,
        smartolt_authorized: true,
        onu: {
          sn: smartolt.sn,
          onu_type: smartolt.onu_type,
          olt_id: smartolt.olt_id,
          olt: smartolt.olt_name,
          board: smartolt.board,
          port: smartolt.port,
        },
      })
    }
  } catch {
    // continuar
  }

  if (cachedFasePayload?.fase === 'completada') {
    return { ready: false, payload: cachedFasePayload }
  }

  try {
    const { data: res } = await tecnicoInstalacion.verificarPreinstalacion(clientId, sn, { pollRx: false })
    if (res?.success && res?.data) {
      return buildPreinstaladaPayload(clientId, { fase: 'preinstalada' }, res.data)
    }
  } catch {
    // último intento
  }

  return checkPreinstalacionReadyFast(clientId)
}

export async function verifyEvidenciasReady(clientId) {
  try {
    const { data: body } = await tecnicoInstalacion.evidenciasStatus(clientId)
    const status = body?.data ?? body
    return Boolean(status?.ready_for_onu ?? status?.checks?.ready)
  } catch {
    return false
  }
}

export async function pollUntil(checkFn, { attempts = 3, delayMs = 2000 } = {}) {
  for (let i = 0; i < attempts; i += 1) {
    const result = await checkFn()
    if (result?.ready || result) return result
    if (i < attempts - 1) {
      await sleep(delayMs)
    }
  }
  return null
}
