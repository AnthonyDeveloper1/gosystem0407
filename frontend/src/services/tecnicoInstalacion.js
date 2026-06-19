import api from './api'

export default {
  onuPreview(clientId, sn) {
    return api.get(`/tecnico/instalaciones/${clientId}/onu-preview`, {
      params: { sn },
    })
  },

  instalar(clientId, sn) {
    return api.post(`/tecnico/instalaciones/${clientId}/instalar`, { sn })
  },
}
