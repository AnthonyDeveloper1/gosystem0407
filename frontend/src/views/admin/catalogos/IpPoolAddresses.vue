<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import ipPoolsApi from '@/services/ipPools'
import { formatDateTimeLima } from '@/utils/dateFormat'

const route = useRoute()
const router = useRouter()
const poolId = route.params.id

const pool = ref(null)
const addresses = ref([])
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const loading = ref(true)
const filter = ref('')
const msg = ref('')
const error = ref('')
const editingNotes = ref(null)
const notesDraft = ref('')
const ocuparModal = ref(null)
const ocuparForm = ref({ ocupado_por: '', usuario_pppoe: '', notas: '' })

const estadoClass = {
  disponible: 'bg-green-100 text-green-700',
  ocupado: 'bg-red-100 text-red-700',
  reservado: 'bg-amber-100 text-amber-700',
}

const filters = [
  { value: '', label: 'Todos' },
  { value: 'disponible', label: 'Disponibles' },
  { value: 'ocupado', label: 'Ocupados' },
  { value: 'reservado', label: 'Reservados' },
]

const formatDate = formatDateTimeLima

async function loadPool() {
  const { data } = await ipPoolsApi.get(poolId)
  pool.value = data.data
}

async function loadAddresses(page = 1) {
  loading.value = true
  error.value = ''
  try {
    const params = { page, per_page: 50 }
    if (filter.value) params.estado = filter.value
    const { data } = await ipPoolsApi.addresses(poolId, params)
    addresses.value = data.data ?? []
    pagination.value = {
      current_page: data.current_page,
      last_page: data.last_page,
      total: data.total,
    }
  } catch {
    error.value = 'No se pudieron cargar las IPs.'
  } finally {
    loading.value = false
  }
}

async function reservar(addr) {
  try {
    await ipPoolsApi.reservar(addr.id)
    msg.value = `IP ${addr.ip} reservada.`
    await loadAddresses(pagination.value.current_page)
    await loadPool()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error.'
  }
}

async function liberar(addr) {
  try {
    await ipPoolsApi.liberar(addr.id)
    msg.value = `IP ${addr.ip} liberada.`
    await loadAddresses(pagination.value.current_page)
    await loadPool()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error.'
  }
}

function openOcupar(addr) {
  ocuparModal.value = addr
  ocuparForm.value = { ocupado_por: '', usuario_pppoe: '', notas: '' }
}

async function confirmOcupar() {
  if (!ocuparModal.value) return
  try {
    await ipPoolsApi.ocupar(ocuparModal.value.id, ocuparForm.value)
    msg.value = `IP ${ocuparModal.value.ip} marcada como ocupada.`
    ocuparModal.value = null
    await loadAddresses(pagination.value.current_page)
    await loadPool()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error.'
  }
}

function startEditNotes(addr) {
  editingNotes.value = addr.id
  notesDraft.value = addr.notas ?? ''
}

async function saveNotes(addr) {
  try {
    await ipPoolsApi.updateAddress(addr.id, { notas: notesDraft.value })
    editingNotes.value = null
    msg.value = 'Notas actualizadas.'
    await loadAddresses(pagination.value.current_page)
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Error.'
  }
}

watch(filter, () => loadAddresses(1))

