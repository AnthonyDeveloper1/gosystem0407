<script setup>
import { ref, computed, onMounted } from 'vue'
import { useAuthStore } from '@/store/auth'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import EvidencePhotoPicker from '@/components/clientes/EvidencePhotoPicker.vue'
import clientEvidenceApi, { EVIDENCE_TYPE_OPTIONS, validateImageFile } from '@/services/clientEvidence'
import { formatDateTimeLima } from '@/utils/dateFormat'

const props = defineProps({
  clientId: { type: [String, Number], required: true },
})

const auth = useAuthStore()
const canDelete = computed(() => auth.hasRole(['admin', 'supervisor']))

const items = ref([])
const salesContext = ref(null)
const installationContext = ref(null)
const loading = ref(true)
const error = ref('')
const gdAvailable = ref(true)

const uploadOpen = ref(false)
const uploadFile = ref(null)
const uploadType = ref('INSTALACION_FACHADA')
const uploadDescription = ref('')
const uploading = ref(false)
const uploadError = ref('')
const successMsg = ref('')

const detailOpen = ref(false)
const selected = ref(null)

const commercialItems = computed(() =>
  items.value.filter((item) => item.origin === 'REGISTRO' || item.type.startsWith('REGISTRO_'))
)

const technicalItems = computed(() =>
  items.value.filter((item) => item.origin === 'INSTALACION' || item.type.startsWith('INSTALACION_'))
)

const otherItems = computed(() =>
  items.value.filter((item) => !commercialItems.value.includes(item) && !technicalItems.value.includes(item))
)

const selectedTypeOption = computed(() =>
  EVIDENCE_TYPE_OPTIONS.find((o) => o.value === uploadType.value) ?? EVIDENCE_TYPE_OPTIONS[0]
)

const installationGpsUrl = computed(() => {
  const ctx = installationContext.value
  if (!ctx?.latitud_instalacion || !ctx?.longitud_instalacion) return null
  return `https://www.google.com/maps?q=${ctx.latitud_instalacion},${ctx.longitud_instalacion}`
})

const salesGpsUrl = computed(() => {
  const ctx = salesContext.value
  if (!ctx?.latitud || !ctx?.longitud) return null
  return `https://www.google.com/maps?q=${ctx.latitud},${ctx.longitud}`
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
    const { data } = await clientEvidenceApi.list(props.clientId)
    items.value = data.data ?? []
    salesContext.value = data.sales_context ?? null
    installationContext.value = data.installation_context ?? null
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar las evidencias.'
    items.value = []
    salesContext.value = null
    installationContext.value = null
  } finally {
    loading.value = false
  }
}

function openDetail(item) {
  selected.value = item
  detailOpen.value = true
}

function closeDetail() {
  detailOpen.value = false
  selected.value = null
}

function openUpload() {
  uploadFile.value = null
  uploadType.value = 'INSTALACION_FACHADA'
  uploadDescription.value = ''
  uploadError.value = ''
  uploadOpen.value = true
}

function closeUpload() {
  uploadOpen.value = false
}

async function submitUpload() {
  uploadError.value = ''
  successMsg.value = ''

  const err = validateImageFile(uploadFile.value)
  if (err) {
    uploadError.value = err
    return
  }

  if (!gdAvailable.value) {
    uploadError.value = 'No se pudo procesar la imagen porque el servidor no tiene GD/Imagick habilitado.'
    return
  }

  const opt = selectedTypeOption.value
  const formData = new FormData()
  formData.append('image', uploadFile.value)
  formData.append('type', opt.value)
  formData.append('origin', opt.origin)
  if (uploadDescription.value.trim()) {
    formData.append('description', uploadDescription.value.trim())
  }

  uploading.value = true
  try {
    const { data } = await clientEvidenceApi.upload(props.clientId, formData)
    successMsg.value = data.message ?? 'Evidencia guardada correctamente.'
    closeUpload()
    await load()
  } catch (e) {
    uploadError.value = e.response?.data?.message ?? 'No se pudo guardar la evidencia.'
  } finally {
    uploading.value = false
  }
}

