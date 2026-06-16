export const COMENTARIO_BANDA_ESTADOS = [
  'pendiente_cliente',
  'no_responde',
  'reprogramado',
  'visita_manana',
  'esperando_materiales',
]

export const SEGUIMIENTO_BANDA_ESTADOS = [
  'en_proceso',
  ...COMENTARIO_BANDA_ESTADOS,
]

export function ticketTieneComentarioActivo(ticket) {
  return Boolean(ticket && COMENTARIO_BANDA_ESTADOS.includes(ticket.estado))
}

export function ticketMuestraBanda(ticket) {
  if (!ticket) return false
  if (ticket.muestra_banda != null) return Boolean(ticket.muestra_banda)
  return SEGUIMIENTO_BANDA_ESTADOS.includes(ticket.estado)
}

export function ticketBandaClass(estado) {
  return `open-row__banda--${estado}`
}

export const STAT_CARD_TONES = {
  abiertos: 'abierto',
  en_proceso: 'en_proceso',
  pendiente: 'pendiente_cliente',
  cerrados: 'cerrado',
}

export function ticketEstadoBadge(estado) {
  const map = {
    abierto: { label: 'Abierto', cls: 'badge-blue' },
    en_proceso: { label: 'En proceso', cls: 'badge-primary' },
    pendiente_cliente: { label: 'Pendiente cliente', cls: 'badge-amber' },
    reprogramado: { label: 'Reprogramado', cls: 'badge-blue' },
    no_responde: { label: 'No responde', cls: 'badge-neutral' },
    visita_manana: { label: 'Visita mañana', cls: 'badge-blue' },
    esperando_materiales: { label: 'Esperando materiales', cls: 'badge-amber' },
    resuelto: { label: 'Resuelto', cls: 'badge-green' },
    cerrado: { label: 'Cerrado', cls: 'badge-neutral' },
    cancelado: { label: 'Cancelado', cls: 'badge-red' },
  }
  return map[estado] ?? { label: estado, cls: 'badge-neutral' }
}

export function ticketPrioridadBadge(prioridad) {
  const map = {
    normal: { label: 'Normal', cls: 'badge-neutral' },
    alta: { label: 'Alta', cls: 'badge-amber' },
    urgente: { label: 'Urgente', cls: 'badge-red' },
  }
  return map[prioridad] ?? { label: prioridad, cls: 'badge-neutral' }
}

export function formatAntiguedad(horas) {
  if (horas == null) return '—'
  if (horas < 1) return 'Hace minutos'
  if (horas < 24) return `${horas}h`
  const dias = Math.floor(horas / 24)
  return `${dias}d`
}
