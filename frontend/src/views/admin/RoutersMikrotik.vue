<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import settingsApi from '@/services/settings'
import { formatDateTimeLima } from '@/utils/dateFormat'

const vueRouter = useRouter()

const META_KEY = 'gosystems_router_meta'
const VERIFY_KEY = 'gosystems_router_verified'

const routers = ref([])
const loading = ref(true)
const saving = ref(false)
const search = ref('')
const selectedIds = ref([])
const batchAction = ref('')
const testingRouterId = ref(null)
const showFormModal = ref(false)
const showDetailModal = ref(false)
const detailRouter = ref(null)
const feedbackMsg = ref('')
const feedbackError = ref('')
const showPassword = ref(false)
const editingId = ref(null)
const catalogOpen = ref(false)

const routerMeta = ref({})
const verifyStatus = ref({})

const routerForm = reactive({
  name: '',
  host: '',
  port: 8728,
  username: '',
  password: '',
  use_tls: false,
  is_active: true,
  zone: '',
  calendar: '',
})

const LICENSE_LIMIT = 8

const filteredRouters = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return routers.value
  return routers.value.filter((r) => {
    const meta = routerMeta.value[r.id] || {}
    return (
      r.name?.toLowerCase().includes(q) ||
      r.host?.toLowerCase().includes(q) ||
      r.username?.toLowerCase().includes(q) ||
      (meta.zone || '').toLowerCase().includes(q)
    )
  })
})

const allSelected = computed({
  get: () => filteredRouters.value.length > 0 && filteredRouters.value.every((r) => selectedIds.value.includes(r.id)),
  set: (val) => {
    if (val) {
      selectedIds.value = filteredRouters.value.map((r) => r.id)
    } else {
      selectedIds.value = []
    }
  },
})

function loadLocalData() {
  try { routerMeta.value = JSON.parse(localStorage.getItem(META_KEY) || '{}') } catch { routerMeta.value = {} }
  try { verifyStatus.value = JSON.parse(localStorage.getItem(VERIFY_KEY) || '{}') } catch { verifyStatus.value = {} }
}

function saveMeta(id) {
  routerMeta.value[id] = {
    zone: routerForm.zone,
    calendar: routerForm.calendar,
  }
  localStorage.setItem(META_KEY, JSON.stringify(routerMeta.value))
}

function saveVerify(id, ok, message = '') {
  verifyStatus.value[id] = {
    ok,
    at: new Date().toISOString(),
    message,
  }
  localStorage.setItem(VERIFY_KEY, JSON.stringify(verifyStatus.value))
}

function getMeta(id) {
  return routerMeta.value[id] || { zone: '—', calendar: '—' }
}

const formatDate = formatDateTimeLima

function resetForm() {
  routerForm.name = ''
  routerForm.host = ''
  routerForm.port = 8728
  routerForm.username = ''
  routerForm.password = ''
  routerForm.use_tls = false
  routerForm.is_active = true
  routerForm.zone = ''
  routerForm.calendar = ''
  editingId.value = null
  showPassword.value = false
}

function openCreate() {
  resetForm()
  showFormModal.value = true
}

function openEdit(router) {
  editingId.value = router.id
  routerForm.name = router.name
  routerForm.host = router.host
  routerForm.port = router.port
  routerForm.username = router.username
  routerForm.password = ''
  routerForm.use_tls = router.use_tls
  routerForm.is_active = router.is_active ?? true
  const meta = getMeta(router.id)
  routerForm.zone = meta.zone === '—' ? '' : (meta.zone || '')
  routerForm.calendar = meta.calendar === '—' ? '' : (meta.calendar || '')
  showPassword.value = false
  showFormModal.value = true
}

function openDetails(router) {
  detailRouter.value = router
  showDetailModal.value = true
}

function toggleSelect(id) {
  const idx = selectedIds.value.indexOf(id)
  if (idx === -1) selectedIds.value.push(id)
  else selectedIds.value.splice(idx, 1)
}

async function fetchRouters() {
  loading.value = true
  feedbackError.value = ''
  try {
    const { data } = await settingsApi.getRouters()
    routers.value = data
  } catch {
    feedbackError.value = 'No se pudieron cargar los routers.'
  } finally {
    loading.value = false
  }
}

