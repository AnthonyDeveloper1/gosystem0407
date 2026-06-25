import api from './api'

export default {
  catalog() {
    return api.get('/ventas/catalog')
  },

  resumen() {
    return api.get('/ventas/prospectos/resumen')
  },

  list(params = {}) {
    return api.get('/ventas/prospectos', { params })
  },

  show(id) {
    return api.get(`/ventas/prospectos/${id}`)
  },

  altaProspect(id) {
    return api.get(`/ventas/prospectos/${id}/alta`)
  },

  create(payload) {
    const isFormData = typeof FormData !== 'undefined' && payload instanceof FormData
    return api.post('/ventas/prospectos', payload, isFormData ? {
      headers: { 'Content-Type': 'multipart/form-data' },
    } : undefined)
  },

  uploadEvidence(prospectId, formData) {
    return api.post(`/ventas/prospectos/${prospectId}/evidence`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
  },

  validar(id, payload) {
    return api.post(`/ventas/prospectos/${id}/validar`, payload)
  },

  iniciarRegistro(id, payload = {}) {
    return api.post(`/ventas/prospectos/${id}/iniciar-registro`, payload)
  },

  cancelarRegistro(id) {
    return api.post(`/ventas/prospectos/${id}/cancelar-registro`)
  },

  remove(id) {
    return api.delete(`/ventas/prospectos/${id}`)
  },

  removeBulk(ids) {
    return api.post('/ventas/prospectos/eliminar-seleccionados', { ids })
  },
}
