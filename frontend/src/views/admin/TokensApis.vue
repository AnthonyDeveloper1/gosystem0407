<script setup>
import { computed, onMounted, ref } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import settingsApi from '@/services/settings'
import crmWhatsappApi from '@/services/crmWhatsapp'
import { formatDateTimeLima } from '@/utils/dateFormat'

const loading = ref(true)
const saving = ref(false)
const savingToken = ref(false)
const clearingToken = ref(false)
const testing = ref(false)
const reniecEnabled = ref(false)
const reniecConfigured = ref(false)
const reniecUpdatedAt = ref(null)
const reniecApiUrl = ref('https://apiperu.dev/api')
const reniecToken = ref('')
const showToken = ref(false)
const saveMsg = ref('')
const saveError = ref('')
const tokenMsg = ref('')
const tokenError = ref('')
const testMsg = ref('')
const testError = ref('')

const crmActivo = ref(false)
const crmNombreProveedor = ref('')
const crmBaseUrl = ref('')
const crmApiToken = ref('')
const crmModoPrueba = ref(true)
const crmTelefonoPrueba = ref('')
const crmTokenConfigured = ref(false)
const crmTokenMasked = ref(null)
const crmUpdatedAt = ref(null)
const crmIntegrationReady = ref(false)
const crmShowToken = ref(false)
const crmSaving = ref(false)
const crmTesting = ref(false)
const crmSaveMsg = ref('')
const crmSaveError = ref('')
const crmTestMsg = ref('')
const crmTestError = ref('')

const formattedUpdatedAt = computed(() => {
  if (!reniecUpdatedAt.value) return null
  return formatDateTimeLima(reniecUpdatedAt.value)
})

const formattedCrmUpdatedAt = computed(() => {
  if (!crmUpdatedAt.value) return null
  return formatDateTimeLima(crmUpdatedAt.value)
})

const crmCanTest = computed(() =>
  crmActivo.value
  && crmBaseUrl.value.trim()
  && crmTokenConfigured.value
  && crmTelefonoPrueba.value.trim(),
)

function applyCrmSettings(data) {
  crmActivo.value = data.activo ?? false
  crmNombreProveedor.value = data.nombre_proveedor ?? ''
  crmBaseUrl.value = data.base_url ?? ''
  crmModoPrueba.value = data.modo_prueba ?? true
  crmTelefonoPrueba.value = data.telefono_prueba ?? ''
  crmTokenConfigured.value = data.api_token_configured ?? false
  crmTokenMasked.value = data.api_token_masked ?? null
  crmUpdatedAt.value = data.updated_at ?? null
  crmIntegrationReady.value = data.integration_ready ?? false
}

onMounted(async () => {
  try {
    const [settingsRes, crmRes] = await Promise.all([
      settingsApi.getSettings(),
      crmWhatsappApi.getSettings(),
    ])
    const data = settingsRes.data
    reniecConfigured.value = data.reniec_configured ?? false
    reniecEnabled.value = data.reniec_enabled ?? false
    reniecUpdatedAt.value = data.reniec_updated_at ?? null
    if (data.reniec_api_url) reniecApiUrl.value = data.reniec_api_url
    applyCrmSettings(crmRes.data?.data ?? crmRes.data ?? {})
  } catch {
    saveError.value = 'No se pudieron cargar las configuraciones.'
  } finally {
    loading.value = false
  }
})

async function save() {
  saving.value = true
  saveMsg.value = ''
  saveError.value = ''
  try {
    await settingsApi.saveSettings({ reniec_enabled: reniecEnabled.value })
    saveMsg.value = 'Cambios guardados.'
  } catch (error) {
    saveError.value = error.response?.data?.message ?? 'Error al guardar.'
  } finally {
    saving.value = false
  }
}

async function saveToken() {
  if (!reniecToken.value.trim()) return
  savingToken.value = true
  tokenMsg.value = ''
  tokenError.value = ''
  try {
    await settingsApi.saveToken(reniecToken.value.trim())
    tokenMsg.value = 'Token guardado correctamente.'
    reniecConfigured.value = true
    reniecUpdatedAt.value = new Date().toISOString()
    reniecToken.value = ''
    showToken.value = false
  } catch (error) {
    tokenError.value = error.response?.data?.message ?? 'Error al guardar el token.'
  } finally {
    savingToken.value = false
  }
}

async function clearToken() {
  if (!confirm('¿Eliminar el token RENIEC guardado?')) return
  clearingToken.value = true
  tokenMsg.value = ''
  tokenError.value = ''
  try {
    await settingsApi.clearToken()
    tokenMsg.value = 'Token eliminado.'
    reniecConfigured.value = false
    reniecUpdatedAt.value = null
    reniecToken.value = ''
  } catch (error) {
    tokenError.value = error.response?.data?.message ?? 'Error al eliminar el token.'
  } finally {
    clearingToken.value = false
  }
}

