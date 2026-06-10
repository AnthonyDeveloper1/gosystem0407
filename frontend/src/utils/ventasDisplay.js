export const VENTAS_ESTADO_BADGE = {
  pendiente_validacion: 'ventas-estado-badge ventas-estado-badge--pendiente',
  en_registro: 'ventas-estado-badge ventas-estado-badge--registro',
  observado: 'ventas-estado-badge ventas-estado-badge--observado',
  aprobado: 'ventas-estado-badge ventas-estado-badge--aprobado',
  rechazado: 'ventas-estado-badge ventas-estado-badge--rechazado',
  en_proceso: 'ventas-estado-badge ventas-estado-badge--registro',
  convertido: 'ventas-estado-badge ventas-estado-badge--registro',
  pendiente_instalacion: 'ventas-estado-badge ventas-estado-badge--registro',
  finalizado: 'ventas-estado-badge ventas-estado-badge--finalizado',
  instalado: 'ventas-estado-badge ventas-estado-badge--finalizado',
}

export function ventasEstadoBadgeClass(estado) {
  return VENTAS_ESTADO_BADGE[estado] || 'ventas-estado-badge ventas-estado-badge--neutral'
}

export function ventasEstadoLabel(row) {
  const estado = row?.estado
  if (estado === 'finalizado' || estado === 'instalado') return 'Finalizado'
  if (estado === 'en_proceso' || estado === 'convertido' || estado === 'pendiente_instalacion') return 'En proceso'
  if (estado === 'en_registro') return 'En registro'
  if (estado === 'pendiente_validacion') return 'Pendiente'
  if (estado === 'observado') return 'Observado'
  if (estado === 'rechazado') return 'Rechazado'
  if (estado === 'aprobado') return 'Aprobado'
  return row?.estado_label ?? estado ?? '—'
}

const SELLER_MIS_VENTAS_ESTADO_GROUP = {
  pendiente_validacion: 'pendiente',
  en_registro: 'pendiente',
  observado: 'pendiente',
  rechazado: 'pendiente',
  aprobado: 'aprobado',
  en_proceso: 'en_proceso',
  convertido: 'en_proceso',
  pendiente_instalacion: 'en_proceso',
  finalizado: 'finalizado',
  instalado: 'finalizado',
}

export function sellerMisVentasEstadoGroup(estado) {
  return SELLER_MIS_VENTAS_ESTADO_GROUP[estado] ?? 'pendiente'
}

export function sellerMisVentasEstadoLabel(row) {
  const group = sellerMisVentasEstadoGroup(row?.estado)
  if (group === 'aprobado') return 'Aprobado'
  if (group === 'en_proceso') return 'En proceso'
  if (group === 'finalizado') return 'Finalizado'
  return 'Pendiente'
}

export function sellerMisVentasEstadoBadgeClass(estado) {
  const group = sellerMisVentasEstadoGroup(estado)
  if (group === 'aprobado') return 'ventas-estado-badge ventas-estado-badge--seller-aprobado'
  if (group === 'en_proceso') return 'ventas-estado-badge ventas-estado-badge--seller-en-proceso'
  if (group === 'finalizado') return 'ventas-estado-badge ventas-estado-badge--seller-finalizado'
  return 'ventas-estado-badge ventas-estado-badge--seller-pendiente'
}
