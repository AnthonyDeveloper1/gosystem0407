<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import TecnicoInstalacionFaseNav from '@/components/tecnico/TecnicoInstalacionFaseNav.vue'
import InstallationSuccessModal from '@/components/tecnico/InstallationSuccessModal.vue'
import InitialEvidenceCard from '@/components/clientes/InitialEvidenceCard.vue'
import installationsApi from '@/services/installations'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'
import clientEvidenceApi, { validateImageFile } from '@/services/clientEvidence'
import { useGoToast, extractApiMessage } from '@/composables/useGoToast'
import { instalacionesListPath } from '@/composables/useTecnicoNavigation'
import {
  isTransientNetworkError,
  pollUntil,
  verifyInstallationCompleted,
  verifyPreinstalacionReady,
} from '@/composables/useTecnicoInstallRecovery'
import { useSimulatedProgress } from '@/composables/useSimulatedProgress'
import InstalacionProgressBar from '@/components/tecnico/InstalacionProgressBar.vue'

const FINALIZE_LABELS = [
  'Validando potencia…',
  'Registrando PPPoE en MikroTik…',
  'Configurando ONU vía TR069…',
  'Activando servicio…',
]

const route = useRoute()
const router = useRouter()
const goToast = useGoToast()
const clientId = computed(() => route.params.id)

const loading = ref(true)
const redirecting = ref(false)
const refreshing = ref(false)
const finalizing = ref(false)
const error = ref('')
const client = ref(null)
const preinst = ref(null)

const installSuccess = ref(false)
const installMessage = ref('')
const installSummary = ref([])
const successModalOpen = ref(false)
const routerPhotoStepVisible = ref(false)
const routerPhotoFile = ref(null)
const savedRouterUrl = ref('')
const routerPhotoUploading = ref(false)
const routerPhotoDone = ref(false)
const verifyPending = ref(false)
const verifying = ref(false)

const {
  progress: rxProgress,
  label: rxProgressLabel,
  isRunning: rxProgressRunning,
  start: startRxProgress,
  complete: completeRxProgress,
  reset: resetRxProgress,
} = useSimulatedProgress({ estimatedMs: 25_000, capPercent: 85 })

const {
  progress: finalizeProgress,
  label: finalizeProgressLabel,
  isRunning: finalizeProgressRunning,
  start: startFinalizeProgress,
  rotateLabels: rotateFinalizeLabels,
  complete: completeFinalizeProgress,
  reset: resetFinalizeProgress,
} = useSimulatedProgress({ estimatedMs: 80_000, capPercent: 85 })

const rxSignal = computed(() => preinst.value?.rx_signal ?? null)
const canFinalize = computed(() => Boolean(preinst.value?.can_finalize) && !finalizing.value)
const isCompleted = computed(() => client.value?.installation?.estado === 'completado')
const needsRouterPhoto = computed(() =>
  routerPhotoStepVisible.value
  && !routerPhotoDone.value
  && (installSuccess.value || isCompleted.value),
)
const showCompletedSummary = computed(() =>
  routerPhotoDone.value && (installSuccess.value || isCompleted.value),
)
const clientLabel = computed(() => client.value?.codigo || client.value?.documento || `Cliente #${clientId.value}`)
const pageTitle = computed(() => (
  loading.value && !client.value
    ? 'Cargando instalación…'
    : `Instalar — ${clientLabel.value}`
))

function buildPreinstFromClient(clientData) {
  const inst = clientData?.installation
  const smartolt = inst?.smartolt ?? {}
  const sn = String(smartolt.sn ?? inst?.smartolt_sn ?? '').trim()
  if (!sn) return null

  return {
    ready: true,
    smartolt_sn: sn,
    smartolt_authorized: Boolean(smartolt.authorized ?? inst?.smartolt_authorized_at),
    onu: {
      sn,
      onu_type: smartolt.onu_type ?? inst?.smartolt_onu_type,
      olt: smartolt.olt_name ?? inst?.smartolt_olt_name,
      olt_id: smartolt.olt_id ?? inst?.smartolt_olt_id,
      board: smartolt.board ?? inst?.smartolt_board,
      port: smartolt.port ?? inst?.smartolt_port,
    },
  }
}

function isInstallClosed(clientData, fasePayload = null) {
  const fase = fasePayload?.fase
  if (fase === 'completada') return true
  if (clientData?.installation?.estado === 'completado') return true
  if (clientData?.estado === 'activo') return true
  return false
}

