function pad(n) {
  return String(n).padStart(2, '0')
}

function formatDate(d) {
  if (!d) return '—'
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`
}

function dayInMonth(year, month, day, usarUltimo) {
  const last = new Date(year, month + 1, 0).getDate()
  const d = day > last && usarUltimo ? last : Math.min(day, last)
  return new Date(year, month, d)
}

export function resolveDiasAntes(form) {
  const modo = form.crear_factura_modo ?? 'dias_antes'
  const map = {
    mismo_dia: 0,
    '1_dia': 1,
    '3_dias': 3,
    '5_dias': 5,
    '7_dias': 7,
    dias_antes: Number(form.crear_factura_dias_antes ?? 5),
  }
  if (modo === 'personalizado') {
    return Math.max(0, Number(form.crear_factura_dias_personalizado ?? 5))
  }
  return map[modo] ?? Math.max(0, Number(form.crear_factura_dias_antes ?? 5))
}

function resolvePaymentDate(ref, diaPago, usarUltimo) {
  let candidate = dayInMonth(ref.getFullYear(), ref.getMonth(), diaPago, usarUltimo)
  if (ref <= candidate) return candidate
  const next = new Date(ref.getFullYear(), ref.getMonth() + 1, 1)
  return dayInMonth(next.getFullYear(), next.getMonth(), diaPago, usarUltimo)
}

function nextPaymentDate(currentPayment, diaPago, usarUltimo) {
  const next = new Date(currentPayment.getFullYear(), currentPayment.getMonth() + 1, 1)
  return dayInMonth(next.getFullYear(), next.getMonth(), diaPago, usarUltimo)
}

function resolveCutDate(fechaPago, graciaFin, aplicarCorte, diaPago, usarUltimo) {
  switch (aplicarCorte) {
    case 'al_vencer':
      return { label: formatDate(fechaPago), date: fechaPago }
    case 'despues_gracia':
      if (graciaFin) {
        const cut = new Date(graciaFin)
        cut.setDate(cut.getDate() + 1)
        return { label: formatDate(cut), date: cut }
      }
      return { label: formatDate(fechaPago), date: fechaPago }
    case 'un_mes_vencido': {
      const cut = nextPaymentDate(fechaPago, diaPago, usarUltimo)
      return { label: formatDate(cut), date: cut }
    }
    case 'manual':
      return { label: 'Corte manual', date: null }
    case 'no_aplicar':
      return { label: 'Sin corte automático', date: null }
    default:
      return { label: '—', date: null }
  }
}

/**
 * @param {Record<string, unknown>} form
 * @param {Date} [reference]
 */
export function computeCyclePreview(form, reference = new Date()) {
  const ref = new Date(reference.getFullYear(), reference.getMonth(), reference.getDate())
  const diaPago = Math.max(1, Math.min(31, Number(form.dia_pago ?? 15)))
  const usarUltimo = Boolean(form.usar_ultimo_dia_si_no_existe)
  const diasGracia = Math.max(0, Number(form.dias_gracia ?? 0))
  const diasAntes = resolveDiasAntes(form)
  const aplicarCorte = String(form.aplicar_corte ?? 'despues_gracia')

  const fechaPago = resolvePaymentDate(ref, diaPago, usarUltimo)
  const fechaCrear = new Date(fechaPago)
  fechaCrear.setDate(fechaCrear.getDate() - diasAntes)

  const periodoInicio = new Date(fechaPago)
  const periodoFin = new Date(nextPaymentDate(fechaPago, diaPago, usarUltimo))
  periodoFin.setDate(periodoFin.getDate() - 1)

  const graciaInicio = new Date(fechaPago)
  graciaInicio.setDate(graciaInicio.getDate() + 1)
  let graciaFin = null
  if (diasGracia > 0) {
    graciaFin = new Date(graciaInicio)
    graciaFin.setDate(graciaFin.getDate() + diasGracia - 1)
  }

  const corte = resolveCutDate(fechaPago, graciaFin, aplicarCorte, diaPago, usarUltimo)

  return {
    fecha_pago_label: formatDate(fechaPago),
    fecha_crear_label: formatDate(fechaCrear),
    periodo_label: `${formatDate(periodoInicio)} al ${formatDate(periodoFin)}`,
    gracia_label: graciaFin
      ? `${formatDate(graciaInicio)} al ${formatDate(graciaFin)}`
      : 'Sin días de gracia',
    fecha_corte_label: corte.label,
  }
}

export function defaultCycleForm(c = {}) {
  return {
    nombre: c.nombre ?? '',
    codigo: c.codigo ?? '',
    tipo_facturacion: c.tipo_facturacion ?? 'prepago',
    dia_pago: Number(c.dia_pago ?? c.dia_limite_pago ?? c.dia_generacion_factura ?? 15),
    usar_ultimo_dia_si_no_existe: Boolean(c.usar_ultimo_dia_si_no_existe),
    crear_factura_modo: c.crear_factura_modo ?? '5_dias',
    crear_factura_dias_antes: Number(c.crear_factura_dias_antes ?? 5),
    crear_factura_dias_personalizado: Number(c.crear_factura_dias_personalizado ?? 5),
    dias_gracia: Number(c.dias_gracia ?? 5),
    aplicar_corte: c.aplicar_corte ?? 'despues_gracia',
    bajar_velocidad: Boolean(c.bajar_velocidad),
    tipo_impuesto: c.tipo_impuesto ?? 'incluido',
    hora_generacion: (c.hora_generacion ?? '09:00').toString().slice(0, 5),
    hora_corte: (c.hora_corte ?? '13:00').toString().slice(0, 5),
    igv_porcentaje: Number(c.igv_porcentaje ?? 18),
    impuesto_1: c.impuesto_1 ?? '',
    impuesto_2: c.impuesto_2 ?? '',
    impuesto_3: c.impuesto_3 ?? '',
    moneda: c.moneda ?? 'PEN',
    estado: c.estado ?? 'activo',
  }
}

export function buildCyclePayload(form) {
  return {
    nombre: form.nombre,
    codigo: form.codigo,
    tipo_facturacion: form.tipo_facturacion,
    dia_pago: Number(form.dia_pago),
    usar_ultimo_dia_si_no_existe: Boolean(form.usar_ultimo_dia_si_no_existe),
    crear_factura_modo: form.crear_factura_modo,
    crear_factura_dias_antes: Number(form.crear_factura_dias_antes),
    crear_factura_dias_personalizado: form.crear_factura_modo === 'personalizado'
      ? Number(form.crear_factura_dias_personalizado)
      : null,
    dias_gracia: Number(form.dias_gracia),
    aplicar_corte: form.aplicar_corte,
    bajar_velocidad: Boolean(form.bajar_velocidad),
    tipo_impuesto: form.tipo_impuesto,
    hora_generacion: form.hora_generacion,
    hora_corte: form.hora_corte,
    moneda: form.moneda,
    igv_porcentaje: Number(form.igv_porcentaje),
    impuesto_1: form.impuesto_1 === '' || form.impuesto_1 == null ? null : Number(form.impuesto_1),
    impuesto_2: form.impuesto_2 === '' || form.impuesto_2 == null ? null : Number(form.impuesto_2),
    impuesto_3: form.impuesto_3 === '' || form.impuesto_3 == null ? null : Number(form.impuesto_3),
    estado: form.estado,
  }
}
