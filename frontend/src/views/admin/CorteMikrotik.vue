<script setup>
import { ref, reactive, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import cutSettingsApi from '@/services/cutSettings'

const route = useRoute()

const loading = ref(true)
const saving = ref(false)
const generating = ref(false)
const testing = ref(false)
const error = ref('')
const success = ref('')
const copyMsg = ref('')

const scriptResult = ref(null)
const testCommands = ref(null)

const form = reactive({
  nombre_empresa: 'GO Systems',
  codigo_empresa: 'tenant_default',
  address_list_morosos: 'MOROSOS_GO_SYSTEMS_V3',
  modo_corte: 'bloquear_navegacion',
  interfaz_lan: '',
  comentario_script: '',
  corte_automatico: false,
  cantidad_por_lote: 50,
  minutos_entre_lotes: 5,
})

const testIp = ref('')

function applyConfig(data) {
  if (!data) return
  Object.keys(form).forEach((k) => {
    if (data[k] !== undefined && data[k] !== null) form[k] = data[k]
  })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await cutSettingsApi.getConfig()
    applyConfig(data.data)
  } catch {
    error.value = 'No se pudo cargar la configuración de corte.'
  } finally {
    loading.value = false
  }
}

async function saveConfig() {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const { data } = await cutSettingsApi.saveConfig({ ...form })
    applyConfig(data.data)
    success.value = data.message ?? 'Configuración guardada.'
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo guardar.'
  } finally {
    saving.value = false
  }
}

async function generateScript() {
  generating.value = true
  error.value = ''
  copyMsg.value = ''
  try {
    const { data } = await cutSettingsApi.generateScript({
      ...form,
      comentario: form.comentario_script,
    })
    scriptResult.value = data.data
    success.value = 'Script generado. Copie o descargue el archivo .rsc'
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo generar el script.'
  } finally {
    generating.value = false
  }
}

async function generateTestCommands() {
  if (!testIp.value.trim()) {
    error.value = 'Ingrese una IP de prueba.'
    return
  }
  testing.value = true
  error.value = ''
  try {
    const { data } = await cutSettingsApi.testCommands({
      ip: testIp.value.trim(),
      address_list_morosos: form.address_list_morosos,
    })
    testCommands.value = data.data
  } catch (e) {
    error.value = e.response?.data?.message ?? 'IP inválida o error al generar comandos.'
  } finally {
    testing.value = false
  }
}

async function copyText(text) {
  try {
    await navigator.clipboard.writeText(text)
    copyMsg.value = 'Copiado al portapapeles.'
    setTimeout(() => { copyMsg.value = '' }, 2500)
  } catch {
    error.value = 'No se pudo copiar al portapapeles.'
  }
}