async function saveRouter() {
  saving.value = true
  feedbackMsg.value = ''
  feedbackError.value = ''
  try {
    const payload = {
      name: routerForm.name,
      host: routerForm.host,
      port: routerForm.port,
      username: routerForm.username,
      use_tls: routerForm.use_tls,
      is_active: routerForm.is_active,
    }
    if (routerForm.password) payload.password = routerForm.password

    let savedId = editingId.value
    if (editingId.value) {
      if (!payload.password) delete payload.password
      await settingsApi.updateRouter(editingId.value, payload)
      feedbackMsg.value = 'Router actualizado correctamente.'
    } else {
      if (!routerForm.password) {
        feedbackError.value = 'La contraseña es obligatoria al crear un router.'
        return
      }
      payload.password = routerForm.password
      const { data } = await settingsApi.createRouter(payload)
      savedId = data.router?.id
      feedbackMsg.value = 'Router creado correctamente.'
    }

    if (savedId) saveMeta(savedId)
    showFormModal.value = false
    resetForm()
    await fetchRouters()
  } catch (e) {
    feedbackError.value = e.response?.data?.message ?? 'Error al guardar router.'
  } finally {
    saving.value = false
  }
}

async function testRouterConnection(id) {
  testingRouterId.value = id
  feedbackMsg.value = ''
  feedbackError.value = ''
  try {
    const { data } = await settingsApi.testRouter(id)
    if (data.success) {
      feedbackMsg.value = data.message
      saveVerify(id, true, data.message)
    } else {
      feedbackError.value = data.message
      saveVerify(id, false, data.message)
    }
  } catch (e) {
    feedbackError.value = e.response?.data?.message ?? 'Error de conexión.'
    saveVerify(id, false, feedbackError.value)
  } finally {
    testingRouterId.value = null
  }
}

async function testFromForm() {
  if (editingId.value) {
    await testRouterConnection(editingId.value)
    return
  }
  feedbackError.value = 'Guarda el router primero para probar la conexión.'
}

async function deleteRouter(id, name = '') {
  const label = name ? `"${name}"` : 'este router'
  if (!confirm(`¿Eliminar ${label}? Esta acción no se puede deshacer.`)) return
  feedbackMsg.value = ''
  feedbackError.value = ''
  try {
    await settingsApi.deleteRouter(id)
    delete routerMeta.value[id]
    delete verifyStatus.value[id]
    localStorage.setItem(META_KEY, JSON.stringify(routerMeta.value))
    localStorage.setItem(VERIFY_KEY, JSON.stringify(verifyStatus.value))
    if (detailRouter.value?.id === id) {
      detailRouter.value = null
      showDetailModal.value = false
    }
    feedbackMsg.value = 'Router eliminado.'
    selectedIds.value = selectedIds.value.filter((x) => x !== id)
    await fetchRouters()
  } catch (e) {
    feedbackError.value = e.response?.data?.message ?? 'Error al eliminar.'
  }
}

async function runBatchAction() {
  if (!batchAction.value) return
  if (!selectedIds.value.length) {
    feedbackError.value = 'Selecciona al menos un router.'
    return
  }
  if (batchAction.value === 'test') {
    for (const id of selectedIds.value) {
      await testRouterConnection(id)
    }
  } else if (batchAction.value === 'ping') {
    feedbackMsg.value = `Ping simulado a ${selectedIds.value.length} router(s). Use Test API para verificar conexión real.`
  } else {
    feedbackMsg.value = `Acción "${batchAction.value}" disponible próximamente.`
  }
}

function showToolMessage(label) {
  feedbackMsg.value = `${label}: función disponible próximamente.`
  feedbackError.value = ''
}

function openCutScript(router = null) {
  const query = {}
  if (router?.name) {
    query.router = router.name
  } else if (selectedIds.value.length === 1) {
    const r = routers.value.find((x) => x.id === selectedIds.value[0])
    if (r?.name) query.router = r.name
  }
  vueRouter.push({ path: '/configuracion/corte-mikrotik', query })
}

