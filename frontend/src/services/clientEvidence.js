import api from './api'

const MAX_BYTES = 8 * 1024 * 1024

export const EVIDENCE_TYPE_OPTIONS = [
  { value: 'REGISTRO_FACHADA', label: 'Fachada', origin: 'REGISTRO' },
  { value: 'RECIBO_AGUA_LUZ', label: 'Recibo agua/luz', origin: 'REGISTRO' },
  { value: 'INSTALACION_FACHADA', label: 'Fachada instalación', origin: 'INSTALACION' },
  { value: 'INSTALACION_ONT', label: 'ONT', origin: 'INSTALACION' },
  { value: 'INSTALACION_ROUTER', label: 'Router', origin: 'INSTALACION' },
  { value: 'INSTALACION_CTO', label: 'Poste / CTO', origin: 'INSTALACION' },
  { value: 'SOPORTE', label: 'Soporte', origin: 'SOPORTE' },
  { value: 'AVERIA', label: 'Avería', origin: 'SOPORTE' },
  { value: 'RETIRO_EQUIPO', label: 'Retiro de equipo', origin: 'RETIRO' },
  { value: 'OTRO', label: 'Otro', origin: 'SISTEMA' },
]

export function validateImageFile(file) {
  if (!file) return null
  if (file.size > MAX_BYTES) {
    return 'La imagen es demasiado pesada. Máximo permitido 8 MB.'
  }
  if (file.type && !file.type.startsWith('image/')) {
    return 'Solo se permiten archivos de imagen.'
  }
  const ext = file.name.split('.').pop()?.toLowerCase()
  if (ext && ['heic', 'heif'].includes(ext)) {
    return 'Formato HEIC no soportado. Use JPG o PNG, o active "Más compatible" en la cámara del teléfono.'
  }
  if (ext && !['jpg', 'jpeg', 'png', 'webp'].includes(ext)) {
    return 'Formato no permitido. Use JPG, PNG o WebP.'
  }
  return null
}

export function formatFileSize(bytes) {
  if (!bytes) return ''
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`
}

export default {
  capabilities() {
    return api.get('/tecnico/evidence/capabilities')
  },

  list(clientId) {
    return api.get(`/clients/${clientId}/evidence`)
  },

  listGlobal(params = {}) {
    return api.get('/client-evidence', { params })
  },

  listGlobal(params = {}) {
    return api.get('/client-evidence', { params })
  },

  upload(clientId, formData) {
    return api.post(`/clients/${clientId}/evidence`, formData, {
      timeout: 120000,
    })
  },

  remove(clientId, evidenceId) {
    return api.delete(`/clients/${clientId}/evidence/${evidenceId}`)
  },
}
