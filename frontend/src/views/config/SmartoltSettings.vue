<script setup>
import { computed, onMounted, ref } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import smartoltApi from '@/services/smartolt'
import { formatDateTimeLima } from '@/utils/dateFormat'

const loading = ref(true)
const saving = ref(false)
const testing = ref(false)
const error = ref('')
const success = ref('')
const testMsg = ref('')
const testError = ref('')

const baseUrl = ref('')
const isEnabled = ref(false)
const apiKey = ref('')
const apiKeyConfigured = ref(false)
const apiKeyMasked = ref(null)
const testEndpoint = ref('get_all_onus_details')
const testEndpointOptions = ref([])
const lastTestStatus = ref(null)
const lastTestMessage = ref(null)
const lastTestAt = ref(null)
const updatedAt = ref(null)
const testDiagnostics = ref(null)
const authorizationPresetsJson = ref('[]')
const presetsJsonError = ref('')

const connectionLabel = computed(() => {
  if (lastTestStatus.value === 'connected') return 'Conectado'
  if (lastTestStatus.value === 'error') return 'Error'
  return 'No probado'
})

const connectionTone = computed(() => {
  if (lastTestStatus.value === 'connected') return 'ok'
  if (lastTestStatus.value === 'error') return 'error'
  return 'neutral'
})

const selectedEndpointOption = computed(() =>
  testEndpointOptions.value.find((item) => item.value === testEndpoint.value) ?? null,
)

const showRateLimitWarning = computed(() =>
  selectedEndpointOption.value?.rate_limit_warning === true,
)

const formattedLastTestAt = computed(() => {
  if (!lastTestAt.value) return '—'
  return formatDateTimeLima(lastTestAt.value)
})

const formattedUpdatedAt = computed(() => {
  if (!updatedAt.value) return null
  return formatDateTimeLima(updatedAt.value)
})

const canTest = computed(() => apiKeyConfigured.value && baseUrl.value.trim())

function applySettings(data) {
  baseUrl.value = data.base_url ?? ''
  isEnabled.value = data.is_enabled ?? false
  apiKeyConfigured.value = data.api_key_configured ?? false
  apiKeyMasked.value = data.api_key_masked ?? null
  testEndpoint.value = data.test_endpoint ?? 'get_all_onus_details'
  testEndpointOptions.value = data.test_endpoint_options ?? []
  lastTestStatus.value = data.last_test_status ?? null
  lastTestMessage.value = data.last_test_message ?? null
  lastTestAt.value = data.last_test_at ?? null
  updatedAt.value = data.updated_at ?? null
  authorizationPresetsJson.value = JSON.stringify(data.authorization_presets ?? [], null, 2)
  presetsJsonError.value = ''
}

function parseAuthorizationPresetsJson() {
  const raw = authorizationPresetsJson.value.trim()
  if (!raw) return []
  try {
    const parsed = JSON.parse(raw)
    if (!Array.isArray(parsed)) {
      throw new Error('Debe ser un arreglo JSON.')
    }
    presetsJsonError.value = ''
    return parsed
  } catch (e) {
    presetsJsonError.value = e.message ?? 'JSON de preajustes inválido.'
    throw e
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await smartoltApi.getSettings()
    applySettings(data.data ?? data)
  } catch {
    error.value = 'No se pudo cargar la configuración de SmartOLT.'
  } finally {
    loading.value = false
  }
}

async function saveConfig() {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const payload = {
      base_url: baseUrl.value.trim() || null,
      is_enabled: isEnabled.value,
      test_endpoint: testEndpoint.value,
    }
    if (apiKey.value.trim()) {
      payload.api_key = apiKey.value.trim()
    }
    payload.authorization_presets = parseAuthorizationPresetsJson()
    const { data } = await smartoltApi.saveSettings(payload)
    applySettings(data.data ?? data)
    apiKey.value = ''
    success.value = data.message ?? 'Configuración guardada.'
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo guardar la configuración.'
  } finally {
    saving.value = false
  }
}

function applyTestResult(payload = {}) {
  if (payload.last_test_status !== undefined) lastTestStatus.value = payload.last_test_status
  if (payload.last_test_message !== undefined) lastTestMessage.value = payload.last_test_message
  if (payload.last_test_at !== undefined) lastTestAt.value = payload.last_test_at
  testDiagnostics.value = {
    test_endpoint: payload.test_endpoint ?? null,
    test_endpoint_label: payload.test_endpoint_label ?? null,
    endpoint: payload.endpoint ?? null,
    method: payload.method ?? 'GET',
    url_called: payload.url_called ?? null,
    status_code: payload.status_code ?? null,
    auth_header: payload.auth_header ?? 'X-Token',
    record_type: payload.record_type ?? null,
    record_count: payload.record_count ?? null,
    onus_count: payload.onus_count ?? null,
    olt_count: payload.olt_count ?? null,
    response_summary: payload.response_summary ?? null,
    rate_limit_warning: payload.rate_limit_warning ?? null,
    error_message: payload.error_message ?? null,
  }
}

