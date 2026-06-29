<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import TecnicoInstalacionFaseNav from '@/components/tecnico/TecnicoInstalacionFaseNav.vue'
import InitialEvidenceCard from '@/components/clientes/InitialEvidenceCard.vue'
import LocationMapModal from '@/components/ui/LocationMapModal.vue'
import installationsApi from '@/services/installations'
import clientEvidenceApi, { validateImageFile } from '@/services/clientEvidence'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'
import { extractApiMessage } from '@/composables/useGoToast'
import {
  isTransientNetworkError,
  pollUntil,
  verifyEvidenciasReady,
} from '@/composables/useTecnicoInstallRecovery'

const route = useRoute()
const router = useRouter()

const clientId = computed(() => route.params.id)
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const client = ref(null)
const evidenciasStatus = ref(null)
const gdAvailable = ref(true)

const fachadaFile = ref(null)
const ctoFile = ref(null)
const savedFachadaUrl = ref('')
const savedCtoUrl = ref('')
const mapOpen = ref(false)
const lat = ref('')
const lng = ref('')
const ubicacionConfirmada = ref(false)

const clientLabel = computed(() => client.value?.codigo || client.value?.documento || '')

const checks = computed(() => evidenciasStatus.value?.checks ?? {})
const hasCoords = computed(() => Boolean(lat.value && lng.value))
const canContinue = computed(() => {
  const fachadaOk = checks.value.fachada?.ok || Boolean(fachadaFile.value)
  const ctoOk = checks.value.cto?.ok || Boolean(ctoFile.value)
  return fachadaOk && ctoOk && hasCoords.value && ubicacionConfirmada.value
})

async function loadCapabilities() {
  try {
    const { data } = await clientEvidenceApi.capabilities()
    gdAvailable.value = data.data?.available ?? true
  } catch {
    gdAvailable.value = true
  }
}

async function loadSavedEvidence() {
  try {
    const { data } = await clientEvidenceApi.list(clientId.value)
    const items = Array.isArray(data?.data) ? data.data : []
    const latestByType = (type) => items.find((item) => item.type === type) ?? null
    const fachada = latestByType('INSTALACION_FACHADA')
    const cto = latestByType('INSTALACION_CTO')
    savedFachadaUrl.value = fachada?.thumbnail_url || fachada?.file_url || ''
    savedCtoUrl.value = cto?.thumbnail_url || cto?.file_url || ''
  } catch {
    savedFachadaUrl.value = ''
    savedCtoUrl.value = ''
  }
}

async function load() {
  loading.value = true
  error.value = ''
  ubicacionConfirmada.value = false
  try {
    const [clientRes, statusRes] = await Promise.all([
      installationsApi.show(clientId.value),
      tecnicoInstalacion.evidenciasStatus(clientId.value),
    ])
    client.value = clientRes.data.data
    evidenciasStatus.value = statusRes.data.data

    lat.value = String(
      statusRes.data.data?.checks?.gps?.latitud
        ?? client.value?.latitud
        ?? client.value?.installation?.latitud_instalacion
        ?? '',
    )
    lng.value = String(
      statusRes.data.data?.checks?.gps?.longitud
        ?? client.value?.longitud
        ?? client.value?.installation?.longitud_instalacion
        ?? '',
    )

    await loadSavedEvidence()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar la instalación.'
  } finally {
    loading.value = false
  }
}

function humanizeUploadError(e, label) {
  const raw = extractApiMessage(e, '')
  const lower = raw.toLowerCase()
  if (lower.includes('failed to upload')) {
    return `No se pudo subir ${label}. La foto puede ser muy pesada (máx. 8 MB) o el formato no es válido (JPG, PNG o WebP).`
  }
  if (raw) return raw
  return `No se pudo subir ${label}.`
}

async function uploadIfNeeded(type, file, label) {
  if (!file) return

  const err = validateImageFile(file)
  if (err) throw new Error(err)

  const formData = new FormData()
  formData.append('image', file)
  formData.append('type', type)
  formData.append('origin', 'INSTALACION')
  try {
    await clientEvidenceApi.upload(clientId.value, formData)
  } catch (e) {
    throw new Error(humanizeUploadError(e, label))
  }
}

function openMap() {
  mapOpen.value = true
}

function confirmarUbicacion() {
  if (!hasCoords.value) {
    error.value = 'Sin coordenadas. Use Editar mapa.'
    return
  }
  ubicacionConfirmada.value = true
  error.value = ''
}

function onMapConfirm(coords) {
  lat.value = coords.lat
  lng.value = coords.lng
  ubicacionConfirmada.value = false
  mapOpen.value = false
}

