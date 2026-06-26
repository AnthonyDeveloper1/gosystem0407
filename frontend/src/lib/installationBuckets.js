export const INSTALLATION_BUCKETS = {
  solicitudes: {
    title: 'Pendientes de instalación',
    subtitle: 'Instalaciones por asignar y solicitudes de técnicos por aprobar.',
  },
  programadas: {
    title: 'Instalaciones programadas',
    subtitle: 'Solicitudes con fecha y turno definidos.',
  },
  asignadas: {
    title: 'Instalaciones asignadas',
    subtitle: 'Pendientes con técnico asignado.',
  },
  'en-proceso': {
    title: 'Instalaciones en proceso',
    subtitle: 'En camino, en sitio u observadas.',
  },
  finalizadas: {
    title: 'Instalaciones finalizadas',
    subtitle: 'Completadas, finalizadas en campo o activadas.',
  },
  canceladas: {
    title: 'Instalaciones canceladas',
    subtitle: 'Solicitudes rechazadas o canceladas.',
  },
}

const INSTALLATION_ESTADO_LABELS = {
  pendiente: 'Pendiente',
  en_camino: 'En camino',
  en_proceso: 'En proceso',
  observado: 'Observado',
  finalizado: 'Finalizado',
  completado: 'Completada',
}

export function resolveInstallationBucket(route) {
  if (route.meta?.installationBucket) {
    return route.meta.installationBucket
  }
  const fromQuery = route.query?.bucket
  if (fromQuery && INSTALLATION_BUCKETS[fromQuery]) {
    return fromQuery
  }
  return 'solicitudes'
}

export function displayInstallationEstado(row) {
  if (row.estado === 'rechazada') return 'Rechazada'
  if (row.estado === 'cancelada') return 'Cancelada'

  const inst = row.installation
  if (inst?.estado && INSTALLATION_ESTADO_LABELS[inst.estado]) {
    return INSTALLATION_ESTADO_LABELS[inst.estado]
  }
  if (inst?.estado_label) return inst.estado_label

  if (row.estado === 'instalada' || row.estado === 'activo') return 'Instalada'
  if (row.estado === 'programada') return 'Programada'
  if ((inst?.fecha_programada || inst?.fecha) && row.estado === 'pendiente_instalacion') return 'Programada'

  return 'Pendiente'
}

export function matchesInstallationBucket(row, bucket) {
  const label = displayInstallationEstado(row)
  const inst = row.installation

  switch (bucket) {
    case 'solicitudes':
      return label === 'Pendiente' || label === 'Programada'
    case 'programadas':
      return label === 'Programada'
    case 'asignadas':
      return Boolean(inst?.tecnico?.id ?? inst?.tecnico_id) && inst?.estado === 'pendiente'
    case 'en-proceso':
      return ['En camino', 'En proceso', 'Observado'].includes(label)
    case 'finalizadas':
      return ['Finalizado', 'Completada', 'Instalada'].includes(label)
    case 'canceladas':
      return ['Rechazada', 'Cancelada'].includes(label)
    default:
      return true
  }
}
