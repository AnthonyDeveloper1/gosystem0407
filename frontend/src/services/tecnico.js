import api from './api'

export default {
  resumen() {
    return api.get('/tecnico/resumen')
  },

  listInstalaciones(params = {}) {
    return api.get('/tecnico/instalaciones', { params })
  },

  perfil() {
    return api.get('/tecnico/perfil')
  },

  evidenceCapabilities() {
    return api.get('/tecnico/evidence/capabilities')
  },

  listAltasDisponibles(params = {}) {
    return api.get('/tecnico/altas-disponibles', { params })
  },

  listMisSolicitudesAltas(params = {}) {
    return api.get('/tecnico/mis-solicitudes-altas', { params })
  },

  solicitarAlta(installationId, payload) {
    return api.post(`/tecnico/instalaciones/${installationId}/solicitar-alta`, payload)
  },

  ticketsResumen() {
    return api.get('/tecnico/tickets/resumen')
  },

  ticketsDisponibles(params = {}) {
    return api.get('/tecnico/tickets/disponibles', { params })
  },

  ticketsActivos(params = {}) {
    return api.get('/tecnico/tickets/activos', { params })
  },

  ticketsHistorial(params = {}) {
    return api.get('/tecnico/tickets/historial', { params })
  },

  ticketShow(id) {
    return api.get(`/tecnico/tickets/${id}`)
  },

  ticketAceptar(id) {
    return api.post(`/tecnico/tickets/${id}/aceptar`)
  },

  ticketEnCamino(id) {
    return api.post(`/tecnico/tickets/${id}/en-camino`)
  },

  ticketEnSitio(id) {
    return api.post(`/tecnico/tickets/${id}/en-sitio`)
  },

  ticketFinalizar(id, payload) {
    return api.post(`/tecnico/tickets/${id}/finalizar`, payload)
  },
}
