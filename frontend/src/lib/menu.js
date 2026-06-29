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

/** @typedef {{ label: string, to?: string, placeholder?: boolean, roles?: string[], badge?: string, id?: string, children?: MenuLink[] }} MenuLink */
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
      { label: 'Servicios del cliente', to: '/clientes/servicios' },
      { label: 'Evidencias', to: '/clientes/evidencias' },
      { label: 'Contratos', to: '/clientes/contratos' },
      { label: 'Mapa de clientes', to: '/clientes/mapa' },
    ],
  },
  {
    id: 'instalaciones',
    label: 'Instalaciones',
    icon: 'wrench',
    roles: ['admin', 'supervisor', 'atencion_cliente'],
    children: [
      { label: 'Pendientes', to: '/instalaciones' },
      { label: 'Programadas', to: '/instalaciones/programadas' },
      { label: 'Asignadas', to: '/instalaciones/asignadas' },
      { label: 'En proceso', to: '/instalaciones/en-proceso' },
      { label: 'Finalizadas', to: '/instalaciones/finalizadas' },
      { label: 'Canceladas', to: '/instalaciones/canceladas' },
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
      { label: 'Leads / Interesados', to: '/ventas/leads', roles: ['admin', 'supervisor'] },
      { label: 'Todos los prospectos', to: '/ventas/mis-prospectos', roles: ['admin', 'supervisor'] },
      { id: 'prospectos_pendientes', label: 'Prospectos pendientes', to: '/ventas/validacion/pendientes' },
      { label: 'Observados', to: '/ventas/validacion/observados' },
      { label: 'Convertidos', to: '/ventas/validacion/convertidos' },
      { label: 'Vendedoras', to: '/ventas/vendedoras', placeholder: true },
      { label: 'Seguimiento', to: '/ventas/seguimiento', placeholder: true },
      { label: 'Comisiones', to: '/ventas/comisiones', placeholder: true },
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
    id: 'gestion_red',
    label: 'Gestión de Red',
    icon: 'router',
    roles: ['admin', 'supervisor'],
    children: [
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
    id: 'general',
    label: 'General',
    icon: 'cog',
    to: '/ajustes',
    roles: ['admin', 'supervisor'],
  },
]

export const TECNICO_MENU = [
  { id: 'inicio', label: 'Dashboard', icon: 'grid', to: '/tecnico/inicio' },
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
      { label: 'Leads / Interesados', to: '/ventas/leads' },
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

/**
 * @param {MenuLink} item
 */
function filterMenuItem(item, auth) {
  if (item.roles && !auth.hasRole(item.roles)) return null
  if (!item.children?.length) return item

  const children = item.children
    .map((child) => filterMenuItem(child, auth))
    .filter(Boolean)

  return children.length ? { ...item, children } : null
}

function filterMenuByRoles(sections, auth) {
  return sections
    .filter((s) => !s.roles || auth.hasRole(s.roles))
    .map((section) => {
      if (!section.children) return section
      const children = section.children
        .map((child) => filterMenuItem(child, auth))
        .filter(Boolean)
      return children.length ? { ...section, children } : null
    })
    .filter(Boolean)
}

/** @typedef {{ title: string, description: string, to: string, icon?: string, roles?: string[], placeholder?: boolean }} SettingsCatalogItem */
/** @typedef {{ id: string, label: string, items: SettingsCatalogItem[] }} SettingsCatalogSection */

/** Hub General: tarjetas agrupadas (pantalla /ajustes). */
export const GENERAL_HUB_SECTIONS = /** @type {SettingsCatalogSection[]} */ ([
  {
    id: 'red_isp',
    label: 'Red ISP',
    items: [
      {
        title: 'Routers y subredes',
        description: 'Routers MikroTik, subredes IP y hosts asignados.',
        to: '/configuracion/routers',
        icon: 'router',
        roles: ['admin', 'supervisor'],
      },
      {
        title: 'PPPoE',
        description: 'Sesiones y perfiles de acceso PPPoE.',
        to: '/mikrotik/pppoe',
        icon: 'network',
        placeholder: true,
        roles: ['admin'],
      },
      {
        title: 'Perfiles PPPoE',
        description: 'Planes de velocidad y perfiles de servicio.',
        to: '/configuracion/routers/catalogos/planes',
        icon: 'layers',
        roles: ['admin'],
      },
      {
        title: 'Corte MikroTik',
        description: 'Reglas de suspensión y corte automático.',
        to: '/configuracion/corte-mikrotik',
        icon: 'scissors',
        roles: ['admin'],
      },
      {
        title: 'SmartOLT config',
        description: 'Parámetros y credenciales de integración SmartOLT.',
        to: '/configuracion/smartolt',
        icon: 'smartolt',
      },
    ],
  },
  {
    id: 'sistema',
    label: 'Sistema',
    items: [
      {
        title: 'Usuarios / Staff',
        description: 'Personal, cuentas de acceso y administración de usuarios.',
        to: '/admin/usuarios',
        icon: 'users',
        roles: ['admin'],
      },
      {
        title: 'Facturación maestro',
        description: 'Ciclos, reglas y parámetros de facturación.',
        to: '/ajustes/facturacion-maestro',
        icon: 'billing',
      },
      {
        title: 'Plantillas',
        description: 'Mensajes automáticos para tickets, instalaciones y facturación.',
        to: '/ajustes/plantillas-whatsapp',
        icon: 'whatsapp',
      },
      {
        title: 'APIs y Conexiones',
        description: 'Credenciales, tokens y conexiones con servicios externos.',
        to: '/ajustes/tokens-apis',
        icon: 'key',
        roles: ['admin'],
      },
      {
        title: 'Backup',
        description: 'Respaldo, descarga y administración de copias de base de datos.',
        to: '/ajustes/backup',
        icon: 'database',
        roles: ['admin'],
      },
      {
        title: 'Branding',
        description: 'Logo, portada del sidebar y apariencia visual.',
        to: '/ajustes/personalizacion',
        icon: 'appearance',
        roles: ['admin'],
      },
      {
        title: 'Zonas',
        description: 'Zonas de cobertura y sectores del ISP.',
        to: '/configuracion/zonas',
        icon: 'map',
      },
      {
        title: 'Metas de ventas',
        description: 'Objetivos comerciales y evaluación de vendedoras.',
        to: '/ajustes/metas-ventas',
        icon: 'target',
      },
    ],
  },
])

/**
 * @param {SettingsCatalogSection[]} sections
 * @param {{ hasRole: (r: string|string[]) => boolean }} auth
 */
export function filterGeneralHub(sections, auth) {
  return sections
    .map((section) => ({
      ...section,
      items: section.items.filter((item) => !item.roles || auth.hasRole(item.roles)),
    }))
    .filter((section) => section.items.length > 0)
}

/** Alias histórico del catálogo agrupado (compatibilidad con vistas legacy). */
export const SETTINGS_CATALOG_SECTIONS = GENERAL_HUB_SECTIONS

export function filterSettingsCatalog(sections, auth) {
  return filterGeneralHub(sections, auth)
}
