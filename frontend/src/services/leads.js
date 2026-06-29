import api from './api'

export default {
  list(params = {}) {
    return api.get('/ventas/leads', { params })
  },

  show(id) {
    return api.get(`/ventas/leads/${id}`)
  },

  create(payload) {
    return api.post('/ventas/leads', payload)
  },

  update(id, payload) {
    return api.put(`/ventas/leads/${id}`, payload)
  },

  updateEstado(id, estado) {
    return api.patch(`/ventas/leads/${id}/estado`, { estado })
  },

  convertPrefill(id) {
    return api.get(`/ventas/leads/${id}/convertir`)
  },

  remove(id) {
    return api.delete(`/ventas/leads/${id}`)
  },
}
