<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import installationsApi from '@/services/installations'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'
import { OnuBarcodeScanner, isLikelyOnuSerial, supportsNativeBarcodeDetector } from '@/lib/onuBarcodeScanner'

const route = useRoute()
const router = useRouter()
const clientId = computed(() => route.params.id)

const loading = ref(true)
const error = ref('')
const client = ref(null)
const installationEstado = computed(() => client.value?.installation?.estado ?? '')
const isCompleted = computed(() => installationEstado.value === 'completado')

const manualSn = ref('')
const preview = ref(null)
const previewLoading = ref(false)
const previewError = ref('')

const scannerVisible = ref(false)
const scannerActive = ref(false)
const scannerStarting = ref(false)
const scannerError = ref('')
const scannerEngine = ref('')
const installing = ref(false)
const installSuccess = ref(false)
const installMessage = ref('')
const installSummary = ref([])

function previewStatusLabel(status) {
  if (status === 'autorizada') return 'Registrada en red'
  if (status === 'pendiente') return 'Detectada (sin registrar)'
  return status ?? '—'
}

function formatPreviewHint(previewData) {
  if (!previewData?.found) return ''
  return previewData.message ?? 'Confirme el serial con la etiqueta de la ONU.'
}

const cameraSecure = ref(true)
const nativeScannerAvailable = ref(false)

const scannerRegionId = 'tecnico-onu-scanner'
const scannerSectionRef = ref(null)
/** @type {OnuBarcodeScanner | null} */
let barcodeScanner = null
let scanHandled = false

function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

function normalizeScan(text) {
  return String(text ?? '').trim().toUpperCase().replace(/[\s\-:]/g, '')
}

