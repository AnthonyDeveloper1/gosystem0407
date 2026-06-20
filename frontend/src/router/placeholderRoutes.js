const ROLES = {
  office: ['admin', 'supervisor', 'atencion_cliente'],
  admin: ['admin'],
  supervisor: ['admin', 'supervisor'],
}

/** @type {{ path: string, title: string, description?: string, roles: string[] }[]} */
const PLACEHOLDER_PAGES = [
  { path: 'network/ipv4', title: 'Redes IPv4', roles: ROLES.supervisor },
  { path: 'network/monitoreo', title: 'Monitoreo de red', roles: ROLES.supervisor },
  { path: 'network/trafico', title: 'Tráfico de red', roles: ROLES.supervisor },
  { path: 'network/ips-visitadas', title: 'IPs visitadas', roles: ROLES.supervisor },
  { path: 'network/blacklist', title: 'Monitor BlackList', roles: ROLES.supervisor },
  { path: 'mikrotik/pppoe', title: 'PPPoE MikroTik', roles: ROLES.admin },
  { path: 'mikrotik/suspender', title: 'Suspender cliente', roles: ROLES.admin },
  { path: 'mikrotik/reactivar', title: 'Reactivar cliente', roles: ROLES.admin },
  { path: 'facturacion/pendientes', title: 'Facturas pendientes', roles: ROLES.office },
  { path: 'facturacion/pagadas', title: 'Facturas pagadas', roles: ROLES.office },
  { path: 'facturacion/vencidas', title: 'Facturas vencidas', roles: ROLES.office },
  { path: 'facturacion/generar', title: 'Generar recibos', roles: ROLES.office },
  { path: 'pagos/registrar', title: 'Registrar pago', roles: ROLES.office },
  { path: 'pagos/validar-voucher', title: 'Validar voucher', roles: ROLES.office },
  { path: 'pagos/historial', title: 'Historial de pagos', roles: ROLES.office },
  { path: 'pagos/metodos', title: 'Métodos de pago', roles: ROLES.office },
  { path: 'ventas/vendedoras', title: 'Vendedoras', roles: ROLES.supervisor },
  { path: 'ventas/seguimiento', title: 'Seguimiento de ventas', roles: ROLES.supervisor },
  { path: 'ventas/comisiones', title: 'Comisiones', roles: ROLES.supervisor },
  { path: 'almacen/productos', title: 'Productos', roles: ROLES.supervisor },
  { path: 'almacen/inventario', title: 'Inventario', roles: ROLES.supervisor },
  { path: 'almacen/equipos', title: 'Equipos cliente', roles: ROLES.supervisor },
  { path: 'almacen/onts', title: 'ONTs', roles: ROLES.supervisor },
  { path: 'almacen/routers', title: 'Routers cliente', roles: ROLES.supervisor },
  { path: 'mensajeria/sms', title: 'SMS', roles: ROLES.supervisor },
  { path: 'mensajeria/email', title: 'Email', roles: ROLES.supervisor },
  { path: 'mensajeria/telegram', title: 'Telegram', roles: ROLES.supervisor },
  { path: 'mensajeria/masivos', title: 'Envíos masivos', roles: ROLES.supervisor },
  { path: 'reportes/clientes', title: 'Reporte de clientes', roles: ROLES.supervisor },
  { path: 'reportes/facturacion', title: 'Reporte de facturación', roles: ROLES.supervisor },
  { path: 'reportes/pagos', title: 'Reporte de pagos', roles: ROLES.supervisor },
  { path: 'reportes/instalaciones', title: 'Reporte de instalaciones', roles: ROLES.supervisor },
  { path: 'reportes/tecnicos', title: 'Reporte de técnicos', roles: ROLES.supervisor },
  { path: 'reportes/vendedoras', title: 'Reporte de vendedoras', roles: ROLES.supervisor },
  { path: 'configuracion/roles', title: 'Roles y permisos', roles: ROLES.supervisor },
  { path: 'configuracion/logs', title: 'Logs del sistema', roles: ROLES.admin },
]

export function buildPlaceholderRoutes() {
  return PLACEHOLDER_PAGES.map((page) => ({
    path: page.path,
    name: `Placeholder_${page.path.replace(/\//g, '_')}`,
    component: () => import('@/views/ModulePlaceholder.vue'),
    meta: {
      roles: page.roles,
      title: page.title,
      placeholderTitle: page.title,
      placeholderDescription: page.description,
      isPlaceholder: true,
    },
  }))
}
