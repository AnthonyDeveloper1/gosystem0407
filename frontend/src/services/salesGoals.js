import api from './api'

export default {
  getSettings() {
    return api.get('/ajustes/metas-ventas')
  },

  saveSettings(payload) {
    return api.put('/ajustes/metas-ventas', payload)
  },

  getProgress() {
    return api.get('/ventas/metas/avance')
  },
}