async function loadClient() {
  loading.value = true
  error.value = ''
  try {
    const { data: res } = await installationsApi.show(clientId.value)
    client.value = res.data
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar la instalación.'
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
  await lookupSn(sn)
  scanHandled = false
}

async function scrollScannerIntoView() {
  await nextTick()
  scannerSectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' })
  await new Promise((resolve) => setTimeout(resolve, 380))
}

async function startScanner() {
  scannerError.value = ''
  if (scannerActive.value || scannerStarting.value) return

  if (!window.isSecureContext) {
    scannerError.value = 'La cámara requiere HTTPS o localhost. Use el SN manual si el navegador bloquea la cámara en HTTP.'
    return
  }

  scannerStarting.value = true
  scannerVisible.value = true

  try {
    await scrollScannerIntoView()
    await new Promise((resolve) => requestAnimationFrame(resolve))

    barcodeScanner = new OnuBarcodeScanner(scannerRegionId, onScanSuccess)
    const mode = await barcodeScanner.start()
    scannerEngine.value = mode === 'native' ? 'Detección rápida (Code128)' : 'Modo compatibilidad'
    scannerActive.value = true
  } catch (e) {
    scannerVisible.value = false
    scannerActive.value = false
    scannerEngine.value = ''
    barcodeScanner = null
    const msg = e?.message ?? String(e)
    if (/permission|denied|notallowed/i.test(msg)) {
      scannerError.value = 'Permiso de cámara denegado. Actívelo en el navegador o ingrese el SN manualmente.'
    } else if (/secure|https/i.test(msg)) {
      scannerError.value = 'La cámara no está disponible en HTTP. Ingrese el SN manualmente o use HTTPS.'
    } else {
      scannerError.value = `No se pudo abrir la cámara. Use búsqueda manual del SN.`
    }
  } finally {
    scannerStarting.value = false
  }
}

async function stopScanner() {
  scannerActive.value = false
  scannerVisible.value = false
  scannerEngine.value = ''

  if (barcodeScanner) {
    await barcodeScanner.stop()
    barcodeScanner = null
  }
}

async function instalar() {
  if (!preview.value?.found || !preview.value?.normalized_sn) return

  installing.value = true
  error.value = ''
  installMessage.value = ''
  installSummary.value = []

  try {
    const sn = preview.value.scanned_sn || preview.value.normalized_sn
    const { data: res } = await tecnicoInstalacion.instalar(clientId.value, sn)
    installSuccess.value = true
    installMessage.value = res.message ?? 'Instalación completada.'
    installSummary.value = Array.isArray(res.summary) ? res.summary : []
    client.value = res.data ?? client.value
  } catch (e) {
    const steps = e.response?.data?.summary
      ?? e.response?.data?.steps?.provision?.data?.steps_summary
      ?? e.response?.data?.data?.smartolt?.provisioning?.steps
    if (Array.isArray(steps) && steps.length) {
      installSummary.value = steps
    }
    error.value = e.response?.data?.message ?? 'No se pudo completar la instalación.'
  } finally {
    installing.value = false
  }
}

onMounted(() => {
  cameraSecure.value = window.isSecureContext
  nativeScannerAvailable.value = supportsNativeBarcodeDetector()
  loadClient()
})
onBeforeUnmount(stopScanner)
</script>

<template>
  <div class="page-content max-w-lg mx-auto pb-24" data-module="app">
    <nav class="text-[11px] text-gray-400 mb-2">
      <button type="button" class="hover:text-primary" @click="router.push('/tecnico/inicio')">Portal técnico</button>
      <span class="mx-1">/</span>
      <button type="button" class="hover:text-primary" @click="router.push('/tecnico/instalaciones')">Mis instalaciones</button>
      <span class="mx-1">/</span>
      <span class="text-gray-600">Instalar</span>
    </nav>

    <ModuleHeader
      v-if="client"
      eyebrow="Portal técnico"
      :title="`Instalar — ${client.codigo || client.documento}`"
      subtitle="Escanee la ONU, verifique el SN y pulse Instalar."
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push('/tecnico/instalaciones')">Volver</button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error mb-3 space-y-2">
      <p>{{ error }}</p>
      <ul v-if="installSummary.length" class="bg-white/70 rounded-lg border border-red-100 divide-y divide-red-50">
        <li
          v-for="step in installSummary"
          :key="step.key"
          class="flex items-start gap-2 px-3 py-2 text-xs text-gray-700"
        >
          <span class="mt-0.5 shrink-0 w-4 text-center font-bold" :class="step.ok ? 'text-green-600' : 'text-red-600'">
            {{ step.ok ? '✓' : '✗' }}
          </span>
          <span>
            <span class="font-medium">{{ step.label }}</span>
            <span class="text-gray-500"> — {{ step.detail }}</span>
          </span>
        </li>
      </ul>
    </div>

    <div v-if="loading" class="text-center py-12 text-gray-400 text-sm">Cargando…</div>

    <template v-else-if="client">
      <section class="card-compact mb-4">
        <p class="text-xs text-gray-500 uppercase tracking-wide mb-2">Cliente</p>
        <h2 class="text-lg font-semibold text-gray-900">{{ client.nombre_razon_social }}</h2>
        <p class="text-sm text-gray-600 mt-1">DNI {{ client.documento }}</p>
        <p v-if="client.direccion" class="text-sm text-gray-500 mt-1 line-clamp-2">{{ client.direccion }}</p>
        <div class="flex flex-wrap gap-2 mt-3">
          <span class="chip">{{ client.plan?.nombre ?? 'Sin plan' }}</span>
          <span class="chip">{{ formatMoney(client.precio_referencia) }}</span>
          <span v-if="installationEstado" class="chip">{{ client.installation?.estado_label ?? installationEstado }}</span>
        </div>
      </section>

      <div v-if="installSuccess" class="card-compact mb-4 border border-green-200 bg-green-50 space-y-3">
        <div>
          <p class="text-sm font-semibold text-green-800">Instalación completada</p>
          <p class="text-xs text-green-900/80 mt-1">{{ installMessage }}</p>
          <p class="text-xs text-gray-600 mt-1">El cliente ya puede usar el servicio. Puede volver al listado.</p>
        </div>

        <ul v-if="installSummary.length" class="bg-white/80 rounded-xl border border-green-100 divide-y divide-green-50">
          <li
            v-for="step in installSummary"
            :key="step.key"
            class="flex items-start gap-2 px-3 py-2 text-xs"
          >
            <span
              class="mt-0.5 shrink-0 w-4 text-center font-bold"
              :class="step.ok ? 'text-green-600' : step.optional ? 'text-amber-600' : 'text-red-600'"
            >
              {{ step.ok ? '✓' : step.optional ? '!' : '✗' }}
            </span>
            <span>
              <span class="font-medium text-gray-800">{{ step.label }}</span>
              <span class="text-gray-500"> — {{ step.detail }}</span>
            </span>
          </li>
        </ul>

        <button type="button" class="btn-primary !text-xs w-full" @click="router.push('/tecnico/instalaciones')">
          Volver a mis instalaciones
        </button>
      </div>

      <template v-else-if="!isCompleted">
        <section ref="scannerSectionRef" class="card-compact mb-4 space-y-3 scanner-section">
          <p class="text-sm font-medium text-gray-900">Escanear serial (SN)</p>
          <p class="text-xs text-gray-500">
            Enfoque el <strong>código de barras horizontal</strong> debajo de la MAC (no el QR de WiFi). Mantenga firme unos segundos hasta que confirme la lectura.
          </p>

          <p
            v-if="!cameraSecure"
            class="text-xs text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2"
          >
            Está en HTTP. Algunos celulares bloquean la cámara; si no funciona, ingrese el SN manualmente.
          </p>

          <div v-show="scannerVisible" class="scanner-shell rounded-xl overflow-hidden">
            <div :id="scannerRegionId" class="scanner-region" />
            <div class="scanner-overlay" aria-hidden="true">
              <div class="scanner-frame">
                <span class="scanner-frame__corner scanner-frame__corner--tl" />
                <span class="scanner-frame__corner scanner-frame__corner--tr" />
                <span class="scanner-frame__corner scanner-frame__corner--bl" />
                <span class="scanner-frame__corner scanner-frame__corner--br" />
              </div>
              <p class="scanner-hint">Coloque el código de barras del SN dentro del recuadro</p>
            </div>
          </div>

          <p v-if="scannerStarting" class="text-xs text-gray-500 text-center py-2">Iniciando cámara…</p>
          <p v-else-if="scannerActive && scannerEngine" class="text-[11px] text-green-700 text-center">{{ scannerEngine }}</p>
          <p v-else-if="nativeScannerAvailable && !scannerActive" class="text-[11px] text-gray-400 text-center">
            Su navegador soporta lectura rápida de Code128.
          </p>

          <p v-if="scannerError" class="text-xs text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2">{{ scannerError }}</p>

          <div class="flex flex-wrap gap-2">
            <button
              v-if="!scannerActive"
              type="button"
              class="btn-primary !text-xs flex-1"
              :disabled="scannerStarting"
              @click="startScanner"
            >
              {{ scannerStarting ? 'Abriendo cámara…' : 'Abrir cámara' }}
            </button>
            <button
              v-else
              type="button"
              class="btn-secondary !text-xs flex-1"
              @click="stopScanner"
            >
              Cerrar cámara
            </button>
          </div>

          <div class="border-t border-gray-100 pt-3 space-y-2">
            <label class="block text-xs font-medium text-gray-600">O ingrese SN manualmente</label>
            <div class="flex gap-2">
              <input
                v-model="manualSn"
                type="text"
                class="input !py-2 !text-sm flex-1 font-mono uppercase"
                placeholder="48575443F35191AB"
                @keyup.enter="lookupSn(manualSn)"
              />
              <button
                type="button"
                class="btn-secondary !text-xs shrink-0"
                :disabled="previewLoading"
                @click="lookupSn(manualSn)"
              >
                {{ previewLoading ? '…' : 'Buscar' }}
              </button>
            </div>
          </div>
        </section>

        <p v-if="previewError" class="text-xs text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3">{{ previewError }}</p>

        <section v-if="preview?.found" class="card-compact mb-4 border border-indigo-100 bg-indigo-50/40 space-y-3">
          <div>
            <p class="text-sm font-semibold text-gray-900">Verificación de ONU</p>
            <p class="text-xs text-gray-600 mt-1">{{ formatPreviewHint(preview) }}</p>
          </div>

          <div class="bg-white rounded-xl border border-gray-100 p-3 space-y-3 text-sm">
            <div>
              <span class="text-gray-500 text-xs block">Serial — compare con la etiqueta</span>
              <p class="font-mono text-base font-bold text-gray-900 break-all">{{ preview.normalized_sn }}</p>
              <p v-if="preview.scanned_sn && preview.scanned_sn !== preview.normalized_sn" class="text-[11px] text-gray-400 mt-0.5">
                Leído: {{ preview.scanned_sn }}
              </p>
            </div>
            <div class="grid grid-cols-2 gap-2 text-xs">
              <div><span class="text-gray-500">Modelo</span><p class="font-medium">{{ preview.onu?.onu_type ?? '—' }}</p></div>
              <div><span class="text-gray-500">Estado</span><p class="font-medium">{{ previewStatusLabel(preview.onu?.status) }}</p></div>
              <div><span class="text-gray-500">OLT</span><p>{{ preview.onu?.olt ?? preview.onu?.olt_id ?? '—' }}</p></div>
              <div><span class="text-gray-500">Puerto PON</span><p>{{ preview.onu?.board ?? '—' }} / {{ preview.onu?.port ?? '—' }}</p></div>
            </div>
          </div>

          <p class="text-xs text-gray-600">
            Si el serial coincide con la ONU que tiene en mano, pulse <strong>Instalar servicio</strong>.
          </p>

          <button
            type="button"
            class="btn-primary w-full !py-3 !text-sm font-semibold"
            :disabled="installing"
            @click="instalar"
          >
            {{ installing ? 'Activando servicio…' : 'Instalar servicio' }}
          </button>
        </section>
      </template>

      <div v-else class="card-compact text-sm text-gray-600">
        Esta instalación ya está completada.
      </div>
    </template>
  </div>
</template>

<style scoped>
.scanner-section {
  scroll-margin-top: 1rem;
  scroll-margin-bottom: 1.5rem;
}

.chip {
  @apply inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-medium bg-gray-100 text-gray-700 border border-gray-200;
}

.scanner-shell {
  position: relative;
  width: 100%;
  min-height: 280px;
  height: min(56vw, 300px);
  background: #000;
}

.scanner-region {
  position: absolute;
  inset: 0;
  z-index: 1;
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
  top: 50%;
  transform: translateY(-50%);
  width: 88%;
  height: 28%;
  border: 2px solid rgba(255, 255, 255, 0.95);
  border-radius: 10px;
  box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.62);
}

