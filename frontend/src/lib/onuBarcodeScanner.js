import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode'

/** Zona de escaneo: rectángulo central (88% ancho × 28% alto). */
export const SCAN_FRAME = {
  widthRatio: 0.88,
  heightRatio: 0.28,
}

/** Lecturas consecutivas iguales requeridas antes de aceptar. */
const STABLE_READ_COUNT = 3
const STABLE_READ_MAX_GAP_MS = 900

export function sanitizeScanRaw(text) {
  return String(text ?? '').trim().toUpperCase().replace(/[\s\-:]/g, '')
}

/** GPON hex 16 → vendor (48575443F35191AB → HWTCF35191AB). */
export function gponHexToVendor(hex) {
  const value = sanitizeScanRaw(hex)
  if (!/^[0-9A-F]{16}$/.test(value)) {
    return null
  }
  let ascii = ''
  for (let i = 0; i < 8; i += 2) {
    const byte = parseInt(value.slice(i, i + 2), 16)
    if (Number.isNaN(byte) || byte < 32 || byte > 126) {
      return null
    }
    ascii += String.fromCharCode(byte)
  }
  return ascii + value.slice(8)
}

export function extractOnuSerial(raw) {
  const text = String(raw ?? '').trim()
  if (!text) {
    return ''
  }

  const direct = sanitizeScanRaw(text)
  if (isLikelyOnuSerial(direct)) {
    return primaryOnuSerial(direct)
  }

  const hexMatch = text.match(/([0-9A-F]{16})/i)
  if (hexMatch && isLikelyOnuSerial(hexMatch[1])) {
    return primaryOnuSerial(hexMatch[1])
  }

  const vendorMatch = text.match(/([A-Z]{4}[A-Z0-9]{8,12})/i)
  if (vendorMatch && isLikelyOnuSerial(vendorMatch[1])) {
    return primaryOnuSerial(vendorMatch[1])
  }

  return ''
}

export function primaryOnuSerial(value) {
  const sanitized = sanitizeScanRaw(value)
  const vendor = gponHexToVendor(sanitized)
  return vendor ?? sanitized
}

/** Filtra MAC, EAN, QR WiFi y otros códigos que no son SN de ONU. */
export function isLikelyOnuSerial(value) {
  const sn = sanitizeScanRaw(value)
  if (!sn || sn.length < 12) {
    return false
  }

  if (/^HTTP|WIFI|WPA|SSID|WLAN|PROD|USER|PASS|E216576/i.test(sn)) {
    return false
  }

  if (/^[0-9]{8,14}$/.test(sn)) {
    return false
  }

  if (/^[0-9A-F]{12}$/.test(sn)) {
    return false
  }

  if (/^[0-9A-F]{16}$/.test(sn)) {
    return true
  }

  if (/^[A-Z]{4}[A-Z0-9]{8,12}$/.test(sn)) {
    return true
  }

  return false
}

export function supportsNativeBarcodeDetector() {
  return typeof window !== 'undefined' && 'BarcodeDetector' in window
}

/**
 * Recorta el frame de video al rectángulo central de escaneo.
 * @param {HTMLVideoElement} video
 * @param {HTMLCanvasElement} canvas
 */
export function cropVideoToScanRegion(video, canvas) {
  const vw = video.videoWidth
  const vh = video.videoHeight
  if (!vw || !vh) {
    return null
  }

  const sw = Math.floor(vw * SCAN_FRAME.widthRatio)
  const sh = Math.floor(vh * SCAN_FRAME.heightRatio)
  const sx = Math.floor((vw - sw) / 2)
  const sy = Math.floor((vh - sh) / 2)

  canvas.width = sw
  canvas.height = sh
  const ctx = canvas.getContext('2d')
  if (!ctx) {
    return null
  }

  ctx.drawImage(video, sx, sy, sw, sh, 0, 0, sw, sh)
  return canvas
}

/**
 * Escáner optimizado para SN en etiqueta ONU (Code128).
 * Solo lee dentro del rectángulo central definido en SCAN_FRAME.
 */
export class OnuBarcodeScanner {
  /**
   * @param {string} containerId
   * @param {(value: string) => void} onSuccess
   */
  constructor(containerId, onSuccess) {
    this.containerId = containerId
    this.onSuccess = onSuccess
    this.mode = null
    this.html5 = null
    this.video = null
    this.stream = null
    this.detector = null
    this.cropCanvas = null
    this.rafId = null
    this.scanning = false
    this.lastDetectAt = 0
    this.handled = false
    this.stableCandidate = null
    this.stableCount = 0
    this.stableLastAt = 0
  }

  /**
   * @param {string} raw
   * @returns {boolean} true si se aceptó y disparó onSuccess
   */
  handleRawScan(raw) {
    if (this.handled) {
      return false
    }

    const serial = extractOnuSerial(raw)
    if (!serial) {
      this.resetStabilizer()
      return false
    }

    const now = performance.now()
    if (
      serial === this.stableCandidate
      && now - this.stableLastAt <= STABLE_READ_MAX_GAP_MS
    ) {
      this.stableCount += 1
    } else {
      this.stableCandidate = serial
      this.stableCount = 1
    }

    this.stableLastAt = now

    if (this.stableCount < STABLE_READ_COUNT) {
      return false
    }

    this.handled = true
    this.scanning = false
    this.onSuccess(serial)
    return true
  }

