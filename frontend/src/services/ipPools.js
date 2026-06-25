import api from './api'

export default {
  list(params = {}) {
    return api.get('/ip-pools', { params })
  },

  available() {
    return api.get('/ip-pools/available')
  },

  get(id) {
    return api.get(`/ip-pools/${id}`)
  },

  create(data) {
    return api.post('/ip-pools', data)
  },

  update(id, data) {
    return api.put(`/ip-pools/${id}`, data)
  },

  remove(id) {
    return api.delete(`/ip-pools/${id}`)
  },

  addresses(id, params = {}) {
    return api.get(`/ip-pools/${id}/addresses`, { params })
  },

  addressesDisponibles(id) {
    return api.get(`/ip-pools/${id}/addresses/disponibles`)
  },

  siguienteIp(id) {
    return api.get(`/ip-pools/${id}/siguiente-ip`)
  },

  reservar(addressId) {
    return api.patch(`/ip-pool-addresses/${addressId}/reservar`)
  },

  liberar(addressId) {
    return api.patch(`/ip-pool-addresses/${addressId}/liberar`)
  },

  ocupar(addressId, data = {}) {
    return api.patch(`/ip-pool-addresses/${addressId}/ocupar`, data)
  },

  updateAddress(addressId, data) {
    return api.patch(`/ip-pool-addresses/${addressId}`, data)
  },
}
