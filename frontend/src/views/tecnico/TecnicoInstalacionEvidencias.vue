<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import InitialEvidenceCard from '@/components/clientes/InitialEvidenceCard.vue'
import LocationMapModal from '@/components/ui/LocationMapModal.vue'
import installationsApi from '@/services/installations'
import clientEvidenceApi, { validateImageFile } from '@/services/clientEvidence'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'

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
const mapOpen = ref(false)
const lat = ref('')
const lng = ref('')

const checks = computed(() => evidenciasStatus.value?.checks ?? {})
const canContinue = computed(() => {
  const fachadaOk = checks.value.fachada?.ok || Boolean(fachadaFile.value)
  const ctoOk = checks.value.cto?.ok || Boolean(ctoFile.value)
  const gpsOk = checks.value.gps?.ok || (lat.value && lng.value)
  return fachadaOk && ctoOk && gpsOk
})

async function loadCapabilities() {
  try {
    const { data } = await clientEvidenceApi.capabilities()
    gdAvailable.value = data.data?.available ?? true
  } catch {
    gdAvailable.value = true
  }
}

async function load() {
  loading.value = true
  error.value = ''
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

    if (statusRes.data.data?.ready_for_onu && statusRes.data.data?.marked_complete) {
      const { data: faseRes } = await tecnicoInstalacion.fase(clientId.value)
      router.replace(faseRes.data?.path ?? `/tecnico/instalaciones/${clientId.value}/atender`)
    }
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar la instalación.'
  } finally {
    loading.value = false
  }
}

async function uploadIfNeeded(type, file) {
  if (!file) return

  const err = validateImageFile(file)
  if (err) throw new Error(err)

  const formData = new FormData()
  formData.append('image', file)
  formData.append('type', type)
  formData.append('origin', 'INSTALACION')
  await clientEvidenceApi.upload(clientId.value, formData)
}

function openMap() {
  mapOpen.value = true
}

function onMapConfirm(coords) {
  lat.value = coords.lat
  lng.value = coords.lng
  mapOpen.value = false
}

async function continuar() {
  if (!canContinue.value) {
    error.value = 'Complete fachada, caja/CTO y ubicación GPS.'
    return
  }

  saving.value = true
  error.value = ''
  try {
    await uploadIfNeeded('INSTALACION_FACHADA', fachadaFile.value)
    await uploadIfNeeded('INSTALACION_CTO', ctoFile.value)

    await tecnicoInstalacion.completarEvidencias(clientId.value, {
      latitud: parseFloat(lat.value),
      longitud: parseFloat(lng.value),
    })

    router.push(`/tecnico/instalaciones/${clientId.value}/atender`)
  } catch (e) {
    error.value = e.response?.data?.message ?? e.message ?? 'No se pudieron guardar las evidencias.'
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
  <div class="page-content max-w-lg mx-auto pb-24" data-module="app">
    <nav class="text-[11px] text-gray-400 mb-2">
      <button type="button" class="hover:text-primary" @click="router.push('/tecnico/inicio')">Portal técnico</button>
      <span class="mx-1">/</span>
      <button type="button" class="hover:text-primary" @click="router.push('/tecnico/instalaciones')">Mis instalaciones</button>
      <span class="mx-1">/</span>
      <span class="text-gray-600">Evidencias</span>
    </nav>

    <ModuleHeader
      v-if="client"
      eyebrow="Portal técnico"
      :title="`Evidencias — ${client.codigo || client.documento}`"
      subtitle="Registre fachada, caja/CTO y ubicación GPS antes de escanear la ONU."
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push('/tecnico/instalaciones')">Volver</button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error mb-3">{{ error }}</div>
    <div v-if="loading" class="text-center py-12 text-gray-400 text-sm">Cargando…</div>

    <template v-else-if="client">
      <section class="card-compact mb-4">
        <h2 class="text-lg font-semibold text-gray-900">{{ client.nombre_razon_social }}</h2>
        <p class="text-sm text-gray-600 mt-1">{{ client.direccion }}</p>
      </section>

      <section class="card-compact mb-4 space-y-4">
        <div>
          <p class="text-sm font-medium text-gray-900 mb-1">1. Foto fachada</p>
          <p v-if="checks.fachada?.ok" class="text-xs text-green-700 mb-2">✓ Ya registrada</p>
          <InitialEvidenceCard
            v-else
            title="Fachada del domicilio"
            help-text="Tome una foto clara de la fachada donde se instaló el servicio."
            v-model="fachadaFile"
            input-id="evidencia-fachada"
            :gd-available="gdAvailable"
            compact
          />
        </div>

        <div>
          <p class="text-sm font-medium text-gray-900 mb-1">2. Foto caja / CTO</p>
          <p v-if="checks.cto?.ok" class="text-xs text-green-700 mb-2">✓ Ya registrada</p>
          <InitialEvidenceCard
            v-else
            title="Poste o caja terminal"
            help-text="Fotografía del punto de conexión en la red (CTO o caja)."
            v-model="ctoFile"
            input-id="evidencia-cto"
            :gd-available="gdAvailable"
            compact
          />
        </div>

        <div>
          <p class="text-sm font-medium text-gray-900 mb-1">3. Ubicación GPS</p>
          <p class="text-xs text-gray-500 mb-2">Marque el punto exacto del domicilio en el mapa.</p>
          <div class="flex flex-wrap items-center gap-2 text-xs text-gray-600 mb-2">
            <span v-if="lat && lng">Lat {{ lat }}, Lng {{ lng }}</span>
            <span v-else class="text-amber-700">Sin coordenadas</span>
          </div>
          <button type="button" class="btn-secondary !text-xs" @click="openMap">
            {{ lat && lng ? 'Ajustar ubicación' : 'Marcar en mapa' }}
          </button>
        </div>
      </section>

      <button
        type="button"
        class="btn-primary w-full !py-3 !text-sm font-semibold"
        :disabled="saving || !canContinue"
        @click="continuar"
      >
        {{ saving ? 'Guardando…' : 'Continuar a escaneo ONU' }}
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
