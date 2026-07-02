import api from './api'

function uploadLogo(endpoint, file, field = 'logo') {
  const formData = new FormData()
  formData.append(field, file)
  return api.post(endpoint, formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export default {
  get() {
    return api.get('/branding')
  },

  updateCompanyProfile(payload) {
    return api.put('/admin/company-profile', payload)
  },

  uploadSidebarCover(file) {
    return uploadLogo('/admin/branding/sidebar-cover', file, 'cover')
  },

  removeSidebarCover() {
    return api.delete('/admin/branding/sidebar-cover')
  },

  updateLoginBranding(payload) {
    return api.put('/admin/branding/login', payload)
  },

  uploadLoginLogo(file) {
    return uploadLogo('/admin/branding/login-logo', file)
  },

  removeLoginLogo() {
    return api.delete('/admin/branding/login-logo')
  },

  uploadLoginBrandLogo(file) {
    return uploadLogo('/admin/branding/login-brand-logo', file)
  },

  removeLoginBrandLogo() {
    return api.delete('/admin/branding/login-brand-logo')
  },

  uploadErpLogo(file) {
    return uploadLogo('/admin/branding/erp-logo', file)
  },

  removeErpLogo() {
    return api.delete('/admin/branding/erp-logo')
  },

  uploadPortalLogo(file) {
    return uploadLogo('/admin/branding/portal-logo', file)
  },

  removePortalLogo() {
    return api.delete('/admin/branding/portal-logo')
  },

  uploadPwaIcon(file) {
    return uploadLogo('/admin/branding/pwa-icon', file, 'icon')
  },

  removePwaIcon() {
    return api.delete('/admin/branding/pwa-icon')
  },
}