async function continuar() {
  if (!canContinue.value) {
    if (!ubicacionConfirmada.value) {
      error.value = 'Confirme la ubicación para continuar.'
    } else {
      error.value = 'Complete fachada, CTO y ubicación.'
    }
    return
  }

  saving.value = true
  error.value = ''
  try {
    await uploadIfNeeded('INSTALACION_FACHADA', fachadaFile.value, 'la foto de fachada')
    await uploadIfNeeded('INSTALACION_CTO', ctoFile.value, 'la foto de CTO')

    await tecnicoInstalacion.completarEvidencias(clientId.value, {
      latitud: parseFloat(lat.value),
      longitud: parseFloat(lng.value),
    })

    router.push(`/tecnico/instalaciones/${clientId.value}/atender`)
  } catch (e) {
    const ready = isTransientNetworkError(e)
      ? await pollUntil(() => verifyEvidenciasReady(clientId.value))
      : await verifyEvidenciasReady(clientId.value)

    if (ready) {
      router.push(`/tecnico/instalaciones/${clientId.value}/atender`)
      return
    }

    error.value = e.message ?? extractApiMessage(e, 'No se pudieron guardar las evidencias.')
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await loadCapabilities()
  await load()
})
</script>

<template>
  <div class="page-content tecnico-instalacion-fase" data-module="app">
    <ModuleHeader
      v-if="client"
      eyebrow="Portal técnico · Fase 1"
      :title="`Evidencias — ${clientLabel}`"
      subtitle="Fotos de campo y ubicación GPS."
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push('/tecnico/instalaciones')">Volver</button>
      </template>
    </ModuleHeader>

    <TecnicoInstalacionFaseNav v-if="client" :client-id="clientId" :current="1" />

    <div v-if="loading" class="text-center py-8 text-gray-400 text-sm">Cargando…</div>

    <template v-else-if="client">
      <section class="inst-fase-panel">
        <div class="inst-fase-panel__bar" />
        <div class="inst-fase-panel__body">
          <div class="inst-fase-block">
            <div class="inst-fase-block__head">
              <span class="inst-fase-block__icon" aria-hidden="true">📷</span>
              <div>
                <h2 class="inst-fase-block__title">Foto fachada</h2>
                <p class="inst-fase-block__desc">Fachada del domicilio.</p>
              </div>
              <span v-if="checks.fachada?.ok" class="inst-fase-block__head-meta">✓</span>
            </div>
            <InitialEvidenceCard
              title="Fachada"
              v-model="fachadaFile"
              input-id="evidencia-fachada"
              :gd-available="gdAvailable"
              :existing-image-url="savedFachadaUrl"
              existing-image-label="Foto guardada"
              compact
              upload-only
              preview-modal
              hide-title
            />
          </div>

          <div class="inst-fase-block">
            <div class="inst-fase-block__head">
              <span class="inst-fase-block__icon inst-fase-block__icon--green" aria-hidden="true">📦</span>
              <div>
                <h2 class="inst-fase-block__title">Foto caja / CTO</h2>
                <p class="inst-fase-block__desc">Punto de conexión en red.</p>
              </div>
              <span v-if="checks.cto?.ok" class="inst-fase-block__head-meta">✓</span>
            </div>
            <InitialEvidenceCard
              title="CTO"
              v-model="ctoFile"
              input-id="evidencia-cto"
              :gd-available="gdAvailable"
              :existing-image-url="savedCtoUrl"
              existing-image-label="Foto guardada"
              compact
              upload-only
              preview-modal
              hide-title
            />
          </div>

          <div class="inst-fase-block">
            <div class="inst-fase-block__head">
              <span class="inst-fase-block__icon inst-fase-block__icon--amber" aria-hidden="true">📍</span>
              <div>
                <h2 class="inst-fase-block__title">Ubicación GPS</h2>
                <p class="inst-fase-block__desc">Confirme que el punto es correcto.</p>
              </div>
              <span v-if="ubicacionConfirmada" class="inst-fase-block__head-meta">✓</span>
            </div>

            <span
              class="inst-fase-gps-coords"
              :class="{ 'inst-fase-gps-coords--warn': !hasCoords }"
            >
              {{ hasCoords ? `${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)}` : 'Sin coordenadas' }}
            </span>

            <div class="inst-fase-gps-actions">
              <button
                type="button"
                class="btn-primary !text-xs flex-1"
                :class="{ 'opacity-60': ubicacionConfirmada }"
                :disabled="!hasCoords || ubicacionConfirmada"
                @click="confirmarUbicacion"
              >
                {{ ubicacionConfirmada ? 'Confirmada' : 'Confirmar ubicación' }}
              </button>
              <button type="button" class="btn-secondary !text-xs shrink-0" @click="openMap">
                Editar mapa
              </button>
            </div>
          </div>

          <p v-if="error" class="inst-fase-alert inst-fase-alert--error">{{ error }}</p>
        </div>
      </section>

      <button
        type="button"
        class="inst-fase-cta"
        :disabled="saving || !canContinue"
        @click="continuar"
      >
        {{ saving ? 'Guardando…' : 'Continuar a fase 2' }}
      </button>
    </template>

    <LocationMapModal
      :open="mapOpen"
      :lat="lat"
      :lng="lng"
      @close="mapOpen = false"
      @confirm="onMapConfirm"
    />
  </div>
</template>