function downloadScript() {
  if (!scriptResult.value?.script) return
  const blob = new Blob([scriptResult.value.script], { type: 'text/plain;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = scriptResult.value.filename ?? 'gosystems_corte.rsc'
  a.click()
  URL.revokeObjectURL(url)
}

onMounted(load)
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Configuración · Corte MikroTik"
      title="Script de corte MikroTik"
      subtitle="Genera reglas para copiar en RouterOS. No se instala automáticamente."
    >
      <template #actions>
        <span v-if="route.query.router" class="text-[11px] text-gray-400">Router: {{ route.query.router }}</span>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error">{{ error }}</div>
    <div v-if="success" class="alert-success">{{ success }}</div>
    <div v-if="copyMsg" class="alert-success">{{ copyMsg }}</div>

    <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando...</div>

    <div v-else class="cut-grid">
      <!-- Configuración -->
      <section class="section-card cut-panel">
        <header class="section-card-header">
          <div class="section-card-header__main">
            <SectionHeaderIcon title="Configuración de corte" />
            <h3 class="section-card-title">Configuración de corte</h3>
          </div>
        </header>
        <div class="section-card-body">
        <p class="text-[11px] text-gray-500 mb-3">Preparado para multiempresa: <code class="text-primary">empresa_id</code> reservado en BD.</p>
        <div class="cut-form-grid">
          <div>
            <label class="cut-label">Nombre de empresa</label>
            <input v-model="form.nombre_empresa" type="text" class="input !py-1.5 !text-sm" />
          </div>
          <div>
            <label class="cut-label">Código empresa / tenant</label>
            <input v-model="form.codigo_empresa" type="text" class="input !py-1.5 !text-sm font-mono" placeholder="tenant_1" />
          </div>
          <div class="sm:col-span-2">
            <label class="cut-label">Address-list morosos</label>
            <input v-model="form.address_list_morosos" type="text" class="input !py-1.5 !text-sm font-mono" />
          </div>
          <div>
            <label class="cut-label">Modo de corte</label>
            <select v-model="form.modo_corte" class="input !py-1.5 !text-sm">
              <option value="bloquear_navegacion">Bloquear navegación</option>
              <option value="solo_marcar">Solo marcar en address-list</option>
              <option value="redirigir_portal" disabled>Redirigir a portal (próximamente)</option>
            </select>
          </div>
          <div>
            <label class="cut-label">Interfaz LAN / clientes (opcional)</label>
            <input v-model="form.interfaz_lan" type="text" class="input !py-1.5 !text-sm" placeholder="bridge, LAN..." />
          </div>
          <div class="sm:col-span-2">
            <label class="cut-label">Comentario en script</label>
            <input v-model="form.comentario_script" type="text" class="input !py-1.5 !text-sm" placeholder="Opcional" />
          </div>
          <div>
            <label class="cut-label">Corte automático (futuro)</label>
            <label class="flex items-center gap-2 text-sm mt-1">
              <input v-model="form.corte_automatico" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" disabled />
              <span class="text-gray-500">Próximamente</span>
            </label>
          </div>
          <div>
            <label class="cut-label">Lote / intervalo (futuro)</label>
            <div class="flex gap-2">
              <input v-model.number="form.cantidad_por_lote" type="number" class="input !py-1.5 !text-sm w-20" disabled />
              <input v-model.number="form.minutos_entre_lotes" type="number" class="input !py-1.5 !text-sm w-20" disabled />
            </div>
          </div>
        </div>
        <div class="flex flex-wrap gap-2 mt-3 pt-3 border-t border-gray-100">
          <button type="button" class="btn-secondary !text-xs" :disabled="saving" @click="saveConfig">Guardar configuración</button>
          <button type="button" class="btn-primary !text-xs" :disabled="generating" @click="generateScript">
            {{ generating ? 'Generando...' : 'Generar script' }}
          </button>
        </div>
        </div>
      </section>

      <section class="section-card cut-panel cut-panel--wide">
        <header class="section-card-header">
          <div class="section-card-header__main">
            <SectionHeaderIcon title="Script generado" />
            <h3 class="section-card-title">Script generado</h3>
          </div>
          <div v-if="scriptResult" class="section-card-header__actions">
            <button type="button" class="btn-secondary !text-xs" @click="copyText(scriptResult.script)">Copiar script</button>
            <button type="button" class="btn-secondary !text-xs" @click="downloadScript">Descargar .rsc</button>
          </div>
        </header>
        <div class="section-card-body">
          <textarea
          v-if="scriptResult"
          :value="scriptResult.script"
          readonly
          rows="14"
          class="input !py-2 !text-xs font-mono w-full resize-y bg-gray-50"
        />
        <p v-else class="text-sm text-gray-400 py-8 text-center">Pulse «Generar script» para ver el contenido RouterOS.</p>
        </div>
      </section>

      <section class="section-card cut-panel">
        <header class="section-card-header">
          <div class="section-card-header__main">
            <SectionHeaderIcon title="Instrucciones" />
            <h3 class="section-card-title">Instrucciones</h3>
          </div>
        </header>
        <div class="section-card-body">
        <ol class="text-xs text-gray-600 space-y-1.5 list-decimal pl-4">
          <li>Copie el script o descargue el archivo .rsc</li>
          <li>Entre a MikroTik por Winbox</li>
          <li>Abra <strong>New Terminal</strong></li>
          <li>Pegue el script y presione Enter</li>
          <li>Verifique en IP → Firewall → Address Lists y Filter Rules</li>
        </ol>
        <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-2 py-1.5 mt-3">
          Antes de producción, pruebe con una IP de prueba en la sección inferior.
        </p>
        </div>
      </section>

      <section class="section-card cut-panel">
        <header class="section-card-header">
          <div class="section-card-header__main">
            <SectionHeaderIcon title="Probar con IP" />
            <h3 class="section-card-title">Probar con IP</h3>
          </div>
        </header>
        <div class="section-card-body">
        <p class="text-[11px] text-gray-500 mb-2">Solo genera comandos para copiar. No se ejecuta en el router.</p>
        <label class="cut-label">IP de prueba</label>
        <input v-model="testIp" type="text" class="input !py-1.5 !text-sm font-mono mb-2" placeholder="10.11.156.10" />
        <button type="button" class="btn-secondary !text-xs w-full" :disabled="testing" @click="generateTestCommands">
          {{ testing ? 'Generando...' : 'Generar comando de prueba' }}
        </button>
        <div v-if="testCommands" class="mt-3 space-y-2">
          <div>
            <p class="cut-label mb-1">Agregar IP de prueba</p>
            <code class="block text-[10px] bg-gray-50 border border-gray-100 rounded-lg p-2 break-all">{{ testCommands.agregar }}</code>
            <button type="button" class="text-[11px] text-primary mt-1" @click="copyText(testCommands.agregar)">Copiar</button>
          </div>
          <div>
            <p class="cut-label mb-1">Quitar IP de prueba</p>
            <code class="block text-[10px] bg-gray-50 border border-gray-100 rounded-lg p-2 break-all">{{ testCommands.quitar }}</code>
            <button type="button" class="text-[11px] text-primary mt-1" @click="copyText(testCommands.quitar)">Copiar</button>
          </div>
        </div>
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.cut-grid {
  @apply grid grid-cols-1 lg:grid-cols-2 gap-3 items-start;
}
.cut-panel--wide {
  @apply lg:col-span-2;
}
.cut-form-grid {
  @apply grid grid-cols-1 sm:grid-cols-2 gap-2;
}
.cut-label {
  @apply block text-[11px] font-medium text-gray-600 mb-1;
}
</style>
