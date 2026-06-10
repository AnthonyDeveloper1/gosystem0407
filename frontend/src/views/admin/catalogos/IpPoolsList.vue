<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import ipPoolsApi from '@/services/ipPools'

const router = useRouter()
const pools = ref([])
const loading = ref(true)
const msg = ref('')
const error = ref('')

const estadoClass = {
  activo: 'bg-green-100 text-green-700',
  inactivo: 'bg-gray-100 text-gray-600',
}

const usoLabel = {
  pppoe: 'PPPoE',
  simple_queue: 'Simple Queue',
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await ipPoolsApi.list()
    pools.value = data.data ?? []
  } catch {
    error.value = 'No se pudieron cargar las pools.'
  } finally {
    loading.value = false
  }
}

async function deactivate(pool) {
  if (!confirm(`¿Desactivar la pool "${pool.nombre}"?`)) return
  try {
    await ipPoolsApi.update(pool.id, { estado: 'inactivo' })
    msg.value = 'Pool desactivada.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error al desactivar.'
  }
}

async function activate(pool) {
  try {
    await ipPoolsApi.update(pool.id, { estado: 'activo' })
    msg.value = 'Pool activada.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error al activar.'
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Catálogos · IP Pools"
      title="IP Pools"
      subtitle="Pools internas de IPs fijas para asignación PPPoE"
    >
      <template #actions>
        <button type="button" class="btn-secondary" @click="router.push('/configuracion/routers')">Volver</button>
        <button type="button" class="btn-primary !py-2 !px-4 !text-sm" @click="router.push('/configuracion/routers/catalogos/ip-pools/nuevo')">Nuevo pool</button>
      </template>
    </ModuleHeader>

    <div v-if="msg" class="alert-success">{{ msg }}</div>
    <div v-if="error" class="alert-error">{{ error }}</div>

    <div v-if="loading" class="card-compact text-center py-8 text-gray-400 text-sm">Cargando pools...</div>

    <div v-else-if="!pools.length" class="card-compact text-center py-8">
      <p class="text-gray-500 text-sm">No hay pools registradas.</p>
      <button type="button" class="btn-primary !py-2 !px-4 !text-sm mt-3" @click="router.push('/configuracion/routers/catalogos/ip-pools/nuevo')">Crear primera pool</button>
    </div>

    <div v-else class="card-table">
      <div class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>Nombre</th>
              <th>Inicio</th>
              <th>Fin</th>
              <th>Uso</th>
              <th class="text-center">Total</th>
              <th class="text-center">Disp.</th>
              <th class="text-center">Ocup.</th>
              <th class="text-center">Res.</th>
              <th>Estado</th>
              <th class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="pool in pools" :key="pool.id">
              <td class="font-medium text-gray-900">{{ pool.nombre }}</td>
              <td class="font-mono text-xs">{{ pool.rango_inicio }}</td>
              <td class="font-mono text-xs">{{ pool.rango_fin }}</td>
              <td>{{ usoLabel[pool.uso] ?? pool.uso }}</td>
              <td class="text-center">{{ pool.total_ips }}</td>
              <td class="text-center text-green-600 font-medium">{{ pool.disponibles }}</td>
              <td class="text-center text-red-600">{{ pool.ocupadas }}</td>
              <td class="text-center text-amber-600">{{ pool.reservadas }}</td>
              <td><span :class="['badge', estadoClass[pool.estado]]">{{ pool.estado }}</span></td>
              <td class="text-right">
                <div class="flex items-center justify-end gap-0.5">
                  <IconBtn title="Ver IPs" variant="primary" @click="router.push(`/configuracion/routers/catalogos/ip-pools/${pool.id}/ips`)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                  </IconBtn>
                  <IconBtn title="Editar" variant="muted" @click="router.push(`/configuracion/routers/catalogos/ip-pools/${pool.id}/editar`)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                  </IconBtn>
                  <IconBtn v-if="pool.estado === 'activo'" title="Desactivar" variant="warning" @click="deactivate(pool)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                  </IconBtn>
                  <IconBtn v-else title="Activar" variant="success" @click="activate(pool)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                  </IconBtn>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
