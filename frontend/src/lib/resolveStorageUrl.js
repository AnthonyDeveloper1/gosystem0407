/**
 * Convierte URLs del backend (localhost:8000/storage/...) a rutas relativas
 * para que funcionen desde el celular vía proxy Vite (192.168.x.x:3001).
 */
export function resolveStorageUrl(url) {
  if (!url || typeof url !== 'string') return null

  const trimmed = url.trim()
  if (!trimmed) return null
  if (trimmed.startsWith('/')) return trimmed

  try {
    const parsed = new URL(trimmed)
    if (parsed.pathname.startsWith('/storage/')) {
      return `${parsed.pathname}${parsed.search}`
    }
  } catch {
    return trimmed
  }

  return trimmed
}
