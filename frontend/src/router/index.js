import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { useBrandingStore } from '@/store/branding'
import { buildPlaceholderRoutes } from '@/router/placeholderRoutes'

const ROLES = {
  office: ['admin', 'supervisor', 'atencion_cliente'],
  tecnico: ['tecnico'],
  ventasSeller: ['vendedora', 'admin', 'supervisor'],
  ventasRead: ['vendedora', 'admin', 'supervisor', 'atencion_cliente'],
  ventasValidate: ['admin', 'supervisor', 'atencion_cliente'],
}

const routes = [
  {
    path: '/login',
    name: 'Login',
    component: () => import('@/views/Login.vue'),
    meta: { requiresGuest: true },
  },
  {
    path: '/',
    component: () => import('@/layouts/MainLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      { path: '', redirect: () => useAuthStore().homePath },
      {
        path: 'dashboard',
        name: 'Dashboard',
        component: () => import('@/views/Dashboard.vue'),
        meta: { roles: ROLES.office, title: 'Dashboard' },
      },
      {
        path: 'clientes',
        redirect: '/instalaciones',
      },
      {
        path: 'instalaciones',
        name: 'InstalacionesList',
        component: () => import('@/views/instalaciones/InstalacionesList.vue'),
        meta: { roles: ROLES.office, installationBucket: 'solicitudes', title: 'Solicitudes de instalación' },
      },
      {
        path: 'instalaciones/programadas',
        name: 'InstalacionesProgramadas',
        component: () => import('@/views/instalaciones/InstalacionesList.vue'),
        meta: { roles: ROLES.office, installationBucket: 'programadas', title: 'Instalaciones programadas' },
      },
      {
        path: 'instalaciones/asignadas',
        name: 'InstalacionesAsignadas',
        component: () => import('@/views/instalaciones/InstalacionesList.vue'),
        meta: { roles: ROLES.office, installationBucket: 'asignadas', title: 'Instalaciones asignadas' },
      },
      {
        path: 'instalaciones/en-proceso',
        name: 'InstalacionesEnProceso',
        component: () => import('@/views/instalaciones/InstalacionesList.vue'),
        meta: { roles: ROLES.office, installationBucket: 'en-proceso', title: 'Instalaciones en proceso' },
      },
      {
        path: 'instalaciones/finalizadas',
        name: 'InstalacionesFinalizadas',
        component: () => import('@/views/instalaciones/InstalacionesList.vue'),
        meta: { roles: ROLES.office, installationBucket: 'finalizadas', title: 'Instalaciones finalizadas' },
      },
      {
        path: 'instalaciones/canceladas',
        name: 'InstalacionesCanceladas',
        component: () => import('@/views/instalaciones/InstalacionesList.vue'),
        meta: { roles: ROLES.office, installationBucket: 'canceladas', title: 'Instalaciones canceladas' },
      },
      {
        path: 'instalaciones/:id/atender',
        name: 'InstalacionAtender',
        component: () => import('@/views/instalaciones/InstalacionAtender.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'clientes/registrar',
        name: 'ClienteRegistrar',
        component: () => import('@/views/clientes/ClienteWizard.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'clientes/activos',
        name: 'ClientesActivos',
        component: () => import('@/views/clientes/ClientesActivosList.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'clientes/activos/:id/mapa',
        name: 'ClienteActivoMapa',
        component: () => import('@/views/clientes/ClienteActivoMapa.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'clientes/activos/:id',
        name: 'ClienteActivoDetalle',
        component: () => import('@/views/clientes/ClienteActivoDetalle.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'clientes/mapa',
        name: 'ClientesMapa',
        component: () => import('@/views/clientes/ClientesMapa.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'clientes/servicios',
        name: 'ClientesServicios',
        component: () => import('@/views/clientes/ClientesServiciosList.vue'),
        meta: { roles: ROLES.office, title: 'Servicios del cliente' },
      },
      {
        path: 'clientes/evidencias',
        name: 'ClientesEvidencias',
        component: () => import('@/views/clientes/ClientesEvidenciasList.vue'),
        meta: { roles: ROLES.office, title: 'Evidencias de clientes' },
      },
      {
        path: 'clientes/contratos',
        name: 'ClientesContratos',
        component: () => import('@/views/clientes/ClientesContratosList.vue'),
        meta: { roles: ROLES.office, title: 'Contratos' },
      },
      {
        path: 'atencion/tickets',
        name: 'AtencionTickets',
        component: () => import('@/views/atencion/AtencionTickets.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'atencion/tickets/:id',
        name: 'TicketDetalle',
        component: () => import('@/views/atencion/TicketDetalle.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'soporte/nuevo-ticket',
        name: 'TicketNuevo',
        component: () => import('@/views/atencion/TicketForm.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'soporte/asignados',
        redirect: { path: '/atencion/tickets', query: { estado: 'en_proceso' } },
      },
      {
        path: 'soporte/en-proceso',
        redirect: { path: '/atencion/tickets', query: { estado: 'en_proceso' } },
      },
      {
        path: 'soporte/cerrados',
        redirect: { path: '/atencion/tickets', query: { estado: 'cerrado' } },
      },
      {
        path: 'facturacion',
        redirect: '/facturacion/facturas',
      },
      {
        path: 'facturacion/configuracion',
        redirect: '/ajustes/facturacion-maestro',
      },
      {
        path: 'facturacion/ciclos',
        redirect: '/ajustes/facturacion-maestro',
      },
      {
        path: 'ajustes',
        name: 'Ajustes',
        component: () => import('@/views/ajustes/AjustesHub.vue'),
        meta: { roles: ['admin', 'supervisor'] },
      },
      {
        path: 'ajustes/facturacion-maestro',
        name: 'FacturacionMaestro',
        component: () => import('@/views/facturacion/FacturacionCiclos.vue'),
        meta: { roles: ['admin', 'supervisor'] },
      },
      {
        path: 'ajustes/backup',
        name: 'AjustesBackup',
        component: () => import('@/views/admin/Backup.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'ajustes/tokens-apis',
        name: 'AjustesTokensApis',
        component: () => import('@/views/admin/TokensApis.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'ajustes/empresa',
        name: 'AjustesEmpresa',
        component: () => import('@/views/ajustes/CompanyProfileSettings.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'ajustes/personalizacion',
        redirect: (to) => ({ path: '/ajustes/empresa', query: { ...to.query, tab: 'apariencia' } }),
      },
      {
        path: 'ajustes/metas-ventas',
        name: 'AjustesMetasVentas',
        component: () => import('@/views/ajustes/SalesGoalsSettings.vue'),
        meta: { roles: ['admin', 'supervisor'] },
      },
      {
        path: 'ajustes/plantillas-whatsapp',
        name: 'AjustesPlantillasWhatsapp',
        component: () => import('@/views/ajustes/WhatsAppTemplates.vue'),
        meta: { roles: ['admin', 'supervisor'] },
      },
      {
        path: 'facturacion/facturas',
        name: 'FacturasInternas',
        component: () => import('@/views/facturacion/FacturasInternasList.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'facturacion/facturas/:id',
        name: 'FacturaDetalle',
        component: () => import('@/views/facturacion/FacturaDetalle.vue'),
        meta: { roles: ROLES.office },
      },
      {
        path: 'ventas',
        redirect: '/ventas/inicio',
      },
      {
        path: 'tecnico',
        redirect: '/tecnico/inicio',
      },
      {
        path: 'tecnico/inicio',
        name: 'TecnicoDashboard',
        component: () => import('@/views/tecnico/TecnicoDashboard.vue'),
        meta: { roles: ROLES.tecnico },
      },
      {
        path: 'tecnico/solicitar-altas',
        name: 'TecnicoSolicitarAltas',
        component: () => import('@/views/tecnico/TecnicoSolicitarAltas.vue'),
        meta: { roles: ROLES.tecnico, title: 'Solicitar Altas' },
      },
      {
        path: 'tecnico/instalaciones',
        name: 'TecnicoInstalaciones',
        component: () => import('@/views/instalaciones/InstalacionesList.vue'),
        meta: { roles: ROLES.tecnico, tecnicoMode: true, title: 'Mis instalaciones' },
      },
      {
        path: 'tecnico/instalaciones/:id/evidencias',
        name: 'TecnicoInstalacionEvidencias',
        component: () => import('@/views/tecnico/TecnicoInstalacionEvidencias.vue'),
        meta: { roles: ROLES.tecnico, tecnicoMode: true, title: 'Evidencias de campo' },
      },
      {
        path: 'tecnico/instalaciones/:id/atender',
        name: 'TecnicoInstalacionAtender',
        component: () => import('@/views/tecnico/TecnicoInstalar.vue'),
        meta: { roles: ROLES.tecnico, tecnicoMode: true, title: 'Escanear ONU', requiresFieldEvidence: true },
      },
      {
        path: 'tecnico/instalaciones/:id/instalar',
        name: 'TecnicoInstalacionInstalar',
        component: () => import('@/views/tecnico/TecnicoInstalacionInstalar.vue'),
        meta: { roles: ROLES.tecnico, tecnicoMode: true, title: 'Terminar instalación' },
      },
      {
        path: 'tecnico/instalaciones/:id',
        redirect: (to) => `/tecnico/instalaciones/${to.params.id}/evidencias`,
      },
      {
        path: 'tecnico/perfil',
        name: 'TecnicoPerfil',
        component: () => import('@/views/tecnico/TecnicoPerfil.vue'),
        meta: { roles: ROLES.tecnico, title: 'Mi perfil' },
      },
      {
        path: 'tecnico/tickets',
        name: 'TecnicoTickets',
        component: () => import('@/views/tecnico/TecnicoTickets.vue'),
        meta: { roles: ROLES.tecnico, title: 'Tickets' },
      },
      {
        path: 'tecnico/tickets/:id',
        name: 'TecnicoTicketDetalle',
        component: () => import('@/views/tecnico/TecnicoTicketDetalle.vue'),
        meta: { roles: ROLES.tecnico, title: 'Detalle ticket' },
      },
      {
        path: 'ventas/inicio',
        name: 'VentasInicio',
        component: () => import('@/views/ventas/VentasInicio.vue'),
        meta: { roles: ROLES.ventasRead },
      },
      {
        path: 'ventas/registrar',
        name: 'VentasRegistrar',
        component: () => import('@/views/ventas/VentasRegistrarProspecto.vue'),
        meta: { roles: ROLES.ventasSeller },
      },
      {
        path: 'ventas/leads',
        name: 'VentasLeads',
        component: () => import('@/views/ventas/VentasLeadsList.vue'),
        meta: { roles: ROLES.ventasSeller, title: 'Leads / Interesados' },
      },
      {
        path: 'ventas/leads/nuevo',
        name: 'VentasLeadNuevo',
        component: () => import('@/views/ventas/VentasLeadForm.vue'),
        meta: { roles: ROLES.ventasSeller, title: 'Nuevo lead' },
      },
      {
        path: 'ventas/leads/:id/editar',
        name: 'VentasLeadEditar',
        component: () => import('@/views/ventas/VentasLeadForm.vue'),
        meta: { roles: ROLES.ventasSeller, title: 'Editar lead' },
      },
      {
        path: 'ventas/mis-prospectos',
        name: 'VentasMisProspectos',
        component: () => import('@/views/ventas/VentasProspectosList.vue'),
        meta: { roles: ROLES.ventasSeller, listMode: 'all' },
      },
      {
        path: 'ventas/en-riesgo',
        name: 'VentasEnRiesgo',
        component: () => import('@/views/ventas/VentasEnRiesgo.vue'),
        meta: { roles: ['vendedora'], title: 'En riesgo' },
      },
      {
        path: 'ventas/observados',
        redirect: '/ventas/mis-prospectos',
      },
      {
        path: 'ventas/rechazados',
        redirect: '/ventas/mis-prospectos',
      },
      {
        path: 'ventas/aprobados',
        redirect: '/ventas/mis-prospectos',
      },
      {
        path: 'ventas/finalizados',
        redirect: '/ventas/mis-prospectos',
      },
      {
        path: 'ventas/validacion/pendientes',
        name: 'VentasValidacionPendientes',
        component: () => import('@/views/ventas/VentasProspectosList.vue'),
        meta: { roles: ROLES.ventasValidate, listMode: 'pendientes', officeList: true },
      },
      {
        path: 'ventas/validacion/observados',
        name: 'VentasValidacionObservados',
        component: () => import('@/views/ventas/VentasProspectosList.vue'),
        meta: { roles: ROLES.ventasValidate, listMode: 'observados', officeList: true },
      },
      {
        path: 'ventas/validacion/aprobados',
        redirect: '/ventas/validacion/pendientes',
      },
      {
        path: 'ventas/validacion/rechazados',
        redirect: '/ventas/validacion/observados',
      },
      {
        path: 'ventas/validacion/convertidos',
        name: 'VentasValidacionConvertidos',
        component: () => import('@/views/ventas/VentasProspectosList.vue'),
        meta: { roles: ROLES.ventasValidate, listMode: 'convertidos', officeList: true },
      },
      {
        path: 'admin/usuarios',
        name: 'AdminUsuarios',
        component: () => import('@/views/admin/AdminPanel.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion',
        redirect: '/configuracion/catalogo',
      },
      {
        path: 'configuracion/catalogo',
        name: 'ConfigCatalog',
        component: () => import('@/views/config/ConfigCatalog.vue'),
        meta: { roles: ['admin', 'supervisor'], title: 'Configuración' },
      },
      {
        path: 'configuracion/zonas',
        name: 'ConfigZonas',
        component: () => import('@/views/config/ZonasList.vue'),
        meta: { roles: ['admin', 'supervisor', 'atencion_cliente'], title: 'Zonas' },
      },
      {
        path: 'configuracion/smartolt',
        name: 'ConfigSmartolt',
        component: () => import('@/views/config/SmartoltSettings.vue'),
        meta: { roles: ['admin', 'supervisor'], title: 'SmartOLT' },
      },
      {
        path: 'network/smartolt',
        name: 'NetworkSmartolt',
        component: () => import('@/views/network/SmartoltPanel.vue'),
        meta: { roles: ['admin', 'supervisor'], title: 'SmartOLT' },
      },
      {
        path: 'network/mapeo-pon',
        name: 'MapeoPonList',
        component: () => import('@/views/network/MapeoPonList.vue'),
        meta: { roles: ['admin', 'supervisor'], title: 'Mapeo PON' },
      },
      {
        path: 'network/mapeo-pon/nuevo',
        name: 'MapeoPonNuevo',
        component: () => import('@/views/network/MapeoPonForm.vue'),
        meta: { roles: ['admin', 'supervisor'], title: 'Nuevo mapeo PON' },
      },
      {
        path: 'network/mapeo-pon/:id/editar',
        name: 'MapeoPonEditar',
        component: () => import('@/views/network/MapeoPonForm.vue'),
        meta: { roles: ['admin', 'supervisor'], title: 'Editar mapeo PON' },
      },
      {
        path: 'configuracion/tokens',
        redirect: '/ajustes/tokens-apis',
      },
      {
        path: 'configuracion/routers',
        name: 'ConfigRouters',
        component: () => import('@/views/admin/RoutersMikrotik.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion/corte-mikrotik',
        name: 'CorteMikrotik',
        component: () => import('@/views/admin/CorteMikrotik.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion/routers/catalogos/ip-pools',
        name: 'IpPoolsList',
        component: () => import('@/views/admin/catalogos/IpPoolsList.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion/routers/catalogos/ip-pools/nuevo',
        name: 'IpPoolNuevo',
        component: () => import('@/views/admin/catalogos/IpPoolForm.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion/routers/catalogos/ip-pools/:id/editar',
        name: 'IpPoolEdit',
        component: () => import('@/views/admin/catalogos/IpPoolForm.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion/routers/catalogos/ip-pools/:id/ips',
        name: 'IpPoolAddresses',
        component: () => import('@/views/admin/catalogos/IpPoolAddresses.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion/routers/catalogos/planes',
        name: 'PppoePlansList',
        component: () => import('@/views/admin/catalogos/PppoePlansList.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion/routers/catalogos/planes/nuevo',
        name: 'PppoePlanNuevo',
        component: () => import('@/views/admin/catalogos/PppoePlanForm.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'configuracion/routers/catalogos/planes/:id/editar',
        name: 'PppoePlanEdit',
        component: () => import('@/views/admin/catalogos/PppoePlanForm.vue'),
        meta: { roles: ['admin'] },
      },
      {
        path: 'backup',
        redirect: '/ajustes/backup',
      },
      ...buildPlaceholderRoutes(),
    ],
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach(async (to, _from, next) => {
  const auth = useAuthStore()
  const brandingStore = useBrandingStore()
  auth.syncFromStorage()

  if (!brandingStore.loaded) {
    await brandingStore.loadBranding()
  }

  if (to.meta.requiresGuest) {
    if (auth.token) {
      const me = await auth.fetchUser({ soft: true })
      if (me) {
        return next(auth.homePath)
      }
      auth.clearSession()
    }
  } else if (auth.token && !auth.user) {
    await auth.fetchUser({ soft: true })
  }

  if (to.path.startsWith('/tecnico/instalaciones/')) {
    void import('@/views/tecnico/TecnicoInstalacionEvidencias.vue')
    void import('@/views/tecnico/TecnicoInstalar.vue')
    void import('@/views/tecnico/TecnicoInstalacionInstalar.vue')
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    auth.clearSession()
    return next('/login')
  }

  if (to.meta.requiresGuest && auth.isAuthenticated) {
    return next(auth.homePath)
  }

  if (auth.isVendedora) {
    const isVentasRoute = to.path === '/ventas' || to.path.startsWith('/ventas/')
    if (!isVentasRoute) {
      return next('/ventas/inicio')
    }
  }

  if (auth.isTecnico) {
    const isTecnicoRoute = to.path === '/tecnico' || to.path.startsWith('/tecnico/')
    if (!isTecnicoRoute) {
      return next('/tecnico/inicio')
    }
  }

  if (auth.isAtencionCliente) {
    const blockedPrefixes = ['/admin', '/configuracion', '/ajustes']
    if (blockedPrefixes.some((p) => to.path === p || to.path.startsWith(p + '/'))) {
      return next(auth.homePath)
    }
  }

  if (to.meta.roles && !auth.hasRole(to.meta.roles)) {
    return next(auth.homePath)
  }

  next()
})

export default router
