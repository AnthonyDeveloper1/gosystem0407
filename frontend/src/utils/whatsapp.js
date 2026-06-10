export function stripPhoneDigits(phone) {
  return String(phone ?? '').replace(/\D/g, '')
}

/** @deprecated Use normalizePeruWhatsapp */
export function normalizePeruPhone(phone) {
  return normalizePeruWhatsapp(phone)
}

/**
 * Normaliza teléfono móvil Perú para WhatsApp (51 + 9 dígitos).
 * Ej: 920228253 → 51920228253
 */
export function normalizePeruWhatsapp(phone) {
  const digits = stripPhoneDigits(phone)
  if (!digits) return ''
  if (digits.length === 9) return `51${digits}`
  if (digits.length === 11 && digits.startsWith('51')) return digits
  return digits
}

/**
 * Valida número móvil Perú para WhatsApp.
 * - 9 dígitos: debe empezar con 9
 * - 11 dígitos: debe empezar con 51 y el tercer dígito ser 9
 */
export function isValidPeruWhatsapp(phone) {
  const digits = stripPhoneDigits(phone)
  if (!digits) return false
  if (digits.length === 9) {
    return digits.startsWith('9')
  }
  if (digits.length === 11) {
    return digits.startsWith('51') && digits.charAt(2) === '9'
  }
  return false
}

/** @deprecated Use isValidPeruWhatsapp */
export function isValidWhatsappPhone(phone) {
  return isValidPeruWhatsapp(phone)
}

export function getWhatsappUrl(phone) {
  if (!isValidPeruWhatsapp(phone)) return null
  const normalized = normalizePeruWhatsapp(phone)
  return `https://api.whatsapp.com/send/?phone=${normalized}&type=phone_number&app_absent=0`
}

export function formatWhatsappPhone(phone) {
  const raw = String(phone ?? '').trim()
  const digits = stripPhoneDigits(raw)
  if (!digits) {
    return { valid: false, display: null, normalized: null, url: null }
  }

  const normalized = normalizePeruWhatsapp(raw)
  const valid = isValidPeruWhatsapp(raw)

  return {
    valid,
    display: valid ? normalized : raw,
    normalized,
    url: valid ? getWhatsappUrl(raw) : null,
  }
}

export function openWhatsapp(phone) {
  const url = getWhatsappUrl(phone)
  if (!url) return false
  window.open(url, '_blank', 'noopener,noreferrer')
  return true
}

const DEFAULT_VALIDATION_MESSAGE =
  'Hola, le saludamos de GO! Fibra Óptica. Estamos validando su solicitud de instalación de internet. ¿Nos confirma que desea continuar con el servicio?'

/**
 * URL wa.me con mensaje opcional (Perú: 51 + 9 dígitos).
 */
export function getWhatsappMeUrl(phone, message = DEFAULT_VALIDATION_MESSAGE) {
  const normalized = normalizePeruWhatsapp(phone)
  if (!normalized || !isValidPeruWhatsapp(phone)) return null
  const base = `https://wa.me/${normalized}`
  if (!message) return base
  return `${base}?text=${encodeURIComponent(message)}`
}

export function openWhatsappMe(phone, message = DEFAULT_VALIDATION_MESSAGE) {
  const url = getWhatsappMeUrl(phone, message)
  if (!url) return false
  window.open(url, '_blank', 'noopener,noreferrer')
  return true
}

export { DEFAULT_VALIDATION_MESSAGE }
