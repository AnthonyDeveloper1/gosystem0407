import { computeCyclePreview, defaultCycleForm } from '@/utils/billingCyclePreview'
import { formatMoney } from '@/utils/clientDisplay'
import { formatDateLima } from '@/utils/dateFormat'

export function formatDateLabel(value) {
  return formatDateLima(value)
}

function subtractDaysLabel(isoDate, days) {
  if (!isoDate) return '—'
  const d = new Date(isoDate)
  if (Number.isNaN(d.getTime())) return '—'
  d.setDate(d.getDate() - days)
  return formatDateLabel(d)
}

export function resolveCyclePreview(client, cycles = []) {
  const codigo = client?.ciclo_facturacion
  const cycle =
    cycles.find((c) => c.codigo === codigo) ||
    cycles.find((c) => c.estado === 'activo') ||
    cycles[0]
  if (!cycle) return null
  if (cycle.resumen_preview) return cycle.resumen_preview
  return computeCyclePreview(defaultCycleForm(cycle))
}

export function sumDeudaPendiente(invoices = [], client = null) {
  const pending = invoices.filter((i) => i.estado === 'pendiente' || i.estado === 'vencida')
  const sum = pending.reduce((acc, i) => acc + Number(i.total ?? 0), 0)
  if (sum > 0) return sum
  const pf = client?.primera_factura
  if (pf && (pf.estado === 'pendiente' || pf.estado === 'vencida') && pf.total != null) {
    return Number(pf.total)
  }
  return 0
}

export function saldoEstadoLabel(client) {
  const map = {
    al_dia: 'Al día',
    deuda: 'Vencido',
    suspendido: 'Pendiente',
    factura_pendiente: 'Pendiente',
  }
  return map[client?.estado_comercial] ?? 'Pendiente'
}

/**
 * @param {object} client
 * @param {object|null} preview resumen_preview del ciclo
 * @param {object[]} invoices facturas del cliente
 */
export function buildNotificationCards(client, preview, invoices = []) {
  const deuda = sumDeudaPendiente(invoices, client)
  const whatsappDate = preview?.fecha_pago
    ? subtractDaysLabel(preview.fecha_pago, 2)
    : '—'

  return [
    {
      id: 'pago',
      title: 'Día de pago',
      value: preview?.fecha_pago_label ?? '—',
      variant: 'blue',
      icon: 'calendar',
    },
    {
      id: 'factura',
      title: 'Crear factura',
      value: preview?.fecha_crear_label ?? '—',
      variant: 'orange',
      icon: 'file-text',
    },
    {
      id: 'whatsapp',
      title: 'Recordatorio WhatsApp',
      value: whatsappDate,
      subtitle: 'Próximamente',
      variant: 'green',
      icon: 'message',
    },
    {
      id: 'corte',
      title: 'Próximo corte',
      value: preview?.fecha_corte_label ?? '—',
      variant: 'red',
      icon: 'ban',
    },
    {
      id: 'deuda',
      title: 'Deuda actual',
      value: formatMoney(deuda),
      variant: 'cyan',
      icon: 'wallet',
    },
    {
      id: 'saldo',
      title: 'Saldo / Estado',
      value: saldoEstadoLabel(client),
      variant: 'purple',
      icon: 'chart',
    },
  ]
}
