<script setup>
import { ref, reactive, onMounted, watch } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import { useUsersStore } from '@/store/users'
import { useAuthStore } from '@/store/auth'

const store = useUsersStore()
const auth  = useAuthStore()

/* ── Modal state ──────────────────────────────────── */
const showModal   = ref(false)
const modalMode   = ref('create') // 'create' | 'edit'
const modalErrors = ref({})
const modalSaving = ref(false)
const modalSuccess = ref('')

const form = reactive({
  id:       null,
  name:     '',
  email:    '',
  dni:      '',
  phone:    '',
  password: '',
  role:     'vendedora',
  active:   true,
})

const ROLES = [
  { value: 'admin',             label: 'Administrador',        color: 'bg-purple-100 text-purple-700', icon: '🛡️' },
  { value: 'vendedora',         label: 'Vendedora',            color: 'bg-pink-100 text-pink-700',     icon: '💼' },
  { value: 'supervisor',        label: 'Supervisor',           color: 'bg-gray-100 text-gray-700',     icon: '👁️' },
  { value: 'atencion_cliente',  label: 'Atención al cliente',  color: 'bg-teal-100 text-teal-700',     icon: '📋' },
  { value: 'tecnico',           label: 'Técnico',              color: 'bg-cyan-100 text-cyan-700',     icon: '🔧' },
]

function roleInfo(role) {
  return ROLES.find(r => r.value === role) || ROLES[1]
}

/* ── Filters ──────────────────────────────────────── */
const searchTimeout = ref(null)
function onSearchInput(val) {
  clearTimeout(searchTimeout.value)
  searchTimeout.value = setTimeout(() => {
    store.setFilter('search', val)
    store.fetchUsers(1)
  }, 400)
}

function onFilterRole(val) {
  store.setFilter('role', val)
  store.fetchUsers(1)
}

function onFilterActive(val) {
  store.setFilter('active', val)
  store.fetchUsers(1)
}

/* ── CRUD actions ─────────────────────────────────── */
function openCreate() {
  modalMode.value = 'create'
  Object.assign(form, { id: null, name: '', email: '', dni: '', phone: '', password: '', role: 'vendedora', active: true })
  modalErrors.value = {}
  modalSuccess.value = ''
  showModal.value = true
}

function openEdit(user) {
  modalMode.value = 'edit'
  Object.assign(form, { id: user.id, name: user.name, email: user.email, dni: user.dni ?? '', phone: user.phone ?? '', password: '', role: user.role, active: user.active })
  modalErrors.value = {}
  modalSuccess.value = ''
  showModal.value = true
}

async function saveUser() {
  modalErrors.value = {}
  modalSuccess.value = ''
  modalSaving.value = true

  try {
    const payload = { ...form }
    if (modalMode.value === 'edit' && !payload.password) {
      delete payload.password
    }
    if (!String(payload.email ?? '').trim()) {
      payload.email = null
    }
    if (!String(payload.phone ?? '').trim()) {
      payload.phone = null
    }
    delete payload.id

    if (modalMode.value === 'create') {
      await store.createUser(payload)
      modalSuccess.value = 'Usuario creado correctamente.'
    } else {
      await store.updateUser(form.id, payload)
      modalSuccess.value = 'Usuario actualizado correctamente.'
    }
    setTimeout(() => { showModal.value = false }, 800)
  } catch (e) {
    if (e.response?.status === 422) {
      modalErrors.value = e.response.data.errors ?? {}
      if (e.response.data.message && !e.response.data.errors) {
        modalErrors.value = { _global: [e.response.data.message] }
      }
    } else {
      modalErrors.value = { _global: [e.response?.data?.message ?? 'Error al guardar.'] }
    }
  } finally {
    modalSaving.value = false
  }
}

async function toggleActive(user) {
  if (!auth.isAdmin) {
    alert('Solo un administrador puede activar o desactivar usuarios.')
    return
  }

  if (user.id === auth.user?.id) {
    alert('No puedes desactivar tu propia cuenta.')
    return
  }
  const action = user.active ? 'desactivar' : 'activar'
  if (!confirm(`¿${action.charAt(0).toUpperCase() + action.slice(1)} a ${user.name}?`)) return

  try {
    await store.updateUser(user.id, { active: !user.active })
  } catch (e) {
    alert(e.response?.data?.message ?? 'Error al actualizar.')
  }
}

