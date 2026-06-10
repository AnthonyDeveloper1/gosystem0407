/** Iconos 15×15 estilo Lucide para encabezados de SectionCard (sin dependencia extra). */

export const SECTION_ICON_NAMES = [
  'user',
  'bell',
  'layout-dashboard',
  'settings',
  'sliders',
  'network',
  'plug',
  'receipt',
  'file-text',
  'map-pin',
  'wrench',
  'clipboard',
  'info',
]

export const SECTION_TITLE_ICONS = {
  'Datos del cliente': 'user',
  'Datos personales': 'user',
  'Resumen / Notificaciones': 'bell',
  'Configuración comercial y técnica': 'settings',
  'Servicio de Internet': 'network',
  'Equipos asignados': 'wrench',
  'Conexión PPPoE': 'network',
  'Credenciales PPPoE (preparadas)': 'plug',
  'Facturación e instalación': 'receipt',
  'Notificaciones': 'bell',
  'Canales de notificación': 'bell',
  'Plan y tecnología': 'sliders',
  'Contacto y ubicación': 'map-pin',
  'IP y observaciones': 'network',
  'Acciones del servicio': 'wrench',
  'Atender instalación': 'clipboard',
  'Planta externa': 'map-pin',
  'Red PPPoE': 'network',
  'Asignación de equipos': 'wrench',
  'Cierre técnico': 'clipboard',
  'Configuración de correo': 'settings',
  'Ejecutar backup ahora': 'receipt',
  'Historial de backups': 'file-text',
  'Configuración general': 'settings',
  'Próximamente': 'info',
  'Datos del plan': 'file-text',
  'Datos del pool': 'network',
  'Configuración de corte': 'settings',
  'Script generado': 'file-text',
  'Instrucciones': 'info',
  'Probar con IP': 'network',
  'Resumen · Finalizar registro': 'clipboard',
}

const PATHS = {
  user:
    'M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2 M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
  bell: 'M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9 M13.73 21a2 2 0 0 1-3.46 0',
  'layout-dashboard': 'M3 3h7v9H3z M14 3h7v5h-7z M14 12h7v9h-7z M3 16h7v5H3z',
  settings:
    'M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
  sliders: 'M4 21v-7 M4 10V3 M12 21v-9 M12 8V3 M20 21v-5 M20 12V3 M2 14h4 M10 8h4 M18 16h4',
  network:
    'M12 22v-5 M9 8V2 M15 8V2 M6 12H2a10 10 0 0 0 20 0h-4 M6 12a6 6 0 0 1 12 0',
  plug: 'M12 22v-5 M9 8V2 M15 8V2 M6 12H2a10 10 0 0 0 20 0h-4',
  receipt:
    'M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z M8 7h8 M8 11h8 M8 15h4',
  'file-text':
    'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z M14 2v6h6 M16 13H8 M16 17H8 M10 9H8',
  'map-pin': 'M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z M12 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
  wrench:
    'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
  clipboard:
    'M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2 M9 2h6a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1z',
  info: 'M12 16v-4 M12 8h.01 M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0z',
}

export function resolveSectionIcon(title, explicitIcon) {
  if (explicitIcon && PATHS[explicitIcon]) return explicitIcon
  if (title && SECTION_TITLE_ICONS[title]) return SECTION_TITLE_ICONS[title]
  return null
}

export function sectionIconPath(name) {
  return PATHS[name] ?? PATHS.info
}
