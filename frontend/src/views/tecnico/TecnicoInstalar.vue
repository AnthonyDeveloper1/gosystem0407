<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import TecnicoInstalacionFaseNav from '@/components/tecnico/TecnicoInstalacionFaseNav.vue'
import installationsApi from '@/services/installations'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'
import { OnuBarcodeScanner, isLikelyOnuSerial } from '@/lib/onuBarcodeScanner'
import {
  isTransientNetworkError,
  pollUntil,
  verifyPreinstalacionReady,
} from '@/composables/useTecnicoInstallRecovery'

const route = useRoute()
const router = useRouter()
const clientId = computed(() => route.params.id)

const loading = ref(true)
const previewError = ref('')
const client = ref(null)
const isCompleted = computed(() => client.value?.installation?.estado === 'completado')
const clientLabel = computed(() => client.value?.codigo || client.value?.documento || '')

const manualSn = ref('')
const preview = ref(null)
const previewLoading = ref(false)
const preinstalling = ref(false)
const verifyPending = ref(false)
const verifying = ref(false)

const scannerActive = ref(false)
const scannerStarting = ref(false)
const capturing = ref(false)
const scannerError = ref('')
const scannerEngine = ref('')

const scannerRegionId = 'tecnico-onu-scanner'
const scannerSectionRef = ref(null)
/** @type {OnuBarcodeScanner | null} */
let barcodeScanner = null
let scanHandled = false

function previewStatusLabel(status) {
  if (status === 'autorizada') return 'Registrada en red'
  if (status === 'pendiente') return 'Detectada (sin registrar)'
  return status ?? '—'
}

function formatPreviewHint(previewData) {
  if (!previewData?.found) return ''
  return previewData.message ?? 'Confirme el serial con la etiqueta de la ONU.'
}

function normalizeScan(text) {
  return String(text ?? '').trim().toUpperCase().replace(/[\s\-:]/g, '')
}

async function loadClient() {
  loading.value = true
  previewError.value = ''
  try {
    const { data: clientRes } = await installationsApi.show(clientId.value)
    client.value = clientRes.data ?? clientRes

    if (await redirectToPhaseIfReady()) {
      return
    }
  } catch (e) {
    previewError.value = e.response?.data?.message ?? 'No se pudo cargar la instalación.'
  } finally {
    loading.value = false
  }
}

async function lookupSn(sn) {
  const value = normalizeScan(sn)
  if (!value) {
    previewError.value = 'Ingrese o escanee un número de serie.'
    return
  }
  if (!isLikelyOnuSerial(value)) {
    previewError.value = 'El código no parece un SN de ONU. Use el código de barras debajo de la MAC.'
    return
  }

  previewLoading.value = true
  previewError.value = ''
  preview.value = null

  try {
    const { data: res } = await tecnicoInstalacion.onuPreview(clientId.value, value)
    preview.value = res.data
    if (!res.data?.found) {
      previewError.value = res.data?.message ?? 'ONU no encontrada.'
      return
    }

    if (await redirectToPhaseIfReady()) {
      return
    }
  } catch (e) {
    previewError.value = e.response?.data?.message ?? 'No se pudo buscar la ONU.'
  } finally {
    previewLoading.value = false
  }
}

async function onScanSuccess(decodedText) {
  if (scanHandled) return
  scanHandled = true
  const sn = normalizeScan(decodedText)
  manualSn.value = sn
  await stopScanner()
  lookupSn(sn).finally(() => {
    scanHandled = false
  })
}

async function captureAndScan() {
  if (!barcodeScanner || capturing.value || previewLoading.value) return

  capturing.value = true
  previewError.value = ''
  try {
    const serial = await barcodeScanner.captureAndDecode()
    if (serial) {
      await onScanSuccess(serial)
      return
    }
    previewError.value = 'No se leyó el código. Enfoque el código de barras del SN y pulse Escanear otra vez.'
  } catch {
    previewError.value = 'No se pudo capturar la imagen. Intente de nuevo.'
  } finally {
    capturing.value = false
  }
}

async function scrollScannerIntoView() {
  await nextTick()
  scannerSectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' })
  await new Promise((resolve) => setTimeout(resolve, 80))
}

