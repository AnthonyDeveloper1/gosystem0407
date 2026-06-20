<script setup>
import { ref, onMounted } from 'vue'
import { useAuthStore } from '@/store/auth'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import clientContractsApi, { CONTRACT_TYPES, CONTRACT_STATES } from '@/services/clientContracts'

const props = defineProps({
  clientId: { type: [String, Number], required: true },
})

const auth = useAuthStore()

const items = ref([])
const loading = ref(true)
const error = ref('')
const successMsg = ref('')
const uploadOpen = ref(false)
const uploading = ref(false)
const uploadError = ref('')
const uploadFile = ref(null)
const uploadType = ref('contrato_servicio')
const uploadTitle = ref('')
const uploadNumero = ref('')

const canDelete = () => auth.hasRole(['admin', 'supervisor'])

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await clientContractsApi.list(props.clientId)
    items.value = data.data ?? []
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar los documentos.'
    items.value = []
  } finally {
    loading.value = false
  }
}

function openUpload() {
  uploadFile.value = null
  uploadType.value = 'contrato_servicio'
  uploadTitle.value = ''
  uploadNumero.value = ''
  uploadError.value = ''
  uploadOpen.value = true
}

async function submitUpload() {
  uploadError.value = ''
  if (!uploadFile.value) {
    uploadError.value = 'Seleccione un archivo.'
    return
  }

  const formData = new FormData()
  formData.append('file', uploadFile.value)
  formData.append('tipo', uploadType.value)
  if (uploadTitle.value.trim()) formData.append('titulo', uploadTitle.value.trim())
  if (uploadNumero.value.trim()) formData.append('numero_contrato', uploadNumero.value.trim())

  uploading.value = true
  try {
    const { data } = await clientContractsApi.upload(props.clientId, formData)
    successMsg.value = data.message ?? 'Documento guardado.'
    uploadOpen.value = false
    await load()
  } catch (e) {
    uploadError.value = e.response?.data?.message ?? 'No se pudo subir el documento.'
  } finally {
    uploading.value = false
  }
}

async function removeItem(item) {
  if (!canDelete() || !confirm(`¿Eliminar "${item.titulo}"?`)) return
  try {
    await clientContractsApi.remove(props.clientId, item.id)
    successMsg.value = 'Documento eliminado.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo eliminar.'
  }
}

function estadoBadge(estado) {
  const map = {
    vigente: 'badge-green',
    borrador: 'badge-amber',
    vencido: 'badge-red',
    anulado: 'badge-neutral',
  }
  return map[estado] ?? 'badge-neutral'
}

onMounted(load)
</script>

<template>
  <div class="section-card">
    <header class="section-card-header flex flex-wrap items-center justify-between gap-3">
      <div class="section-card-header__main">
        <SectionHeaderIcon title="Documentos y contratos" />
        <h3 class="section-card-title">Documentos y contratos</h3>
      </div>
      <button type="button" class="btn-primary !text-xs !py-2 !px-3" @click="openUpload">Subir documento</button>
    </header>

    <p v-if="successMsg" class="text-xs text-green-700 bg-green-50 border border-green-200 rounded px-3 py-2 mb-3">{{ successMsg }}</p>
    <p v-if="error" class="alert-error mb-3">{{ error }}</p>

    <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando documentos...</div>
    <div v-else-if="items.length === 0" class="text-center py-8 text-gray-400 text-sm border border-dashed border-gray-200 rounded-lg">
      No hay contratos ni documentos registrados para este cliente.
    </div>
    <div v-else class="card-table">
      <table class="compact-table">
        <thead>
          <tr>
            <th>Título</th>
            <th>Tipo</th>
            <th>N° contrato</th>
            <th>Estado</th>
            <th>Fecha</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in items" :key="item.id">
            <td class="text-sm font-medium">{{ item.titulo }}</td>
            <td class="text-xs text-gray-500">{{ item.tipo_label }}</td>
            <td class="text-xs font-mono">{{ item.numero_contrato || '—' }}</td>
            <td><span class="badge text-[10px]" :class="estadoBadge(item.estado)">{{ item.estado_label }}</span></td>
            <td class="text-xs text-gray-500">{{ item.created_at }}</td>
            <td class="text-right space-x-1">
              <a :href="item.file_url" target="_blank" rel="noopener" class="btn-secondary !text-xs !py-1 !px-2 inline-block">Ver</a>
              <button v-if="canDelete()" type="button" class="btn-secondary !text-xs !py-1 !px-2 text-red-600" @click="removeItem(item)">Eliminar</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="uploadOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
      <div class="absolute inset-0 bg-black/50" @click="uploadOpen = false" />
      <div class="relative bg-white rounded-xl shadow-xl max-w-md w-full p-4 z-10">
        <h4 class="font-bold text-gray-900 mb-3">Subir documento</h4>
        <div class="space-y-3">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tipo</label>
            <select v-model="uploadType" class="input">
              <option v-for="opt in CONTRACT_TYPES" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Título (opcional)</label>
            <input v-model="uploadTitle" type="text" class="input" />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">N° contrato (opcional)</label>
            <input v-model="uploadNumero" type="text" class="input" />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Archivo (PDF, JPG, PNG — máx. 10 MB)</label>
            <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="input" @change="uploadFile = $event.target.files?.[0] || null" />
          </div>
        </div>
        <p v-if="uploadError" class="text-[11px] text-red-600 mt-2">{{ uploadError }}</p>
        <div class="flex gap-2 justify-end mt-4">
          <button type="button" class="btn-secondary !text-xs" :disabled="uploading" @click="uploadOpen = false">Cancelar</button>
          <button type="button" class="btn-primary !text-xs" :disabled="uploading || !uploadFile" @click="submitUpload">
            {{ uploading ? 'Guardando...' : 'Guardar' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
