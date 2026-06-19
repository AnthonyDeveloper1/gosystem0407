import api from './api'

export default {
  updateProfile(data) {
    return api.put('/me', data)
  },

  updatePassword(data) {
    return api.put('/me/password', data)
  },

  uploadAvatar(file) {
    const form = new FormData()
    form.append('avatar', file)
    return api.post('/me/avatar', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
  },

  deleteAvatar() {
    return api.delete('/me/avatar')
  },
}
