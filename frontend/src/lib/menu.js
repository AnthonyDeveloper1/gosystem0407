/**
 * Menú lateral GO Systems ISP.
 * Rutas existentes → to real. Rutas sin módulo → placeholder: true.
 */

export const ROLE_LABELS = {
  admin: 'Administrador',
  supervisor: 'Supervisor',
  atencion_cliente: 'Atención al cliente',
  vendedora: 'Vendedora',
  tecnico: 'Técnico',
}

/** @typedef {{ label: string, to?: string, placeholder?: boolean, roles?: string[], badge?: string }} MenuLink */
/** @typedef {{ id: string, label: string, icon?: string, roles?: string[], children?: MenuLink[], to?: string }} MenuSection */

export const OFFICE_MENU = [
  {
    id: 'inicio',
    label: 'Inicio / Dashboard',
    icon: 'grid',
    to: '/dashboard',
    roles: ['admin', 'supervisor', 'atencion_cliente'],
  },
  {
    id: 'clientes',
    label: 'Clientes',
    icon: 'users',
    roles: ['admin', 'supervisor', 'atencion_cliente'],
    children: [
      { label: 'Clientes registrados', to: '/clientes/activos' },
      { label: 'Nuevo cliente', to: '/clientes/registrar' },
      { label: 'Servicios del cliente', to: '/clientes/servicios', placeholder: true },
      { label: 'Evidencias', to: '/clientes/evidencias', placeholder: true },
      { label: 'Contratos', to: '/clientes/contratos', placeholder: true },
      { label: 'Mapa de clientes', to: '/clientes/mapa' },
    ],
  },
  {
    id: 'instalaciones',
    label: 'Instalaciones',
    icon: 'wrench',
    roles: ['admin', 'supervisor', 'atencion_cliente'],
    children: [
      { label: 'Solicitudes', to: '/instalaciones' },
      { label: 'Programadas', to: '/instalaciones/programadas', placeholder: true },
      { label: 'Asignadas', to: '/instalaciones/asignadas', placeholder: true },
      { label: 'En proceso', to: '/instalaciones/en-proceso', placeholder: true },
      { label: 'Finalizadas', to: '/instalaciones/finalizadas', placeholder: true },
      { label: 'Canceladas', to: '/instalaciones/canceladas', placeholder: true },
    ],
  },
  {
    id: 'gestion_red',
    label: 'Gestión de Red',
    icon: 'router',
    roles: ['admin', 'supervisor'],
    children: [
      { label: 'Routers', to: '/configuracion/routers', roles: ['admin'] },
      { label: 'SmartOLT', to: '/network/smartolt' },
      { label: 'Mapeo PON', to: '/network/mapeo-pon' },
      { label: 'Redes IPv4', to: '/network/ipv4', placeholder: true },
      { label: 'Monitoreo', to: '/network/monitoreo', placeholder: true },
      { label: 'Tráfico', to: '/network/trafico', placeholder: true },
      { label: 'IPs Visitadas', to: '/network/ips-visitadas', placeholder: true },
      { label: 'Monitor BlackList', to: '/network/blacklist', placeholder: true },
    ],
  },
  {
    id: 'mikrotik',
    label: 'Mikrotik',
    icon: 'router',
    roles: ['admin'],
    children: [
      { label: 'Routers', to: '/configuracion/routers' },
      { label: 'PPPoE', to: '/mikrotik/pppoe', placeholder: true },
      { label: 'Perfiles', to: '/configuracion/routers/catalogos/planes' },
      { label: 'Pools IP', to: '/configuracion/routers/catalogos/ip-pools' },
      { label: 'Clientes conectados', to: '/clientes/activos' },
      { label: 'Suspender cliente', to: '/mikrotik/suspender', placeholder: true },
      { label: 'Reactivar cliente', to: '/mikrotik/reactivar', placeholder: true },
      { label: 'Corte MikroTik', to: '/configuracion/corte-mikrotik' },
    ],
  },
  {
    id: 'facturacion',
    label: 'Facturación',
    icon: 'invoice',
    roles: ['admin', 'supervisor', 'atencion_cliente'],
    children: [
      { label: 'Recibos', to: '/facturacion/facturas' },
      { label: 'Pendientes', to: '/facturacion/pendientes', placeholder: true },
      { label: 'Pagadas', to: '/facturacion/pagadas', placeholder: true },
      { label: 'Vencidas', to: '/facturacion/vencidas', placeholder: true },
      { label: 'Generar recibos', to: '/facturacion/generar', placeholder: true },
      { label: 'Parámetros maestro', to: '/ajustes/facturacion-maestro', roles: ['admin', 'supervisor'] },
    ],
  },
  {
    id: 'pagos',
    label: 'Pagos',
    icon: 'cash',
    roles: ['admin', 'supervisor', 'atencion_cliente'],
    children: [
      { label: 'Registrar pago', to: '/pagos/registrar', placeholder: true },
      { label: 'Validar voucher', to: '/pagos/validar-voucher', placeholder: true },
      { label: 'Historial de pagos', to: '/pagos/historial', placeholder: true },
      { label: 'Métodos de pago', to: '/pagos/metodos', placeholder: true },
    ],
  },
  {
    id: 'soporte',
    label: 'Soporte / Averías',
    icon: 'ticket',
    roles: ['admin', 'supervisor', 'atencion_cliente'],
    children: [
      { label: 'Tickets', to: '/atencion/tickets' },
      { label: 'Nuevo ticket', to: '/soporte/nuevo-ticket' },
      { label: 'Asignados', to: '/soporte/asignados' },
      { label: 'En proceso', to: '/soporte/en-proceso' },
      { label: 'Cerrados', to: '/soporte/cerrados' },
    ],
  },
  {
    id: 'ventas',
    label: 'Ventas',
    icon: 'cart',
    roles: ['admin', 'supervisor', 'atencion_cliente'],
    children: [
      { label: 'Dashboard ventas', to: '/ventas/inicio', roles: ['admin', 'supervisor'] },
      { label: 'Registrar prospecto', to: '/ventas/registrar', roles: ['admin', 'supervisor'] },
      { label: 'Todos los prospectos', to: '/ventas/mis-prospectos', roles: ['admin', 'supervisor'] },
      { label: 'Prospectos pendientes', to: '/ventas/validacion/pendientes' },
      { label: 'Observados', to: '/ventas/validacion/observados' },
      { label: 'Convertidos', to: '/ventas/validacion/convertidos' },
      { label: 'Vendedoras', to: '/ventas/vendedoras', placeholder: true },
      { label: 'Seguimiento', to: '/ventas/seguimiento', placeholder: true },
      { label: 'Comisiones', to: '/ventas/comisiones', placeholder: true },
    ],
  },
  {
    id: 'almacen',
    label: 'Almacén',
    icon: 'box',
    roles: ['admin', 'supervisor'],
    children: [
      { label: 'Productos', to: '/almacen/productos', placeholder: true },
      { label: 'Inventario', to: '/almacen/inventario', placeholder: true },
      { label: 'Equipos cliente', to: '/almacen/equipos', placeholder: true },
      { label: 'ONTs', to: '/almacen/onts', placeholder: true },
      { label: 'Routers cliente', to: '/almacen/routers', placeholder: true },
    ],
  },
  {
    id: 'mensajeria',
    label: 'Mensajería',
    icon: 'chat',
    roles: ['admin', 'supervisor'],
    children: [
      { label: 'WhatsApp', to: '/ajustes/plantillas-whatsapp' },
      { label: 'SMS', to: '/mensajeria/sms', placeholder: true },
      { label: 'Email', to: '/mensajeria/email', placeholder: true },
      { label: 'Telegram', to: '/mensajeria/telegram', placeholder: true },
      { label: 'Plantillas', to: '/ajustes/plantillas-whatsapp' },
      { label: 'Envíos masivos', to: '/mensajeria/masivos', placeholder: true },
    ],
  },
  {
    id: 'reportes',
    label: 'Reportes',
    icon: 'chart',
    roles: ['admin', 'supervisor'],
    children: [
      { label: 'Clientes', to: '/reportes/clientes', placeholder: true },
      { label: 'Facturación', to: '/reportes/facturacion', placeholder: true },
      { label: 'Pagos', to: '/reportes/pagos', placeholder: true },
      { label: 'Instalaciones', to: '/reportes/instalaciones', placeholder: true },
      { label: 'Técnicos', to: '/reportes/tecnicos', placeholder: true },
      { label: 'Vendedoras', to: '/reportes/vendedoras', placeholder: true },
    ],
  },
  {
    id: 'configuracion',
    label: 'Configuración',
    icon: 'cog',
    roles: ['admin', 'supervisor'],
    to: '/configuracion/catalogo',
  },
  {
    id: 'staff',
    label: 'Usuarios / Staff',
    icon: 'staff',
    to: '/admin/usuarios',
    roles: ['admin'],
  },
  {
    id: 'ajustes',
    label: 'Ajustes sistema',
    icon: 'sliders',
    to: '/ajustes',
    roles: ['admin', 'supervisor'],
  },
]

