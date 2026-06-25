<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import ponNetworkMappingsApi from '@/services/ponNetworkMappings'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const router = useRouter()
const items = ref([])
const loading = ref(true)
const error = ref('')

const estadoClass = {
  activo: 'bg-green-100 text-green-700',
  inactivo: 'bg-gray-100 text-gray-600',
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await ponNetworkMappingsApi.list()
    items.value = data.data ?? []
  } catch {
    error.value = 'No se pudieron cargar los mapeos PON.'
  } finally {
    loading.value = false
  }
}

async function deactivate(row) {
  if (!confirm(`¿Desactivar mapeo PON ${row.smartolt_olt_name || row.smartolt_olt_id} / ${row.board}/${row.port}?`)) return
  try {
    await ponNetworkMappingsApi.deactivate(row.id)
    goToast.success('Mapeo desactivado.')
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo desactivar.')
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader
      eyebrow="Gestión de Red"
      title="Mapeo PON"
      subtitle="OLT + PON → VLAN ONT + VLAN MikroTik → Pool → Router"
    >
      <template #actions>
        <button type="button" class="btn-secondary" @click="router.push('/network/smartolt')">Volver</button>
        <button type="button" class="btn-primary !py-2 !px-4 !text-sm" @click="router.push('/network/mapeo-pon/nuevo')">
          Nuevo mapeo
        </button>
      </template>
    </ModuleHeader>
    <div v-if="error" class="alert-error">{{ error }}</div>

    <div v-if="loading" class="card-compact text-center py-8 text-gray-400 text-sm">Cargando mapeos...</div>

    <div v-else-if="!items.length" class="card-compact text-center py-8">
      <p class="text-gray-500 text-sm">No hay mapeos PON configurados.</p>
      <button type="button" class="btn-primary !text-sm mt-3" @click="router.push('/network/mapeo-pon/nuevo')">
        Crear primer mapeo
      </button>
    </div>

    <div v-else class="card-compact overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th>OLT</th>
            <th>Board</th>
            <th>Port/PON</th>
            <th>Tipo</th>
            <th>VLAN ONT</th>
            <th>VLAN MikroTik</th>
            <th>Pool</th>
            <th>Router</th>
            <th>Estado</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in items" :key="row.id">
            <td>{{ row.smartolt_olt_name || row.smartolt_olt_id || '—' }}</td>
            <td>{{ row.board }}</td>
            <td>{{ row.port }}</td>
            <td class="uppercase text-xs">{{ row.pon_type }}</td>
            <td>{{ row.client_vlan_id ?? '—' }}</td>
            <td>{{ row.vlan_id }}</td>
            <td>{{ row.ip_pool?.nombre || '—' }}</td>
            <td>{{ row.router?.name || '—' }}</td>
            <td>
              <span class="badge" :class="estadoClass[row.estado] || estadoClass.inactivo">{{ row.estado }}</span>
            </td>
            <td class="whitespace-nowrap">
              <button type="button" class="btn-secondary !text-xs !py-1 !px-2 mr-1" @click="router.push(`/network/mapeo-pon/${row.id}/editar`)">
                Editar
              </button>
              <button
                v-if="row.estado === 'activo'"
                type="button"
                class="btn-secondary !text-xs !py-1 !px-2"
                @click="deactivate(row)"
              >
                Desactivar
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
