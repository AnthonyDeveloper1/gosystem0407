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
    })
  },

  preinstalar(clientId, sn) {
    return api.post(`/tecnico/instalaciones/${clientId}/preinstalar`, { sn }, { timeout: 120000 })
  },

  preinstalacion(clientId) {
    return api.get(`/tecnico/instalaciones/${clientId}/preinstalacion`, { timeout: 60000 })
  },

  finalizar(clientId) {
    return api.post(`/tecnico/instalaciones/${clientId}/finalizar`, {}, { timeout: 180000 })
  },
}