async function startScanner() {
  scannerError.value = ''
  if (scannerActive.value || scannerStarting.value || preview.value?.found) return
  if (!window.isSecureContext) {
    scannerError.value = 'La cámara requiere HTTPS o localhost. Use el ingreso manual del SN.'
    return
  }

  scannerStarting.value = true
  try {
    await scrollScannerIntoView()
    await new Promise((resolve) => requestAnimationFrame(resolve))
    barcodeScanner = new OnuBarcodeScanner(scannerRegionId, onScanSuccess)
    const mode = await barcodeScanner.start()
    scannerEngine.value = mode === 'native' ? 'Lectura automática activa' : 'Escaneo activo'
    scannerActive.value = true
  } catch {
    scannerActive.value = false
    scannerEngine.value = ''
    barcodeScanner = null
    scannerError.value = 'No se pudo abrir la cámara. Use el ingreso manual del SN.'
  } finally {
    scannerStarting.value = false
  }
}

async function stopScanner() {
  scannerActive.value = false
  scannerEngine.value = ''
  if (barcodeScanner) {
    await barcodeScanner.stop()
    barcodeScanner = null
  }
}

async function redirectToPhaseIfReady() {
  try {
    const { data: body } = await tecnicoInstalacion.fase(clientId.value)
    const payload = body?.data ?? body
    if (!payload) return false

    const fase = payload.fase
    const ready = Boolean(payload.preinstalacion?.ready)
    if (fase === 'preinstalada' || fase === 'completada' || ready) {
      await stopScanner()
      const path = payload.path ?? `/tecnico/instalaciones/${clientId.value}/instalar`
      await router.push(path)
      return true
    }
  } catch {
    // ignore
  }
  return false
}

async function recoverPreinstalacion() {
  const check = async () => {
    const result = await verifyPreinstalacionReady(clientId.value)
    return result.ready ? result : null
  }

  const recovered = await pollUntil(check, { attempts: 3, delayMs: 2000 })
  if (!recovered) return false

  await stopScanner()
  const path = recovered.payload?.path ?? `/tecnico/instalaciones/${clientId.value}/instalar`
  await router.push(path)
  return true
}

async function verifyPreinstalacionStatus() {
  if (verifying.value) return
  verifying.value = true
  previewError.value = ''

  try {
    if (await recoverPreinstalacion()) return
    if (await redirectToPhaseIfReady()) return
    previewError.value = 'Aún no se detecta la ONU registrada. Revise señal e intente preinstalar de nuevo.'
  } finally {
    verifying.value = false
    verifyPending.value = false
  }
}

async function preinstalar() {
  if (!preview.value?.found || !preview.value?.normalized_sn || preinstalling.value) return

  preinstalling.value = true
  previewError.value = ''
  try {
    const sn = preview.value.scanned_sn || preview.value.normalized_sn
    const { data: res } = await tecnicoInstalacion.preinstalar(clientId.value, sn)
    await stopScanner()

    if (res?.success === false) {
      if (await redirectToPhaseIfReady()) return
      previewError.value = res?.message ?? 'No se pudo preinstalar la ONU en SmartOLT.'
      return
    }

    await router.push(`/tecnico/instalaciones/${clientId.value}/instalar`)
  } catch (e) {
    if (await recoverPreinstalacion()) return
    if (await redirectToPhaseIfReady()) return

    const isTimeout = isTransientNetworkError(e)
    verifyPending.value = isTimeout
    previewError.value = isTimeout
      ? 'La conexión se interrumpió. Si la ONU ya está en SmartOLT, pulse «Verificar estado».'
      : (e.response?.data?.message ?? 'No se pudo preinstalar la ONU en SmartOLT.')
  } finally {
    preinstalling.value = false
  }
}

onMounted(loadClient)
onBeforeUnmount(stopScanner)
</script>

