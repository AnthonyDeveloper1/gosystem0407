import api from './api'

export default {
  list(params = {}) {
    return api.get('/clients', { params })
  },

  summary() {
    return api.get('/instalaciones/summary')
  },

  show(clientId) {
    return api.get(`/instalaciones/${clientId}`)
  },

  iniciar(clientId) {
    return api.post(`/instalaciones/${clientId}/iniciar`)
  },

  programar(clientId, payload) {
    return api.post(`/instalaciones/${clientId}/programar`, payload)
  },

  reprogramar(clientId, payload) {
    return api.post(`/instalaciones/${clientId}/reprogramar`, {
      fecha_programada_instalacion: payload.fecha,
      hora_inicio: payload.hora_inicio,
      hora_fin: payload.hora_fin,
      motivo: payload.motivo,
    })
  },

  rechazar(clientId, motivo) {
    return api.post(`/instalaciones/${clientId}/rechazar`, { motivo })
  },

  cancelar(clientId, payload) {
    return api.post(`/instalaciones/${clientId}/cancelar`, payload)
  },

  paso1(clientId, payload) {
    return api.put(`/instalaciones/${clientId}/paso-1`, payload)
  },

  paso2(clientId, payload) {
    return api.put(`/instalaciones/${clientId}/paso-2`, payload)
  },

  paso3(clientId, payload) {
    return api.put(`/instalaciones/${clientId}/paso-3`, payload)
  },

  paso4(clientId, payload) {
    return api.put(`/instalaciones/${clientId}/paso-4`, payload)
  },

  completar(clientId) {
    return api.post(`/instalaciones/${clientId}/completar`)
  },

  enCamino(clientId) {
    return api.post(`/instalaciones/${clientId}/en-camino`)
  },

  observar(clientId, motivo) {
    return api.post(`/instalaciones/${clientId}/observar`, {
      motivo_observacion_tecnica: motivo,
    })
  },

  finalizarCampo(clientId, payload = {}) {
    return api.post(`/instalaciones/${clientId}/finalizar-campo`, payload)
  },

  technicianRequestsPending(params = {}) {
    return api.get('/instalaciones/solicitudes-tecnicos', { params })
  },

  approveTechnicianRequest(requestId) {
    return api.post(`/instalaciones/solicitudes-tecnicos/${requestId}/aprobar`)
  },

  rejectTechnicianRequest(requestId, payload = {}) {
    return api.post(`/instalaciones/solicitudes-tecnicos/${requestId}/rechazar`, payload)
  },

  eliminar(clientId) {
    return api.delete(`/instalaciones/${clientId}`)
  },

  eliminarConCliente({ installationId, clientId }) {
    if (installationId) {
      return api.delete(`/instalaciones/${installationId}/delete-with-client`)
    }
    return api.delete(`/instalaciones/clientes/${clientId}/delete-with-client`)
  },

  eliminarTodosConClientes(confirmation) {
    return api.post('/instalaciones/delete-all-with-clients', { confirmation })
  },

  smartoltPendingOnus(installationId) {
    return api.get(`/instalaciones/${installationId}/smartolt/pending-onus`)
  },

  smartoltLinkOnu(installationId, payload) {
    return api.post(`/instalaciones/${installationId}/smartolt/link-onu`, payload)
  },

  smartoltAuthorizeOnu(installationId, payload) {
    return api.post(`/instalaciones/${installationId}/smartolt/authorize-onu`, payload, {
      timeout: 120000,
    })
  },
}