const rxTone = computed(() => {
  if (!rxSignal.value) return 'warn'
  if (rxSignal.value.ok) return 'ok'
  if (rxSignal.value.has_both_readings) return 'bad'
  return 'warn'
})

const rxHint = computed(() => {
  if (refreshing.value) return 'Consultando SmartOLT (Obtener estado)…'
  const rx = rxSignal.value
  if (!rx) return 'Pulse Actualizar para leer potencia en vivo desde SmartOLT.'
  if (rx.ok) return 'Dentro de rango permitido.'
  if (rx.has_both_readings) return 'Fuera de rango. Revise fibra y pulse Actualizar.'
  if (rx.has_reading) return 'Lectura parcial. Pulse Actualizar en unos segundos.'
  return 'Sin lectura aún. Pulse Actualizar.'
})

async function loadRouterEvidence() {
  try {
    const { data } = await clientEvidenceApi.list(clientId.value)
    const items = Array.isArray(data?.data) ? data.data : []
    const router = items.find((item) => item.type === 'INSTALACION_ROUTER')
    if (router) {
      savedRouterUrl.value = router.thumbnail_url || router.file_url || ''
      routerPhotoDone.value = true
    }
  } catch {
    savedRouterUrl.value = ''
  }
}

async function load() {
  loading.value = true
  redirecting.value = false
  error.value = ''
  try {
    const [{ data: clientRes }, { data: faseBody }] = await Promise.all([
      installationsApi.show(clientId.value),
      tecnicoInstalacion.fase(clientId.value),
    ])
    client.value = clientRes.data ?? clientRes
    loading.value = false

    const fasePayload = faseBody?.data ?? faseBody
    const fase = fasePayload?.fase

    if (fase === 'evidencias') {
      redirecting.value = true
      await router.replace(fasePayload?.path ?? `/tecnico/instalaciones/${clientId.value}/evidencias`)
      return
    }

    if (isInstallClosed(client.value, fasePayload)) {
      installSuccess.value = true
      preinst.value = fasePayload?.preinstalacion ?? buildPreinstFromClient(client.value)
      if (!routerPhotoDone.value) {
        routerPhotoStepVisible.value = true
      }
      void loadRouterEvidence()
      return
    }

    if (fase === 'onu') {
      const localPreinst = buildPreinstFromClient(client.value)
      if (localPreinst) {
        preinst.value = localPreinst
        return
      }

      const sn = String(
        client.value?.installation?.smartolt?.sn
        ?? client.value?.installation?.smartolt_sn
        ?? '',
      ).trim()
      const recovered = await verifyPreinstalacionReady(clientId.value, sn || null, fasePayload)
      if (!recovered.ready) {
        redirecting.value = true
        await router.replace(fasePayload?.path ?? `/tecnico/instalaciones/${clientId.value}/atender`)
        return
      }
      preinst.value = recovered.payload?.preinstalacion ?? null
    } else if (fasePayload?.preinstalacion) {
      preinst.value = fasePayload.preinstalacion
    } else {
      preinst.value = null
    }

    if (isCompleted.value) {
      installSuccess.value = true
      preinst.value = preinst.value ?? buildPreinstFromClient(client.value)
      if (!routerPhotoDone.value) {
        routerPhotoStepVisible.value = true
      }
      void loadRouterEvidence()
      return
    }

    void loadRouterEvidence()

    if (!preinst.value) {
      redirecting.value = true
      await router.replace(`/tecnico/instalaciones/${clientId.value}/atender`)
    }
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar la preinstalación.'
  } finally {
    loading.value = false
  }
}

async function refreshPotencia(showSpinner = true) {
  if (showSpinner) {
    refreshing.value = true
    error.value = ''
    resetRxProgress()
    startRxProgress('Consultando SmartOLT…')
  }
  try {
    const { data: res } = await tecnicoInstalacion.preinstalacion(clientId.value, { poll: false })
    if (res?.data) {
      preinst.value = res.data
    }
    if (res?.message && showSpinner) {
      goToast.info(res.message)
    }
    if (showSpinner) {
      await completeRxProgress()
    }
  } catch (e) {
    const msg = e.response?.data?.message ?? 'No se pudo actualizar la lectura de potencia.'
    if (String(msg).toLowerCase().includes('ya no está autorizada')) {
      await router.replace(`/tecnico/instalaciones/${clientId.value}/atender`)
      return
    }
    if (!preinst.value) {
      error.value = msg
    } else if (showSpinner) {
      error.value = `${msg} Se muestra la última lectura guardada.`
    }
  } finally {
    if (showSpinner) {
      refreshing.value = false
      resetRxProgress()
    }
  }
}

