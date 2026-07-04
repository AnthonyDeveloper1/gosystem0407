import api from './api'

const ACTION_TIMEOUT_MS = 60000
const READ_TIMEOUT_MS = 90000
const DASHBOARD_TIMEOUT_MS = 180000

export default {
  getDashboard({ refresh = false } = {}) {
    return api.get('/smartolt/dashboard', {
      params: refresh ? { refresh: 1 } : {},
      timeout: DASHBOARD_TIMEOUT_MS,
    })
  },

  getSummary({ refresh = false } = {}) {
    return api.get('/smartolt/summary', {
      params: refresh ? { refresh: 1 } : {},
      timeout: DASHBOARD_TIMEOUT_MS,
    })
  },

  getConfiguredOnus({ refresh = false } = {}) {
    return api.get('/smartolt/configured-onus', {
      params: refresh ? { refresh: 1 } : {},
      timeout: DASHBOARD_TIMEOUT_MS,
    })
  },

  getConfiguredOnuDetail(id, { refresh = false } = {}) {
    return api.get(`/smartolt/configured-onus/${encodeURIComponent(id)}/detail`, {
      params: refresh ? { refresh: 1 } : {},
      timeout: READ_TIMEOUT_MS,
    })
  },

  getConfiguredOnuGraph(id, { kind = 'traffic', period = 'hourly' } = {}) {
    return api.get(`/smartolt/configured-onus/${encodeURIComponent(id)}/graphs`, {
      params: { kind, period },
      timeout: READ_TIMEOUT_MS,
    })
  },

  updateConfiguredOnuTr069Admin(id, payload) {
    return api.post(`/smartolt/configured-onus/${encodeURIComponent(id)}/tr069-admin`, payload, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },

  getConfiguredOnuTr069Config(id) {
    return api.get(`/smartolt/configured-onus/${encodeURIComponent(id)}/tr069-config`, {
      timeout: READ_TIMEOUT_MS,
    })
  },

  updateConfiguredOnuWifi(id, payload) {
    return api.post(`/smartolt/configured-onus/${encodeURIComponent(id)}/wifi`, payload, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },

  updateConfiguredOnuPppoe(id, payload) {
    return api.post(`/smartolt/configured-onus/${encodeURIComponent(id)}/pppoe`, payload, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },

  rebootConfiguredOnu(id) {
    return api.post(`/smartolt/configured-onus/${encodeURIComponent(id)}/reboot`, {}, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },

  resyncConfiguredOnu(id) {
    return api.post(`/smartolt/configured-onus/${encodeURIComponent(id)}/resync`, {}, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },

  disableConfiguredOnu(id) {
    return api.post(`/smartolt/configured-onus/${encodeURIComponent(id)}/disable`, {}, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },

  enableConfiguredOnu(id) {
    return api.post(`/smartolt/configured-onus/${encodeURIComponent(id)}/enable`, {}, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },

  deleteConfiguredOnu(id) {
    return api.delete(`/smartolt/configured-onus/${encodeURIComponent(id)}`, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },

  getPendingOnus({ force = false } = {}) {
    return api.get('/smartolt/pending-onus', {
      params: force ? { force: true } : {},
      timeout: force ? DASHBOARD_TIMEOUT_MS : 30000,
    })
  },

  getUnauthorizedOnus({ force = false } = {}) {
    return api.get('/smartolt/pending-onus', {
      params: force ? { force: true } : {},
      timeout: force ? DASHBOARD_TIMEOUT_MS : 30000,
    })
  },

  getAuthorizationPresets() {
    return api.get('/smartolt/authorization-presets')
  },

  authorizePendingOnu(sn, payload) {
    return api.post(`/smartolt/pending-onus/${encodeURIComponent(sn)}/authorize`, payload, {
      timeout: ACTION_TIMEOUT_MS,
    })
  },
}
