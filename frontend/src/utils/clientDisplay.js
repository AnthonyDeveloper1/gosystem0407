export function clientInitials(name) {
  const parts = String(name ?? '')
    .trim()
    .split(/\s+/)
    .filter(Boolean)
  if (!parts.length) return '?'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase()
}

export function serviceBadge(row) {
  if (row?.service_status === 'suspendido') return { label: 'Suspendido', cls: 'badge-amber' }
  if (row?.service_status === 'cortado') return { label: 'Cortado', cls: 'badge-red' }
  return { label: 'Activo', cls: 'badge-green' }
}

export function comercialBadge(row) {
  const map = {
    al_dia: { label: 'Al día', cls: 'badge-green' },
    suspendido: { label: 'Suspendido', cls: 'badge-amber' },
    deuda: { label: 'Deuda', cls: 'badge-red' },
    factura_pendiente: { label: 'Factura pend.', cls: 'badge-amber' },
  }
  return map[row?.estado_comercial] ?? { label: row?.estado_comercial ?? '—', cls: 'badge-neutral' }
}

export function conexionBadge(row) {
  const map = {
    online: { label: 'Online', cls: 'badge-green' },
    offline: { label: 'Offline', cls: 'badge-red' },
    error_rb: { label: 'Error RB', cls: 'badge-red' },
    sin_router: { label: 'Sin router', cls: 'badge-neutral' },
    sin_datos: { label: 'Sin IP/usuario', cls: 'badge-neutral' },
    consultando: { label: 'Consultando...', cls: 'badge-amber' },
    pendiente: { label: 'Consultando...', cls: 'badge-amber' },
    deuda: { label: 'Deuda / corte', cls: 'badge-amber' },
  }
  return map[row?.estado_conexion] ?? { label: 'Consultando...', cls: 'badge-amber' }
}

export function formatDoc(row) {
  if (!row?.documento) return '—'
  return `${(row.tipo_documento ?? 'DNI').toUpperCase()} ${row.documento}`
}

export function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

export function formatModo(v) {
  if (!v) return '—'
  return v === 'prepago' ? 'Prepago' : 'Postpago'
}

export { formatDateLima as formatDate } from '@/utils/dateFormat'

export function displayVal(v) {
  return v != null && String(v).trim() !== '' ? v : '—'
}
