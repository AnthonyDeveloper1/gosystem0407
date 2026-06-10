import api from './api'

export default {
  /** Admin: configuración completa sin token en claro. */
  getSettings() {
    return api.get('/admin/crm-whatsapp')
  },

  /** Admin,supervisor: solo estado de integración. */
  getStatus() {
    return api.get('/ajustes/crm-whatsapp/status')
  },

  /** Admin: guardar configuración CRM WhatsApp. */
  saveSettings(data) {
    return api.put('/admin/crm-whatsapp', data)
  },

  /** Admin: probar conexión (placeholder hasta definir endpoint del proveedor). */
  testConnection() {
    return api.post('/admin/crm-whatsapp/test')
  },
}
