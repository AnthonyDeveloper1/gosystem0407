import api from './api'

export default {
  list() {
    return api.get('/pon-network-mappings')
  },

  show(id) {
    return api.get(`/pon-network-mappings/${id}`)
  },

  create(payload) {
    return api.post('/pon-network-mappings', payload)
  },

  update(id, payload) {
    return api.put(`/pon-network-mappings/${id}`, payload)
  },

  deactivate(id) {
    return api.delete(`/pon-network-mappings/${id}`)
  },
}
