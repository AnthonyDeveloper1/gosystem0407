<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import zonesApi from '@/services/zones'
import { useAuthStore } from '@/store/auth'
import { formatDateLima } from '@/utils/dateFormat'

const auth = useAuthStore()

const zones = ref([])
const loading = ref(true)
const msg = ref('')
const error = ref('')

const search = ref('')
const perPage = ref(10)
const currentPage = ref(1)

const showModal = ref(false)
const modalMode = ref('create')
const modalSaving = ref(false)
const modalErrors = ref({})

const form = reactive({
  id: null,
  name: '',
  equipment_withdrawal_months: 2,
  prorate: false,
  status: 'activa',
})

const canManage = computed(() => auth.hasRole(['admin', 'supervisor']))

const estadoClass = {
  activa: 'bg-green-100 text-green-700',
  inactiva: 'bg-gray-100 text-gray-600',
}

const estadoLabel = {
  activa: 'ACTIVO',
  inactiva: 'INACTIVO',
}

const formatDate = formatDateLima

const filteredZones = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return zones.value
  return zones.value.filter((z) => z.name.toLowerCase().includes(q))
})

const totalPages = computed(() => Math.max(1, Math.ceil(filteredZones.value.length / perPage.value)))

const paginatedZones = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return filteredZones.value.slice(start, start + perPage.value)
})

const rowOffset = computed(() => (currentPage.value - 1) * perPage.value)

function resetForm() {
  Object.assign(form, {
    id: null,
    name: '',
    equipment_withdrawal_months: 2,
    prorate: false,
    status: 'activa',
  })
  modalErrors.value = {}
}

function openCreate() {
  resetForm()
  modalMode.value = 'create'
  showModal.value = true
}

function openEdit(zone) {
  resetForm()
  modalMode.value = 'edit'
  Object.assign(form, {
    id: zone.id,
    name: zone.name,
    equipment_withdrawal_months: zone.equipment_withdrawal_months,
    prorate: zone.prorate,
    status: zone.status,
  })
  showModal.value = true
}

function closeModal() {
  showModal.value = false
  modalErrors.value = {}
}

function fieldError(field) {
  return modalErrors.value[field]?.[0]
}

function buildPayload() {
  return {
    name: form.name.trim(),
    equipment_withdrawal_months: Number(form.equipment_withdrawal_months),
    prorate: Boolean(form.prorate),
    status: form.status,
  }
}

function validateForm() {
  modalErrors.value = {}
  const errors = {}

  if (!form.name.trim()) {
    errors.name = ['El nombre de zona es obligatorio.']
  }

  if (
    form.equipment_withdrawal_months === ''
    || form.equipment_withdrawal_months === null
    || Number.isNaN(Number(form.equipment_withdrawal_months))
  ) {
    errors.equipment_withdrawal_months = ['Los meses para retiro de equipo son obligatorios.']
  }

  modalErrors.value = errors
  return Object.keys(errors).length === 0
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await zonesApi.list()
    zones.value = data.data ?? []
    if (currentPage.value > totalPages.value) {
      currentPage.value = totalPages.value
    }
  } catch {
    error.value = 'No se pudieron cargar las zonas.'
  } finally {
    loading.value = false
  }
}

async function saveZone() {
  if (!validateForm()) return

  modalSaving.value = true
  error.value = ''
  try {
    const payload = buildPayload()
    if (modalMode.value === 'create') {
      await zonesApi.create(payload)
      msg.value = 'Zona creada correctamente.'
    } else {
      await zonesApi.update(form.id, payload)
      msg.value = 'Zona actualizada correctamente.'
    }
    closeModal()
    await load()
  } catch (e) {
    if (e.response?.status === 422) {
      modalErrors.value = e.response.data.errors ?? {}
    } else {
      error.value = e.response?.data?.message ?? 'Error al guardar la zona.'
    }
  } finally {
    modalSaving.value = false
  }
}

async function toggleStatus(zone) {
  if (!canManage.value) return
  try {
    await zonesApi.toggleStatus(zone.id)
    msg.value = zone.status === 'activa' ? 'Zona desactivada.' : 'Zona activada.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error al cambiar el estado.'
  }
}

async function removeZone(zone) {
  if (!canManage.value) return
  if (!confirm(`¿Eliminar la zona "${zone.name}"?`)) return
  try {
    await zonesApi.remove(zone.id)
    msg.value = 'Zona eliminada.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error al eliminar.'
  }
}

function onSearchInput(val) {
  search.value = val
  currentPage.value = 1
}

function onPerPageChange(val) {
  perPage.value = Number(val) || 10
  currentPage.value = 1
}

function changePage(page) {
  if (page < 1 || page > totalPages.value) return
  currentPage.value = page
}