async function testReniec() {
  testing.value = true
  testMsg.value = ''
  testError.value = ''
  try {
    const { data } = await settingsApi.testReniec()
    if (data.success) {
      testMsg.value = data.message
    } else {
      testError.value = data.message
    }
  } catch (error) {
    testError.value = error.response?.data?.message ?? 'Error de conexión.'
  } finally {
    testing.value = false
  }
}

async function saveCrmWhatsapp() {
  crmSaving.value = true
  crmSaveMsg.value = ''
  crmSaveError.value = ''
  try {
    const payload = {
      activo: crmActivo.value,
      nombre_proveedor: crmNombreProveedor.value.trim() || null,
      base_url: crmBaseUrl.value.trim() || null,
      modo_prueba: crmModoPrueba.value,
      telefono_prueba: crmTelefonoPrueba.value.trim() || null,
    }
    if (crmApiToken.value.trim()) {
      payload.api_token = crmApiToken.value.trim()
    }
    const { data } = await crmWhatsappApi.saveSettings(payload)
    applyCrmSettings(data.data ?? {})
    crmApiToken.value = ''
    crmShowToken.value = false
    crmSaveMsg.value = data.message ?? 'Cambios guardados.'
  } catch (error) {
    crmSaveError.value = error.response?.data?.message ?? 'Error al guardar CRM WhatsApp.'
  } finally {
    crmSaving.value = false
  }
}

