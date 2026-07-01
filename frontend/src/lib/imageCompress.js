/** Alineado con ClientEvidenceImageService (1280px, calidad ~72–78). */
export const FIELD_EVIDENCE_MAX_DIM = 1280
export const FIELD_EVIDENCE_QUALITY = 0.78
const SKIP_UNDER_BYTES = 320 * 1024

function loadImageElement(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      URL.revokeObjectURL(url)
      resolve(img)
    }
    img.onerror = () => {
      URL.revokeObjectURL(url)
      reject(new Error('No se pudo leer la imagen.'))
    }
    img.src = url
  })
}

function scaledDimensions(width, height, maxDim) {
  const ratio = Math.min(maxDim / width, maxDim / height, 1)
  return {
    width: Math.max(1, Math.round(width * ratio)),
    height: Math.max(1, Math.round(height * ratio)),
  }
}

function canvasToBlob(canvas, mimeType, quality) {
  return new Promise((resolve, reject) => {
    canvas.toBlob(
      (blob) => {
        if (!blob) {
          reject(new Error('No se pudo comprimir la imagen.'))
          return
        }
        resolve(blob)
      },
      mimeType,
      quality,
    )
  })
}

function buildCompressedName(originalName, mimeType) {
  const base = String(originalName ?? 'foto')
    .replace(/\.[^.]+$/, '')
    .replace(/[^\w.-]+/g, '_')
    .slice(0, 48) || 'foto'
  const ext = mimeType === 'image/webp' ? 'webp' : 'jpg'
  return `${base}.${ext}`
}

/**
 * Comprime fotos de campo antes de subir (menos datos móviles, upload más rápido).
 * El servidor vuelve a optimizar a WebP; aquí solo reducimos peso de red.
 */
export async function compressFieldEvidenceImage(file, {
  maxDimension = FIELD_EVIDENCE_MAX_DIM,
  quality = FIELD_EVIDENCE_QUALITY,
} = {}) {
  if (!file?.type?.startsWith('image/')) {
    return file
  }

  const mimeType = typeof createImageBitmap !== 'undefined' ? 'image/webp' : 'image/jpeg'
  const outputQuality = mimeType === 'image/webp' ? Math.min(quality, 0.82) : quality

  let sourceWidth = 0
  let sourceHeight = 0
  let drawSource = null

  if (typeof createImageBitmap === 'function') {
    try {
      const bitmap = await createImageBitmap(file)
      sourceWidth = bitmap.width
      sourceHeight = bitmap.height
      drawSource = { kind: 'bitmap', value: bitmap }
    } catch {
      // fallback abajo
    }
  }

  if (!drawSource) {
    const img = await loadImageElement(file)
    sourceWidth = img.naturalWidth || img.width
    sourceHeight = img.naturalHeight || img.height
    drawSource = { kind: 'image', value: img }
  }

  const { width, height } = scaledDimensions(sourceWidth, sourceHeight, maxDimension)
  const alreadySmall = file.size <= SKIP_UNDER_BYTES
    && width === sourceWidth
    && height === sourceHeight

  if (alreadySmall) {
    if (drawSource.kind === 'bitmap') {
      drawSource.value.close?.()
    }
    return file
  }

  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const ctx = canvas.getContext('2d', { alpha: false })
  if (!ctx) {
    if (drawSource.kind === 'bitmap') {
      drawSource.value.close?.()
    }
    return file
  }

  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, width, height)

  if (drawSource.kind === 'bitmap') {
    ctx.drawImage(drawSource.value, 0, 0, width, height)
    drawSource.value.close?.()
  } else {
    ctx.drawImage(drawSource.value, 0, 0, width, height)
  }

  const blob = await canvasToBlob(canvas, mimeType, outputQuality)
  if (blob.size >= file.size * 0.95 && file.size <= SKIP_UNDER_BYTES) {
    return file
  }

  return new File([blob], buildCompressedName(file.name, mimeType), {
    type: mimeType,
    lastModified: Date.now(),
  })
}
