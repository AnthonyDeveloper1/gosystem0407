import api from './api'

export default {
  getSettings() {
    return api.get('/settings/smartolt')
  },

  saveSettings(data) {
    return api.post('/settings/smartolt', data)
  },

  testConnection(payload = {}) {
    return api.post('/settings/smartolt/test-connection', payload)
  },
}
