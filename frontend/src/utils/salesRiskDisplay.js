export function riskClientsTotal(payload) {
  return payload?.total ?? payload?.total_risk_clients ?? 0
}

export function riskNotificationText(item) {
  const name = item?.client_name ?? item?.cliente ?? 'Cliente'
  const status = item?.invoice_status ?? item?.estado_factura ?? ''
  const paymentLabel = status === 'Vencida' || status === 'Cortada'
    ? 'pago vencido'
    : 'pago pendiente'

  return `En riesgo: ${name} - ${paymentLabel}`
}
