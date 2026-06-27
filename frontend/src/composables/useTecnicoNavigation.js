import tecnicoInstalacion from '@/services/tecnicoInstalacion'

/**
 * Navega a la fase correcta del flujo móvil según el backend.
 */
export async function navigateToInstalacionFase(clientId, router) {
  const id = String(clientId ?? '').trim()
  if (!id) return

  try {
    const { data: res } = await tecnicoInstalacion.fase(id)
    const path = res?.data?.path ?? `/tecnico/instalaciones/${id}/evidencias`
    await router.push(path)
  } catch {
    await router.push(`/tecnico/instalaciones/${id}/evidencias`)
  }
}

export function instalacionesListPath(tab = null) {
  if (!tab || tab === 'todas') return '/tecnico/instalaciones'
  return { path: '/tecnico/instalaciones', query: { tab } }
}
