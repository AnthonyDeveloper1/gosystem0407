<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import clientEvidenceApi, { EVIDENCE_TYPE_OPTIONS } from '@/services/clientEvidence'
import { formatDateTimeLima } from '@/utils/dateFormat'

const router = useRouter()

const items = ref([])
const loading = ref(true)
const error = ref('')
const search = ref('')
const filterType = ref('')
const filterOrigin = ref('')
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)

const originOptions = [
  { value: '', label: 'Todos los orígenes' },
  { value: 'REGISTRO', label: 'Registro / venta' },
  { value: 'INSTALACION', label: 'Instalación' },
  { value: 'SOPORTE', label: 'Soporte' },
  { value: 'RETIRO', label: 'Retiro' },
  { value: 'SISTEMA', label: 'Sistema' },
]

const typeOptions = computed(() => [
  { value: '', label: 'Todos los tipos' },
  ...EVIDENCE_TYPE_OPTIONS.map((o) => ({ value: o.value, label: o.label })),
])

const detailOpen = ref(false)
const selected = ref(null)

async function load(p = 1) {
  loading.value = true
  error.value = ''
  try {
    const { data } = await clientEvidenceApi.listGlobal({
      search: search.value || undefined,
      type: filterType.value || undefined,
      origin: filterOrigin.value || undefined,
      page: p,
      per_page: 24,
    })
    items.value = data.data ?? []
    page.value = data.meta?.current_page ?? 1
    lastPage.value = data.meta?.last_page ?? 1
    total.value = data.meta?.total ?? items.value.length
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar las evidencias.'
    items.value = []
  } finally {
    loading.value = false
  }
}

function openDetail(item) {
  selected.value = item
  detailOpen.value = true
}

function goClient(item) {
  router.push({ path: `/clientes/activos/${item.client_id}`, query: { tab: 'evidencias' } })
}

function applyFilters() {
  load(1)
}

onMounted(() => load(1))
</script>

<template>
  <div class="page-content clients-module-go" data-module="clients">
    <ModuleHeader
      title="Evidencias de clientes"
      subtitle="Galería global de fotos comerciales, técnicas y de soporte."
    />

    <div class="flex flex-wrap gap-2 mb-4">
      <input v-model="search" type="search" class="input max-w-xs !text-sm" placeholder="Buscar cliente, DNI..." @keyup.enter="applyFilters" />
      <select v-model="filterType" class="input !text-sm w-44" @change="applyFilters">
        <option v-for="opt in typeOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
      </select>
      <select v-model="filterOrigin" class="input !text-sm w-44" @change="applyFilters">
        <option v-for="opt in originOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
      </select>
      <button type="button" class="btn-secondary !text-xs" @click="applyFilters">Filtrar</button>
    </div>

    <p v-if="error" class="alert-error mb-3">{{ error }}</p>
    <p v-if="!loading" class="text-xs text-gray-500 mb-3">{{ total }} evidencia(s)</p>

    <div v-if="loading" class="text-center py-16 text-gray-400 text-sm">Cargando evidencias...</div>
    <div v-else-if="items.length === 0" class="text-center py-16 text-gray-400 text-sm border border-dashed border-gray-200 rounded-lg">
      No hay evidencias que coincidan con los filtros.
    </div>
    <div v-else class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-3">
      <article
        v-for="item in items"
        :key="item.id"
        class="border border-gray-200 rounded-lg overflow-hidden bg-white"
      >
        <button type="button" class="block w-full p-0 border-0 bg-gray-100 cursor-pointer" @click="openDetail(item)">
          <img :src="item.thumbnail_url || item.file_url" :alt="item.title" class="w-full aspect-[4/3] object-cover" loading="lazy" />
        </button>
        <div class="p-2.5">
          <p class="text-sm font-medium text-gray-900 truncate">{{ item.title }}</p>
          <p class="text-[11px] text-gray-500">{{ item.type_label }} · {{ item.origin_label }}</p>
          <p class="text-[11px] text-gray-600 truncate">{{ item.client_nombre }}</p>
          <p class="text-[10px] text-gray-400 font-mono">{{ item.client_codigo }}</p>
          <p class="text-[10px] text-gray-400">{{ formatDateTimeLima(item.created_at) }}</p>
          <button type="button" class="text-[11px] text-primary underline mt-1" @click="goClient(item)">Ver cliente</button>
        </div>
      </article>
    </div>

    <div v-if="lastPage > 1" class="flex justify-center gap-2 mt-6">
      <button type="button" class="btn-secondary !text-xs" :disabled="page <= 1 || loading" @click="load(page - 1)">Anterior</button>
      <span class="text-xs text-gray-500 self-center">{{ page }} / {{ lastPage }}</span>
      <button type="button" class="btn-secondary !text-xs" :disabled="page >= lastPage || loading" @click="load(page + 1)">Siguiente</button>
    </div>

    <div v-if="detailOpen && selected" class="fixed inset-0 z-50 flex items-center justify-center p-4">
      <div class="absolute inset-0 bg-black/50" @click="detailOpen = false" />
      <div class="relative bg-white rounded-xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-4 z-10">
        <div class="flex justify-between items-start gap-2 mb-3">
          <div>
            <h4 class="font-bold text-gray-900">{{ selected.title }}</h4>
            <p class="text-xs text-gray-500">{{ selected.client_nombre }} · {{ selected.client_codigo }}</p>
          </div>
          <button type="button" class="text-gray-400 hover:text-gray-700 text-xl" @click="detailOpen = false">×</button>
        </div>
        <img :src="selected.file_url" :alt="selected.title" class="w-full rounded-lg border border-gray-200" />
        <div class="flex gap-2 justify-end mt-4">
          <button type="button" class="btn-secondary !text-xs" @click="goClient(selected)">Ver cliente</button>
          <button type="button" class="btn-primary !text-xs" @click="detailOpen = false">Cerrar</button>
        </div>
      </div>
    </div>
  </div>
</template>
