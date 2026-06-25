<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import activeClientsApi from '@/services/activeClients'
import { conexionBadge, serviceBadge } from '@/utils/clientDisplay'

const router = useRouter()

const rows = ref([])
const loading = ref(true)
const error = ref('')
const search = ref('')
const filterService = ref('')
const filterConexion = ref('')

const filteredRows = computed(() => {
  let list = rows.value
  if (filterService.value) {
    list = list.filter((r) => r.service_status === filterService.value)
  }
  if (filterConexion.value) {
    list = list.filter((r) => r.estado_conexion === filterConexion.value)
  }
  const q = search.value.trim().toLowerCase()
  if (!q) return list
  return list.filter((r) => {
    const hay = [r.nombre_razon_social, r.documento, r.servicio, r.ip_address, r.plan?.nombre, r.router?.name].join(' ').toLowerCase()
    return hay.includes(q)
  })
})

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await activeClientsApi.list()
    rows.value = data.data ?? []
    await refreshConexiones()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar los servicios.'
    rows.value = []
  } finally {
    loading.value = false
  }
}

async function refreshConexiones() {
  try {
    const { data } = await activeClientsApi.conexiones()
    const map = new Map((data.data?.items ?? []).map((i) => [i.cliente_id, i.estado_conexion]))
    rows.value = rows.value.map((r) => ({ ...r, estado_conexion: map.get(r.id) ?? r.estado_conexion ?? 'consultando' }))
  } catch {
    /* ignore */
  }
}

function goFicha(row, tab = 'servicios') {
  router.push({ path: `/clientes/activos/${row.id}`, query: { tab } })
}

onMounted(load)
</script>

<template>
  <div class="page-content clients-module-go" data-module="clients">
    <ModuleHeader
      title="Servicios del cliente"
      subtitle="Listado operativo de servicios PPPoE, planes y estado de conexión."
    />

    <div class="flex flex-wrap gap-2 mb-4">
      <input v-model="search" type="search" class="input max-w-xs !text-sm" placeholder="Buscar..." />
      <select v-model="filterService" class="input !text-sm w-40">
        <option value="">Estado servicio</option>
        <option value="activo">Activo</option>
        <option value="suspendido">Suspendido</option>
        <option value="cortado">Cortado</option>
      </select>
      <select v-model="filterConexion" class="input !text-sm w-40">
        <option value="">Conexión</option>
        <option value="online">Online</option>
        <option value="offline">Offline</option>
        <option value="error_rb">Error RB</option>
      </select>
    </div>

    <p v-if="error" class="alert-error mb-3">{{ error }}</p>
    <div v-if="loading" class="text-center py-16 text-gray-400 text-sm">Cargando servicios...</div>
    <div v-else class="card-table">
      <table class="compact-table">
        <thead>
          <tr>
            <th>Cliente</th>
            <th>Documento</th>
            <th>PPPoE</th>
            <th>IP</th>
            <th>Plan</th>
            <th>Router</th>
            <th>Servicio</th>
            <th>Conexión</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="filteredRows.length === 0">
            <td colspan="9" class="text-center text-sm text-gray-400 py-8">Sin resultados</td>
          </tr>
          <tr v-for="row in filteredRows" :key="row.id" class="cursor-pointer hover:bg-slate-50" @click="goFicha(row)">
            <td>
              <p class="text-sm font-medium text-gray-900">{{ row.nombre_razon_social }}</p>
              <p class="text-[10px] font-mono text-gray-400">{{ row.codigo }}</p>
            </td>
            <td class="text-xs">{{ row.documento }}</td>
            <td class="text-xs font-mono">{{ row.servicio || '—' }}</td>
            <td class="text-xs font-mono">{{ row.ip_address || '—' }}</td>
            <td class="text-xs">{{ row.plan?.nombre || '—' }}</td>
            <td class="text-xs">{{ row.router?.name || '—' }}</td>
            <td>
              <span class="badge text-[10px]" :class="serviceBadge({ service_status: row.service_status }).cls">{{ serviceBadge({ service_status: row.service_status }).label }}</span>
            </td>
            <td>
              <span class="badge text-[10px]" :class="conexionBadge({ estado_conexion: row.estado_conexion }).cls">{{ conexionBadge({ estado_conexion: row.estado_conexion }).label }}</span>
            </td>
            <td>
              <button type="button" class="btn-secondary !text-xs !py-1 !px-2" @click.stop="goFicha(row, 'servicios')">Editar</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
