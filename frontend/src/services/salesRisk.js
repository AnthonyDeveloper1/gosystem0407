import api from './api'

export default {
  list() {
    return api.get('/sales/risk-clients')
  },
}
