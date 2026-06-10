import api from './api'

export default {
  list() {
    return api.get('/clients')
  },

  catalog() {
    return api.get('/clients/catalog')
  },

  lookupByDocumento(tipoDocumento, documento) {
    return api.get('/clients/lookup-by-documento', {
      params: { tipo_documento: tipoDocumento, documento },
    })
  },

  serviciosPorDocumento(tipoDocumento, documento) {
    const doc = String(documento || '').replace(/\D/g, '')
    return api.get(`/clientes/por-documento/${doc}/servicios`, {
      params: { tipo_documento: tipoDocumento },
    })
  },

  poolAddressesDisponibles(poolId) {
    return api.get(`/clients/ip-pools/${poolId}/addresses-disponibles`)
  },

  siguienteIp(poolId) {
    return api.get(`/clients/ip-pools/${poolId}/siguiente-ip`)
  },

  createPreAlta(data) {
    return api.post('/clients/pre-alta', data)
  },
}