export const TECNICO_MENU = [
  { id: 'inicio', label: 'Dashboard técnico', icon: 'grid', to: '/tecnico/inicio' },
  {
    id: 'solicitar-altas',
    label: 'Solicitar Altas',
    icon: 'clipboard',
    to: '/tecnico/solicitar-altas',
  },
  {
    id: 'instalaciones',
    label: 'Mis instalaciones',
    icon: 'wrench',
    to: '/tecnico/instalaciones',
  },
  {
    id: 'tickets',
    label: 'Tickets',
    icon: 'ticket',
    to: '/tecnico/tickets',
  },
  {
    id: 'perfil',
    label: 'Mi perfil',
    icon: 'user',
    to: '/tecnico/perfil',
  },
]

export const VENDEDORA_MENU = [
  { id: 'inicio', label: 'Dashboard ventas', icon: 'grid', to: '/ventas/inicio' },
  {
    id: 'ventas',
    label: 'Ventas',
    icon: 'cart',
    children: [
      { label: 'Registrar prospecto', to: '/ventas/registrar' },
      { label: 'Mis prospectos', to: '/ventas/mis-prospectos' },
      { label: 'En riesgo', to: '/ventas/en-riesgo' },
    ],
  },
]

/**
 * @param {{ hasRole: (r: string|string[]) => boolean, isVendedora?: boolean, isTecnico?: boolean }} auth
 */
