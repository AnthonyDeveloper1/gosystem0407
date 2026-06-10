<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import pppoePlansApi from '@/services/pppoePlans'
import { formatDateLima } from '@/utils/dateFormat'

const router = useRouter()
const plans = ref([])
const loading = ref(true)
const msg = ref('')
const error = ref('')

const tecnologiaLabel = { pppoe: 'PPPoE', simple_queue: 'Simple Queue' }
const estadoClass = { activo: 'bg-green-100 text-green-700', inactivo: 'bg-gray-100 text-gray-600' }

function formatMoney(v) {
  return Number(v ?? 0).toFixed(2)
}

const formatDate = formatDateLima

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await pppoePlansApi.list()
    plans.value = data.data ?? []
  } catch {
    error.value = 'No se pudieron cargar los planes.'
  } finally {
    loading.value = false
  }
}

async function toggleEstado(plan) {
  const nuevo = plan.estado === 'activo' ? 'inactivo' : 'activo'
  try {
    await pppoePlansApi.update(plan.id, { estado: nuevo })
    msg.value = `Plan ${nuevo === 'activo' ? 'activado' : 'desactivado'}.`
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error al actualizar.'
  }
}

async function removePlan(plan) {
  if (!confirm(`¿Eliminar el plan "${plan.nombre}"?`)) return
  try {
    await pppoePlansApi.remove(plan.id)
    msg.value = 'Plan eliminado.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error al eliminar.'
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Catálogos · Planes comerciales"
      title="Planes PPPoE"
      subtitle="Planes comerciales vinculados a perfiles MikroTik"
    >
      <template #actions>
        <button type="button" class="btn-secondary" @click="router.push('/configuracion/routers')">Volver</button>
        <button type="button" class="btn-primary !py-2 !px-4 !text-sm" @click="router.push('/configuracion/routers/catalogos/planes/nuevo')">Nuevo plan</button>
      </template>
    </ModuleHeader>

    <div v-if="msg" class="alert-success">{{ msg }}</div>
    <div v-if="error" class="alert-error">{{ error }}</div>

    <div v-if="loading" class="card-compact text-center py-8 text-gray-400 text-sm">Cargando planes...</div>

    <div v-else-if="!plans.length" class="card-compact text-center py-8">
      <p class="text-gray-500 text-sm">No hay planes registrados.</p>
      <button type="button" class="btn-primary !py-2 !px-4 !text-sm mt-3" @click="router.push('/configuracion/routers/catalogos/planes/nuevo')">Registrar primer plan</button>
    </div>

    <div v-else class="card-table">
      <div class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Nombre</th>
              <th>Tecnología</th>
              <th>Perfil</th>
              <th class="text-right">Base</th>
              <th class="text-right">IGV</th>
              <th class="text-right">Total</th>
              <th>Moneda</th>
              <th>Estado</th>
              <th>Router</th>
              <th class="hidden lg:table-cell">Creado</th>
              <th class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="plan in plans" :key="plan.id">
              <td class="text-gray-400">{{ plan.id }}</td>
              <td class="font-medium text-gray-900">{{ plan.nombre }}</td>
              <td>{{ tecnologiaLabel[plan.tecnologia] ?? plan.tecnologia }}</td>
              <td class="font-mono text-xs">{{ plan.perfil_mikrotik }}</td>
              <td class="text-right">S/ {{ formatMoney(plan.precio_base) }}</td>
              <td class="text-right">{{ formatMoney(plan.igv_porcentaje) }}%</td>
              <td class="text-right font-semibold">S/ {{ formatMoney(plan.precio_total) }}</td>
              <td>{{ plan.moneda }}</td>
              <td><span :class="['badge', estadoClass[plan.estado]]">{{ plan.estado }}</span></td>
              <td class="text-xs text-gray-600">{{ plan.router?.name ?? '—' }}</td>
              <td class="text-xs text-gray-400 hidden lg:table-cell">{{ formatDate(plan.created_at) }}</td>
              <td class="text-right">
                <div class="flex items-center justify-end gap-0.5">
                  <IconBtn title="Editar" variant="primary" @click="router.push(`/configuracion/routers/catalogos/planes/${plan.id}/editar`)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                  </IconBtn>
                  <IconBtn :title="plan.estado === 'activo' ? 'Desactivar' : 'Activar'" variant="warning" @click="toggleEstado(plan)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                  </IconBtn>
                  <IconBtn title="Eliminar" variant="danger" @click="removePlan(plan)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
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