onMounted(() => {
  loadLocalData()
  fetchRouters()
})
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Configuración · Red · MikroTik"
      title="Routers MikroTik"
      subtitle="Gestión de dispositivos MikroTik"
    >
      <template #actions>
        <span class="text-[11px] font-medium text-gray-600 bg-gray-50 border border-gray-200 rounded-xl px-2.5 py-1">
          {{ routers.length }} / {{ LICENSE_LIMIT }} routers
        </span>
        <button type="button" class="btn-secondary" @click="vueRouter.push('/dashboard')">Inicio</button>
        <button type="button" class="btn-primary !py-2 !px-4 !text-sm flex items-center gap-1.5" @click="openCreate">
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" /></svg>
          Agregar Router
        </button>
      </template>
    </ModuleHeader>

    <div class="space-y-2">
      <div v-if="feedbackMsg" class="alert-success !mb-0">{{ feedbackMsg }}</div>
      <div v-if="feedbackError" class="alert-error !mb-0">{{ feedbackError }}</div>

      <!-- Action bar -->
      <div class="filters-bar !mb-0">
        <div class="flex items-center gap-2 flex-1">
          <select v-model="batchAction" class="input !py-2 !text-sm max-w-[180px]">
            <option value="">Acción en lote...</option>
            <option value="test">Test API</option>
            <option value="ping">Ping</option>
            <option value="backup">Backup</option>
          </select>
          <button type="button" class="btn-primary !py-2 !px-3 !text-sm" @click="runBatchAction">
            Ejecutar
          </button>
          <span class="text-xs text-gray-500">{{ selectedIds.length }} sel.</span>
        </div>
        <div class="flex flex-wrap gap-1.5">
          <button type="button" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors" @click="showToolMessage('Estadística')">Estadística</button>
          <button type="button" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors" @click="showToolMessage('Ping')">Ping</button>
          <button type="button" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors" @click="batchAction = 'test'; runBatchAction()">Test API</button>
          <button type="button" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors" @click="showToolMessage('Backup')">Backup</button>
          <button type="button" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors" @click="openCutScript()">Script de corte</button>
        </div>
      </div>

      <!-- Toolbar -->
      <div class="flex flex-wrap gap-2">
        <button type="button" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors" @click="showToolMessage('Exportar')">Exportar ▾</button>
        <button type="button" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors" @click="showToolMessage('Herramientas')">Herramientas ▾</button>
        <button type="button" class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors" @click="showToolMessage('Utilerías')">Utilerías ▾</button>

        <!-- Catálogos dropdown -->
        <div class="relative">
          <button
            type="button"
            class="px-3 py-1.5 text-xs font-medium bg-white border border-gray-200 rounded-lg hover:border-primary/30 hover:text-primary transition-colors"
            @click="catalogOpen = !catalogOpen"
          >
            Catálogos ▾
          </button>
          <div
            v-if="catalogOpen"
            class="absolute left-0 top-full mt-1 z-20 w-56 bg-white border border-gray-200 rounded-xl shadow-lg py-2 text-sm"
          >
            <p class="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-gray-400">Planes comerciales</p>
            <button type="button" class="w-full text-left px-3 py-2 hover:bg-primary/5 hover:text-primary" @click="catalogOpen = false; vueRouter.push('/configuracion/routers/catalogos/planes')">Ver planes</button>
            <button type="button" class="w-full text-left px-3 py-2 hover:bg-primary/5 hover:text-primary" @click="catalogOpen = false; vueRouter.push('/configuracion/routers/catalogos/planes/nuevo')">Nuevo plan</button>
            <div class="my-1 border-t border-gray-100" />
            <p class="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-gray-400">IP Pools</p>
            <button type="button" class="w-full text-left px-3 py-2 hover:bg-primary/5 hover:text-primary" @click="catalogOpen = false; vueRouter.push('/configuracion/routers/catalogos/ip-pools')">Ver pools</button>
            <button type="button" class="w-full text-left px-3 py-2 hover:bg-primary/5 hover:text-primary" @click="catalogOpen = false; vueRouter.push('/configuracion/routers/catalogos/ip-pools/nuevo')">Nuevo pool</button>
          </div>
        </div>
      </div>

      <!-- Table card -->
      <div class="card-table">
        <div class="toolbar-go toolbar-go--in-card flex-col sm:flex-row sm:items-center sm:justify-between">
          <h2 class="text-sm font-bold text-slate-800">Lista de routers</h2>
          <div class="relative max-w-xs w-full sm:w-64">
            <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input v-model="search" type="text" placeholder="Buscar..." class="input pl-9" />
          </div>
        </div>

        <div v-if="loading" class="py-10 text-center text-sm text-gray-400">Cargando routers...</div>
        <div v-else-if="!filteredRouters.length" class="py-10 text-center text-sm text-gray-400">
          No hay routers registrados.
          <button type="button" class="block mx-auto mt-1 text-primary hover:underline text-sm" @click="openCreate">Agregar el primero</button>
        </div>

        <div v-else class="overflow-x-auto">
          <table class="compact-table">
            <thead>
              <tr>
                <th class="w-8"><input v-model="allSelected" type="checkbox" class="rounded border-gray-300" /></th>
                <th>Nombre</th>
                <th>IP</th>
                <th>Usuario</th>
                <th>API</th>
                <th class="hidden lg:table-cell">Calendario</th>
                <th class="hidden lg:table-cell">Zona</th>
                <th class="hidden xl:table-cell">Creado</th>
                <th class="hidden md:table-cell">Verificación</th>
                <th class="text-right">Acciones</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in filteredRouters" :key="r.id">
                <td><input :checked="selectedIds.includes(r.id)" type="checkbox" class="rounded border-gray-300" @change="toggleSelect(r.id)" /></td>
                <td>
                  <div class="font-medium text-gray-900 text-sm">{{ r.name }}</div>
                  <span v-if="!r.is_active" class="text-[10px] text-amber-600">Inactivo</span>
                </td>
                <td class="font-mono text-xs text-gray-600">{{ r.host }}</td>
                <td class="text-gray-600">{{ r.username }}</td>
                <td>
                  <div class="flex items-center gap-1">
                    <span :class="['w-1.5 h-1.5 rounded-full', verifyStatus[r.id]?.ok ? 'bg-green-500' : verifyStatus[r.id]?.ok === false ? 'bg-red-400' : 'bg-gray-300']" />
                    <span class="font-mono text-xs">{{ r.host }}:{{ r.port }}</span>
                  </div>
                </td>
                <td class="text-gray-500 hidden lg:table-cell text-xs">{{ getMeta(r.id).calendar || '—' }}</td>
                <td class="text-gray-500 hidden lg:table-cell text-xs">{{ getMeta(r.id).zone || '—' }}</td>
                <td class="text-gray-400 text-xs hidden xl:table-cell">{{ formatDate(r.created_at) }}</td>
                <td class="text-gray-400 text-xs hidden md:table-cell">{{ formatDate(verifyStatus[r.id]?.at) }}</td>
                <td>
                  <div class="flex items-center justify-end gap-0.5">
                    <IconBtn title="Editar" variant="primary" @click="openEdit(r)">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </IconBtn>
                    <IconBtn title="Ver detalles" variant="muted" @click="openDetails(r)">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    </IconBtn>
                    <IconBtn title="Test API" variant="success" :disabled="testingRouterId === r.id" @click="testRouterConnection(r.id)">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    </IconBtn>
                    <IconBtn title="Eliminar" variant="danger" @click="deleteRouter(r.id, r.name)">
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

    <!-- Form modal -->
    <Teleport to="body">
      <div v-if="showFormModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="showFormModal = false" />
        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
          <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
            <h3 class="font-bold text-gray-900 text-sm">{{ editingId ? 'Editar router' : 'Agregar router' }}</h3>
            <button type="button" class="text-gray-400 hover:text-gray-600" @click="showFormModal = false">✕</button>
          </div>
          <form class="p-4 space-y-3" @submit.prevent="saveRouter">
            <div class="form-grid">
              <div class="md:col-span-2 lg:col-span-3">
                <label class="block text-xs font-medium text-gray-600 mb-1">Nombre *</label>
                <input v-model="routerForm.name" type="text" required class="input" placeholder="Router Principal" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">IP / Host *</label>
                <input v-model="routerForm.host" type="text" required class="input" placeholder="192.168.1.1" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Puerto API *</label>
                <input v-model.number="routerForm.port" type="number" required min="1" max="65535" class="input" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Usuario *</label>
                <input v-model="routerForm.username" type="text" required class="input" placeholder="admin" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Contraseña {{ editingId ? '' : '*' }}</label>
                <div class="relative">
                  <input v-model="routerForm.password" :type="showPassword ? 'text' : 'password'" :required="!editingId" :placeholder="editingId ? 'Vacío = no cambiar' : 'Contraseña API'" class="input pr-9" />
                  <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400" @click="showPassword = !showPassword">👁</button>
                </div>
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Zona</label>
                <input v-model="routerForm.zone" type="text" class="input" placeholder="Lima Norte" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Calendario</label>
                <input v-model="routerForm.calendar" type="text" class="input" placeholder="24/7" />
              </div>
            </div>
            <div class="flex flex-wrap items-center gap-4">
              <label class="flex items-center gap-2 cursor-pointer text-sm"><input v-model="routerForm.use_tls" type="checkbox" class="rounded border-gray-300 text-primary" /><span>TLS</span></label>
              <label class="flex items-center gap-2 cursor-pointer text-sm"><input v-model="routerForm.is_active" type="checkbox" class="rounded border-gray-300 text-primary" /><span>Activo</span></label>
            </div>
            <div class="flex flex-wrap gap-2 pt-2 border-t border-gray-100">
              <button type="submit" class="btn-primary !py-2 !px-4 !text-sm" :disabled="saving">{{ saving ? 'Guardando...' : 'Guardar' }}</button>
              <button type="button" class="btn-secondary" :disabled="testingRouterId !== null" @click="testFromForm">Probar conexión</button>
              <button type="button" class="btn-secondary !border-0" @click="showFormModal = false">Cancelar</button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>

    <!-- Detail modal -->
    <Teleport to="body">
      <div v-if="showDetailModal && detailRouter" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="showDetailModal = false" />
        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md p-6 border border-gray-100">
          <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 bg-primary/10 rounded-xl flex items-center justify-center ring-1 ring-gray-200">
              <svg class="w-5 h-5 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
              </svg>
            </div>
            <h3 class="font-bold text-gray-900">{{ detailRouter.name }}</h3>
          </div>
          <dl class="space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-gray-500">IP / Host</dt><dd class="font-mono">{{ detailRouter.host }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Puerto API</dt><dd>{{ detailRouter.port }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Usuario</dt><dd>{{ detailRouter.username }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">TLS</dt><dd>{{ detailRouter.use_tls ? 'Sí' : 'No' }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Estado</dt><dd>{{ detailRouter.is_active ? 'Activo' : 'Inactivo' }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Zona</dt><dd>{{ getMeta(detailRouter.id).zone || '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Calendario</dt><dd>{{ getMeta(detailRouter.id).calendar || '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Creado</dt><dd>{{ formatDate(detailRouter.created_at) }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Actualizado</dt><dd>{{ formatDate(detailRouter.updated_at) }}</dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">Últ. verificación</dt><dd>{{ formatDate(verifyStatus[detailRouter.id]?.at) }}</dd></div>
          </dl>
          <div class="flex gap-2 mt-6 flex-wrap">
            <button type="button" class="btn-primary flex-1 min-w-[120px]" @click="openEdit(detailRouter); showDetailModal = false">Editar</button>
            <button type="button" class="btn-secondary flex-1 min-w-[120px]" @click="openCutScript(detailRouter); showDetailModal = false">Script de corte</button>
            <button type="button" class="px-4 py-2.5 rounded-xl border border-red-200 text-sm text-red-600 hover:bg-red-50" @click="deleteRouter(detailRouter.id, detailRouter.name)">Eliminar</button>
            <button type="button" class="px-4 py-2.5 rounded-xl border border-gray-200 text-sm" @click="showDetailModal = false">Cerrar</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
