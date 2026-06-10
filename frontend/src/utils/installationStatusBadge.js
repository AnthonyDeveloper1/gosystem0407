const BASE_CLASS = 'inst-status-badge'

/**
 * Normaliza etiqueta de estado para comparación.
 * "Programada" → "programada"
 */
export function normalizeInstallationStatus(status) {
  return String(status ?? '')
    .trim()
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/\s+/g, '')
}

/**
 * Clases CSS del badge según estado visible.
 * @param {string} status - Ej. "Programada", "Completada"
 * @returns {string}
 */
export function getInstallationStatusBadgeClass(status) {
  const key = normalizeInstallationStatus(status)

  const toneMap = {
    programada: 'programada',
    completada: 'completada',
    instalada: 'completada',
    finalizado: 'finalizado',
    encamino: 'en_camino',
    enproceso: 'en_proceso',
    observado: 'observado',
    rechazada: 'rechazada',
    pendiente: 'pendiente',
    cancelada: 'cancelada',
  }

  const tone = toneMap[key] ?? 'neutral'
  return `${BASE_CLASS} ${BASE_CLASS}--${tone}`
}
