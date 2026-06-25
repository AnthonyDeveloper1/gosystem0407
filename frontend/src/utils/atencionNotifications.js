export function prospectNotificationTitle(item) {
  return item?.title ?? 'Nuevo prospecto pendiente de validar'
}

export function prospectNotificationLines(item) {
  const name = item?.message ?? item?.nombre_completo ?? 'Prospecto'
  const vendedora = item?.vendedora ?? '—'
  const fecha = item?.fecha ?? '—'
  return {
    name,
    vendedora: `Vendedora: ${vendedora}`,
    fecha: `Fecha: ${fecha}`,
  }
}

export function prospectNotificationUrl(item) {
  return item?.url ?? item?.to ?? '/ventas/validacion/pendientes'
}

export function mapProspectToNotification(row) {
  return {
    prospect_id: row.id,
    title: row.estado === 'en_registro'
      ? 'Prospecto en registro'
      : 'Nuevo prospecto pendiente de validar',
    message: row.nombre_completo,
    nombre_completo: row.nombre_completo,
    vendedora: row.registered_by_name ?? '—',
    fecha: row.created_at ?? '—',
    url: '/ventas/validacion/pendientes',
  }
}

export function normalizeOfficeNotifications(payload) {
  if (Array.isArray(payload)) {
    return { total: payload.length, items: payload }
  }
  if (Array.isArray(payload?.data)) {
    return { total: payload.total ?? payload.data.length, items: payload.data }
  }
  if (Array.isArray(payload?.items)) {
    return { total: payload.total ?? payload.items.length, items: payload.items }
  }
  return { total: 0, items: [] }
}

export function officeNotificationsTotal(payload) {
  if (typeof payload?.total === 'number') return payload.total
  if (Array.isArray(payload?.items)) return payload.items.length
  if (Array.isArray(payload)) return payload.length
  return 0
}