async function applyCompletedInstall(message, res = null) {
  installSuccess.value = true
  installMessage.value = message
  if (Array.isArray(res?.summary)) {
    installSummary.value = res.summary
  }
  if (res?.data) {
    client.value = res.data
  }
  routerPhotoStepVisible.value = false
  successModalOpen.value = true
  verifyPending.value = false
  error.value = ''
}

async function recoverCompletedInstall(preferredMessage = null) {
  const check = async () => {
    const result = await verifyInstallationCompleted(clientId.value)
    return result.completed ? result : null
  }

  const recovered = await pollUntil(check, { attempts: 3, delayMs: 2000 })
  if (!recovered) return false

  if (recovered.client) {
    client.value = recovered.client
  }

  await applyCompletedInstall(
    preferredMessage ?? 'La instalación se completó correctamente (verificado en servidor).',
  )
  await loadRouterEvidence()
  return true
}

async function verifyInstallStatus() {
  if (verifying.value) return
  verifying.value = true
  error.value = ''

  try {
    const recovered = await recoverCompletedInstall()
    if (recovered) return

    await refreshPotencia(false)
    if (isCompleted.value) {
      await applyCompletedInstall('La instalación ya estaba completada.')
      return
    }

    error.value = 'Aún no se detecta la instalación completada. Revise señal e intente terminar de nuevo.'
  } finally {
    verifying.value = false
    verifyPending.value = false
  }
}

async function finalizar() {
  if (!canFinalize.value) return

  finalizing.value = true
  error.value = ''
  installMessage.value = ''
  installSummary.value = []
  resetFinalizeProgress()
  startFinalizeProgress(FINALIZE_LABELS[0])
  rotateFinalizeLabels(FINALIZE_LABELS)

  try {
    const { data: res } = await tecnicoInstalacion.finalizar(clientId.value)
    await completeFinalizeProgress()
    await applyCompletedInstall(
      res.message ?? 'Instalación realizada correctamente.',
      res,
    )
  } catch (e) {
    const steps = e.response?.data?.summary
    if (Array.isArray(steps) && steps.length) {
      installSummary.value = steps
    }

    if (await recoverCompletedInstall()) {
      return
    }

    if (isTransientNetworkError(e)) {
      verifyPending.value = true
      error.value = 'La conexión se interrumpió. Si el cliente ya tiene servicio, pulse «Verificar estado».'
      return
    }

    error.value = e.response?.data?.message ?? 'No se pudo terminar la instalación.'
  } finally {
    finalizing.value = false
    resetFinalizeProgress()
  }
}

async function verifyRouterPhotoSaved() {
  try {
    const { data } = await clientEvidenceApi.list(clientId.value)
    const items = Array.isArray(data?.data) ? data.data : []
    const router = items.find((item) => item.type === 'INSTALACION_ROUTER')
    if (!router) return false

    savedRouterUrl.value = router.thumbnail_url || router.file_url || ''
    routerPhotoFile.value = null
    routerPhotoDone.value = true
    return true
  } catch {
    return false
  }
}

async function uploadRouterPhoto() {
  if (!routerPhotoFile.value || routerPhotoUploading.value) return
  const err = validateImageFile(routerPhotoFile.value)
  if (err) {
    goToast.error(err)
    routerPhotoFile.value = null
    return
  }
  routerPhotoUploading.value = true
  try {
    const formData = new FormData()
    formData.append('image', routerPhotoFile.value)
    formData.append('type', 'INSTALACION_ROUTER')
    formData.append('origin', 'INSTALACION')
    const { data: res } = await clientEvidenceApi.upload(clientId.value, formData)
    const uploaded = res?.data ?? res
    savedRouterUrl.value = uploaded?.thumbnail_url || uploaded?.file_url || savedRouterUrl.value
    routerPhotoFile.value = null
    routerPhotoDone.value = true
    goToast.success('Foto del router guardada.')
  } catch (e) {
    const saved = isTransientNetworkError(e)
      ? await pollUntil(() => verifyRouterPhotoSaved())
      : await verifyRouterPhotoSaved()

    if (saved) {
      goToast.success('La foto del router ya estaba guardada.')
      return
    }

    goToast.apiError(e, 'No se pudo guardar la foto del router.')
  } finally {
    routerPhotoUploading.value = false
  }
}

