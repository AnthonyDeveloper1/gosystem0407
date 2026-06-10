<script setup>
import { computed, reactive, ref, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import pppoePlansApi from '@/services/pppoePlans'
import settingsApi from '@/services/settings'

const route = useRoute()
const router = useRouter()

const isEdit = computed(() => route.name === 'PppoePlanEdit')
const planId = computed(() => route.params.id)

const routers = ref([])
const profiles = ref([])
const loading = ref(false)
const loadingProfiles = ref(false)
const saving = ref(false)
const msg = ref('')
const error = ref('')
const profileError = ref('')

const form = reactive({
  router_id: '',
  tecnologia: 'pppoe',
  nombre: '',
  perfil_mikrotik: '',
  precio_base: '',
  igv_porcentaje: 18,
  precio_total: 0,
  moneda: 'PEN',
  notas: '',
  estado: 'activo',
})

const selectedRouter = computed(() =>
  routers.value.find((r) => String(r.id) === String(form.router_id)) ?? null
)

const precioTotal = computed(() => {
  const base = parseFloat(form.precio_base) || 0
  const igv = parseFloat(form.igv_porcentaje) || 0
  return Math.round((base + base * (igv / 100)) * 100) / 100
})

watch(precioTotal, (v) => { form.precio_total = v })

async function loadRouters() {
  try {
    const { data } = await settingsApi.getRouters()
    routers.value = data ?? []
    if (!form.router_id && route.query.router_id) {
      form.router_id = String(route.query.router_id)
    }
    if (!form.router_id && routers.value.length === 1) {
      form.router_id = String(routers.value[0].id)
    }
  } catch {
    error.value = 'No se pudieron cargar los routers.'
  }
}

async function loadPlan() {
  loading.value = true
  try {
    const { data } = await pppoePlansApi.get(planId.value)
    const p = data.data
    form.router_id = p.router_id ? String(p.router_id) : ''
    form.tecnologia = p.tecnologia
    form.nombre = p.nombre
    form.perfil_mikrotik = p.perfil_mikrotik
    form.precio_base = p.precio_base
    form.igv_porcentaje = p.igv_porcentaje
    form.precio_total = p.precio_total
    form.notas = p.notas ?? ''
    form.estado = p.estado
    profiles.value = p.perfil_mikrotik ? [p.perfil_mikrotik] : []
  } catch {
    error.value = 'No se pudo cargar el plan.'
  } finally {
    loading.value = false
  }
}

async function loadProfiles() {
  if (!form.router_id) {
    profileError.value = 'Selecciona un router primero.'
    return
  }
  loadingProfiles.value = true
  profileError.value = ''
  try {
    const { data } = await pppoePlansApi.loadPppProfiles(form.router_id)
    if (data.success === false) {
      profileError.value = data.message ?? 'No se pudieron cargar perfiles.'
      profiles.value = []
      return
    }
    profiles.value = data.data ?? []
    if (!profiles.value.length) {
      profileError.value = 'El router no devolvió perfiles PPP.'
    }
  } catch (e) {
    profileError.value = e.response?.data?.message ?? 'Error al cargar perfiles.'
    profiles.value = []
  } finally {
    loadingProfiles.value = false
  }
}

async function save() {
  saving.value = true
  msg.value = ''
  error.value = ''
  try {
    const payload = {
      nombre: form.nombre,
      perfil_mikrotik: form.perfil_mikrotik,
      precio_base: parseFloat(form.precio_base),
      igv_porcentaje: parseFloat(form.igv_porcentaje),
      notas: form.notas || null,
      estado: form.estado,
    }

    if (!isEdit.value) {
      payload.router_id = form.router_id ? Number(form.router_id) : null
      payload.tecnologia = form.tecnologia
    }

    if (isEdit.value) {
      await pppoePlansApi.update(planId.value, payload)
      msg.value = 'Plan actualizado correctamente.'
    } else {
      const { data } = await pppoePlansApi.create(payload)
      msg.value = data.message ?? 'Plan registrado correctamente.'
    }
    setTimeout(() => router.push('/configuracion/routers/catalogos/planes'), 900)
  } catch (e) {
    const errs = e.response?.data?.errors
    error.value = errs
      ? Object.values(errs).flat().join(' ')
      : (e.response?.data?.message ?? 'Error al guardar.')
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await loadRouters()
  if (isEdit.value) await loadPlan()
})
</script>

<template>
  <div class="page-content max-w-4xl">
    <ModuleHeader
      eyebrow="Catálogos · Planes"
      :title="`Panel · ${isEdit ? 'Editar plan' : 'Nuevo plan'}`"
    >
      <template #meta>
        <p v-if="selectedRouter" class="text-xs text-gray-500 mt-0.5">
          RB seleccionado: <span class="font-medium text-gray-700">#{{ selectedRouter.id }} · {{ selectedRouter.name }}</span>
        </p>
        <p v-else class="text-xs text-gray-400 mt-0.5">Sin router seleccionado</p>
      </template>
      <template #actions>
        <button type="button" class="btn-secondary" @click="router.push('/configuracion/routers/catalogos/planes')">Volver al listado</button>
      </template>
    </ModuleHeader>

    <div v-if="loading" class="card-compact text-center py-8 text-gray-400 text-sm">Cargando...</div>

    <form v-else class="section-card" @submit.prevent="save">
      <header class="section-card-header">
        <div class="section-card-header__main">
          <SectionHeaderIcon name="file-text" />
          <h3 class="section-card-title">Datos del plan</h3>
        </div>
      </header>
      <div class="section-card-body space-y-3">

      <!-- Fila 1: Router · Tecnología · Estado -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Router MikroTik</label>
          <select v-model="form.router_id" class="input" :disabled="isEdit">
            <option value="">— Seleccionar router —</option>
            <option v-for="r in routers" :key="r.id" :value="String(r.id)">{{ r.name }} ({{ r.host }})</option>
          </select>
          <p v-if="isEdit" class="text-[11px] text-gray-400 mt-0.5">No se modifica al editar.</p>
        </div>

        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Tecnología *</label>
          <select v-model="form.tecnologia" class="input" :disabled="isEdit" required>
            <option value="pppoe">PPPoE</option>
            <option value="simple_queue">Simple Queue</option>
          </select>
        </div>

        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Estado</label>
          <div class="flex items-center justify-between h-[42px] px-3 rounded-xl border border-gray-200 bg-white">
            <span class="text-sm text-gray-700">{{ form.estado === 'activo' ? 'Activo' : 'Inactivo' }}</span>
            <button
              type="button"
              :class="['relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors', form.estado === 'activo' ? 'bg-primary' : 'bg-gray-200']"
              @click="form.estado = form.estado === 'activo' ? 'inactivo' : 'activo'"
            >
              <span :class="['inline-block h-4 w-4 transform rounded-full bg-white transition-transform', form.estado === 'activo' ? 'translate-x-6' : 'translate-x-1']" />
            </button>
          </div>
        </div>
      </div>

      <!-- Fila 2: Nombre -->
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Nombre del plan *</label>
        <input v-model="form.nombre" type="text" required class="input" placeholder="Internet 200 Mbps" />
      </div>

      <!-- Fila 3: Perfil + botón cargar -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <label class="text-xs font-medium text-gray-600 shrink-0">Perfil ROS / PPP *</label>
        <button
          type="button"
          class="px-3 py-1.5 rounded-xl border border-gray-200 text-sm font-medium hover:border-primary/40 hover:text-primary disabled:opacity-50 transition-colors whitespace-nowrap self-start sm:self-auto"
          :disabled="loadingProfiles || !form.router_id"
          @click="loadProfiles"
        >
          {{ loadingProfiles ? 'Cargando...' : 'Cargar perfiles del RB' }}
        </button>
      </div>

      <!-- Fila 4: Selector de perfiles -->
      <div>
        <select v-model="form.perfil_mikrotik" class="input" required>
          <option value="" disabled>{{ profiles.length ? 'Seleccionar perfil...' : 'Cargar y elegir de la lista...' }}</option>
          <option v-for="p in profiles" :key="p" :value="p">{{ p }}</option>
        </select>
        <p v-if="profileError" class="text-xs text-red-500 mt-0.5">{{ profileError }}</p>
        <p v-else-if="form.perfil_mikrotik" class="text-xs text-gray-500 mt-0.5">Perfil seleccionado: <span class="font-mono">{{ form.perfil_mikrotik }}</span></p>
      </div>

      <!-- Fila 5: Precio · IGV · Total · Moneda -->
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Precio base (S/) *</label>
          <input v-model="form.precio_base" type="number" step="0.01" min="0" required class="input" placeholder="50.00" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">IGV (%)</label>
          <input v-model="form.igv_porcentaje" type="number" step="0.01" min="0" max="100" class="input" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Total (S/)</label>
          <input :value="precioTotal.toFixed(2)" type="text" readonly class="input bg-gray-100 font-semibold" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Moneda</label>
          <input value="PEN" type="text" readonly class="input bg-gray-100" />
        </div>
      </div>

      <!-- Fila 6: Notas compactas -->
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Notas</label>
        <textarea v-model="form.notas" rows="2" class="input resize-none min-h-0 py-2" placeholder="Opcional" />
      </div>

      <p v-if="msg" class="text-sm text-green-600 font-medium">{{ msg }}</p>
      <p v-if="error" class="text-sm text-red-500">{{ error }}</p>

      <!-- Acciones -->
      <div class="flex gap-2 pt-2 border-t border-gray-100">
        <button type="button" class="btn-secondary" @click="router.push('/configuracion/routers/catalogos/planes')">Cancelar</button>
        <button type="submit" class="btn-primary !py-2 !px-4 !text-sm" :disabled="saving">
          {{ saving ? 'Guardando...' : (isEdit ? 'Guardar cambios' : 'Registrar') }}
        </button>
      </div>
      </div>
    </form>
  </div>
</template>
