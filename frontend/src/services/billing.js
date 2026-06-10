import api from './api'

export default {
  getConfig() {
    return api.get('/facturacion/configuracion')
  },

  saveConfig(payload) {
    return api.put('/facturacion/configuracion', payload)
  },

  restoreConfig() {
    return api.post('/facturacion/configuracion/restaurar')
  },

  getCiclos() {
    return api.get('/facturacion/ciclos')
  },

  simularCiclo(payload) {
    return api.post('/facturacion/simular-ciclo', payload)
  },

  createCiclo(payload) {
    return api.post('/facturacion/ciclos', payload)
  },

  updateCiclo(id, payload) {
    return api.put(`/facturacion/ciclos/${id}`, payload)
  },

  deleteCiclo(id) {
    return api.delete(`/facturacion/ciclos/${id}`)
  },

  generarPeriodo(payload = {}) {
    return api.post('/facturacion/generar-periodo', payload)
  },

  procesarAhora(payload = {}) {
    return api.post('/facturacion/procesar-ahora', payload)
  },

  listFacturas(params = {}) {
    return api.get('/facturas', { params })
  },

  showFactura(id) {
    return api.get(`/facturas/${id}`)
  },

  pagarFactura(id, payload = {}) {
    return api.post(`/facturas/${id}/pagar`, payload)
  },

  anularFactura(id, payload = {}) {
    return api.post(`/facturas/${id}/anular`, payload)
  },
}
