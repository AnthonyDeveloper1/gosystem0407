import api from './api'

export default {
  list() {
    return api.get('/pppoe-plans')
  },

  get(id) {
    return api.get(`/pppoe-plans/${id}`)
  },

  create(data) {
    return api.post('/pppoe-plans', data)
  },

  update(id, data) {
    return api.put(`/pppoe-plans/${id}`, data)
  },

  remove(id) {
    return api.delete(`/pppoe-plans/${id}`)
  },

  loadPppProfiles(routerId) {
    return api.get(`/admin/routers/${routerId}/ppp-profiles`)
  },
}
