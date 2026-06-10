import api from './api'

export default {
  resumen() {
    return api.get('/tecnico/resumen')
  },

  evidenceCapabilities() {
    return api.get('/tecnico/evidence/capabilities')
  },
}
