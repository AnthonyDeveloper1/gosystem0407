<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import TecnicoInstalacionFaseNav from '@/components/tecnico/TecnicoInstalacionFaseNav.vue'
import installationsApi from '@/services/installations'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'
import { OnuBarcodeScanner, resolveOnuSerialInput } from '@/lib/onuBarcodeScanner'
import {
  isTransientNetworkError,
  pollUntil,
  verifyPreinstalacionReady,
} from '@/composables/useTecnicoInstallRecovery'
import { useSimulatedProgress } from '@/composables/useSimulatedProgress'
import InstalacionProgressBar from '@/components/tecnico/InstalacionProgressBar.vue'

const PREINSTALL_LABELS = [
  'Vinculando ONU…',
  'Autorizando en SmartOLT…',
  'Verificando registro…',
]

const route = useRoute()
const router = useRouter()
const clientId = computed(() => route.params.id)

const loading = ref(true)
const redirecting = ref(false)
const previewError = ref('')
const client = ref(null)
const isCompleted = computed(() => client.value?.installation?.estado === 'completado')
const clientLabel = computed(() => client.value?.codigo || client.value?.documento || `Cliente #${clientId.value}`)
const pageTitle = computed(() => (
  loading.value && !client.value
    ? 'Cargando ONU…'
    : `Escanear ONU — ${clientLabel.value}`
))

const manualSn = ref('')
const preview = ref(null)
const previewLoading = ref(false)
const preinstalling = ref(false)
const preinstallPhase = ref('')
const verifyPending = ref(false)
const verifying = ref(false)
const fasePayload = ref(null)
const desvinculando = ref(false)
const preinstallSuccessVisible = ref(false)

const {
  progress: preinstallProgress,
  label: preinstallProgressLabel,
  isRunning: preinstallProgressRunning,
  start: startPreinstallProgress,
  rotateLabels: rotatePreinstallLabels,
  complete: completePreinstallProgress,
  reset: resetPreinstallProgress,
} = useSimulatedProgress({ estimatedMs: 55_000, capPercent: 85 })

const linkedPreinst = computed(() => {
  const pre = fasePayload.value?.preinstalacion
  if (pre?.ready) return pre
  const inst = client.value?.installation
  const sn = String(inst?.smartolt?.sn ?? inst?.smartolt_sn ?? '').trim()
  if (sn && (inst?.smartolt?.authorized || inst?.smartolt_authorized_at)) {
    return {
      ready: true,
      smartolt_sn: sn,
      onu: {
        sn,
        onu_type: inst?.smartolt?.onu_type ?? inst?.smartolt_onu_type,
        olt: inst?.smartolt?.olt_name ?? inst?.smartolt_olt_name,
        olt_id: inst?.smartolt?.olt_id ?? inst?.smartolt_olt_id,
        board: inst?.smartolt?.board ?? inst?.smartolt_board,
        port: inst?.smartolt?.port ?? inst?.smartolt_port,
      },
    }
  }
  return null
})

const canCambiarOnu = computed(() => {
  if (isCompleted.value) return false
  const explicit = fasePayload.value?.can_cambiar_onu ?? linkedPreinst.value?.can_cambiar_onu
  if (explicit === false) return false
  if (explicit === true) return true
  return Boolean(linkedPreinst.value?.ready)
})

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

async function loadClient() {
  loading.value = true
  redirecting.value = false
  previewError.value = ''
  try {
    const [{ data: clientRes }, { data: faseBody }] = await Promise.all([
      installationsApi.show(clientId.value),
      tecnicoInstalacion.fase(clientId.value),
    ])
    client.value = clientRes.data ?? clientRes
    fasePayload.value = faseBody?.data ?? faseBody
    loading.value = false

    if (
      client.value?.installation?.estado === 'completado'
      || client.value?.estado === 'activo'
      || fasePayload.value?.fase === 'completada'
    ) {
      redirecting.value = true
      await router.replace(`/tecnico/instalaciones/${clientId.value}/instalar`)
      return
    }

    const fase = fasePayload.value?.fase
    if (fase === 'preinstalada' || fase === 'completada' || fasePayload.value?.preinstalacion?.ready) {
      redirecting.value = true
      await router.replace(fasePayload.value?.path ?? `/tecnico/instalaciones/${clientId.value}/instalar`)
      return
    }

    const sn = String(
      client.value?.installation?.smartolt?.sn
      ?? client.value?.installation?.smartolt_sn
      ?? manualSn.value
      ?? '',
    ).trim()

    if (linkedPreinst.value) {
      return
    }

    if (fase === 'onu' || sn) {
      const recovered = await verifyPreinstalacionReady(clientId.value, sn || null, fasePayload.value)
      if (recovered.ready) {
        fasePayload.value = recovered.payload
        redirecting.value = true
        await router.replace(recovered.payload?.path ?? `/tecnico/instalaciones/${clientId.value}/instalar`)
      }
    }
  } catch (e) {
    previewError.value = e.response?.data?.message ?? 'No se pudo cargar la instalación.'
  } finally {
    loading.value = false
  }
}