export function getMenuForUser(auth) {
  if (auth.isTecnico) return TECNICO_MENU
  if (auth.isVendedora) return VENDEDORA_MENU
  return filterMenuByRoles(OFFICE_MENU, auth)
}

function filterMenuByRoles(sections, auth) {
  return sections
    .filter((s) => !s.roles || auth.hasRole(s.roles))
    .map((section) => {
      if (!section.children) return section
      const children = section.children.filter(
        (c) => !c.roles || auth.hasRole(c.roles),
      )
      return children.length ? { ...section, children } : null
    })
    .filter(Boolean)
}

export const CONFIG_CATALOG = [
  { label: 'Empresa', to: '/ajustes/personalizacion', icon: 'building' },
  { label: 'Usuarios', to: '/admin/usuarios', icon: 'users', roles: ['admin'] },
  { label: 'Roles', to: '/configuracion/roles', placeholder: true, icon: 'shield' },
  { label: 'Planes', to: '/configuracion/routers/catalogos/planes', icon: 'layers' },
  { label: 'Zonas', to: '/configuracion/zonas', icon: 'map' },
  { label: 'Pools', to: '/configuracion/routers/catalogos/ip-pools', icon: 'network' },
  { label: 'Mapeo PON', to: '/network/mapeo-pon', icon: 'router', roles: ['admin', 'supervisor'] },
  { label: 'SmartOLT', to: '/configuracion/smartolt', icon: 'cpu' },
  { label: 'Parámetros de facturación', to: '/ajustes/facturacion-maestro', icon: 'invoice' },
  { label: 'General', to: '/ajustes', icon: 'cog' },
  { label: 'Base de datos', to: '/ajustes/backup', icon: 'database', roles: ['admin'] },
  { label: 'Logs', to: '/configuracion/logs', placeholder: true, icon: 'list' },
  { label: 'Sistema', to: '/ajustes/tokens-apis', icon: 'cpu', roles: ['admin'] },
]
