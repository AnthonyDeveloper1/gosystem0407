<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import InstallationSuccessModal from '@/components/tecnico/InstallationSuccessModal.vue'
import InitialEvidenceCard from '@/components/clientes/InitialEvidenceCard.vue'
import installationsApi from '@/services/installations'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'
import clientEvidenceApi, { validateImageFile } from '@/services/clientEvidence'
import { useGoToast } from '@/composables/useGoToast'

const route = useRoute()
const router = useRouter()
const goToast = useGoToast()
const clientId = computed(() => route.params.id)

const loading = ref(true)
const refreshing = ref(false)
const finalizing = ref(false)
const error = ref('')
const client = ref(null)
const preinst = ref(null)

const installSuccess = ref(false)
const installMessage = ref('')
const installSummary = ref([])
const successModalOpen = ref(false)
const showRouterPhotoStep = ref(false)
const routerPhotoFile = ref(null)
const routerPhotoUploading = ref(false)
const routerPhotoDone = ref(false)

const rxSignal = computed(() => preinst.value?.rx_signal ?? null)
const canFinalize = computed(() => Boolean(preinst.value?.can_finalize) && !finalizing.value)
const isCompleted = computed(() => client.value?.installation?.estado === 'completado')

function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [{ data: clientRes }, { data: faseRes }] = await Promise.all([
      installationsApi.show(clientId.value),
      tecnicoInstalacion.fase(clientId.value),
    ])
    client.value = clientRes.data

    if (faseRes.data?.fase === 'evidencias') {
      router.replace(`/tecnico/instalaciones/${clientId.value}/evidencias`)
      return
    }
    if (faseRes.data?.fase === 'onu') {
      router.replace(`/tecnico/instalaciones/${clientId.value}/atender`)
      return
    }
    if (faseRes.data?.preinstalacion) {
      preinst.value = faseRes.data.preinstalacion
    }

    if (isCompleted.value) {
      return
    }

    await refreshPotencia(false)
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar la preinstalación.'
  } finally {
    loading.value = false
  }
}

async function refreshPotencia(showSpinner = true) {
  if (showSpinner) refreshing.value = true
  if (showSpinner) error.value = ''
  try {
    const { data: res } = await tecnicoInstalacion.preinstalacion(clientId.value)
    if (res?.data) {
      preinst.value = res.data
    }
  } catch (e) {
    const msg = e.response?.data?.message ?? 'No se pudo actualizar la lectura de potencia.'
    if (!preinst.value) {
      error.value = msg
    } else if (showSpinner) {
      error.value = `${msg} Se muestra la última lectura guardada.`
    }
  } finally {
    refreshing.value = false
  }
}

async function finalizar() {
  if (!canFinalize.value) return

  finalizing.value = true
  error.value = ''
  installMessage.value = ''
  installSummary.value = []

  try {
    const { data: res } = await tecnicoInstalacion.finalizar(clientId.value)
    installSuccess.value = true
    installMessage.value = res.message ?? 'Instalación realizada correctamente.'
    installSummary.value = Array.isArray(res.summary) ? res.summary : []
    client.value = res.data ?? client.value
    successModalOpen.value = true
    showRouterPhotoStep.value = true
  } catch (e) {
    const steps = e.response?.data?.summary
    if (Array.isArray(steps) && steps.length) {
      installSummary.value = steps
    }
    error.value = e.response?.data?.message ?? 'No se pudo terminar la instalación.'
  } finally {
    finalizing.value = false
  }
}

async function uploadRouterPhoto() {
  if (!routerPhotoFile.value || routerPhotoDone.value) return
  const err = validateImageFile(routerPhotoFile.value)
  if (err) {
    goToast.error(err)
    return
  }
  routerPhotoUploading.value = true
  try {
    const formData = new FormData()
    formData.append('image', routerPhotoFile.value)
    formData.append('type', 'INSTALACION_ROUTER')
    formData.append('origin', 'INSTALACION')
    await clientEvidenceApi.upload(clientId.value, formData)
    routerPhotoDone.value = true
    goToast.success('Foto del router guardada.')
  } catch (e) {
    goToast.apiError(e, 'No se pudo guardar la foto del router.')
  } finally {
    routerPhotoUploading.value = false
  }
}

function closeSuccessFlow() {
  successModalOpen.value = false
  router.push('/tecnico/instalaciones')
}

