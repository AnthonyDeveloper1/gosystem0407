<script setup>
import { computed, onMounted, ref } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import smartoltLogo from '@/assets/smartolt-logo.png'
import smartoltApi from '@/services/smartolt'
import { formatDateTimeLima } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const loading = ref(true)
const saving = ref(false)
const testing = ref(false)
const error = ref('')
const testMsg = ref('')
const testError = ref('')

const baseUrl = ref('')
const hostDisplay = ref('')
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
  if (lastTestStatus.value === 'error') return 'Desconectado'
  return 'Sin probar'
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

const canTest = computed(() => apiKeyConfigured.value && (hostDisplay.value.trim() || baseUrl.value.trim()))

const technicalBaseUrlPreview = computed(() =>
  mergeHostIntoBaseUrl(hostDisplay.value, baseUrl.value) || baseUrl.value,
)

const showSmartoltSuffix = computed(() => {
  const h = hostDisplay.value.trim()
  return h.length > 0 && !h.includes('.')
})

function parseBaseUrlParts(url) {
  const trimmed = (url || '').trim()
  if (!trimmed) return { scheme: 'https://', host: '', path: '' }
  try {
    const withScheme = /^[a-z][a-z0-9+.-]*:\/\//i.test(trimmed) ? trimmed : `https://${trimmed}`
    const parsed = new URL(withScheme)
    const path = `${parsed.pathname}${parsed.search}${parsed.hash}`
    return {
      scheme: `${parsed.protocol}//`,
      host: parsed.host,
      path: path === '/' ? '' : path,
    }
  } catch {
    const noProto = trimmed.replace(/^https?:\/\//i, '')
    const slash = noProto.indexOf('/')
    if (slash === -1) return { scheme: 'https://', host: noProto, path: '' }
    return { scheme: 'https://', host: noProto.slice(0, slash), path: noProto.slice(slash) }
  }
}

function hostFromBaseUrl(url) {
  return parseBaseUrlParts(url).host
}

function mergeHostIntoBaseUrl(host, originalUrl) {
  const h = (host || '').trim()
  if (!h) return ''
  const parts = parseBaseUrlParts(originalUrl)
  return `${parts.scheme}${h}${parts.path}`
}

function syncHostToBaseUrl() {
  baseUrl.value = mergeHostIntoBaseUrl(hostDisplay.value, baseUrl.value)
}

function applySettings(data) {
  baseUrl.value = data.base_url ?? ''
  hostDisplay.value = hostFromBaseUrl(baseUrl.value)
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
  syncHostToBaseUrl()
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
    goToast.success(data.message ?? 'Configuración guardada.')
  } catch (e) {
    goToast.apiError(e, 'No se pudo guardar la configuración.')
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
  syncHostToBaseUrl()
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
  <div class="page-content smartolt-page" data-module="smartolt">
    <ModuleHeader
      eyebrow="Configuración"
      title="SmartOLT"
      subtitle="Conecte GO Systems con SmartOLT mediante API Key."
    />

    <p v-if="loading" class="smartolt-loading">Cargando configuración…</p>

    <template v-else>
      <p v-if="error" class="smartolt-alert smartolt-alert--error">{{ error }}</p>

      <section class="smartolt-card">
        <div class="smartolt-card__grid">
          <div class="smartolt-card__main">
            <label class="smartolt-toggle">
              <input v-model="isEnabled" type="checkbox" class="smartolt-toggle__input" />
              <span class="smartolt-toggle__track" aria-hidden="true" />
              <span class="smartolt-toggle__label">Activar integración SmartOLT</span>
            </label>

            <label class="smartolt-field">
              <span class="smartolt-field__label">API Key</span>
              <input
                v-model="apiKey"
                type="password"
                class="input smartolt-field__input"
                :placeholder="apiKeyConfigured ? 'Dejar vacío para mantener la clave actual' : 'Ingrese la API Key'"
                autocomplete="new-password"
              />
              <span v-if="apiKeyConfigured && apiKeyMasked" class="smartolt-field__hint">
                Clave guardada: {{ apiKeyMasked }}
              </span>
            </label>

            <div class="smartolt-field">
              <span class="smartolt-field__label">Host</span>
              <div class="smartolt-host-group">
                <input
                  v-model="hostDisplay"
                  type="text"
                  class="input smartolt-field__input smartolt-field__input--mono smartolt-host-group__input"
                  placeholder="gooperu.telecomti.net"
                />
                <span v-if="showSmartoltSuffix" class="smartolt-host-group__suffix">.smartolt.com</span>
              </div>
            </div>

            <div class="smartolt-status">
              <div class="smartolt-status__row">
                <span class="smartolt-status__label">Estado</span>
                <span
                  class="smartolt-status__badge"
                  :class="{
                    'smartolt-status__badge--ok': connectionTone === 'ok',
                    'smartolt-status__badge--error': connectionTone === 'error',
                    'smartolt-status__badge--neutral': connectionTone === 'neutral',
                  }"
                >
                  {{ connectionLabel }}
                </span>
              </div>
              <div class="smartolt-status__row">
                <span class="smartolt-status__label">Última prueba</span>
                <span class="smartolt-status__value">{{ formattedLastTestAt }}</span>
              </div>
            </div>

            <button
              type="button"
              class="btn-secondary smartolt-btn-test"
              :disabled="testing || !canTest"
              @click="testConnection"
            >
              {{ testing ? 'Probando…' : 'Probar conexión' }}
            </button>
          </div>

          <aside class="smartolt-card__aside">
            <div class="smartolt-brand">
              <img
                :src="smartoltLogo"
                alt="SmartOLT"
                class="smartolt-brand__logo"
                width="220"
                height="220"
              />
            </div>
          </aside>
        </div>
      </section>

      <button
        type="button"
        class="btn-primary smartolt-btn-save"
        :disabled="saving"
        @click="saveConfig"
      >
        {{ saving ? 'Guardando…' : 'Aplicar' }}
      </button>

      <details class="smartolt-advanced">
        <summary class="smartolt-advanced__summary">Opciones avanzadas</summary>
        <div class="smartolt-advanced__body">
          <label class="smartolt-field">
            <span class="smartolt-field__label">URL base completa</span>
            <input
              :value="technicalBaseUrlPreview"
              type="text"
              class="input smartolt-field__input smartolt-field__input--mono"
              readonly
            />
            <span class="smartolt-field__hint">
              Valor técnico enviado al servidor. El host de la vista principal conserva rutas existentes al guardar.
            </span>
          </label>

          <label class="smartolt-field">
            <span class="smartolt-field__label">Endpoint de prueba</span>
            <select v-model="testEndpoint" class="input smartolt-field__input">
              <option
                v-for="option in testEndpointOptions"
                :key="option.value"
                :value="option.value"
              >
                {{ option.label }}
              </option>
            </select>
          </label>

          <p v-if="showRateLimitWarning" class="smartolt-advanced__warn">
            No usar repetidamente esta prueba porque SmartOLT limita
            <code>get_all_onus_details</code> a 15 llamadas por hora.
          </p>

          <div v-if="lastTestMessage || testMsg || testError" class="smartolt-advanced__block">
            <p class="smartolt-advanced__block-title">Mensaje técnico de prueba</p>
            <p v-if="lastTestMessage" class="smartolt-advanced__message">{{ lastTestMessage }}</p>
            <p v-if="testMsg" class="smartolt-advanced__message smartolt-advanced__message--ok">{{ testMsg }}</p>
            <p v-if="testError" class="smartolt-advanced__message smartolt-advanced__message--error">{{ testError }}</p>
          </div>

          <div v-if="testDiagnostics" class="smartolt-advanced__block smartolt-advanced__diagnostics">
            <p class="smartolt-advanced__block-title">Diagnóstico de prueba</p>
            <p><span class="smartolt-advanced__key">Método usado:</span> <code>{{ testDiagnostics.method || 'GET' }}</code></p>
            <p><span class="smartolt-advanced__key">Endpoint:</span> <code>{{ testDiagnostics.endpoint || testDiagnostics.test_endpoint || '—' }}</code></p>
            <p><span class="smartolt-advanced__key">URL llamada:</span> <code class="smartolt-advanced__break">{{ testDiagnostics.url_called || '—' }}</code></p>
            <p><span class="smartolt-advanced__key">Status code:</span> {{ testDiagnostics.status_code ?? '—' }}</p>
            <p><span class="smartolt-advanced__key">Header API Key:</span> {{ testDiagnostics.auth_header || 'X-Token' }}</p>
            <p v-if="testDiagnostics.onus_count !== null && testDiagnostics.onus_count !== undefined">
              <span class="smartolt-advanced__key">ONUs encontradas:</span> {{ testDiagnostics.onus_count }}
            </p>
            <p v-if="testDiagnostics.olt_count !== null && testDiagnostics.olt_count !== undefined">
              <span class="smartolt-advanced__key">OLTs encontradas:</span> {{ testDiagnostics.olt_count }}
            </p>
            <p v-if="testDiagnostics.error_message">
              <span class="smartolt-advanced__key">Error:</span> {{ testDiagnostics.error_message }}
            </p>
            <p class="smartolt-advanced__break">
              <span class="smartolt-advanced__key">Respuesta resumida:</span> {{ testDiagnostics.response_summary || '—' }}
            </p>
          </div>

          <label class="smartolt-field">
            <span class="smartolt-field__label">Preajustes de autorización (JSON)</span>
            <textarea
              v-model="authorizationPresetsJson"
              rows="10"
              class="input smartolt-field__input smartolt-field__textarea"
              spellcheck="false"
            />
            <span class="smartolt-field__hint">
              SmartOLT no expone en esta instancia un endpoint público para listar preajustes.
              Configure aquí los mismos valores del preajuste en SmartOLT.
            </span>
            <span class="smartolt-field__hint">
              Campos requeridos por preajuste:
              <code>id</code>, <code>name</code>, <code>olt_id</code>, <code>vlan</code>, <code>zone</code>, <code>onu_mode</code>.
            </span>
            <p v-if="presetsJsonError" class="smartolt-field__hint smartolt-field__hint--error">{{ presetsJsonError }}</p>
          </label>

          <p v-if="formattedUpdatedAt" class="smartolt-field__hint smartolt-field__hint--muted">
            Configuración actualizada: {{ formattedUpdatedAt }}
          </p>
        </div>
      </details>
    </template>
  </div>
</template>

<style scoped>
.smartolt-page {
  --smartolt-primary: var(--go-primary, #1677ff);
  --smartolt-primary-soft: var(--go-primary-soft, #e8f1ff);
  --smartolt-border: color-mix(in srgb, var(--smartolt-primary) 12%, #e2e8f0);
  --smartolt-shadow: 0 4px 24px color-mix(in srgb, var(--smartolt-primary) 8%, transparent);
}

.smartolt-loading {
  font-size: 0.875rem;
  color: #6b7280;
}

.smartolt-alert {
  margin-bottom: 1rem;
  padding: 0.55rem 0.85rem;
  font-size: 0.8125rem;
  border-radius: 0.75rem;
  border: 1px solid transparent;
}

.smartolt-alert--error {
  color: #991b1b;
  background: #fef2f2;
  border-color: #fecaca;
}

.smartolt-alert--ok {
  color: #166534;
  background: #f0fdf4;
  border-color: #bbf7d0;
}

.smartolt-card {
  background: #fff;
  border: 1px solid var(--smartolt-border);
  border-radius: 1rem;
  box-shadow: var(--smartolt-shadow);
  overflow: hidden;
}

.smartolt-card__grid {
  display: grid;
  grid-template-columns: minmax(0, 1.2fr) minmax(0, 0.8fr);
  gap: 1.5rem;
  padding: 1.35rem 1.5rem;
}

.smartolt-card__main {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  min-width: 0;
}

.smartolt-card__aside {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 100%;
}

.smartolt-brand {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 0.75rem 1rem;
}

.smartolt-brand__logo {
  width: min(100%, 11rem);
  height: auto;
  object-fit: contain;
}

.smartolt-toggle {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  cursor: pointer;
  user-select: none;
}

.smartolt-toggle__input {
  position: absolute;
  opacity: 0;
  width: 0;
  height: 0;
}

.smartolt-toggle__track {
  position: relative;
  flex-shrink: 0;
  width: 2.5rem;
  height: 1.4rem;
  border-radius: 999px;
  background: #cbd5e1;
  transition: background 0.2s ease;
}

.smartolt-toggle__track::after {
  content: '';
  position: absolute;
  top: 0.15rem;
  left: 0.15rem;
  width: 1.1rem;
  height: 1.1rem;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 1px 3px rgb(15 23 42 / 18%);
  transition: transform 0.2s ease;
}

.smartolt-toggle__input:checked + .smartolt-toggle__track {
  background: linear-gradient(180deg, color-mix(in srgb, var(--smartolt-primary) 90%, white), var(--smartolt-primary));
}

.smartolt-toggle__input:checked + .smartolt-toggle__track::after {
  transform: translateX(1.1rem);
}

.smartolt-toggle__input:focus-visible + .smartolt-toggle__track {
  outline: 2px solid color-mix(in srgb, var(--smartolt-primary) 45%, white);
  outline-offset: 2px;
}

.smartolt-toggle__label {
  font-size: 0.875rem;
  font-weight: 600;
  color: #1e293b;
}

.smartolt-status {
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
  padding: 0.65rem 0.75rem;
  border-radius: 0.55rem;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
}

.smartolt-status__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}

.smartolt-status__label {
  font-size: 0.75rem;
  font-weight: 600;
  color: #64748b;
}

.smartolt-status__value {
  font-size: 0.75rem;
  color: #334155;
}

.smartolt-status__badge {
  display: inline-flex;
  align-items: center;
  padding: 0.12rem 0.5rem;
  border-radius: 999px;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.02em;
}

.smartolt-status__badge--ok {
  color: #166534;
  background: #dcfce7;
}

.smartolt-status__badge--error {
  color: #991b1b;
  background: #fee2e2;
}

.smartolt-status__badge--neutral {
  color: #475569;
  background: #f1f5f9;
}

.smartolt-field {
  display: block;
}

.smartolt-field__label {
  display: block;
  margin-bottom: 0.35rem;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #334155;
}

.smartolt-field__input {
  width: 100%;
}

.smartolt-field__input--mono {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.8125rem;
}

.smartolt-field__textarea {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.75rem;
  resize: vertical;
}

.smartolt-field__hint {
  display: block;
  margin-top: 0.35rem;
  font-size: 0.75rem;
  color: #64748b;
}

.smartolt-field__hint--muted {
  color: #94a3b8;
}

.smartolt-field__hint--error {
  color: #b91c1c;
}

.smartolt-host-group {
  display: flex;
  align-items: stretch;
  min-width: 0;
}

.smartolt-host-group__input {
  flex: 1 1 auto;
  min-width: 0;
}

.smartolt-host-group:has(.smartolt-host-group__suffix) .smartolt-host-group__input {
  border-top-right-radius: 0;
  border-bottom-right-radius: 0;
}

.smartolt-host-group__suffix {
  display: inline-flex;
  align-items: center;
  padding: 0 0.65rem;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #64748b;
  background: #f1f5f9;
  border: 1px solid #cbd5e1;
  border-left: 0;
  border-radius: 0 var(--go-radius-sm, 0.375rem) var(--go-radius-sm, 0.375rem) 0;
  white-space: nowrap;
}

.smartolt-btn-test {
  align-self: flex-start;
  font-size: 0.8125rem !important;
  padding: 0.5rem 1rem !important;
}

.smartolt-btn-save {
  width: 100%;
  margin-top: 0.85rem;
  font-size: 0.875rem !important;
  padding: 0.6rem 1rem !important;
}

.smartolt-advanced {
  margin-top: 1rem;
  border: 1px solid #e2e8f0;
  border-radius: 0.85rem;
  background: #f8fafc;
  overflow: hidden;
}

.smartolt-advanced__summary {
  padding: 0.75rem 1rem;
  font-size: 0.8125rem;
  font-weight: 700;
  color: #475569;
  cursor: pointer;
  list-style: none;
  user-select: none;
}

.smartolt-advanced__summary::-webkit-details-marker {
  display: none;
}

.smartolt-advanced__summary::before {
  content: '▸';
  display: inline-block;
  margin-right: 0.45rem;
  transition: transform 0.15s ease;
}

.smartolt-advanced[open] .smartolt-advanced__summary::before {
  transform: rotate(90deg);
}

.smartolt-advanced__body {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  padding: 0 1rem 1rem;
  border-top: 1px solid #e2e8f0;
}

.smartolt-advanced__warn {
  margin: 0;
  padding: 0.55rem 0.7rem;
  font-size: 0.75rem;
  color: #92400e;
  background: #fffbeb;
  border: 1px solid #fde68a;
  border-radius: 0.55rem;
}

.smartolt-advanced__block {
  padding: 0.7rem 0.8rem;
  border-radius: 0.55rem;
  background: #fff;
  border: 1px solid #e2e8f0;
  font-size: 0.75rem;
  color: #334155;
}

.smartolt-advanced__block-title {
  margin: 0 0 0.45rem;
  font-size: 0.75rem;
  font-weight: 700;
  color: #0f172a;
}

.smartolt-advanced__message {
  margin: 0.25rem 0 0;
  line-height: 1.45;
}

.smartolt-advanced__message--ok {
  color: #166534;
}

.smartolt-advanced__message--error {
  color: #991b1b;
}

.smartolt-advanced__diagnostics p {
  margin: 0.2rem 0;
  line-height: 1.45;
}

.smartolt-advanced__key {
  color: #64748b;
}

.smartolt-advanced__break {
  word-break: break-all;
}

@media (max-width: 900px) {
  .smartolt-card__grid {
    grid-template-columns: 1fr;
  }

  .smartolt-card__aside {
    order: -1;
    padding-bottom: 0;
  }

  .smartolt-brand__logo {
    width: min(100%, 9rem);
  }
}
</style>