async function deleteUser(user) {
  if (!auth.isAdmin) {
    alert('Solo un administrador puede eliminar usuarios.')
    return
  }

  if (user.id === auth.user?.id) {
    alert('No puedes eliminar tu propia cuenta.')
    return
  }

  if (!confirm(`¿Eliminar permanentemente a "${user.name}"?\nEsta acción no se puede deshacer.`)) return

  try {
    await store.removeUser(user.id)
  } catch (e) {
    alert(e.response?.data?.message ?? 'Error al eliminar.')
  }
}

function fieldError(field) {
  return modalErrors.value[field]?.[0]
}

/* ── Pagination ───────────────────────────────────── */
function changePage(page) {
  if (page < 1 || page > store.pagination.last_page) return
  store.fetchUsers(page)
}

/* ── Init ─────────────────────────────────────────── */
onMounted(() => {
  store.resetFilters()
  store.fetchUsers(1)
})
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader title="Gestión de Staff" subtitle="Administra el personal y accesos del sistema">
      <template #actions>
        <button @click="openCreate" class="btn-primary !py-2 !px-4 !text-sm flex items-center gap-2">
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
          </svg>
          Nuevo personal
        </button>
      </template>
    </ModuleHeader>

    <!-- Stats compact -->
    <div class="stat-cards">
      <div class="stat-card">
        <p class="text-lg font-bold text-gray-800">{{ store.items.filter(u => u.role === 'vendedora').length }}</p>
        <p class="text-[11px] text-gray-500">Vendedoras</p>
      </div>
      <div class="stat-card">
        <p class="text-lg font-bold text-gray-800">{{ store.items.filter(u => u.role === 'supervisor').length }}</p>
        <p class="text-[11px] text-gray-500">Supervisores</p>
      </div>
      <div class="stat-card">
        <p class="text-lg font-bold text-gray-800">{{ store.items.filter(u => u.role === 'admin').length }}</p>
        <p class="text-[11px] text-gray-500">Administradores</p>
      </div>
    </div>

    <!-- Filters -->
    <div class="filters-bar">
      <div class="flex-1 relative min-w-[180px]">
        <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <input
          type="text"
          placeholder="Buscar nombre o correo..."
          class="input pl-9"
          :value="store.filters.search"
          @input="onSearchInput($event.target.value)"
        />
      </div>
      <select class="input w-full sm:w-36" :value="store.filters.role" @change="onFilterRole($event.target.value)">
        <option value="">Todos los roles</option>
        <option value="admin">Administrador</option>
        <option value="vendedora">Vendedora</option>
        <option value="supervisor">Supervisor</option>
        <option value="atencion_cliente">Atención al cliente</option>
      </select>
      <select class="input w-full sm:w-32" :value="store.filters.active" @change="onFilterActive($event.target.value)">
        <option value="">Todos</option>
        <option value="true">Activos</option>
        <option value="false">Inactivos</option>
      </select>
    </div>

    <!-- Loading -->
    <div v-if="store.loading" class="flex justify-center py-10">
      <svg class="w-7 h-7 animate-spin text-primary" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
      </svg>
    </div>

    <!-- Users table -->
    <div v-else-if="store.items.length" class="card-table">
      <div class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>Usuario</th>
              <th>Rol</th>
              <th>Estado</th>
              <th class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="user in store.items" :key="user.id">
              <td>
                <div class="flex items-center gap-2">
                  <div
                    :class="[
                      'w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold text-white shrink-0',
                      user.role === 'admin' ? 'bg-purple-500' : user.role === 'supervisor' ? 'bg-gray-500' : 'bg-pink-500',
                    ]"
                  >
                    {{ user.name.charAt(0).toUpperCase() }}
                  </div>
                  <div class="min-w-0">
                    <p class="font-medium text-gray-800 text-sm truncate">{{ user.name }}</p>
                    <p class="text-[11px] text-gray-400 truncate">
                      {{ user.phone || (user.dni ? `DNI ${user.dni}` : user.email || '—') }}
                    </p>
                  </div>
                </div>
              </td>
              <td>
                <span :class="['badge', roleInfo(user.role).color]">
                  {{ roleInfo(user.role).label }}
                </span>
              </td>
              <td>
                <button
                  @click="toggleActive(user)"
                  :disabled="!auth.isAdmin || user.id === auth.user?.id"
                  :class="[
                    'badge transition-colors',
                    user.active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500',
                    !auth.isAdmin || user.id === auth.user?.id ? 'cursor-default opacity-60' : 'cursor-pointer hover:opacity-80',
                  ]"
                  :title="user.active ? 'Desactivar' : 'Activar'"
                >
                  {{ user.active ? 'Activo' : 'Inactivo' }}
                </button>
              </td>
              <td class="text-right">
                <div class="flex items-center justify-end gap-0.5">
                  <IconBtn title="Editar" variant="primary" @click="openEdit(user)">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                  </IconBtn>
                  <IconBtn
                    v-if="auth.isAdmin && user.id !== auth.user?.id"
                    title="Eliminar"
                    variant="danger"
                    @click="deleteUser(user)"
                  >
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

      <div v-if="store.pagination.last_page > 1" class="flex items-center justify-between px-3 py-2 border-t border-gray-100 bg-gray-50/40">
        <p class="text-[11px] text-gray-500">{{ store.pagination.total }} usuario{{ store.pagination.total !== 1 ? 's' : '' }}</p>
        <div class="flex gap-1">
          <button @click="changePage(store.pagination.current_page - 1)" :disabled="store.pagination.current_page <= 1" class="btn-secondary !py-1 !px-2 !text-xs disabled:opacity-40">Anterior</button>
          <span class="px-2 py-1 text-xs text-gray-500">{{ store.pagination.current_page }} / {{ store.pagination.last_page }}</span>
          <button @click="changePage(store.pagination.current_page + 1)" :disabled="store.pagination.current_page >= store.pagination.last_page" class="btn-secondary !py-1 !px-2 !text-xs disabled:opacity-40">Siguiente</button>
        </div>
      </div>
    </div>

    <!-- Empty state -->
    <div v-else class="card-compact text-center py-8">
      <p class="text-gray-500 text-sm">No se encontraron usuarios.</p>
      <button @click="openCreate" class="text-primary text-sm font-medium mt-2 hover:underline">Crear primer usuario</button>
    </div>

    <!-- ═══════════ Modal: Create/Edit User ═══════════ -->
    <Teleport to="body">
      <Transition name="modal">
        <div
          v-if="showModal"
          class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
          <!-- Backdrop -->
          <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" @click="showModal = false" />

          <!-- Dialog -->
          <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
              <h2 class="text-base font-semibold text-gray-800">
                {{ modalMode === 'create' ? 'Nuevo Usuario' : 'Editar Usuario' }}
              </h2>
              <button
                @click="showModal = false"
                class="p-1.5 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors"
              >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <form @submit.prevent="saveUser" class="px-5 py-4 space-y-3">
              <!-- Global error -->
              <div v-if="modalErrors._global" class="bg-red-50 border border-red-200 text-red-600 text-sm rounded-xl px-4 py-2.5">
                {{ modalErrors._global[0] }}
              </div>

              <!-- Success -->
              <div v-if="modalSuccess" class="bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl px-4 py-2.5 flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                {{ modalSuccess }}
              </div>

              <div class="form-grid">
                <!-- Name -->
                <div>
                  <label class="block text-xs font-medium text-gray-600 mb-1">Nombre completo *</label>
                  <input v-model="form.name" type="text" placeholder="María López" :class="['input', fieldError('name') ? 'border-red-400' : '']" />
                  <p v-if="fieldError('name')" class="text-red-500 text-xs mt-0.5">{{ fieldError('name') }}</p>
                </div>
                <!-- DNI -->
                <div>
                  <label class="block text-xs font-medium text-gray-600 mb-1">DNI *</label>
                  <input :value="form.dni" @input="form.dni = ($event.target.value || '').replace(/\D/g, '').slice(0, 8)" type="text" inputmode="numeric" placeholder="12345678" :class="['input', fieldError('dni') ? 'border-red-400' : '']" />
                  <p v-if="fieldError('dni')" class="text-red-500 text-xs mt-0.5">{{ fieldError('dni') }}</p>
                  <p v-else class="text-[11px] text-gray-400 mt-0.5">8 dígitos · usado para iniciar sesión</p>
                </div>
              </div>

              <!-- Password -->
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">
                  Contraseña {{ modalMode === 'edit' ? '(vacío = no cambiar)' : '*' }}
                </label>
                <input v-model="form.password" type="password" placeholder="Mínimo 8 caracteres" :class="['input', fieldError('password') ? 'border-red-400' : '']" />
                <p v-if="fieldError('password')" class="text-red-500 text-xs mt-0.5">{{ fieldError('password') }}</p>
                <p v-else class="text-[11px] text-gray-400 mt-0.5">Letras, números o ambos. Sin mayúsculas obligatorias.</p>
              </div>

              <!-- Phone optional -->
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Celular (opcional)</label>
                <input
                  :value="form.phone"
                  @input="form.phone = ($event.target.value || '').replace(/[^\d+]/g, '').slice(0, 15)"
                  type="text"
                  inputmode="tel"
                  placeholder="963958116"
                  :class="['input', fieldError('phone') ? 'border-red-400' : '']"
                />
                <p v-if="fieldError('phone')" class="text-red-500 text-xs mt-0.5">{{ fieldError('phone') }}</p>
                <p v-else class="text-[11px] text-gray-400 mt-0.5">Usado en WhatsApp de pre-registro para vendedoras. No usar el DNI.</p>
              </div>

              <!-- Email optional -->
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Correo electrónico (opcional)</label>
                <input v-model="form.email" type="email" placeholder="correo@ejemplo.com" :class="['input', fieldError('email') ? 'border-red-400' : '']" />
                <p v-if="fieldError('email')" class="text-red-500 text-xs mt-0.5">{{ fieldError('email') }}</p>
              </div>

              <!-- Role -->
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1.5">Rol *</label>
                <div class="grid grid-cols-3 gap-2">
                  <label
                    v-for="r in ROLES"
                    :key="r.value"
                    :class="[
                      'flex flex-col items-center gap-1 px-3 py-3 rounded-xl border cursor-pointer text-center transition-all',
                      form.role === r.value
                        ? 'border-primary bg-primary/5 border-2'
                        : 'border-gray-200 hover:border-gray-300',
                      // Prevent self role change
                      modalMode === 'edit' && form.id === auth.user?.id ? 'opacity-50 pointer-events-none' : '',
                    ]"
                  >
                    <input v-model="form.role" :value="r.value" type="radio" class="hidden" />
                    <span class="text-xl">{{ r.icon }}</span>
                    <span class="text-xs font-medium" :class="form.role === r.value ? 'text-primary' : 'text-gray-600'">
                      {{ r.label }}
                    </span>
                  </label>
                </div>
              </div>

              <!-- Active toggle -->
              <div class="flex items-center justify-between py-1">
                <div>
                  <p class="text-sm font-medium text-gray-700">Cuenta activa</p>
                </div>
                <button
                  type="button"
                  @click="form.active = !form.active"
                  :disabled="modalMode === 'edit' && form.id === auth.user?.id"
                  :class="[
                    'relative w-11 h-6 rounded-full transition-colors',
                    form.active ? 'bg-primary' : 'bg-gray-300',
                    modalMode === 'edit' && form.id === auth.user?.id ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer',
                  ]"
                >
                  <span
                    :class="[
                      'absolute top-0.5 left-0.5 w-5 h-5 bg-white rounded-full shadow transition-transform',
                      form.active ? 'translate-x-5' : 'translate-x-0',
                    ]"
                  />
                </button>
              </div>

              <div class="flex gap-2 justify-end pt-2 border-t border-gray-100">
                <button type="button" @click="showModal = false" class="btn-secondary">Cancelar</button>
                <button type="submit" :disabled="modalSaving" class="btn-primary !py-2 !px-5">
                  <svg v-if="modalSaving" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                  </svg>
                  {{ modalSaving ? 'Guardando...' : modalMode === 'create' ? 'Crear Usuario' : 'Guardar Cambios' }}
                </button>
              </div>
            </form>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<style scoped>
.modal-enter-active, .modal-leave-active { transition: opacity 0.2s ease; }
.modal-enter-from, .modal-leave-to       { opacity: 0; }
</style>