onMounted(load)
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
      eyebrow="Portal técnico · Fase 3"
      :title="`Instalar — ${client.codigo || client.documento}`"
      subtitle="Verifique potencia óptica. Solo al confirmar se crea MikroTik y se activa el cliente."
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

    <template v-else-if="client && preinst">
      <section class="card-compact mb-4">
        <p class="text-xs text-gray-500 uppercase tracking-wide mb-2">Cliente</p>
        <h2 class="text-lg font-semibold text-gray-900">{{ client.nombre_razon_social }}</h2>
        <p class="text-sm text-gray-600 mt-1">DNI {{ client.documento }}</p>
        <div class="flex flex-wrap gap-2 mt-3">
          <span class="chip">{{ client.plan?.nombre ?? 'Sin plan' }}</span>
          <span class="chip">{{ formatMoney(client.precio_referencia) }}</span>
        </div>
      </section>

      <section class="card-compact mb-4 border border-indigo-100 bg-indigo-50/30 space-y-3">
        <div class="flex items-center justify-between gap-2">
          <p class="text-sm font-semibold text-gray-900">SmartOLT — ONU autorizada</p>
          <span class="text-[10px] uppercase tracking-wide px-2 py-0.5 rounded-full bg-green-100 text-green-800">Registrada</span>
        </div>

        <div class="bg-white rounded-xl border border-gray-100 p-3 grid grid-cols-2 gap-2 text-xs">
          <div>
            <span class="text-gray-500 block">Serial</span>
            <p class="font-mono font-bold text-sm break-all">{{ preinst.onu?.sn ?? '—' }}</p>
          </div>
          <div>
            <span class="text-gray-500 block">Modelo</span>
            <p class="font-medium">{{ preinst.onu?.onu_type ?? '—' }}</p>
          </div>
          <div>
            <span class="text-gray-500 block">OLT</span>
            <p>{{ preinst.onu?.olt ?? preinst.onu?.olt_id ?? '—' }}</p>
          </div>
          <div>
            <span class="text-gray-500 block">Puerto PON</span>
            <p>{{ preinst.onu?.board ?? '—' }} / {{ preinst.onu?.port ?? '—' }}</p>
          </div>
        </div>
      </section>

      <section class="card-compact mb-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
          <p class="text-sm font-semibold text-gray-900">Potencia óptica (Rx)</p>
          <button
            type="button"
            class="btn-secondary !text-xs !py-1"
            :disabled="refreshing"
            @click="refreshPotencia(true)"
          >
            {{ refreshing ? 'Actualizando…' : 'Actualizar lectura' }}
          </button>
        </div>

        <div
          v-if="rxSignal?.display || rxSignal?.onu?.has_reading || rxSignal?.olt?.has_reading"
          class="rounded-xl border px-4 py-3 text-sm"
          :class="rxSignal.ok ? 'border-green-200 bg-green-50 text-green-900' : rxSignal.has_both_readings ? 'border-red-200 bg-red-50 text-red-900' : 'border-amber-200 bg-amber-50 text-amber-900'"
        >
          <p v-if="rxSignal.display" class="font-semibold">{{ rxSignal.display }}</p>
          <p v-if="rxSignal.ok" class="text-xs mt-1">Potencia dentro del rango permitido.</p>
          <p v-else-if="rxSignal.has_both_readings" class="text-xs mt-1">
            Potencia fuera de rango. Revise empalmes y fibra en campo, luego pulse <strong>Actualizar lectura</strong>.
          </p>
          <p v-else-if="rxSignal.has_reading" class="text-xs mt-1">
            Lectura parcial. Espere a que SmartOLT reporte ambas señales (ONU y OLT) y actualice.
          </p>
          <p v-else class="text-xs mt-1">
            Sin lectura aún. Espere unos segundos tras autorizar y actualice.
          </p>
          <div v-if="rxSignal.onu?.has_reading || rxSignal.olt?.has_reading" class="grid grid-cols-2 gap-2 text-[11px] mt-2 opacity-90">
            <div>
              <span class="text-gray-500">Rx ONU</span>
              <p class="font-medium">{{ rxSignal.onu?.display ?? '—' }}</p>
            </div>
            <div>
              <span class="text-gray-500">Rx OLT</span>
              <p class="font-medium">{{ rxSignal.olt?.display ?? '—' }}</p>
            </div>
          </div>
          <p class="text-[11px] mt-2 opacity-80">
            Umbral: ambas lecturas mejores que {{ rxSignal.threshold_dbm }} dBm.
          </p>
        </div>
        <p v-else class="text-xs text-gray-500">
          Pulse <strong>Actualizar lectura</strong> para obtener la potencia desde SmartOLT.
        </p>
      </section>

      <div v-if="installSuccess && showRouterPhotoStep" class="card-compact mb-4 border border-blue-100 bg-blue-50/50 space-y-3">
        <div>
          <p class="text-sm font-semibold text-gray-900">Foto del router (opcional)</p>
        </div>
        <InitialEvidenceCard
          v-if="!routerPhotoDone"
          title="Router / ONT entregado"
          v-model="routerPhotoFile"
          input-id="router-photo-final"
          compact
        />
        <p v-else class="text-xs text-green-700">✓ Foto del router registrada</p>
        <div class="flex gap-2">
          <button
            v-if="!routerPhotoDone"
            type="button"
            class="btn-secondary !text-xs flex-1"
            :disabled="!routerPhotoFile || routerPhotoUploading"
            @click="uploadRouterPhoto"
          >
            {{ routerPhotoUploading ? 'Guardando…' : 'Guardar foto' }}
          </button>
          <button type="button" class="btn-primary !text-xs flex-1" @click="closeSuccessFlow">
            Volver al listado
          </button>
        </div>
      </div>

      <template v-else-if="!isCompleted && !installSuccess">
        <button
          type="button"
          class="btn-primary w-full !py-3 !text-sm font-semibold mb-2"
          :disabled="!canFinalize"
          @click="finalizar"
        >
          {{ finalizing ? 'Terminando instalación…' : 'Proceder a terminar instalación' }}
        </button>
        <button
          type="button"
          class="btn-secondary w-full !text-xs"
          @click="router.push(`/tecnico/instalaciones/${clientId}/atender`)"
        >
          Volver a escanear ONU
        </button>
      </template>

      <div v-else-if="isCompleted" class="card-compact text-sm text-green-800 bg-green-50 border border-green-100">
        Instalación completada. El cliente ya tiene servicio activo.
        <button type="button" class="btn-secondary !text-xs w-full mt-3" @click="router.push('/tecnico/instalaciones')">
          Volver al listado
        </button>
      </div>
    </template>

    <InstallationSuccessModal
      :open="successModalOpen"
      :message="installMessage"
      :summary="installSummary"
      @close="successModalOpen = false"
      @continue="successModalOpen = false"
    />
  </div>
</template>

<style scoped>
.chip {
  @apply inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-medium bg-gray-100 text-gray-700 border border-gray-200;
}
</style>
