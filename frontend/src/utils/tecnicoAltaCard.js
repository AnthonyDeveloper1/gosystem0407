export const MOTIVO_ATENCION_OPCIONES = [
  {
    key: 'tiempo_libre',
    label: 'Tiempo libre',
    hint: 'Tengo disponibilidad para atender',
    motivo: 'Motivo: tiempo libre, puedo atender esta instalación.',
  },
  {
    key: 'cerca_ubicacion',
    label: 'Cerca de la ubicación',
    hint: 'Estoy cerca del domicilio',
    motivo: 'Motivo: estoy cerca de la ubicación del cliente.',
  },
  {
    key: 'en_zona',
    label: 'En la misma zona',
    hint: 'Ya trabajo en el sector',
    motivo: 'Motivo: ya me encuentro en la misma zona.',
  },
]

/** @deprecated use MOTIVO_ATENCION_OPCIONES */
export const DISPONIBILIDAD_OPCIONES = MOTIVO_ATENCION_OPCIONES

export function buildMotivoAtencion(key, nota = '') {
  const opt = MOTIVO_ATENCION_OPCIONES.find((o) => o.key === key)
  if (!opt) return ''
  const extra = nota.trim() ? ` Nota: ${nota.trim()}` : ''
  return `${opt.motivo}${extra}`
}

/** @deprecated use buildMotivoAtencion */
export function buildMotivoFromDisponibilidad(key, nota = '') {
  return buildMotivoAtencion(key, nota)
}

export function rowEstadoLabel(row, fallback = 'Asignada') {
  return row.solicitud_estado_label
    ?? row.client_estado_label
    ?? row.estado_label
    ?? fallback
}

export function rowEstadoBadgeClass(row, fallbackLabel = 'Asignada') {
  const status = row.solicitud_estado
  if (status === 'pending') return 'tecnico-alta-card__badge tecnico-alta-card__badge--pendiente'
  if (status === 'approved') return 'tecnico-alta-card__badge tecnico-alta-card__badge--asignada'
  if (status === 'rejected') return 'tecnico-alta-card__badge tecnico-alta-card__badge--rechazada'
  const label = rowEstadoLabel(row, fallbackLabel)
  if (label === 'Disponible') return 'tecnico-alta-card__badge tecnico-alta-card__badge--disponible'
  return 'tecnico-alta-card__badge tecnico-alta-card__badge--neutral'
}

export function cardRefLine(row) {
  return row.referencia_corta?.trim()
    || row.nombre_razon_social?.trim()
    || row.direccion_corta?.trim()
    || row.zona?.trim()
    || null
}

export function cardZonaLine(row) {
  const ref = cardRefLine(row)
  const zona = row.zona?.trim() || ''
  const dir = row.direccion_corta?.trim() || ''
  if (zona && zona !== ref) return zona
  if (dir && dir !== ref) return dir
  return null
}

export function installationListRowToAltaCard(row, displayEstadoFn) {
  const inst = row.installation ?? {}
  const tecnologia = row.tecnologia
  let tecnologiaLabel = tecnologia
  if (tecnologia === 'pppoe') tecnologiaLabel = 'PPPoE'
  else if (tecnologia === 'simple_queue') tecnologiaLabel = 'SimpleQ'

  return {
    installation_id: inst.id,
    client_id: row.id,
    codigo: row.codigo,
    ot_code: row.ot_code ?? inst.ot_code,
    nombre_razon_social: row.nombre_razon_social,
    referencia_corta: inst.referencia_instalacion || row.nombre_razon_social,
    zona: row.distrito ?? null,
    direccion_corta: row.direccion,
    programada: inst.fecha_programada ?? inst.fecha,
    programada_hora: inst.hora_inicio,
    turno: inst.turno,
    turno_label: inst.turno_label,
    tecnologia,
    tecnologia_label: tecnologiaLabel,
    estado_label: displayEstadoFn(row),
    solicitud_estado: null,
    puede_instalar: true,
  }
}

export function installationCardVariant(displayEstado) {
  if (['Pendiente', 'Programada'].includes(displayEstado)) return 'disponible'
  if (['Instalada', 'Completada', 'Finalizado'].includes(displayEstado)) return 'neutral'
  return 'asignada'
}

export function ticketRowToAltaCard(row) {
  const contacto = [row.documento, row.telefono].filter(Boolean).join(' · ')

  return {
    installation_id: row.id,
    client_id: row.id,
    codigo: row.numero,
    ot_code: null,
    referencia_corta: row.cliente,
    zona: contacto || null,
    direccion_corta: row.asunto,
    programada: row.fecha_atencion,
    programada_hora: null,
    turno_label: row.tipo_label,
    tecnologia_label: row.prioridad_label,
    estado_label: row.estado_label,
    campo_fase_label: row.campo_fase_label,
    solicitud_estado: null,
    _isTicket: true,
  }
}

export function ticketCardVariant(tab) {
  if (tab === 'disponibles') return 'disponible'
  if (tab === 'historial') return 'neutral'
  return 'asignada'
}
