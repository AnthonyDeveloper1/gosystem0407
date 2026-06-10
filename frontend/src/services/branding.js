import api from './api'

export default {
  get() {
    return api.get('/branding')
  },

  uploadSidebarCover(file) {
    const formData = new FormData()
    formData.append('cover', file)
    return api.post('/admin/branding/sidebar-cover', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
  },

  removeSidebarCover() {
    return api.delete('/admin/branding/sidebar-cover')
  },
}