async function testCrmWhatsapp() {
  crmTesting.value = true
  crmTestMsg.value = ''
  crmTestError.value = ''
  try {
    const { data } = await crmWhatsappApi.testConnection()
    if (data.success) {
      crmTestMsg.value = data.message
    } else {
      crmTestError.value = data.message
    }
  } catch (error) {
    crmTestError.value = error.response?.data?.message ?? 'Error al probar la conexión.'
  } finally {
    crmTesting.value = false
  }
}
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader
      eyebrow="Ajustes"
      title="Tokens / APIs externas"
      subtitle="Credenciales, tokens y conexiones con servicios externos."
    />

    <div v-if="loading" class="card-compact flex items-center gap-3 text-sm text-gray-500">
      <svg class="w-4 h-4 animate-spin flex-shrink-0" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
      </svg>
      Cargando...
    </div>

    <template v-else>
      <div class="card-compact space-y-3">
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="flex items-center gap-2 flex-wrap">
              <h2 class="text-base font-bold text-gray-900">RENIEC / APIPERU</h2>
              <span :class="['badge', reniecConfigured ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700']">
                {{ reniecConfigured ? 'Configurado' : 'No configurado' }}
              </span>
            </div>
            <p class="text-xs text-gray-500 mt-0.5">
              Token para consultas DNI.
              <span v-if="formattedUpdatedAt" class="text-gray-400">· {{ formattedUpdatedAt }}</span>
            </p>
          </div>
          <a href="https://apiperu.dev/api-peru-tokens" target="_blank" rel="noopener" class="text-xs font-medium text-primary hover:text-primary/80 shrink-0">Generar token ↗</a>
        </div>

        <div class="form-grid">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">URL API</label>
            <input :value="reniecApiUrl" type="text" readonly class="input bg-gray-100 text-gray-600 cursor-default" />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Token de acceso</label>
            <div class="relative">
              <input v-model="reniecToken" :type="showToken ? 'text' : 'password'" :placeholder="reniecConfigured ? '••••••••  (pegar nuevo para reemplazar)' : 'Pega tu token...'" class="input pr-10" autocomplete="off" />
              <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600" @click="showToken = !showToken">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
              </button>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="btn-primary !py-2 !px-4 !text-sm" :disabled="savingToken || !reniecToken.trim()" @click="saveToken">{{ savingToken ? 'Guardando...' : 'Guardar token' }}</button>
          <button type="button" class="btn-secondary" :disabled="testing || !reniecConfigured" @click="testReniec">{{ testing ? 'Probando...' : 'Probar conexión' }}</button>
          <button v-if="reniecConfigured" type="button" class="btn-secondary !text-red-600 !border-red-200 hover:!bg-red-50" :disabled="clearingToken" @click="clearToken">Limpiar token</button>
        </div>

        <p v-if="tokenMsg" class="text-sm text-green-600">{{ tokenMsg }}</p>
        <p v-if="tokenError" class="text-sm text-red-500">{{ tokenError }}</p>
        <p v-if="testMsg" class="text-sm text-green-600">{{ testMsg }}</p>
        <p v-if="testError" class="text-sm text-red-500">{{ testError }}</p>

        <div class="border-t border-gray-100 pt-3 flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-gray-800">Activar consulta en tiempo real</p>
            <p class="text-xs text-gray-500">Desactivado: no se consultará RENIEC en formularios.</p>
          </div>
          <button type="button" :class="['relative inline-flex h-6 w-11 items-center rounded-full transition-colors', reniecEnabled ? 'bg-primary' : 'bg-gray-200']" @click="reniecEnabled = !reniecEnabled">
            <span :class="['inline-block h-4 w-4 transform rounded-full bg-white transition-transform', reniecEnabled ? 'translate-x-6' : 'translate-x-1']" />
          </button>
        </div>
      </div>

      <div class="flex items-center justify-between mt-3">
        <div>
          <p v-if="saveMsg" class="text-sm text-green-600">{{ saveMsg }}</p>
          <p v-if="saveError" class="text-sm text-red-500">{{ saveError }}</p>
        </div>
        <button type="button" class="btn-primary !py-2 !px-4 !text-sm" :disabled="saving" @click="save">{{ saving ? 'Guardando...' : 'Guardar cambios' }}</button>
      </div>

      <div class="card-compact space-y-3 mt-4">
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="flex items-center gap-2 flex-wrap">
              <h2 class="text-base font-bold text-gray-900">CRM WhatsApp</h2>
              <span :class="['badge', crmIntegrationReady ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700']">
                {{ crmIntegrationReady ? 'Configurado' : 'No configurado' }}
              </span>
              <span v-if="crmActivo" class="badge bg-primary/10 text-primary">Activo</span>
              <span v-else class="badge bg-gray-100 text-gray-600">Inactivo</span>
            </div>
            <p class="text-xs text-gray-500 mt-0.5">
              API del CRM para futuros envíos automáticos de WhatsApp.
              <span v-if="formattedCrmUpdatedAt" class="text-gray-400">· {{ formattedCrmUpdatedAt }}</span>
            </p>
            <p class="text-xs text-gray-400 mt-1">
              El número remitente se administra desde el CRM externo. GO Systems enviará por la conexión predeterminada del proveedor.
            </p>
          </div>
        </div>

        <div class="form-grid">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Nombre proveedor</label>
            <input v-model="crmNombreProveedor" type="text" placeholder="Ej. Chatwoot, Evolution API..." class="input" />
          </div>
          <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Endpoint API</label>
            <input v-model="crmBaseUrl" type="url" placeholder="https://api.wificorcloud.com/api/messages/send" class="input" />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Token / API Key</label>
            <div class="relative">
              <input
                v-model="crmApiToken"
                :type="crmShowToken ? 'text' : 'password'"
                :placeholder="crmTokenConfigured ? '••••••••  (pegar nuevo para reemplazar)' : 'Pega tu token...'"
                class="input pr-10"
                autocomplete="off"
              />
              <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600" @click="crmShowToken = !crmShowToken">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
              </button>
            </div>
            <p v-if="crmTokenConfigured && crmTokenMasked" class="text-xs text-gray-400 mt-1">Token guardado: {{ crmTokenMasked }}</p>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Número de prueba</label>
            <input v-model="crmTelefonoPrueba" type="text" placeholder="+51988888888" class="input" :disabled="!crmModoPrueba" />
          </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div class="border border-gray-100 rounded-lg px-3 py-2.5 flex items-center justify-between">
            <div>
              <p class="text-sm font-medium text-gray-800">Integración activa</p>
              <p class="text-xs text-gray-500">Habilita el uso del CRM cuando esté listo.</p>
            </div>
            <button type="button" :class="['relative inline-flex h-6 w-11 items-center rounded-full transition-colors', crmActivo ? 'bg-primary' : 'bg-gray-200']" @click="crmActivo = !crmActivo">
              <span :class="['inline-block h-4 w-4 transform rounded-full bg-white transition-transform', crmActivo ? 'translate-x-6' : 'translate-x-1']" />
            </button>
          </div>
          <div class="border border-gray-100 rounded-lg px-3 py-2.5 flex items-center justify-between">
            <div>
              <p class="text-sm font-medium text-gray-800">Modo prueba</p>
              <p class="text-xs text-gray-500">Usa el número de prueba en lugar de clientes reales.</p>
            </div>
            <button type="button" :class="['relative inline-flex h-6 w-11 items-center rounded-full transition-colors', crmModoPrueba ? 'bg-primary' : 'bg-gray-200']" @click="crmModoPrueba = !crmModoPrueba">
              <span :class="['inline-block h-4 w-4 transform rounded-full bg-white transition-transform', crmModoPrueba ? 'translate-x-6' : 'translate-x-1']" />
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="btn-primary !py-2 !px-4 !text-sm" :disabled="crmSaving" @click="saveCrmWhatsapp">
            {{ crmSaving ? 'Guardando...' : 'Guardar cambios' }}
          </button>
          <button type="button" class="btn-secondary" :disabled="crmTesting || !crmCanTest" @click="testCrmWhatsapp">
            {{ crmTesting ? 'Probando...' : 'Probar conexión' }}
          </button>
        </div>

        <p v-if="crmSaveMsg" class="text-sm text-green-600">{{ crmSaveMsg }}</p>
        <p v-if="crmSaveError" class="text-sm text-red-500">{{ crmSaveError }}</p>
        <p v-if="crmTestMsg" class="text-sm text-green-600">{{ crmTestMsg }}</p>
        <p v-if="crmTestError" class="text-sm text-red-500">{{ crmTestError }}</p>
      </div>
    </template>
  </div>
</template>