async function lookupSn(sn) {
  const raw = String(sn ?? '').trim()
  if (!raw) {
    previewError.value = 'Ingrese o escanee el SN de la ONU.'
    return
  }

  const resolved = resolveOnuSerialInput(raw)
  manualSn.value = resolved || raw
  previewLoading.value = true
  previewError.value = ''
  preview.value = null

  try {
    const { data: res } = await tecnicoInstalacion.onuPreview(clientId.value, raw)
    preview.value = res.data
    if (!res.data?.found) {
      previewError.value = res.data?.message ?? 'ONU no encontrada en SmartOLT.'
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
  const sn = resolveOnuSerialInput(decodedText) || String(decodedText ?? '').trim()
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
      await goToFase3(payload.preinstalacion ?? null)
      return true
    }
  } catch {
    // ignore
  }
  return false
}

async function recoverPreinstalacion({ showProgress = false } = {}) {
  const sn = preview.value?.scanned_sn || preview.value?.normalized_sn || manualSn.value || null
  if (showProgress) {
    preinstallPhase.value = 'Verificando autorización…'
    previewError.value = ''
  }

  const check = async () => {
    const result = await verifyPreinstalacionReady(clientId.value, sn)
    return result.ready ? result : null
  }

  const recovered = await pollUntil(check, { attempts: 5, delayMs: 2000 })
  if (!recovered) return false

  await goToFase3(recovered.payload?.preinstalacion ?? null)
  return true
}

async function goToFase3(payload = null) {
  await stopScanner()
  if (payload) {
    fasePayload.value = {
      fase: 'preinstalada',
      path: `/tecnico/instalaciones/${clientId.value}/instalar`,
      preinstalacion: payload,
    }
  }
  await router.replace(`/tecnico/instalaciones/${clientId.value}/instalar`)
}

async function cambiarOnuVinculada() {
  if (desvinculando.value || !canCambiarOnu.value) return
  const sn = linkedPreinst.value?.smartolt_sn ?? linkedPreinst.value?.onu?.sn ?? 'actual'
  if (!window.confirm(
    `Se quitará el vínculo con la ONU ${sn}.\n\n`
    + 'GO Systems intentará eliminarla también en SmartOLT.\n\n'
    + '¿Desea escanear otra ONU?',
  )) {
    return
  }
  desvinculando.value = true
  previewError.value = ''
  try {
    const { data: res } = await tecnicoInstalacion.desvincularOnu(clientId.value)
    fasePayload.value = res?.data ?? res
    preview.value = null
    manualSn.value = ''
    verifyPending.value = false
    await stopScanner()
  } catch (e) {
    previewError.value = e.response?.data?.message ?? 'No se pudo desvincular la ONU.'
  } finally {
    desvinculando.value = false
  }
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
  preinstallPhase.value = PREINSTALL_LABELS[0]
  previewError.value = ''
  verifyPending.value = false
  preinstallSuccessVisible.value = false
  resetPreinstallProgress()
  startPreinstallProgress(PREINSTALL_LABELS[0])
  rotatePreinstallLabels(PREINSTALL_LABELS)

  try {
    const sn = preview.value.normalized_sn || preview.value.scanned_sn
    const { data: res } = await tecnicoInstalacion.preinstalar(clientId.value, sn)
    await stopScanner()

    if (res?.success === false) {
      if (await recoverPreinstalacion({ showProgress: true })) return
      if (await redirectToPhaseIfReady()) return
      previewError.value = res?.message ?? 'No se pudo preinstalar la ONU en SmartOLT.'
      return
    }

    await completePreinstallProgress()
    preinstallSuccessVisible.value = true
    await new Promise((resolve) => setTimeout(resolve, 1200))
    await goToFase3(res?.data ?? null)
  } catch (e) {
    if (await recoverPreinstalacion({ showProgress: true })) return
    if (await redirectToPhaseIfReady()) return

    const isTimeout = isTransientNetworkError(e)
    verifyPending.value = isTimeout || Boolean(preview.value?.normalized_sn)
    previewError.value = isTimeout
      ? 'La conexión se interrumpió. Verificando si ya autorizó… pulse «Verificar estado» si no avanza solo.'
      : (e.response?.data?.message ?? 'No se pudo preinstalar. Si ya autorizó en SmartOLT, pulse «Verificar estado».')
  } finally {
    preinstalling.value = false
    preinstallPhase.value = ''
    if (!preinstallSuccessVisible.value) {
      resetPreinstallProgress()
    }
  }
}

