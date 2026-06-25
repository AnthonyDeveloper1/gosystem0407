<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import clientContractsApi, { CONTRACT_TYPES, CONTRACT_STATES } from '@/services/clientContracts'

const router = useRouter()

const items = ref([])
const loading = ref(true)
const error = ref('')
const search = ref('')
const filterEstado = ref('')
const filterTipo = ref('')
const page = ref(1)
const lastPage = ref(1)

async function load(p = 1) {
  loading.value = true
  error.value = ''
  try {
    const { data } = await clientContractsApi.listGlobal({
      search: search.value || undefined,
      estado: filterEstado.value || undefined,
      tipo: filterTipo.value || undefined,
      page: p,
      per_page: 25,
    })
    items.value = data.data ?? []
    page.value = data.meta?.current_page ?? 1
    lastPage.value = data.meta?.last_page ?? 1
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar los contratos.'
    items.value = []
  } finally {
    loading.value = false
  }
}

function goClient(item) {
  router.push({ path: `/clientes/activos/${item.client_id}`, query: { tab: 'documentos' } })
}

function estadoBadge(estado) {
  const map = { vigente: 'badge-green', borrador: 'badge-amber', vencido: 'badge-red', anulado: 'badge-neutral' }
  return map[estado] ?? 'badge-neutral'
}

onMounted(() => load(1))
</script>

<template>
  <div class="page-content clients-module-go" data-module="clients">
    <ModuleHeader title="Contratos" subtitle="Contratos y documentos de todos los clientes." />

    <div class="flex flex-wrap gap-2 mb-4">
      <input v-model="search" type="search" class="input max-w-xs !text-sm" placeholder="Buscar cliente o contrato..." @keyup.enter="load(1)" />
      <select v-model="filterEstado" class="input !text-sm w-36" @change="load(1)">
        <option value="">Estado</option>
        <option v-for="opt in CONTRACT_STATES" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
      </select>
      <select v-model="filterTipo" class="input !text-sm w-44" @change="load(1)">
        <option value="">Tipo</option>
        <option v-for="opt in CONTRACT_TYPES" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
      </select>
      <button type="button" class="btn-secondary !text-xs" @click="load(1)">Filtrar</button>
    </div>

    <p v-if="error" class="alert-error mb-3">{{ error }}</p>
    <div v-if="loading" class="text-center py-16 text-gray-400 text-sm">Cargando contratos...</div>
    <div v-else class="card-table">
      <table class="compact-table">
        <thead>
          <tr>
            <th>Cliente</th>
            <th>Título</th>
            <th>Tipo</th>
            <th>N° contrato</th>
            <th>Estado</th>
            <th>Fecha</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="items.length === 0">
            <td colspan="7" class="text-center text-sm text-gray-400 py-8">Sin contratos registrados</td>
          </tr>
          <tr v-for="item in items" :key="item.id">
            <td>
              <p class="text-sm font-medium">{{ item.client_nombre }}</p>
              <p class="text-[10px] font-mono text-gray-400">{{ item.client_codigo }}</p>
            </td>
            <td class="text-sm">{{ item.titulo }}</td>
            <td class="text-xs text-gray-500">{{ item.tipo_label }}</td>
            <td class="text-xs font-mono">{{ item.numero_contrato || '—' }}</td>
            <td><span class="badge text-[10px]" :class="estadoBadge(item.estado)">{{ item.estado_label }}</span></td>
            <td class="text-xs text-gray-500">{{ item.created_at }}</td>
            <td class="space-x-1 text-right">
              <a :href="item.file_url" target="_blank" rel="noopener" class="btn-secondary !text-xs !py-1 !px-2 inline-block">Ver</a>
              <button type="button" class="btn-secondary !text-xs !py-1 !px-2" @click="goClient(item)">Cliente</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="lastPage > 1" class="flex justify-center gap-2 mt-4">
      <button type="button" class="btn-secondary !text-xs" :disabled="page <= 1 || loading" @click="load(page - 1)">Anterior</button>
      <span class="text-xs text-gray-500 self-center">{{ page }} / {{ lastPage }}</span>
      <button type="button" class="btn-secondary !text-xs" :disabled="page >= lastPage || loading" @click="load(page + 1)">Siguiente</button>
    </div>
  </div>
</template>
