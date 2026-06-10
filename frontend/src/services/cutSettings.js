import api from './api'

export default {
  getConfig() {
    return api.get('/admin/corte/configuracion')
  },

  saveConfig(payload) {
    return api.put('/admin/corte/configuracion', payload)
  },

  generateScript(payload = {}) {
    return api.post('/admin/corte/generar-script', payload)
  },

  testCommands(payload) {
    return api.post('/admin/corte/comando-prueba', payload)
  },
}
