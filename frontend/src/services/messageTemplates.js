import api from './api'

export default {
  list() {
    return api.get('/ajustes/message-templates')
  },

  get(id) {
    return api.get(`/ajustes/message-templates/${id}`)
  },

  create(data) {
    return api.post('/admin/message-templates', data)
  },

  update(id, data) {
    return api.put(`/admin/message-templates/${id}`, data)
  },

  toggleActive(id, active) {
    return api.patch(`/admin/message-templates/${id}/active`, { active })
  },

  preview(id, content = null) {
    return api.post(`/admin/message-templates/${id}/preview`, content ? { content } : {})
  },

  sendTest(id, content = null) {
    return api.post(`/admin/message-templates/${id}/test-send`, content ? { content } : {})
  },
}
