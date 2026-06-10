export const SAMPLE_VARIABLES = {
  '{CLIENTE_NOMBRE}': 'Juan Pérez',
  '{CLIENTE_DNI}': '12345678',
  '{CLIENTE_CELULAR}': '963958116',
  '{DIRECCION}': 'Av. Principal 123, Lima',
  '{EMPRESA}': 'GO Systems',
  '{SOPORTE_WA}': '999888777',
  '{FECHA_INSTALACION}': '04/06/2026',
  '{TURNO_INSTALACION}': 'Mañana',
  '{TECNICO_NOMBRE}': 'Carlos Técnico',
  '{ORDEN_INSTALACION_ID}': '1001',
  '{FACTURA_ID}': 'F-2026-001',
  '{TOTAL}': '89.90',
  '{FECHA_VENCIMIENTO}': '09/06/2026',
  '{DETALLE_DEUDA}': 'Internet 100 Mbps',
  '{TICKET_ID}': 'T-4521',
  '{TIPO_TICKET}': 'Sin internet',
  '{ESTADO_TICKET}': 'Pendiente',
}

export function renderTemplatePreview(content) {
  if (!content) return ''
  let rendered = content
  for (const [token, value] of Object.entries(SAMPLE_VARIABLES)) {
    rendered = rendered.split(token).join(value)
  }
  return rendered
}