onMounted(load)
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Configuración"
      title="Zonas de cobertura"
      subtitle="Sectores o barrios de cobertura para registro de prospectos"
    >
      <template v-if="canManage" #actions>
        <button type="button" class="btn-primary !py-2 !px-4 !text-sm flex items-center gap-2" @click="openCreate">
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
          </svg>
          Nuevo
        </button>
      </template>
    </ModuleHeader>

    <div v-if="msg" class="alert-success">{{ msg }}</div>
    <div v-if="error" class="alert-error">{{ error }}</div>

    <div class="filters-bar">
      <div class="flex-1 relative min-w-[180px]">
        <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <input
          type="text"
          placeholder="Buscar zona..."
          class="input pl-9"
          :value="search"
          @input="onSearchInput($event.target.value)"
        />
      </div>
      <select class="input w-full sm:w-28" :value="perPage" @change="onPerPageChange($event.target.value)">
        <option :value="10">10</option>
        <option :value="25">25</option>
        <option :value="50">50</option>
      </select>
    </div>

    <div v-if="loading" class="card-compact text-center py-8 text-gray-400 text-sm">Cargando zonas...</div>

    <div v-else-if="!filteredZones.length" class="card-compact text-center py-8">
      <p class="text-gray-500 text-sm">
        {{ search ? 'No hay zonas que coincidan con la búsqueda.' : 'No hay zonas registradas.' }}
      </p>
      <button
        v-if="canManage && !search"
        type="button"
        class="btn-primary !py-2 !px-4 !text-sm mt-3"
        @click="openCreate"
      >
        Crear primera zona
      </button>
    </div>

    <div v-else class="card-table">
      <div class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>N°</th>
              <th>Zona</th>
              <th>Meses para retiro de equipo</th>
              <th>Prorrateo</th>
              <th>Nodos</th>
              <th>Clientes</th>
              <th class="hidden lg:table-cell">Creado</th>
              <th>Estado</th>
              <th v-if="canManage" class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(zone, index) in paginatedZones" :key="zone.id">
              <td class="text-gray-400">{{ rowOffset + index + 1 }}</td>
              <td class="font-medium text-gray-900">{{ zone.name }}</td>
              <td>{{ zone.equipment_withdrawal_months }}</td>
              <td>{{ zone.prorate ? 'Sí' : 'No' }}</td>
              <td class="text-gray-400">0</td>
              <td class="text-gray-400">0</td>
              <td class="text-xs text-gray-400 hidden lg:table-cell">{{ formatDate(zone.created_at) }}</td>
              <td>
                <span :class="['badge', estadoClass[zone.status] ?? 'bg-gray-100 text-gray-600']">
                  {{ estadoLabel[zone.status] ?? zone.status }}
                </span>
              </td>
              <td v-if="canManage" class="text-right">
                <div class="flex items-center justify-end gap-0.5">
                  <IconBtn title="Editar" variant="primary" @click="openEdit(zone)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                  </IconBtn>
                  <IconBtn :title="zone.status === 'activa' ? 'Desactivar' : 'Activar'" variant="warning" @click="toggleStatus(zone)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                    </svg>
                  </IconBtn>
                  <IconBtn title="Eliminar" variant="danger" @click="removeZone(zone)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                  </IconBtn>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="totalPages > 1" class="flex items-center justify-between px-3 py-2 border-t border-gray-100 bg-gray-50/40">
        <p class="text-[11px] text-gray-500">{{ filteredZones.length }} zona{{ filteredZones.length !== 1 ? 's' : '' }}</p>
        <div class="flex gap-1">
          <button type="button" class="btn-secondary !py-1 !px-2 !text-xs disabled:opacity-40" :disabled="currentPage <= 1" @click="changePage(currentPage - 1)">Anterior</button>
          <span class="px-2 py-1 text-xs text-gray-500">{{ currentPage }} / {{ totalPages }}</span>
          <button type="button" class="btn-secondary !py-1 !px-2 !text-xs disabled:opacity-40" :disabled="currentPage >= totalPages" @click="changePage(currentPage + 1)">Siguiente</button>
        </div>
      </div>
    </div>

    <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="closeModal">
      <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
          <h3 class="text-sm font-semibold text-gray-800">
            {{ modalMode === 'create' ? 'Nueva zona' : 'Editar zona' }}
          </h3>
          <button type="button" class="text-gray-400 hover:text-gray-600" @click="closeModal">✕</button>
        </div>

        <form class="p-4 space-y-3" @submit.prevent="saveZone">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Nombre de zona *</label>
            <input v-model="form.name" type="text" class="input" />
            <p v-if="fieldError('name')" class="text-[11px] text-red-600 mt-0.5">{{ fieldError('name') }}</p>
          </div>

          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Meses para retiro de equipo *</label>
            <input v-model.number="form.equipment_withdrawal_months" type="number" min="0" class="input" />
            <p class="text-[11px] text-gray-500 mt-0.5">
              Meses de espera desde suspensión, cancelación o retiro antes de marcar ONT/router como pendiente de recojo.
            </p>
            <p v-if="fieldError('equipment_withdrawal_months')" class="text-[11px] text-red-600 mt-0.5">
              {{ fieldError('equipment_withdrawal_months') }}
            </p>
          </div>

          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Prorrateo</label>
            <select v-model="form.prorate" class="input">
              <option :value="false">No</option>
              <option :value="true">Sí</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Estado</label>
            <select v-model="form.status" class="input">
              <option value="activa">Activo</option>
              <option value="inactiva">Inactivo</option>
            </select>
          </div>

          <div class="flex justify-end gap-2 pt-2">
            <button type="button" class="btn-secondary !py-2 !px-4 !text-sm" @click="closeModal">Cancelar</button>
            <button type="submit" class="btn-primary !py-2 !px-4 !text-sm" :disabled="modalSaving">
              {{ modalSaving ? 'Guardando...' : (modalMode === 'create' ? 'Crear zona' : 'Guardar cambios') }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
