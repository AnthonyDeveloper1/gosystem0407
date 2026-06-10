import api from './api'

export default {
  list() {
    return api.get('/zones')
  },

  select() {
    return api.get('/zones/select')
  },

  get(id) {
    return api.get(`/zones/${id}`)
  },

  create(data) {
    return api.post('/zones', data)
  },

  update(id, data) {
    return api.put(`/zones/${id}`, data)
  },

  remove(id) {
    return api.delete(`/zones/${id}`)
  },

  toggleStatus(id) {
    return api.patch(`/zones/${id}/toggle-status`)
  },
}