onMounted(async () => {
  await loadPool()
  await loadAddresses()
})
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      :eyebrow="`IP Pools · ${pool?.nombre ?? '...'}`"
      title="IPs de la pool"
      :subtitle="pool ? `${pool.rango_inicio} — ${pool.rango_fin}` : ''"
    >
      <template #actions>
        <button type="button" class="btn-secondary" @click="router.push('/configuracion/routers/catalogos/ip-pools')">Volver</button>
      </template>
    </ModuleHeader>

    <div v-if="pool" class="stat-cards">
      <div class="stat-card"><p class="text-lg font-bold">{{ pool.total_ips }}</p><p class="text-[11px] text-gray-500">Total</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-green-600">{{ pool.disponibles }}</p><p class="text-[11px] text-gray-500">Disp.</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-red-600">{{ pool.ocupadas }}</p><p class="text-[11px] text-gray-500">Ocup.</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-amber-600">{{ pool.reservadas }}</p><p class="text-[11px] text-gray-500">Res.</p></div>
    </div>

    <div v-if="msg" class="alert-success">{{ msg }}</div>
    <div v-if="error" class="alert-error">{{ error }}</div>

    <div class="filters-row">
      <button
        v-for="f in filters"
        :key="f.value"
        type="button"
        :class="['px-3 py-1.5 rounded-xl text-xs font-medium transition-colors', filter === f.value ? 'bg-primary text-white' : 'bg-white border border-gray-200 text-gray-600 hover:border-primary/30']"
        @click="filter = f.value"
      >
        {{ f.label }}
      </button>
    </div>

    <div class="card-table">
      <div v-if="loading" class="py-10 text-center text-gray-400 text-sm">Cargando IPs...</div>
      <div v-else class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Pool</th>
              <th>Uso</th>
              <th>IP</th>
              <th>Estado</th>
              <th>Ocupado por</th>
              <th class="hidden lg:table-cell">Notas</th>
              <th class="hidden xl:table-cell">Creado</th>
              <th class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="addr in addresses" :key="addr.id">
              <td class="text-gray-400">{{ addr.id }}</td>
              <td>{{ addr.pool?.nombre ?? pool?.nombre }}</td>
              <td class="capitalize text-xs">{{ addr.pool?.uso ?? pool?.uso }}</td>
              <td class="font-mono text-xs font-medium">{{ addr.ip }}</td>
              <td><span :class="['badge', estadoClass[addr.estado]]">{{ addr.estado }}</span></td>
              <td class="text-xs text-gray-600">{{ addr.ocupado_por || addr.usuario_pppoe || '—' }}</td>
              <td class="hidden lg:table-cell max-w-[140px]">
                <template v-if="editingNotes === addr.id">
                  <input v-model="notesDraft" class="input !py-1 !text-xs" @keyup.enter="saveNotes(addr)" />
                </template>
                <span v-else class="text-xs text-gray-500 truncate block">{{ addr.notas || '—' }}</span>
              </td>
              <td class="text-xs text-gray-400 hidden xl:table-cell">{{ formatDate(addr.created_at) }}</td>
              <td class="text-right">
                <div class="flex items-center justify-end gap-0.5">
                  <IconBtn v-if="addr.estado === 'disponible'" title="Reservar" variant="warning" @click="reservar(addr)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                  </IconBtn>
                  <IconBtn v-if="addr.estado !== 'disponible'" title="Liberar" variant="success" @click="liberar(addr)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
                  </IconBtn>
                  <IconBtn v-if="addr.estado !== 'ocupado'" title="Marcar ocupada" variant="muted" @click="openOcupar(addr)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                  </IconBtn>
                  <IconBtn title="Notas" variant="primary" @click="startEditNotes(addr)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                  </IconBtn>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="pagination.last_page > 1" class="flex items-center justify-between px-3 py-2 border-t border-gray-100">
        <p class="text-[11px] text-gray-500">{{ pagination.total }} IPs · {{ pagination.current_page }}/{{ pagination.last_page }}</p>
        <div class="flex gap-1">
          <button type="button" class="btn-secondary !py-1 !px-2 !text-xs disabled:opacity-40" :disabled="pagination.current_page <= 1" @click="loadAddresses(pagination.current_page - 1)">Anterior</button>
          <button type="button" class="btn-secondary !py-1 !px-2 !text-xs disabled:opacity-40" :disabled="pagination.current_page >= pagination.last_page" @click="loadAddresses(pagination.current_page + 1)">Siguiente</button>
        </div>
      </div>
    </div>

    <!-- Ocupar modal -->
    <Teleport to="body">
      <div v-if="ocuparModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="ocuparModal = null" />
        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md p-6 border border-gray-100">
          <h3 class="font-bold text-gray-900 mb-1">Marcar IP como ocupada</h3>
          <p class="text-sm text-gray-500 font-mono mb-4">{{ ocuparModal.ip }}</p>
          <div class="space-y-3">
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Ocupado por</label>
              <input v-model="ocuparForm.ocupado_por" class="input" placeholder="Nombre cliente / referencia" />
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Usuario PPPoE</label>
              <input v-model="ocuparForm.usuario_pppoe" class="input" placeholder="usuario@pppoe" />
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Notas</label>
              <input v-model="ocuparForm.notas" class="input" />
            </div>
          </div>
          <div class="flex gap-2 mt-5">
            <button type="button" class="btn-primary flex-1" @click="confirmOcupar">Confirmar</button>
            <button type="button" class="px-4 py-2.5 border rounded-xl text-sm" @click="ocuparModal = null">Cancelar</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