<template>
  <div class="page-content tecnico-instalacion-fase" data-module="app">
    <ModuleHeader
      v-if="client"
      eyebrow="Portal técnico · Fase 2"
      :title="`Escanear ONU — ${clientLabel}`"
      subtitle="Código de barras del SN debajo de la MAC."
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push('/tecnico/instalaciones')">Volver</button>
      </template>
    </ModuleHeader>

    <TecnicoInstalacionFaseNav v-if="client" :client-id="clientId" :current="2" />

    <div v-if="loading" class="text-center py-8 text-gray-400 text-sm">Cargando…</div>

    <template v-else-if="client">
      <template v-if="!isCompleted && !preview?.found">
        <section ref="scannerSectionRef" class="inst-fase-panel">
          <div class="inst-fase-panel__bar" />
          <div class="inst-fase-panel__body">
            <div class="inst-fase-block">
              <div class="inst-fase-block__head">
                <span class="inst-fase-block__icon" aria-hidden="true">📷</span>
                <div>
                  <h2 class="inst-fase-block__title">Escanear con cámara</h2>
                  <p class="inst-fase-block__desc">Alinee el código en el recuadro.</p>
                </div>
              </div>

              <button
                v-if="!scannerActive && !scannerStarting"
                type="button"
                class="onu-scan-camera-btn"
                @click="startScanner"
              >
                <span class="onu-scan-camera-btn__ring" />
                <span class="onu-scan-camera-btn__label">Abrir cámara</span>
              </button>

              <div v-if="scannerActive || scannerStarting" class="scanner-shell">
                <div :id="scannerRegionId" class="scanner-region" />
                <div v-if="scannerStarting" class="scanner-placeholder scanner-placeholder--loading">
                  <p class="text-xs text-white/90">Abriendo cámara…</p>
                </div>
                <div class="scanner-overlay">
                  <div class="scanner-frame">
                    <span class="scanner-frame__corner scanner-frame__corner--tl" />
                    <span class="scanner-frame__corner scanner-frame__corner--tr" />
                    <span class="scanner-frame__corner scanner-frame__corner--bl" />
                    <span class="scanner-frame__corner scanner-frame__corner--br" />
                  </div>
                  <p class="scanner-hint">Código de barras del SN</p>
                  <div v-if="scannerActive" class="scanner-actions">
                    <button
                      type="button"
                      class="scanner-shutter"
                      :disabled="capturing || previewLoading"
                      @click="captureAndScan"
                    >
                      <span class="scanner-shutter__inner" />
                      <span class="scanner-shutter__label">{{ capturing ? 'Leyendo…' : 'Escanear' }}</span>
                    </button>
                  </div>
                </div>
              </div>

              <p v-if="scannerActive && scannerEngine" class="scanner-status">{{ scannerEngine }}</p>
            </div>

            <div class="inst-fase-divider">
              <span>o</span>
            </div>

            <div class="inst-fase-block inst-fase-block--manual">
              <div class="inst-fase-block__head">
                <span class="inst-fase-block__icon inst-fase-block__icon--green" aria-hidden="true">⌨</span>
                <div>
                  <h2 class="inst-fase-block__title">Ingresar SN manualmente</h2>
                  <p class="inst-fase-block__desc">Si la cámara no lee el código.</p>
                </div>
              </div>

              <div class="inst-fase-manual-row">
                <input
                  v-model="manualSn"
                  type="text"
                  class="inst-fase-manual-input"
                  placeholder="48575443F35191AB"
                  autocomplete="off"
                  spellcheck="false"
                  @keyup.enter="lookupSn(manualSn)"
                />
                <button
                  type="button"
                  class="inst-fase-manual-btn"
                  :disabled="previewLoading || !manualSn.trim()"
                  @click="lookupSn(manualSn)"
                >
                  {{ previewLoading ? '…' : 'Buscar' }}
                </button>
              </div>
            </div>

            <p v-if="scannerError" class="inst-fase-alert inst-fase-alert--warn">{{ scannerError }}</p>
            <p v-if="previewError" class="inst-fase-alert inst-fase-alert--error">{{ previewError }}</p>
          </div>
        </section>
      </template>

      <template v-else-if="!isCompleted">
        <p v-if="previewError" class="inst-fase-alert inst-fase-alert--error mb-2">{{ previewError }}</p>
        <button
          v-if="verifyPending"
          type="button"
          class="inst-fase-cta !mt-0 !mb-2 !py-2"
          :disabled="verifying"
          @click="verifyPreinstalacionStatus"
        >
          {{ verifying ? 'Verificando…' : 'Verificar estado' }}
        </button>

        <section v-if="preview?.found" class="inst-fase-panel">
          <div class="inst-fase-panel__bar" />
          <div class="inst-fase-panel__body">
            <div class="inst-fase-block__head">
              <span class="inst-fase-block__head-meta text-lg">✓</span>
              <div>
                <h2 class="inst-fase-block__title">ONU encontrada</h2>
                <p class="inst-fase-block__desc">{{ formatPreviewHint(preview) }}</p>
              </div>
            </div>

            <div class="inst-fase-sn">
              <span class="inst-fase-sn__label">Serial</span>
              <p class="inst-fase-sn__value">{{ preview.normalized_sn }}</p>
            </div>

            <div class="inst-fase-grid">
              <div><span>Modelo</span><p>{{ preview.onu?.onu_type ?? '—' }}</p></div>
              <div><span>Estado</span><p>{{ previewStatusLabel(preview.onu?.status) }}</p></div>
              <div><span>OLT</span><p>{{ preview.onu?.olt ?? preview.onu?.olt_id ?? '—' }}</p></div>
              <div><span>PON</span><p>{{ preview.onu?.board ?? '—' }} / {{ preview.onu?.port ?? '—' }}</p></div>
            </div>

            <button
              type="button"
              class="inst-fase-cta"
              :disabled="preinstalling"
              @click="preinstalar"
            >
              {{ preinstalling ? 'Registrando…' : 'Preinstalar en SmartOLT' }}
            </button>
          </div>
        </section>
      </template>

      <div v-else class="inst-fase-panel">
        <div class="inst-fase-panel__bar" />
        <div class="inst-fase-panel__body">
          <p class="inst-fase-block__title">Instalación completada</p>
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.onu-scan-camera-btn {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  width: 100%;
  padding: 0.875rem;
  border: 2px dashed #c7d2fe;
  border-radius: 0.75rem;
  background: linear-gradient(180deg, #f8fafc 0%, #eef2ff 100%);
  cursor: pointer;
  transition: border-color 0.15s, transform 0.12s;
}

.onu-scan-camera-btn:hover {
  border-color: #818cf8;
}

.onu-scan-camera-btn:active {
  transform: scale(0.99);
}

.onu-scan-camera-btn__ring {
  width: 3rem;
  height: 3rem;
  border-radius: 9999px;
  border: 3px solid #4f46e5;
  background: #fff;
  box-shadow: 0 0 0 5px rgba(79, 70, 229, 0.12);
  position: relative;
}

.onu-scan-camera-btn__ring::after {
  content: '';
  position: absolute;
  inset: 0.5rem;
  border-radius: 9999px;
  background: linear-gradient(135deg, #6366f1, #4f46e5);
}

.onu-scan-camera-btn__label {
  font-size: 0.75rem;
  font-weight: 700;
  color: #4338ca;
}

.scanner-shell {
  position: relative;
  width: 100%;
  min-height: 220px;
  height: min(48vw, 280px);
  margin: 0 auto;
  border-radius: 0.625rem;
  overflow: hidden;
  background: #111827;
}

.scanner-region {
  position: absolute;
  inset: 0;
  z-index: 1;
}

.scanner-placeholder {
  position: absolute;
  inset: 0;
  z-index: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #1f2937;
}

.scanner-placeholder--loading {
  z-index: 3;
  background: rgba(17, 24, 39, 0.85);
}

.scanner-overlay {
  position: absolute;
  inset: 0;
  z-index: 2;
  pointer-events: none;
}

.scanner-frame {
  position: absolute;
  left: 6%;
  top: 42%;
  transform: translateY(-50%);
  width: 88%;
  height: 26%;
  border: 2px solid rgba(255, 255, 255, 0.95);
  border-radius: 10px;
  box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.55);
}

.scanner-frame__corner {
  position: absolute;
  width: 14px;
  height: 14px;
  border-color: #fff;
  border-style: solid;
}

.scanner-frame__corner--tl { top: -2px; left: -2px; border-width: 3px 0 0 3px; border-radius: 6px 0 0 0; }
.scanner-frame__corner--tr { top: -2px; right: -2px; border-width: 3px 3px 0 0; border-radius: 0 6px 0 0; }
.scanner-frame__corner--bl { bottom: -2px; left: -2px; border-width: 0 0 3px 3px; border-radius: 0 0 0 6px; }
.scanner-frame__corner--br { bottom: -2px; right: -2px; border-width: 0 3px 3px 0; border-radius: 0 0 6px 0; }

.scanner-hint {
  position: absolute;
  left: 0;
  right: 0;
  top: 12%;
  text-align: center;
  font-size: 10px;
  color: rgba(255, 255, 255, 0.92);
  padding: 0 8px;
}

.scanner-actions {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 6px;
  display: flex;
  justify-content: center;
  pointer-events: auto;
}

.scanner-shutter {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.25rem;
  background: transparent;
  border: none;
  cursor: pointer;
  padding: 0;
}

.scanner-shutter:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.scanner-shutter__inner {
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 9999px;
  border: 3px solid #fff;
  background: rgba(255, 255, 255, 0.25);
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.35);
  transition: transform 0.12s, background 0.12s;
}

.scanner-shutter:active:not(:disabled) .scanner-shutter__inner {
  transform: scale(0.94);
  background: rgba(255, 255, 255, 0.45);
}

.scanner-shutter__label {
  font-size: 0.625rem;
  font-weight: 700;
  color: #fff;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.scanner-status {
  margin: 0.375rem 0 0;
  text-align: center;
  font-size: 0.625rem;
  font-weight: 600;
  color: #16a34a;
}

.scanner-shell :deep(.onu-scanner-video),
.scanner-shell :deep(video) {
  width: 100% !important;
  height: 100% !important;
  object-fit: cover !important;
}
</style>
