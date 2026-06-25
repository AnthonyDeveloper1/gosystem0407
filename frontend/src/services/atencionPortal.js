import api from './api'

export default {
  dashboardCounters() {
    return api.get('/atencion/dashboard-counters')
  },

  notifications() {
    return api.get('/notificaciones')
  },
}
