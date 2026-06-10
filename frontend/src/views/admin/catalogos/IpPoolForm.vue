<script setup>
import { reactive, ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import ipPoolsApi from '@/services/ipPools'

const route = useRoute()
const router = useRouter()

const isEdit = computed(() => !!route.params.id && route.name === 'IpPoolEdit')
const poolId = computed(() => route.params.id)

const saving = ref(false)
const loading = ref(false)
const msg = ref('')
const error = ref('')

const form = reactive({
  nombre: '',
  rango_inicio: '',
  rango_fin: '',
  uso: 'pppoe',
  descripcion: '',
  estado: 'activo',
})

onMounted(async () => {
  if (isEdit.value) {
    loading.value = true
    try {
      const { data } = await ipPoolsApi.get(poolId.value)
      const p = data.data
      form.nombre = p.nombre
      form.rango_inicio = p.rango_inicio
      form.rango_fin = p.rango_fin
      form.uso = p.uso
      form.descripcion = p.descripcion ?? ''
      form.estado = p.estado
    } catch {
      error.value = 'No se pudo cargar la pool.'
    } finally {
      loading.value = false
    }
  }
})

async function save() {
  saving.value = true
  msg.value = ''
  error.value = ''
  try {
    if (isEdit.value) {
      await ipPoolsApi.update(poolId.value, {
        nombre: form.nombre,
        uso: form.uso,
        descripcion: form.descripcion,
        estado: form.estado,
      })
      msg.value = 'Pool actualizada correctamente.'
      setTimeout(() => router.push('/configuracion/routers/catalogos/ip-pools'), 800)
    } else {
      const { data } = await ipPoolsApi.create({ ...form })
      msg.value = data.message ?? 'Pool creada e IPs generadas correctamente.'
      setTimeout(() => router.push('/configuracion/routers/catalogos/ip-pools'), 1200)
    }
  } catch (e) {
    error.value = e.response?.data?.message ?? e.response?.data?.errors
      ? Object.values(e.response.data.errors).flat().join(' ')
      : 'Error al guardar.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="page-content max-w-4xl">
    <ModuleHeader
      eyebrow="Catálogos · IP Pools"
      :title="isEdit ? 'Editar pool' : 'Nuevo pool'"
      :subtitle="isEdit ? 'Modifica metadatos (el rango no se puede cambiar).' : 'Genera IPs internas del rango indicado.'"
    >
      <template #actions>
        <button type="button" class="btn-secondary" @click="router.push('/configuracion/routers/catalogos/ip-pools')">Volver</button>
      </template>
    </ModuleHeader>

    <div v-if="loading" class="card-compact text-center py-8 text-gray-400 text-sm">Cargando...</div>

    <form v-else class="section-card" @submit.prevent="save">
      <header class="section-card-header">
        <div class="section-card-header__main">
          <SectionHeaderIcon name="network" />
          <h3 class="section-card-title">Datos del pool</h3>
        </div>
      </header>
      <div class="section-card-body space-y-3">
      <div class="form-grid">
        <div class="md:col-span-2 lg:col-span-3">
          <label class="block text-xs font-medium text-gray-600 mb-1">Nombre *</label>
          <input v-model="form.nombre" type="text" required class="input" placeholder="POOL CHIWAN" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Rango inicio *</label>
          <input v-model="form.rango_inicio" type="text" required :readonly="isEdit" :class="['input font-mono', isEdit ? 'bg-gray-100' : '']" placeholder="10.11.156.2" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Rango fin *</label>
          <input v-model="form.rango_fin" type="text" required :readonly="isEdit" :class="['input font-mono', isEdit ? 'bg-gray-100' : '']" placeholder="10.11.156.254" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Uso</label>
          <select v-model="form.uso" class="input">
            <option value="pppoe">PPPoE</option>
            <option value="simple_queue">Simple Queue</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Estado</label>
          <select v-model="form.estado" class="input">
            <option value="activo">Activo</option>
            <option value="inactivo">Inactivo</option>
          </select>
        </div>
      </div>

      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Descripción</label>
        <textarea v-model="form.descripcion" rows="2" class="input resize-none" placeholder="Opcional" />
      </div>

      <p v-if="!isEdit" class="text-[11px] text-gray-500 bg-gray-50 border border-gray-100 rounded-xl p-2">
        Al guardar se generarán todas las IPs del rango en estado <strong>disponible</strong>. No se envía nada a MikroTik.
      </p>

      <p v-if="msg" class="text-sm text-green-600">{{ msg }}</p>
      <p v-if="error" class="text-sm text-red-500">{{ error }}</p>

      <div class="flex gap-2 pt-1 border-t border-gray-100">
        <button type="submit" class="btn-primary !py-2 !px-4 !text-sm" :disabled="saving">{{ saving ? 'Guardando...' : 'Guardar' }}</button>
        <button type="button" class="btn-secondary" @click="router.push('/configuracion/routers/catalogos/ip-pools')">Cancelar</button>
      </div>
      </div>
    </form>
  </div>
</template>
