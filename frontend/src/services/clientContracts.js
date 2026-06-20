import api from './api'

export const CONTRACT_TYPES = [
  { value: 'contrato_servicio', label: 'Contrato de servicio' },
  { value: 'addendum', label: 'Addendum' },
  { value: 'dni_escaneado', label: 'DNI escaneado' },
  { value: 'otro', label: 'Otro documento' },
]

export const CONTRACT_STATES = [
  { value: 'borrador', label: 'Borrador' },
  { value: 'vigente', label: 'Vigente' },
  { value: 'vencido', label: 'Vencido' },
  { value: 'anulado', label: 'Anulado' },
]

export default {
  listGlobal(params = {}) {
    return api.get('/client-contracts', { params })
  },

  list(clientId) {
    return api.get(`/clients/${clientId}/contracts`)
  },

  upload(clientId, formData) {
    return api.post(`/clients/${clientId}/contracts`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
  },

  update(clientId, contractId, payload) {
    return api.put(`/clients/${clientId}/contracts/${contractId}`, payload)
  },

  remove(clientId, contractId) {
    return api.delete(`/clients/${clientId}/contracts/${contractId}`)
  },
}
