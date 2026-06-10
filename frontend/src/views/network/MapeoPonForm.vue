<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import ponNetworkMappingsApi from '@/services/ponNetworkMappings'
import clientsApi from '@/services/clients'
import ipPoolsApi from '@/services/ipPools'

const route = useRoute()
const router = useRouter()
const isEdit = computed(() => Boolean(route.params.id))
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const msg = ref('')
const routers = ref([])
const pools = ref([])

const form = reactive({
  smartolt_olt_id: '',
  smartolt_olt_name: '',
  board: '',
  port: '',
  pon_type: 'gpon',
  client_vlan_id: '10',
  vlan_id: '',
  mikrotik_router_id: '',
  ip_pool_id: '',
  zona: '',
  estado: 'activo',
  observacion: '',
})

async function loadCatalog() {
  const [catalogRes, poolsRes] = await Promise.all([
    clientsApi.catalog(),
    ipPoolsApi.list(),
  ])
  routers.value = catalogRes.data?.routers ?? []
  pools.value = poolsRes.data?.data ?? []
}

async function loadItem() {
  if (!isEdit.value) return
  const { data } = await ponNetworkMappingsApi.show(route.params.id)
  const row = data.data
  Object.assign(form, {
    smartolt_olt_id: row.smartolt_olt_id ?? '',
    smartolt_olt_name: row.smartolt_olt_name ?? '',
    board: row.board ?? '',
    port: row.port ?? '',
    pon_type: row.pon_type ?? 'gpon',
    client_vlan_id: row.client_vlan_id != null ? String(row.client_vlan_id) : '',
    vlan_id: row.vlan_id ?? '',
    mikrotik_router_id: row.mikrotik_router_id ? String(row.mikrotik_router_id) : '',
    ip_pool_id: row.ip_pool_id ? String(row.ip_pool_id) : '',
    zona: row.zona ?? '',
    estado: row.estado ?? 'activo',
    observacion: row.observacion ?? '',
  })
}

async function save() {
  saving.value = true
  error.value = ''
  msg.value = ''
  const payload = {
    ...form,
    client_vlan_id: form.client_vlan_id !== '' ? Number(form.client_vlan_id) : null,
    vlan_id: Number(form.vlan_id),
    mikrotik_router_id: Number(form.mikrotik_router_id),
    ip_pool_id: Number(form.ip_pool_id),
  }
  try {
    if (isEdit.value) {
      await ponNetworkMappingsApi.update(route.params.id, payload)
      msg.value = 'Mapeo actualizado.'
    } else {
      await ponNetworkMappingsApi.create(payload)
      msg.value = 'Mapeo creado.'
    }
    setTimeout(() => router.push('/network/mapeo-pon'), 500)
  } catch (e) {
    const errors = e.response?.data?.errors
    if (errors) {
      error.value = Object.values(errors).flat().join(' ')
    } else {
      error.value = e.response?.data?.message ?? 'No se pudo guardar.'
    }
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  loading.value = true
  try {
    await loadCatalog()
    await loadItem()
  } catch {
    error.value = 'No se pudo cargar el formulario.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Gestión de Red"
      :title="isEdit ? 'Editar mapeo PON' : 'Nuevo mapeo PON'"
      subtitle="OLT + PON → VLAN ONT + VLAN MikroTik → Pool + Router"
    >
      <template #actions>
        <button type="button" class="btn-secondary" @click="router.push('/network/mapeo-pon')">Volver</button>
      </template>
    </ModuleHeader>

    <div v-if="msg" class="alert-success">{{ msg }}</div>
    <div v-if="error" class="alert-error">{{ error }}</div>

    <div v-if="loading" class="card-compact text-center py-8 text-gray-400 text-sm">Cargando...</div>

    <form v-else class="card-compact space-y-4 max-w-3xl" @submit.prevent="save">
      <div>
        <h3 class="form-section-title">Datos físicos</h3>
        <div class="form-grid-2">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">OLT ID *</label>
            <input v-model="form.smartolt_olt_id" type="text" class="input font-mono" placeholder="6" required />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">OLT nombre</label>
            <input v-model="form.smartolt_olt_name" type="text" class="input" placeholder="Huawei-MA5608T" />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Board / Tarjeta *</label>
            <input v-model="form.board" type="text" class="input" placeholder="1" required />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Port / PON *</label>
            <input v-model="form.port" type="text" class="input" placeholder="5" required />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tipo PON *</label>
            <select v-model="form.pon_type" class="input">
              <option value="gpon">GPON</option>
              <option value="epon">EPON</option>
            </select>
          </div>
        </div>
      </div>

      <div>
        <h3 class="form-section-title">VLANs</h3>
        <div class="form-grid-2">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">VLAN cliente / ONT</label>
            <input v-model="form.client_vlan_id" type="number" min="1" max="4094" class="input" placeholder="10" />
            <p class="text-[11px] text-gray-400 mt-0.5">VLAN que se configurará en la ONT del cliente. Puede ser la misma para todos.</p>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">VLAN MikroTik / Red *</label>
            <input v-model="form.vlan_id" type="number" min="1" max="4094" class="input" placeholder="205" required />
            <p class="text-[11px] text-gray-400 mt-0.5">VLAN que la OLT entrega hacia el MikroTik para este PON.</p>
          </div>
        </div>
      </div>

      <div>
        <h3 class="form-section-title">Red</h3>
        <div class="form-grid-2">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Router / Concentrador *</label>
            <select v-model="form.mikrotik_router_id" class="input" required>
              <option value="">— Seleccionar —</option>
              <option v-for="r in routers" :key="r.id" :value="String(r.id)">{{ r.name }} ({{ r.host }})</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Pool de IP *</label>
            <select v-model="form.ip_pool_id" class="input" required>
              <option value="">— Seleccionar —</option>
              <option v-for="p in pools" :key="p.id" :value="String(p.id)">{{ p.nombre }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Zona / sector</label>
            <input v-model="form.zona" type="text" class="input" placeholder="Carmen Alto" />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Estado</label>
            <select v-model="form.estado" class="input">
              <option value="activo">Activo</option>
              <option value="inactivo">Inactivo</option>
            </select>
          </div>
        </div>
      </div>

      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Observación</label>
        <textarea v-model="form.observacion" rows="3" class="input resize-none" />
      </div>
      <div class="flex gap-2">
        <button type="submit" class="btn-primary !text-sm" :disabled="saving">
          {{ saving ? 'Guardando...' : (isEdit ? 'Guardar cambios' : 'Crear mapeo') }}
        </button>
        <button type="button" class="btn-secondary" @click="router.push('/network/mapeo-pon')">Cancelar</button>
      </div>
    </form>
  </div>
</template>
