import api from './api'

export default {
  list(params = {}) {
    return api.get('/clientes-activos', { params })
  },

  show(clientId) {
    return api.get(`/clientes-activos/${clientId}`)
  },

  suspender(clientId) {
    return api.post(`/clientes-activos/${clientId}/suspender`)
  },

  reactivar(clientId) {
    return api.post(`/clientes-activos/${clientId}/reactivar`)
  },

  liberarIp(clientId) {
    return api.post(`/clientes-activos/${clientId}/liberar-ip`)
  },

  cancelar(clientId, payload = {}) {
    return api.post(`/clientes-activos/${clientId}/cancelar`, payload)
  },

  eliminarSistemaMikrotik(clientId, { soloSistema = false } = {}) {
    return api.delete(`/clientes-activos/${clientId}/eliminar-sistema-mikrotik`, {
      params: soloSistema ? { solo_sistema: 1 } : {},
    })
  },

  testMikrotik(clientId) {
    return api.post(`/clientes-activos/${clientId}/test-mikrotik`)
  },

  actualizarPppoe(clientId) {
    return api.post(`/clientes-activos/${clientId}/actualizar-pppoe`)
  },

  mapa() {
    return api.get('/clientes-activos/mapa')
  },

  conexiones() {
    return api.get('/clientes-activos/conexiones')
  },

  updateCoordenadas(clientId, payload) {
    return api.put(`/clientes-activos/${clientId}/coordenadas`, payload)
  },

  updateServicio(clientId, payload) {
    return api.put(`/clientes-activos/${clientId}/servicio`, payload)
  },

  updateNotificaciones(clientId, payload) {
    return api.put(`/clientes-activos/${clientId}/notificaciones`, payload)
  },

  estadisticas(clientId) {
    return api.get(`/clientes-activos/${clientId}/estadisticas`)
  },

  activityLog(clientId, params = {}) {
    return api.get(`/clientes-activos/${clientId}/activity-log`, { params })
  },

  poolAddresses(clientId, poolId) {
    return api.get(`/clientes-activos/${clientId}/ip-pools/${poolId}/addresses`)
  },

  smartolt(clientId, { refresh = false } = {}) {
    return api.get(`/clientes-activos/${clientId}/smartolt`, {
      params: refresh ? { refresh: 1 } : {},
      timeout: refresh ? 120000 : 30000,
    })
  },

  aplicarWifi(clientId, payload) {
    return api.post(`/clientes-activos/${clientId}/smartolt/wifi`, payload, { timeout: 120000 })
  },

  resyncSmartolt(clientId) {
    return api.post(`/clientes-activos/${clientId}/smartolt/resync`, {}, { timeout: 120000 })
  },
}
