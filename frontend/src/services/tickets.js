import api from './api'

export default {
  searchClients(q) {
    return api.get('/tickets/buscar-clientes', { params: { q } })
  },
  openByDay() {
    return api.get('/tickets/abiertos-por-dia')
  },
  catalog() {
    return api.get('/tickets/catalog')
  },
  summary() {
    return api.get('/tickets/summary')
  },
  list(params = {}) {
    return api.get('/tickets', { params })
  },
  show(id) {
    return api.get(`/tickets/${id}`)
  },
  forClient(clientId) {
    return api.get(`/clients/${clientId}/tickets`)
  },
  create(payload) {
    return api.post('/tickets', payload)
  },
  update(id, payload) {
    return api.patch(`/tickets/${id}`, payload)
  },
  changeSeguimiento(id, payload) {
    return api.post(`/tickets/${id}/seguimiento`, payload)
  },
  changeEstado(id, payload) {
    return api.post(`/tickets/${id}/estado`, payload)
  },
  comentario(id, mensaje) {
    return api.post(`/tickets/${id}/comentario`, { mensaje })
  },
  cerrar(id, resolucion) {
    return api.post(`/tickets/${id}/cerrar`, { resolucion })
  },
  reabrir(id, mensaje = null) {
    return api.post(`/tickets/${id}/reabrir`, { mensaje })
  },
}