.scanner-frame__corner {
  position: absolute;
  width: 18px;
  height: 18px;
  border-color: #fff;
  border-style: solid;
}

.scanner-frame__corner--tl {
  top: -2px;
  left: -2px;
  border-width: 4px 0 0 4px;
  border-radius: 8px 0 0 0;
}

.scanner-frame__corner--tr {
  top: -2px;
  right: -2px;
  border-width: 4px 4px 0 0;
  border-radius: 0 8px 0 0;
}

.scanner-frame__corner--bl {
  bottom: -2px;
  left: -2px;
  border-width: 0 0 4px 4px;
  border-radius: 0 0 0 8px;
}

.scanner-frame__corner--br {
  bottom: -2px;
  right: -2px;
  border-width: 0 4px 4px 0;
  border-radius: 0 0 8px 0;
}

.scanner-hint {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 10%;
  text-align: center;
  font-size: 11px;
  color: rgba(255, 255, 255, 0.92);
  text-shadow: 0 1px 4px rgba(0, 0, 0, 0.8);
  padding: 0 12px;
}

.scanner-shell :deep(.onu-scanner-video),
.scanner-shell :deep(video) {
  width: 100% !important;
  height: 100% !important;
  object-fit: cover !important;
  display: block !important;
}

/* Ocultar máscara interna de html5-qrcode; usamos la nuestra */
.scanner-shell :deep(#qr-shaded-region) {
  display: none !important;
}
</style>