function downloadEvidence(item) {
  const link = document.createElement('a')
  link.href = item.file_url
  link.download = item.file_name || 'evidencia.webp'
  link.target = '_blank'
  link.rel = 'noopener'
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
}

async function removeEvidence(item) {
  if (!canDelete.value || !confirm(`¿Eliminar evidencia "${item.title}"?`)) return
  try {
    await clientEvidenceApi.remove(props.clientId, item.id)
    successMsg.value = 'Evidencia eliminada.'
    closeDetail()
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo eliminar la evidencia.'
  }
}

onMounted(async () => {
  await loadCapabilities()
  await load()
})
</script>

<template>
  <div class="client-evidencias-tab client-tab-content">
    <header class="section-card-header flex flex-wrap items-center justify-between gap-3 mb-4">
      <div class="section-card-header__main">
        <SectionHeaderIcon title="Evidencias del cliente" />
        <h3 class="section-card-title">Evidencias del cliente</h3>
      </div>
      <button type="button" class="btn-primary !text-xs !py-2 !px-3" @click="openUpload">
        Subir evidencia
      </button>
    </header>

    <p v-if="successMsg" class="text-xs text-green-700 bg-green-50 border border-green-200 rounded px-3 py-2 mb-3">
      {{ successMsg }}
    </p>
    <p v-if="error" class="alert-error mb-3">{{ error }}</p>

    <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando evidencias...</div>

    <template v-else>
      <section class="client-evidencias-tab__section">
        <h4 class="client-evidencias-tab__section-title">A) Evidencias comerciales / venta</h4>
        <div v-if="salesContext" class="client-evidencias-tab__context">
          <p v-if="salesContext.registered_by_name"><span>Vendedora:</span> {{ salesContext.registered_by_name }}</p>
          <p v-if="salesContext.created_at"><span>Fecha registro prospecto:</span> {{ salesContext.created_at }}</p>
          <p v-if="salesContext.direccion"><span>Dirección venta:</span> {{ salesContext.direccion }}</p>
          <p v-if="salesContext.referencia"><span>Referencia:</span> {{ salesContext.referencia }}</p>
          <p v-if="salesContext.zona"><span>Zona:</span> {{ salesContext.zona }}</p>
          <p v-if="salesContext.latitud && salesContext.longitud" class="font-mono text-[11px]">
            <span>GPS venta:</span> {{ salesContext.latitud }}, {{ salesContext.longitud }}
            <a
              v-if="salesGpsUrl"
              :href="salesGpsUrl"
              target="_blank"
              rel="noopener noreferrer"
              class="client-evidencias-tab__map-link"
            >Ver en mapa</a>
          </p>
        </div>

        <div v-if="commercialItems.length === 0" class="client-evidencias-tab__empty">
          No hay evidencias comerciales registradas en la ficha del cliente.
        </div>
        <div v-else class="client-evidencias-tab__grid">
          <article v-for="item in commercialItems" :key="item.id" class="client-evidencias-tab__card">
            <button type="button" class="client-evidencias-tab__thumb-btn" @click="openDetail(item)">
              <img :src="item.thumbnail_url || item.file_url" :alt="item.title" class="client-evidencias-tab__thumb" loading="lazy" />
            </button>
            <div class="client-evidencias-tab__meta">
              <p class="font-medium text-sm text-gray-900 truncate">{{ item.title }}</p>
              <p class="text-[11px] text-gray-500">{{ item.type_label }}</p>
              <p class="text-[11px] text-gray-400">{{ formatDateTimeLima(item.created_at) }}</p>
              <p v-if="item.created_by" class="text-[11px] text-gray-400 truncate">{{ item.created_by }}</p>
            </div>
          </article>
        </div>
      </section>

      <section class="client-evidencias-tab__section">
        <h4 class="client-evidencias-tab__section-title">B) Evidencias técnicas / instalación</h4>
        <div v-if="installationContext" class="client-evidencias-tab__context">
          <p v-if="installationContext.tecnico_name"><span>Técnico:</span> {{ installationContext.tecnico_name }}</p>
          <p v-if="installationContext.finalized_by_name"><span>Finalizado por:</span> {{ installationContext.finalized_by_name }}</p>
          <p v-if="installationContext.finalized_at || installationContext.instalado_at">
            <span>Fecha instalación:</span> {{ installationContext.finalized_at || installationContext.instalado_at }}
          </p>
          <p v-if="installationContext.latitud_instalacion && installationContext.longitud_instalacion" class="font-mono text-[11px]">
            <span>GPS instalación:</span> {{ installationContext.latitud_instalacion }}, {{ installationContext.longitud_instalacion }}
            <a
              v-if="installationGpsUrl"
              :href="installationGpsUrl"
              target="_blank"
              rel="noopener noreferrer"
              class="client-evidencias-tab__map-link"
            >Ver en mapa</a>
          </p>
        </div>
        <div v-else class="client-evidencias-tab__context client-evidencias-tab__context--muted">
          Sin instalación registrada o pendiente de evidencias técnicas.
        </div>

        <div v-if="technicalItems.length === 0" class="client-evidencias-tab__empty">
          No hay fotos técnicas de instalación todavía.
        </div>
        <div v-else class="client-evidencias-tab__grid">
          <article v-for="item in technicalItems" :key="item.id" class="client-evidencias-tab__card">
            <button type="button" class="client-evidencias-tab__thumb-btn" @click="openDetail(item)">
              <img :src="item.thumbnail_url || item.file_url" :alt="item.title" class="client-evidencias-tab__thumb" loading="lazy" />
            </button>
            <div class="client-evidencias-tab__meta">
              <p class="font-medium text-sm text-gray-900 truncate">{{ item.title }}</p>
              <p class="text-[11px] text-gray-500">{{ item.type_label }}</p>
              <p class="text-[11px] text-gray-400">{{ formatDateTimeLima(item.created_at) }}</p>
              <p v-if="item.created_by" class="text-[11px] text-gray-400 truncate">{{ item.created_by }}</p>
            </div>
          </article>
        </div>
      </section>

      <section v-if="otherItems.length > 0" class="client-evidencias-tab__section">
        <h4 class="client-evidencias-tab__section-title">Otras evidencias</h4>
        <div class="client-evidencias-tab__grid">
          <article v-for="item in otherItems" :key="item.id" class="client-evidencias-tab__card">
            <button type="button" class="client-evidencias-tab__thumb-btn" @click="openDetail(item)">
              <img :src="item.thumbnail_url || item.file_url" :alt="item.title" class="client-evidencias-tab__thumb" loading="lazy" />
            </button>
            <div class="client-evidencias-tab__meta">
              <p class="font-medium text-sm text-gray-900 truncate">{{ item.title }}</p>
              <p class="text-[11px] text-gray-500">{{ item.type_label }} · {{ item.origin_label }}</p>
              <p class="text-[11px] text-gray-400">{{ formatDateTimeLima(item.created_at) }}</p>
            </div>
          </article>
        </div>
      </section>
    </template>

    <div v-if="detailOpen && selected" class="fixed inset-0 z-50 flex items-center justify-center p-4">
      <div class="absolute inset-0 bg-black/50" @click="closeDetail" />
      <div class="relative bg-white rounded-xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-4 z-10">
        <div class="flex justify-between items-start gap-2 mb-3">
          <div>
            <h4 class="font-bold text-gray-900">{{ selected.title }}</h4>
            <p class="text-xs text-gray-500 mt-1">{{ selected.type_label }} · {{ selected.origin_label }}</p>
            <p class="text-xs text-gray-400">{{ formatDateTimeLima(selected.created_at) }}<span v-if="selected.created_by"> · {{ selected.created_by }}</span></p>
            <p v-if="selected.description" class="text-sm text-gray-600 mt-2">{{ selected.description }}</p>
          </div>
          <button type="button" class="text-gray-400 hover:text-gray-700 text-xl leading-none" @click="closeDetail">×</button>
        </div>
        <img :src="selected.file_url" :alt="selected.title" class="w-full rounded-lg border border-gray-200" />
        <div class="flex gap-2 justify-end mt-4">
          <button v-if="canDelete" type="button" class="btn-secondary !text-xs text-red-600" @click="removeEvidence(selected)">Eliminar</button>
          <button type="button" class="btn-secondary !text-xs" @click="downloadEvidence(selected)">Descargar</button>
          <button type="button" class="btn-primary !text-xs" @click="closeDetail">Cerrar</button>
        </div>
      </div>
    </div>

    <div v-if="uploadOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
      <div class="absolute inset-0 bg-black/50" @click="closeUpload" />
      <div class="relative bg-white rounded-xl shadow-xl max-w-md w-full p-4 z-10">
        <h4 class="font-bold text-gray-900 mb-3">Subir evidencia</h4>
        <div class="space-y-3">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tipo</label>
            <select v-model="uploadType" class="input">
              <option v-for="opt in EVIDENCE_TYPE_OPTIONS" :key="opt.value" :value="opt.value">
                {{ opt.label }}
              </option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Foto</label>
            <EvidencePhotoPicker
              v-model="uploadFile"
              input-id="evidence-upload-input"
              :show-gd-hint="true"
              :gd-available="gdAvailable"
            />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Descripción (opcional)</label>
            <textarea v-model="uploadDescription" class="input min-h-[72px]" rows="3" />
          </div>
        </div>
        <p v-if="uploadError" class="text-[11px] text-red-600 mt-2">{{ uploadError }}</p>
        <div class="flex gap-2 justify-end mt-4">
          <button type="button" class="btn-secondary !text-xs" :disabled="uploading" @click="closeUpload">Cancelar</button>
          <button type="button" class="btn-primary !text-xs" :disabled="uploading || !uploadFile" @click="submitUpload">
            {{ uploading ? 'Guardando...' : 'Guardar' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.client-evidencias-tab__section {
  margin-bottom: 1.5rem;
  padding-bottom: 1.25rem;
  border-bottom: 1px solid #e5e7eb;
}

.client-evidencias-tab__section:last-child {
  border-bottom: 0;
  margin-bottom: 0;
  padding-bottom: 0;
}

.client-evidencias-tab__section-title {
  margin: 0 0 0.75rem;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: #475569;
}

.client-evidencias-tab__context {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  margin-bottom: 0.75rem;
  font-size: 12px;
  color: #334155;
}

.client-evidencias-tab__context--muted {
  color: #94a3b8;
  font-style: italic;
}

.client-evidencias-tab__context span {
  color: #94a3b8;
  font-weight: 600;
}

.client-evidencias-tab__map-link {
  margin-left: 0.5rem;
  color: #2563eb;
  text-decoration: underline;
  font-family: inherit;
}

.client-evidencias-tab__empty {
  text-align: center;
  padding: 1.25rem;
  font-size: 12px;
  color: #94a3b8;
  border: 1px dashed #e5e7eb;
  border-radius: 0.5rem;
}

.client-evidencias-tab__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 12px;
}

.client-evidencias-tab__card {
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  overflow: hidden;
  background: #fff;
}

.client-evidencias-tab__thumb-btn {
  display: block;
  width: 100%;
  padding: 0;
  border: none;
  cursor: pointer;
  background: #f3f4f6;
}

.client-evidencias-tab__thumb {
  width: 100%;
  aspect-ratio: 4 / 3;
  object-fit: cover;
  display: block;
}

.client-evidencias-tab__meta {
  padding: 10px 12px;
}
</style>
