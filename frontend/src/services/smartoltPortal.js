import api from './api'

export default {
  getDashboard({ refresh = false } = {}) {
    return api.get('/smartolt/dashboard', { params: refresh ? { refresh: 1 } : {} })
  },

  getSummary({ refresh = false } = {}) {
    return api.get('/smartolt/summary', { params: refresh ? { refresh: 1 } : {} })
  },

  getConfiguredOnus({ refresh = false } = {}) {
    return api.get('/smartolt/configured-onus', { params: refresh ? { refresh: 1 } : {} })
  },

  getPendingOnus({ force = false } = {}) {
    return api.get('/smartolt/pending-onus', { params: force ? { force: true } : {} })
  },

  getUnauthorizedOnus({ force = false } = {}) {
    return api.get('/smartolt/pending-onus', { params: force ? { force: true } : {} })
  },

  getAuthorizationPresets() {
    return api.get('/smartolt/authorization-presets')
  },

  authorizePendingOnu(sn, payload) {
    return api.post(`/smartolt/pending-onus/${encodeURIComponent(sn)}/authorize`, payload, {
      timeout: 120000,
    })
  },
}
