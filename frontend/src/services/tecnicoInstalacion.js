import api from './api'

export default {
  fase(clientId) {
    return api.get(`/tecnico/instalaciones/${clientId}/fase`)
  },

  evidenciasStatus(clientId) {
    return api.get(`/tecnico/instalaciones/${clientId}/evidencias`)
  },

  completarEvidencias(clientId, payload) {
    return api.post(`/tecnico/instalaciones/${clientId}/evidencias`, payload)
  },

  onuPreview(clientId, sn) {
    return api.get(`/tecnico/instalaciones/${clientId}/onu-preview`, {
      params: { sn },
      timeout: 45000,
    })
  },

  preinstalar(clientId, sn) {
    return api.post(`/tecnico/instalaciones/${clientId}/preinstalar`, { sn }, { timeout: 180000 })
  },

  verificarPreinstalacion(clientId, sn = null, { pollRx = false } = {}) {
    return api.post(
      `/tecnico/instalaciones/${clientId}/verificar-preinstalacion`,
      sn ? { sn } : {},
      {
        timeout: pollRx ? 120000 : 45000,
        params: pollRx ? { poll_rx: 1 } : {},
      },
    )
  },

  desvincularOnu(clientId) {
    return api.post(`/tecnico/instalaciones/${clientId}/desvincular-onu`, {}, { timeout: 60000 })
  },

  preinstalacion(clientId, { poll = false } = {}) {
    return api.get(`/tecnico/instalaciones/${clientId}/preinstalacion`, {
      params: poll ? { poll: 1 } : {},
      timeout: poll ? 120000 : 45000,
    })
  },

  finalizar(clientId) {
    return api.post(`/tecnico/instalaciones/${clientId}/finalizar`, {}, { timeout: 180000 })
  },
}