async function testConnection() {
  testing.value = true
  testMsg.value = ''
  testError.value = ''
  testDiagnostics.value = null
  error.value = ''
  try {
    const { data } = await smartoltApi.testConnection({ test_endpoint: testEndpoint.value })
    applyTestResult(data.data ?? {})
    if (!lastTestStatus.value) lastTestStatus.value = data.success ? 'connected' : 'error'
    if (!lastTestMessage.value) lastTestMessage.value = data.message ?? null
    if (data.success) {
      testMsg.value = data.message ?? 'Prueba completada.'
    } else {
      testError.value = data.message ?? 'La prueba no devolvió registros.'
    }
  } catch (e) {
    const payload = e.response?.data ?? {}
    applyTestResult(payload.data ?? {})
    if (!lastTestMessage.value) lastTestMessage.value = payload.message ?? null
    if (!lastTestStatus.value) lastTestStatus.value = 'error'
    testError.value = payload.message ?? 'No se pudo probar la conexión con SmartOLT.'
  } finally {
    testing.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Configuración"
      title="SmartOLT"
      subtitle="Conecte GO Systems con SmartOLT mediante API Key. Esta etapa solo configura y prueba la conexión."
    />

    <p v-if="loading" class="text-sm text-gray-500">Cargando configuración…</p>

    <template v-else>
      <p v-if="error" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-xl px-3 py-2 mb-4">{{ error }}</p>
      <p v-if="success" class="text-sm text-green-700 bg-green-50 border border-green-100 rounded-xl px-3 py-2 mb-4">{{ success }}</p>

      <div class="grid gap-4 lg:grid-cols-2 mb-4">
        <section class="card-compact">
          <SectionHeaderIcon title="Estado de conexión" />
          <div class="mt-3 space-y-3 text-sm">
            <div class="flex items-center justify-between gap-3">
              <span class="text-gray-500">Estado</span>
              <span
                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                :class="{
                  'bg-green-100 text-green-800': connectionTone === 'ok',
                  'bg-red-100 text-red-800': connectionTone === 'error',
                  'bg-gray-100 text-gray-700': connectionTone === 'neutral',
                }"
              >
                {{ connectionLabel }}
              </span>
            </div>
            <div class="flex items-center justify-between gap-3">
              <span class="text-gray-500">Última prueba</span>
              <span class="text-gray-900">{{ formattedLastTestAt }}</span>
            </div>
            <div>
              <span class="text-gray-500 block mb-1">Mensaje</span>
              <p class="text-gray-800 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2 min-h-[3rem]">
                {{ lastTestMessage || 'Aún no se ha probado la conexión.' }}
              </p>
            </div>
            <p v-if="formattedUpdatedAt" class="text-xs text-gray-400">Configuración actualizada: {{ formattedUpdatedAt }}</p>
          </div>
        </section>

        <section class="card-compact">
          <SectionHeaderIcon title="Prueba de conexión" />
          <p class="mt-3 text-sm text-gray-600">
            Verifica la API Key y la URL base usando un método real disponible en su cuenta SmartOLT.
          </p>
          <p
            v-if="showRateLimitWarning"
            class="mt-3 text-xs text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2"
          >
            No usar repetidamente esta prueba porque SmartOLT limita <code>get_all_onus_details</code> a 15 llamadas por hora.
          </p>
          <p v-if="testMsg" class="mt-3 text-sm text-green-700 bg-green-50 border border-green-100 rounded-lg px-3 py-2">{{ testMsg }}</p>
          <p v-if="testError" class="mt-3 text-sm text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2">{{ testError }}</p>
          <div v-if="testDiagnostics" class="mt-3 rounded-lg border border-gray-200 bg-gray-50 px-3 py-3 text-xs text-gray-700 space-y-1.5">
            <p class="font-medium text-gray-900">Diagnóstico de prueba</p>
            <p><span class="text-gray-500">Método usado:</span> <code>{{ testDiagnostics.test_endpoint || '—' }}</code></p>
            <p><span class="text-gray-500">Endpoint:</span> <code>{{ testDiagnostics.endpoint || '—' }}</code></p>
            <p><span class="text-gray-500">HTTP:</span> {{ testDiagnostics.method || 'GET' }}</p>
            <p><span class="text-gray-500">URL llamada:</span> <code class="break-all">{{ testDiagnostics.url_called || '—' }}</code></p>
            <p><span class="text-gray-500">Status code:</span> {{ testDiagnostics.status_code ?? '—' }}</p>
            <p><span class="text-gray-500">Header API Key:</span> {{ testDiagnostics.auth_header || 'X-Token' }}</p>
            <p v-if="testDiagnostics.onus_count !== null && testDiagnostics.onus_count !== undefined">
              <span class="text-gray-500">ONUs encontradas:</span> {{ testDiagnostics.onus_count }}
            </p>
            <p v-if="testDiagnostics.olt_count !== null && testDiagnostics.olt_count !== undefined">
              <span class="text-gray-500">OLTs encontradas:</span> {{ testDiagnostics.olt_count }}
            </p>
            <p v-if="testDiagnostics.error_message"><span class="text-gray-500">Error:</span> {{ testDiagnostics.error_message }}</p>
            <p class="break-all"><span class="text-gray-500">Respuesta resumida:</span> {{ testDiagnostics.response_summary || '—' }}</p>
          </div>
          <button
            type="button"
            class="btn-secondary !text-xs mt-4"
            :disabled="testing || !canTest"
            @click="testConnection"
          >
            {{ testing ? 'Probando conexión…' : 'Probar conexión' }}
          </button>
          <p v-if="!canTest" class="mt-2 text-xs text-gray-400">Guarde URL base y API Key antes de probar.</p>
        </section>
      </div>

      <section class="card-compact">
        <SectionHeaderIcon title="Configuración API" />
        <div class="mt-4 grid gap-4 md:grid-cols-2">
          <label class="block text-sm md:col-span-2">
            <span class="text-gray-700 font-medium">URL base</span>
            <input
              v-model="baseUrl"
              type="text"
              class="input mt-1 w-full"
              placeholder="https://gooperu.telecomit.net o miisp.smartolt.com"
            />
            <span class="text-xs text-gray-400 mt-1 block">
              Acepta dominio personalizado o subdominio SmartOLT. No agregue <code>/api</code> al final; el sistema lo concatena una sola vez.
            </span>
          </label>

          <label class="block text-sm md:col-span-2">
            <span class="text-gray-700 font-medium">Endpoint de prueba</span>
            <select v-model="testEndpoint" class="input mt-1 w-full">
              <option
                v-for="option in testEndpointOptions"
                :key="option.value"
                :value="option.value"
              >
                {{ option.label }}
              </option>
            </select>
          </label>

          <label class="block text-sm md:col-span-2">
            <span class="text-gray-700 font-medium">API Key</span>
            <input
              v-model="apiKey"
              type="password"
              class="input mt-1 w-full"
              :placeholder="apiKeyConfigured ? 'Dejar vacío para mantener la clave actual' : 'Ingrese la API Key de SmartOLT'"
              autocomplete="new-password"
            />
            <span v-if="apiKeyConfigured && apiKeyMasked" class="text-xs text-gray-500 mt-1 block">
              Clave guardada: <code>{{ apiKeyMasked }}</code>
            </span>
          </label>

          <label class="flex items-center gap-2 text-sm md:col-span-2 cursor-pointer">
            <input v-model="isEnabled" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" />
            <span>Activar integración SmartOLT</span>
          </label>

          <label class="block text-sm md:col-span-2">
            <span class="text-gray-700 font-medium">Preajustes de autorización (JSON)</span>
            <textarea
              v-model="authorizationPresetsJson"
              rows="10"
              class="input mt-1 w-full font-mono text-xs"
              spellcheck="false"
            />
            <span class="text-xs text-gray-400 mt-1 block">
              SmartOLT no expone en esta instancia un endpoint público para listar preajustes. Configure aquí los mismos valores del preajuste en SmartOLT.
            </span>
            <span class="text-xs text-gray-400 mt-1 block">
              Campos requeridos por preajuste: <code>id</code>, <code>name</code>, <code>olt_id</code>, <code>vlan</code>, <code>zone</code>, <code>onu_mode</code>.
            </span>
            <p v-if="presetsJsonError" class="text-xs text-red-700 mt-2">{{ presetsJsonError }}</p>
          </label>
        </div>

        <div class="mt-5 flex flex-wrap gap-2">
          <button type="button" class="btn-primary !text-xs" :disabled="saving" @click="saveConfig">
            {{ saving ? 'Guardando…' : 'Guardar configuración' }}
          </button>
          <button
            type="button"
            class="btn-secondary !text-xs"
            :disabled="testing || !canTest"
            @click="testConnection"
          >
            {{ testing ? 'Probando…' : 'Probar conexión' }}
          </button>
        </div>
      </section>
    </template>
  </div>
</template>
