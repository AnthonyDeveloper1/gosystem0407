<script setup>
import { ref, reactive, onMounted } from 'vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import activeClientsApi from '@/services/activeClients'

const props = defineProps({
  client: { type: Object, required: true },
})

const emit = defineEmits(['updated'])

const saving = ref(false)
const successMsg = ref('')
const errorMsg = ref('')

const form = reactive({
  email: '',
  telefono_1: '',
  telefono_2: '',
  aviso_whatsapp: true,
  aviso_email: false,
})

function syncForm() {
  form.email = props.client?.email ?? ''
  form.telefono_1 = props.client?.telefono_1 ?? ''
  form.telefono_2 = props.client?.telefono_2 ?? ''
  form.aviso_whatsapp = props.client?.aviso_whatsapp ?? true
  form.aviso_email = props.client?.aviso_email ?? false
}

async function save() {
  saving.value = true
  successMsg.value = ''
  errorMsg.value = ''
  try {
    const { data } = await activeClientsApi.updateNotificaciones(props.client.id, { ...form })
    successMsg.value = data.message ?? 'Preferencias guardadas.'
    emit('updated', data.data)
  } catch (e) {
    errorMsg.value = e.response?.data?.message ?? 'No se pudieron guardar las preferencias.'
  } finally {
    saving.value = false
  }
}

onMounted(syncForm)
</script>

<template>
  <div class="section-card">
    <header class="section-card-header">
      <div class="section-card-header__main">
        <SectionHeaderIcon title="Email y contacto" />
        <h3 class="section-card-title">Email & SMS / WhatsApp</h3>
      </div>
    </header>

    <p v-if="successMsg" class="text-xs text-green-700 bg-green-50 border border-green-200 rounded px-3 py-2 mb-3">{{ successMsg }}</p>
    <p v-if="errorMsg" class="alert-error mb-3">{{ errorMsg }}</p>

    <div class="grid md:grid-cols-2 gap-4 max-w-3xl">
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Email</label>
        <input v-model="form.email" type="email" class="input" placeholder="correo@ejemplo.com" />
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Teléfono principal</label>
        <input v-model="form.telefono_1" type="text" class="input" />
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Teléfono secundario</label>
        <input v-model="form.telefono_2" type="text" class="input" />
      </div>
    </div>

    <div class="flex flex-wrap gap-6 mt-4">
      <label class="inline-flex items-center gap-2 text-sm text-gray-700">
        <input v-model="form.aviso_whatsapp" type="checkbox" class="rounded border-gray-300" />
        Recibir avisos por WhatsApp
      </label>
      <label class="inline-flex items-center gap-2 text-sm text-gray-700">
        <input v-model="form.aviso_email" type="checkbox" class="rounded border-gray-300" />
        Recibir avisos por Email
      </label>
    </div>

    <div class="mt-5 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
      Los envíos automáticos (instalación, tickets, facturación) usan las plantillas configuradas en Ajustes → WhatsApp.
      El historial detallado de cada envío se registrará en una próxima versión.
    </div>

    <div class="mt-4">
      <button type="button" class="btn-primary !text-xs" :disabled="saving" @click="save">
        {{ saving ? 'Guardando...' : 'Guardar preferencias' }}
      </button>
    </div>
  </div>
</template>