onMounted(loadClient)
onBeforeUnmount(stopScanner)
</script>

<template>
  <div class="page-content tecnico-instalacion-fase" data-module="app">
    <ModuleHeader
      eyebrow="Portal técnico · Fase 2"
      :title="pageTitle"
      subtitle="Código de barras del SN debajo de la MAC."
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push('/tecnico/instalaciones')">Volver</button>
      </template>
    </ModuleHeader>

    <TecnicoInstalacionFaseNav :client-id="clientId" :current="2" />

    <div v-if="loading || redirecting" class="inst-fase-loading">
      <span class="inst-fase-loading__spinner" aria-hidden="true" />
      <p>{{ redirecting ? 'Redirigiendo…' : 'Cargando instalación…' }}</p>
    </div>

    <template v-else-if="client">
      <section
        v-if="!isCompleted && linkedPreinst && !preview?.found"
        class="inst-fase-panel mb-3"
      >
        <div class="inst-fase-panel__bar" />
        <div class="inst-fase-panel__body">
          <div class="inst-fase-block__head">
            <span class="inst-fase-block__head-meta text-lg">✓</span>
            <div>
              <h2 class="inst-fase-block__title">ONU ya registrada</h2>
              <p class="inst-fase-block__desc">Esta instalación ya tiene una ONU vinculada en SmartOLT.</p>
            </div>
          </div>

          <div class="inst-fase-sn">
            <span class="inst-fase-sn__label">Serial</span>
            <p class="inst-fase-sn__value">{{ linkedPreinst.smartolt_sn ?? linkedPreinst.onu?.sn }}</p>
          </div>

          <div class="inst-fase-grid">
            <div><span>Modelo</span><p>{{ linkedPreinst.onu?.onu_type ?? '—' }}</p></div>
            <div><span>OLT</span><p>{{ linkedPreinst.onu?.olt ?? linkedPreinst.onu?.olt_id ?? '—' }}</p></div>
            <div><span>PON</span><p>{{ linkedPreinst.onu?.board ?? '—' }} / {{ linkedPreinst.onu?.port ?? '—' }}</p></div>
          </div>

          <div class="flex flex-col gap-2 mt-3">
            <button type="button" class="inst-fase-cta" @click="goToFase3()">
              Continuar a fase 3
            </button>
            <button
              v-if="canCambiarOnu"
              type="button"
              class="btn-secondary w-full !text-xs"
              :disabled="desvinculando"
              @click="cambiarOnuVinculada"
            >
              {{ desvinculando ? 'Desvinculando…' : 'Cambiar ONU' }}
            </button>
          </div>
        </div>
      </section>

      <template v-if="!isCompleted && !preview?.found && !linkedPreinst">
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
                  <p class="inst-fase-block__desc">Acepta SN vendor (ZTEG…, HWTC…) o hex GPON de 16 caracteres.</p>
                </div>
              </div>

              <div class="inst-fase-manual-row">
                <input
                  v-model="manualSn"
                  type="text"
                  class="inst-fase-manual-input"
                  placeholder="ZTEGDC5D7B36, ZTEG-DC5D7B36 o 5A544547DC5D7B36"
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

            <InstalacionProgressBar
              :visible="preinstalling || preinstallProgressRunning"
              :progress="preinstallProgress"
              :label="preinstallProgressLabel || preinstallPhase"
              variant="preinstalar"
            />

            <div v-if="preinstallSuccessVisible" class="inst-fase-success-flash">
              ONU registrada en SmartOLT
            </div>

            <button
              type="button"
              class="inst-fase-cta"
              :disabled="preinstalling"
              @click="preinstalar"
            >
              {{ preinstalling ? (preinstallProgressLabel || preinstallPhase || 'Registrando…') : 'Preinstalar en SmartOLT' }}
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
