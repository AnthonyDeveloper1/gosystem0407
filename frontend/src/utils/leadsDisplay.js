export const LEAD_ORIGENES = [
  { value: 'whatsapp', label: 'WhatsApp' },
  { value: 'facebook', label: 'Facebook' },
  { value: 'tiktok', label: 'TikTok' },
  { value: 'referido', label: 'Referido' },
  { value: 'volante', label: 'Volante' },
  { value: 'campo', label: 'Campo' },
  { value: 'web', label: 'Web' },
  { value: 'otro', label: 'Otro' },
]

export const LEAD_ESTADOS = [
  { value: 'nuevo', label: 'Nuevo' },
  { value: 'contactado', label: 'Contactado' },
  { value: 'interesado', label: 'Interesado' },
  { value: 'quiere_promocion', label: 'Quiere promoción' },
  { value: 'no_responde', label: 'No responde' },
  { value: 'sin_cobertura', label: 'Sin cobertura' },
  { value: 'recontactar', label: 'Recontactar' },
  { value: 'convertido', label: 'Convertido' },
  { value: 'perdido', label: 'Perdido' },
]

export const LEAD_ESTADOS_ABIERTOS = LEAD_ESTADOS.filter(
  (item) => !['convertido', 'perdido'].includes(item.value),
)

export function leadOrigenLabel(value) {
  return LEAD_ORIGENES.find((item) => item.value === value)?.label ?? value
}

export function leadEstadoLabel(value) {
  return LEAD_ESTADOS.find((item) => item.value === value)?.label ?? value
}

export function leadEstadoBadgeClass(estado) {
  const map = {
    nuevo: 'ventas-lead-badge ventas-lead-badge--nuevo',
    contactado: 'ventas-lead-badge ventas-lead-badge--contactado',
    interesado: 'ventas-lead-badge ventas-lead-badge--interesado',
    quiere_promocion: 'ventas-lead-badge ventas-lead-badge--promo',
    no_responde: 'ventas-lead-badge ventas-lead-badge--muted',
    sin_cobertura: 'ventas-lead-badge ventas-lead-badge--warning',
    recontactar: 'ventas-lead-badge ventas-lead-badge--recontactar',
    convertido: 'ventas-lead-badge ventas-lead-badge--convertido',
    perdido: 'ventas-lead-badge ventas-lead-badge--perdido',
  }
  return map[estado] ?? 'ventas-lead-badge'
}

export function leadOrigenBadgeClass(origen) {
  return `ventas-lead-origen ventas-lead-origen--${origen}`
}
