import { BrowserMultiFormatOneDReader } from '@zxing/browser'
import { BarcodeFormat, DecodeHintType } from '@zxing/library'

/** Zona de escaneo: franja horizontal central (código debajo de MAC). */
export const SCAN_FRAME = {
  widthRatio: 0.92,
  heightRatio: 0.24,
}

/** Una lectura válida basta: el SN ONU tiene formato estricto (Code128). */
const STABLE_READ_COUNT = 1
const STABLE_READ_MAX_GAP_MS = 450

/** Intervalo mínimo entre intentos nativos (~30 fps). */
const NATIVE_SCAN_INTERVAL_MS = 32

const ZXING_HINTS = new Map([
  [DecodeHintType.POSSIBLE_FORMATS, [BarcodeFormat.CODE_128]],
  [DecodeHintType.TRY_HARDER, false],
  [DecodeHintType.ASSUME_CODE_39_CHECK_DIGIT, false],
])

const ZXING_OPTIONS = {
  delayBetweenScanAttempts: 40,
  delayBetweenScanSuccess: 250,
  tryPlayVideoTimeout: 4000,
}

export function sanitizeScanRaw(text) {
  let value = String(text ?? '').trim().toUpperCase()
  value = value.replace(/^(?:SN|SERIAL|ESN)[=:\s#-]*/i, '')
  return value.replace(/[\s\-:]/g, '')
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

  const snLabel = text.match(/(?:SN|SERIAL|ESN)[=:\s#-]+([A-Z0-9\-]{8,24})/i)
  if (snLabel) {
    const fromLabel = primaryOnuSerial(snLabel[1])
    if (isLikelyOnuSerial(fromLabel)) {
      return fromLabel
    }
  }

  const zteMatch = text.match(/\b(ZTEG[\-]?[A-F0-9]{8})\b/i)
  if (zteMatch) {
    const zte = primaryOnuSerial(zteMatch[1])
    if (isLikelyOnuSerial(zte)) {
      return zte
    }
  }

  const hexMatch = text.match(/([0-9A-F]{16})/i)
  if (hexMatch && isLikelyOnuSerial(hexMatch[1])) {
    return primaryOnuSerial(hexMatch[1])
  }

  const vendorMatches = [...text.matchAll(/([A-Z]{4}[A-Z0-9]{8,12})/gi)]
  let bestVendor = ''
  for (const match of vendorMatches) {
    const candidate = primaryOnuSerial(match[1])
    if (!isLikelyOnuSerial(candidate)) {
      continue
    }
    if (candidate.length > bestVendor.length) {
      bestVendor = candidate
    }
  }
  if (bestVendor) {
    return bestVendor
  }

  return ''
}

export function primaryOnuSerial(value) {
  const sanitized = sanitizeScanRaw(value)
  const vendor = gponHexToVendor(sanitized)
  return vendor ?? sanitized
}

export function resolveOnuSerialInput(raw) {
  const extracted = extractOnuSerial(raw)
  if (extracted) {
    return extracted
  }

  const sanitized = sanitizeScanRaw(raw)
  if (isLikelyOnuSerial(sanitized)) {
    return primaryOnuSerial(sanitized)
  }

  return ''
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
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) {
    return null
  }

  ctx.drawImage(video, sx, sy, sw, sh, 0, 0, sw, sh)
  return canvas
}

export function cropCanvasToScanRegion(sourceCanvas, targetCanvas = null) {
  const canvas = targetCanvas ?? document.createElement('canvas')
  const sw = Math.floor(sourceCanvas.width * SCAN_FRAME.widthRatio)
  const sh = Math.floor(sourceCanvas.height * SCAN_FRAME.heightRatio)
  const sx = Math.floor((sourceCanvas.width - sw) / 2)
  const sy = Math.floor((sourceCanvas.height - sh) / 2)

  canvas.width = sw
  canvas.height = sh
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) {
    return null
  }

  ctx.drawImage(sourceCanvas, sx, sy, sw, sh, 0, 0, sw, sh)
  return canvas
}

export function captureVideoFrame(video) {
  if (!video?.videoWidth || !video?.videoHeight) {
    return null
  }

  const canvas = document.createElement('canvas')
  canvas.width = video.videoWidth
  canvas.height = video.videoHeight
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) {
    return null
  }

  ctx.drawImage(video, 0, 0, canvas.width, canvas.height)
  return canvas
}

async function detectOnCanvas(canvas) {
  if (supportsNativeBarcodeDetector()) {
    try {
      const detector = new BarcodeDetector({ formats: ['code_128'] })
      const codes = await detector.detect(canvas)
      for (const code of codes ?? []) {
        const serial = extractOnuSerial(code?.rawValue)
        if (serial) {
          return serial
        }
      }
    } catch {
      // fallback zxing
    }
  }

  try {
    const reader = new BrowserMultiFormatOneDReader(ZXING_HINTS)
    const result = reader.decodeFromCanvas(canvas)
    const serial = extractOnuSerial(result?.getText?.())
    if (serial) {
      return serial
    }
  } catch {
    // try crop
  }

  return null
}

/** Decodifica SN desde foto/canvas: intenta frame completo y franja central. */
export async function decodeBarcodeFromCanvas(sourceCanvas) {
  if (!sourceCanvas) {
    return ''
  }

  const fullSerial = await detectOnCanvas(sourceCanvas)
  if (fullSerial) {
    return fullSerial
  }

  const cropped = cropCanvasToScanRegion(sourceCanvas)
  if (!cropped) {
    return ''
  }

  return (await detectOnCanvas(cropped)) ?? ''
}

/**
 * Escáner rápido solo Code128 (SN ONU). Nativo BarcodeDetector → ZXing 1D.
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
    this.video = null
    this.stream = null
    this.detector = null
    this.cropCanvas = null
    this.zxingReader = null
    this.zxingControls = null
    this.rafId = null
    this.scanning = false
    this.detectInFlight = false
    this.lastDetectAt = 0
    this.handled = false
    this.stableCandidate = null
    this.stableCount = 0
    this.stableLastAt = 0
  }

  /**
   * @param {string} raw
   * @returns {boolean}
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

    await this.startZxing(container)
    this.mode = 'zxing'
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
        width: { ideal: 640, max: 1280 },
        height: { ideal: 480, max: 720 },
        frameRate: { ideal: 30, max: 30 },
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
    this.detectInFlight = false
    this.resetStabilizer()
    this.scanLoopNative()
  }

  scanLoopNative() {
    if (!this.scanning || !this.video || !this.detector || !this.cropCanvas) {
      return
    }

    const tick = () => {
      if (!this.scanning || !this.video || !this.detector || !this.cropCanvas) {
        return
      }

      const now = performance.now()
      if (!this.detectInFlight && now - this.lastDetectAt >= NATIVE_SCAN_INTERVAL_MS) {
        this.lastDetectAt = now
        const cropped = cropVideoToScanRegion(this.video, this.cropCanvas)
        if (cropped) {
          this.detectInFlight = true
          this.detector
            .detect(cropped)
            .then((codes) => {
              if (!this.scanning || this.handled) {
                return
              }
              if (codes?.length) {
                for (const code of codes) {
                  if (code?.rawValue && this.handleRawScan(code.rawValue)) {
                    return
                  }
                }
              }
            })
            .catch(() => {
              // frame skip
            })
            .finally(() => {
              this.detectInFlight = false
            })
        }
      }

      this.rafId = requestAnimationFrame(tick)
    }

    this.rafId = requestAnimationFrame(tick)
  }

  /**
   * @param {HTMLElement} container
   */
  async startZxing(container) {
    this.video = document.createElement('video')
    this.video.playsInline = true
    this.video.autoplay = true
    this.video.muted = true
    this.video.setAttribute('playsinline', 'true')
    this.video.className = 'onu-scanner-video'
    container.appendChild(this.video)

    this.zxingReader = new BrowserMultiFormatOneDReader(ZXING_HINTS, ZXING_OPTIONS)
    this.handled = false
    this.resetStabilizer()

    const deviceId = await this.resolveCameraId()

    this.zxingControls = await this.zxingReader.decodeFromVideoDevice(
      deviceId,
      this.video,
      (result) => {
        if (!result || this.handled) {
          return
        }
        this.handleRawScan(result.getText())
      },
    )
  }

  async resolveCameraId() {
    try {
      const devices = await navigator.mediaDevices.enumerateDevices()
      const cameras = devices.filter((d) => d.kind === 'videoinput')
      if (!cameras.length) {
        return undefined
      }

      const back = cameras.find((cam) => /back|rear|trás|trasera|environment/i.test(cam.label ?? ''))
      if (back?.deviceId) {
        return back.deviceId
      }

      return cameras.length > 1 ? cameras[cameras.length - 1].deviceId : cameras[0].deviceId
    } catch {
      return undefined
    }
  }

  /** Captura el frame actual y decodifica el SN en un solo paso. */
  async captureAndDecode() {
    if (!this.video) {
      return ''
    }

    const frame = captureVideoFrame(this.video)
    if (!frame) {
      return ''
    }

    return decodeBarcodeFromCanvas(frame)
  }

  async stop() {
    this.scanning = false
    this.handled = false
    this.detectInFlight = false
    this.resetStabilizer()

    if (this.rafId) {
      cancelAnimationFrame(this.rafId)
      this.rafId = null
    }

    if (this.zxingControls) {
      try {
        this.zxingControls.stop()
      } catch {
        // ignore
      }
      this.zxingControls = null
    }

    if (this.zxingReader) {
      this.zxingReader = null
    }

    if (this.stream) {
      this.stream.getTracks().forEach((track) => track.stop())
      this.stream = null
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