function dismissSuccessModal() {
  successModalOpen.value = false
  routerPhotoStepVisible.value = true
}

const closingFlow = ref(false)

async function closeSuccessFlow() {
  if (closingFlow.value) return
  closingFlow.value = true
  installSuccess.value = false
  routerPhotoStepVisible.value = false
  successModalOpen.value = false

  try {
    await router.push(instalacionesListPath('finalizadas'))
  } catch (e) {
    const isRedundant = String(e?.message ?? e ?? '').includes('redundant navigation')
    if (!isRedundant) {
      window.location.assign('/tecnico/instalaciones?tab=finalizadas')
    }
  } finally {
    closingFlow.value = false
  }
}

watch(routerPhotoFile, async (file) => {
  if (!file || routerPhotoUploading.value) return
  await uploadRouterPhoto()
})

onMounted(load)
</script>

<template>
  <div class="page-content tecnico-instalacion-fase" data-module="app">
    <ModuleHeader
      eyebrow="Portal técnico · Fase 3"
      :title="pageTitle"
      subtitle="Revise potencia y active el servicio."
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push('/tecnico/instalaciones')">Volver</button>
      </template>
    </ModuleHeader>

    <TecnicoInstalacionFaseNav :client-id="clientId" :current="3" />

    <div v-if="error" class="inst-fase-alert inst-fase-alert--error mb-2 space-y-2">
      <p>{{ error }}</p>
      <button
        v-if="verifyPending"
        type="button"
        class="btn-secondary !text-xs w-full"
        :disabled="verifying"
        @click="verifyInstallStatus"
      >
        {{ verifying ? 'Verificando…' : 'Verificar estado' }}
      </button>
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

    <div v-if="loading || redirecting" class="inst-fase-loading">
      <span class="inst-fase-loading__spinner" aria-hidden="true" />
      <p>{{ redirecting ? 'Redirigiendo…' : 'Cargando instalación…' }}</p>
    </div>

    <p v-else-if="client && !preinst && !isCompleted && !installSuccess" class="inst-fase-alert inst-fase-alert--warn">
      Preinstale la ONU en la fase 2 para ver potencia y terminar.
    </p>

    <template v-else-if="client && (preinst || isCompleted || installSuccess)">
      <template v-if="preinst">
      <section class="inst-fase-panel">
        <div class="inst-fase-panel__bar" />
        <div class="inst-fase-panel__body">
          <div class="inst-fase-block__head">
            <span class="inst-fase-block__icon inst-fase-block__icon--violet" aria-hidden="true">📡</span>
            <div class="min-w-0 flex-1">
              <h2 class="inst-fase-block__title">ONU en SmartOLT</h2>
              <p class="inst-fase-block__desc">Datos de la ONU autorizada.</p>
            </div>
            <span class="inst-fase-badge inst-fase-badge--ok">Registrada</span>
          </div>

          <div class="inst-fase-sn">
            <span class="inst-fase-sn__label">Serial</span>
            <p class="inst-fase-sn__value">{{ preinst.onu?.sn ?? '—' }}</p>
          </div>

          <div class="inst-fase-grid">
            <div><span>Modelo</span><p>{{ preinst.onu?.onu_type ?? '—' }}</p></div>
            <div><span>OLT</span><p>{{ preinst.onu?.olt ?? preinst.onu?.olt_id ?? '—' }}</p></div>
            <div class="col-span-2"><span>Puerto PON</span><p>{{ preinst.onu?.board ?? '—' }} / {{ preinst.onu?.port ?? '—' }}</p></div>
          </div>
        </div>
      </section>

      <section class="inst-fase-panel">
        <div class="inst-fase-panel__bar" />
        <div class="inst-fase-panel__body">
          <div class="inst-fase-block__head">
            <span class="inst-fase-block__icon inst-fase-block__icon--green" aria-hidden="true">⚡</span>
            <div class="min-w-0 flex-1">
              <h2 class="inst-fase-block__title">Potencia óptica (Rx)</h2>
              <p class="inst-fase-block__desc">Lectura en vivo vía SmartOLT «Obtener estado».</p>
            </div>
            <button
              type="button"
              class="btn-secondary !text-[10px] !py-1 !px-2 shrink-0"
              :disabled="refreshing"
              @click="refreshPotencia(true)"
            >
              {{ refreshing ? 'Actualizando…' : 'Actualizar' }}
            </button>
          </div>

          <InstalacionProgressBar
            :visible="refreshing || rxProgressRunning"
            :progress="rxProgress"
            :label="rxProgressLabel || 'Consultando SmartOLT…'"
            variant="potencia"
          />

          <div
            v-if="rxSignal?.display || rxSignal?.onu?.has_reading || rxSignal?.olt?.has_reading"
            class="inst-fase-rx"
            :class="`inst-fase-rx--${rxTone}`"
          >
            <p v-if="rxSignal.display" class="inst-fase-rx__main">{{ rxSignal.display }}</p>
            <p class="inst-fase-rx__hint">{{ rxHint }}</p>
            <div v-if="rxSignal.onu?.has_reading || rxSignal.olt?.has_reading" class="inst-fase-grid mt-2">
              <div><span>Rx ONU</span><p>{{ rxSignal.onu?.display ?? '—' }}</p></div>
              <div><span>Rx OLT</span><p>{{ rxSignal.olt?.display ?? '—' }}</p></div>
            </div>
            <p v-if="rxSignal.threshold_dbm" class="inst-fase-rx__hint mt-1">
              Umbral: &gt; {{ rxSignal.threshold_dbm }} dBm
            </p>
          </div>
          <p v-else class="inst-fase-block__desc">Sin lectura aún. Pulse Actualizar para consultar la ONU autorizada.</p>
        </div>
      </section>
      </template>

      <div v-if="needsRouterPhoto" class="inst-fase-panel">
        <div class="inst-fase-panel__bar" />
        <div class="inst-fase-panel__body">
          <div class="inst-fase-block__head">
            <span class="inst-fase-block__icon" aria-hidden="true">📷</span>
            <div>
              <h2 class="inst-fase-block__title">Foto del router</h2>
              <p class="inst-fase-block__desc">Obligatoria — equipo entregado al cliente.</p>
            </div>
            <span v-if="routerPhotoDone" class="inst-fase-block__head-meta">✓</span>
          </div>

          <p v-if="installMessage && !successModalOpen" class="inst-fase-block__desc text-green-700 mb-2">{{ installMessage }}</p>

          <InitialEvidenceCard
            title="Router"
            v-model="routerPhotoFile"
            input-id="router-photo-final"
            :existing-image-url="savedRouterUrl"
            existing-image-label="Foto guardada"
            :disabled="routerPhotoUploading"
            compact
            upload-only
            preview-modal
            hide-title
          />

          <p v-if="routerPhotoUploading" class="inst-fase-block__desc text-indigo-700 mt-2">
            Guardando foto del router…
          </p>
        </div>
      </div>

      <div v-else-if="showCompletedSummary" class="inst-fase-panel">
        <div class="inst-fase-panel__bar" />
        <div class="inst-fase-panel__body">
          <div class="inst-fase-block__head">
            <span class="inst-fase-block__head-meta text-lg">✓</span>
            <div>
              <h2 class="inst-fase-block__title text-green-800">Instalación completada</h2>
              <p class="inst-fase-block__desc">Foto del router guardada. El cliente ya tiene servicio activo.</p>
            </div>
          </div>

          <InitialEvidenceCard
            v-if="savedRouterUrl"
            title="Router"
            :model-value="null"
            input-id="router-photo-done"
            :existing-image-url="savedRouterUrl"
            existing-image-label="Foto guardada"
            compact
            upload-only
            preview-modal
            hide-title
            disabled
          />

          <button
            type="button"
            class="inst-fase-cta !mt-2"
            :disabled="closingFlow"
            @click="closeSuccessFlow"
          >
            {{ closingFlow ? 'Saliendo…' : 'Cerrar instalación' }}
          </button>
        </div>
      </div>

      <template v-else-if="!isCompleted && !installSuccess">
        <InstalacionProgressBar
          :visible="finalizing || finalizeProgressRunning"
          :progress="finalizeProgress"
          :label="finalizeProgressLabel || 'Terminando instalación…'"
          variant="finalizar"
        />

        <button
          type="button"
          class="inst-fase-cta"
          :disabled="!canFinalize || finalizing"
          @click="finalizar"
        >
          {{ finalizing ? (finalizeProgressLabel || 'Terminando…') : 'Terminar instalación' }}
        </button>
      </template>
    </template>

    <InstallationSuccessModal
      :open="successModalOpen"
      :message="installMessage"
      :summary="installSummary"
      @close="dismissSuccessModal"
      @continue="dismissSuccessModal"
    />
  </div>
</template>