  resetStabilizer() {
    this.stableCandidate = null
    this.stableCount = 0
    this.stableLastAt = 0
  }

  async start() {
    await this.stop()

    const container = document.getElementById(this.containerId)
    if (!container) {
      throw new Error('Contenedor de escáner no encontrado.')
    }

    container.innerHTML = ''

    if (supportsNativeBarcodeDetector()) {
      try {
        await this.startNative(container)
        this.mode = 'native'
        return this.mode
      } catch {
        container.innerHTML = ''
      }
    }

    await this.startHtml5(container)
    this.mode = 'html5'
    return this.mode
  }

  /**
   * @param {HTMLElement} container
   */
  async startNative(container) {
    this.video = document.createElement('video')
    this.video.playsInline = true
    this.video.autoplay = true
    this.video.muted = true
    this.video.setAttribute('playsinline', 'true')
    this.video.className = 'onu-scanner-video'
    container.appendChild(this.video)

    this.cropCanvas = document.createElement('canvas')

    this.stream = await navigator.mediaDevices.getUserMedia({
      video: {
        facingMode: { ideal: 'environment' },
        width: { ideal: 1280 },
        height: { ideal: 720 },
      },
      audio: false,
    })

    this.video.srcObject = this.stream
    await this.video.play()

    let formats = ['code_128']
    if (typeof BarcodeDetector.getSupportedFormats === 'function') {
      const supported = await BarcodeDetector.getSupportedFormats()
      const preferred = ['code_128'].filter((f) => supported.includes(f))
      if (preferred.length) {
        formats = preferred
      }
    }

    this.detector = new BarcodeDetector({ formats })
    this.scanning = true
    this.handled = false
    this.resetStabilizer()
    this.scanLoopNative()
  }

  scanLoopNative() {
    if (!this.scanning || !this.video || !this.detector || !this.cropCanvas) {
      return
    }

    const tick = async () => {
      if (!this.scanning || !this.video || !this.detector || !this.cropCanvas) {
        return
      }

      const now = performance.now()
      if (now - this.lastDetectAt >= 60) {
        this.lastDetectAt = now
        try {
          const cropped = cropVideoToScanRegion(this.video, this.cropCanvas)
          if (cropped) {
            const codes = await this.detector.detect(cropped)
            if (codes?.length) {
              for (const code of codes) {
                if (code?.rawValue && this.handleRawScan(code.rawValue)) {
                  return
                }
              }
            }
          }
        } catch {
          // frame skip
        }
      }

      this.rafId = requestAnimationFrame(tick)
    }

    this.rafId = requestAnimationFrame(tick)
  }

  /**
   * @param {HTMLElement} container
   */
  async startHtml5(container) {
    this.html5 = new Html5Qrcode(this.containerId, {
      verbose: false,
      formatsToSupport: [Html5QrcodeSupportedFormats.CODE_128],
      experimentalFeatures: { useBarCodeDetectorIfSupported: true },
    })

    const cameraId = await this.resolveCameraId()
    const width = container.clientWidth || 320
    const height = container.clientHeight || 280
    const boxW = Math.floor(width * SCAN_FRAME.widthRatio)
    const boxH = Math.max(72, Math.floor(height * SCAN_FRAME.heightRatio))

    await this.html5.start(
      cameraId,
      {
        fps: 30,
        qrbox: { width: boxW, height: boxH },
        aspectRatio: 1.777778,
        disableFlip: true,
      },
      (text) => {
        this.handleRawScan(text)
      },
      () => {},
    )
  }

  async resolveCameraId() {
    try {
      const cameras = await Html5Qrcode.getCameras()
      if (!cameras?.length) {
        return { facingMode: 'environment' }
      }

      const back = cameras.find((cam) => /back|rear|trás|trasera|environment/i.test(cam.label ?? ''))
      if (back?.id) {
        return back.id
      }

      return cameras.length > 1 ? cameras[cameras.length - 1].id : cameras[0].id
    } catch {
      return { facingMode: 'environment' }
    }
  }

  async stop() {
    this.scanning = false
    this.handled = false
    this.resetStabilizer()

    if (this.rafId) {
      cancelAnimationFrame(this.rafId)
      this.rafId = null
    }

    if (this.stream) {
      this.stream.getTracks().forEach((track) => track.stop())
      this.stream = null
    }

    if (this.html5) {
      try {
        await this.html5.stop()
        await this.html5.clear()
      } catch {
        // ignore
      }
      this.html5 = null
    }

    const container = document.getElementById(this.containerId)
    if (container) {
      container.innerHTML = ''
    }

    this.video = null
    this.detector = null
    this.cropCanvas = null
    this.mode = null
  }
}
