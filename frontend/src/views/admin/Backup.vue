<script setup>
import { ref, onMounted } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import api from '@/services/api'

/* ── State ──────────────────────────────────────────────────── */
const loading      = ref(true)
const saving       = ref(false)
const running      = ref(false)
const loadingLogs  = ref(false)

const saveMsg      = ref('')
const saveError    = ref('')
const runMsg       = ref('')
const runError     = ref('')

const mailFrom         = ref('')
const mailTo           = ref('')
const mailPassword     = ref('')
const mailPasswordSet  = ref(false)
const showPassword     = ref(false)
const changePassword   = ref(false)

const logs = ref([])

/* ── Load config ────────────────────────────────────────────── */
async function loadConfig() {
  loading.value = true
  try {
    const { data } = await api.get('/admin/backup/config')
    mailFrom.value        = data.mail_from        ?? ''
    mailTo.value          = data.mail_to          ?? ''
    mailPasswordSet.value = data.mail_password_set ?? false
  } catch {
    saveError.value = 'No se pudo cargar la configuración.'
  } finally {
    loading.value = false
  }
}

/* ── Save config ─────────────────────────────────────────────── */
async function saveConfig() {
  saveMsg.value   = ''
  saveError.value = ''
  saving.value    = true
  try {
    const payload = { mail_from: mailFrom.value, mail_to: mailTo.value }
    if (changePassword.value && mailPassword.value) {
      payload.mail_password = mailPassword.value
    }
    await api.post('/admin/backup/config', payload)
    saveMsg.value        = 'Configuración guardada correctamente.'
    mailPasswordSet.value = true
    mailPassword.value   = ''
    changePassword.value  = false
  } catch (e) {
    saveError.value = e.response?.data?.errors
      ? Object.values(e.response.data.errors).flat().join(' ')
      : e.response?.data?.message ?? 'Error al guardar.'
  } finally {
    saving.value = false
    setTimeout(() => { saveMsg.value = '' }, 3000)
  }
}

/* ── Run backup now ─────────────────────────────────────────── */
async function runBackup() {
  runMsg.value   = ''
  runError.value = ''
  running.value  = true
  try {
    const { data } = await api.post('/admin/backup/run')
    runMsg.value = data.message
    await loadLogs()
  } catch (e) {
    runError.value = e.response?.data?.error ?? 'Error al ejecutar el backup.'
  } finally {
    running.value = false
    setTimeout(() => { runMsg.value = '' }, 5000)
  }
}

/* ── Load logs ──────────────────────────────────────────────── */
async function loadLogs() {
  loadingLogs.value = true
  try {
    const { data } = await api.get('/admin/backup/logs')
    logs.value = data.lines ?? []
  } catch {
    logs.value = []
  } finally {
    loadingLogs.value = false
  }
}

onMounted(async () => {
  await loadConfig()
  await loadLogs()
})
</script>

<template>
  <div class="page-content space-y-3" data-module="app">
    <ModuleHeader
      eyebrow="Ajustes"
      title="Backup DB"
      subtitle="Respaldo, descarga y administración de copias de base de datos."
    />

    <div class="page-grid-2">
      <!-- Config card -->
      <SectionCard title="Configuración de correo" body-class="space-y-3">
        <div v-if="loading" class="flex justify-center py-6">
          <svg class="w-6 h-6 animate-spin text-primary" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
          </svg>
        </div>

        <form v-else @submit.prevent="saveConfig" class="space-y-3">
          <div class="form-grid">
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Correo que envía (Gmail) *</label>
              <input v-model="mailFrom" type="email" required class="input" placeholder="ejemplo@gmail.com" />
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Correo que recibe *</label>
              <input v-model="mailTo" type="email" required class="input" placeholder="destino@gmail.com" />
            </div>
          </div>

          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="text-xs font-medium text-gray-600">Contraseña de aplicación Gmail *</label>
              <span v-if="mailPasswordSet && !changePassword" class="text-[11px] text-green-600 font-medium">✓ Configurada</span>
            </div>
            <div v-if="!mailPasswordSet || changePassword" class="relative">
              <input v-model="mailPassword" :type="showPassword ? 'text' : 'password'" class="input pr-10 font-mono" placeholder="xxxx xxxx xxxx xxxx" :required="!mailPasswordSet" />
              <button type="button" @click="showPassword = !showPassword" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
              </button>
            </div>
            <button v-if="mailPasswordSet && !changePassword" type="button" @click="changePassword = true" class="text-[11px] text-amber-600 hover:underline mt-0.5">Cambiar contraseña</button>
            <button v-if="changePassword" type="button" @click="changePassword = false; mailPassword = ''" class="text-[11px] text-gray-500 hover:underline mt-0.5 ml-2">Cancelar</button>
          </div>

          <p v-if="saveMsg" class="text-sm text-green-600">{{ saveMsg }}</p>
          <p v-if="saveError" class="text-sm text-red-500">{{ saveError }}</p>

          <div class="flex justify-end pt-1">
            <button type="submit" :disabled="saving" class="btn-primary !py-2 !px-4 !text-sm disabled:opacity-50">
              {{ saving ? 'Guardando...' : 'Guardar configuración' }}
            </button>
          </div>
        </form>
      </SectionCard>

      <SectionCard title="Ejecutar backup ahora" body-class="flex flex-col">
        <p class="text-xs text-gray-500 mb-3">Genera el backup de PostgreSQL y lo envía por correo. Automático cada 3 días a medianoche.</p>

        <p v-if="runMsg" class="text-sm text-green-600 mb-2">✓ {{ runMsg }}</p>
        <p v-if="runError" class="text-sm text-red-500 mb-2">{{ runError }}</p>

        <button @click="runBackup" :disabled="running" class="btn-primary !py-2 !px-4 !text-sm disabled:opacity-50 mt-auto self-start">
          {{ running ? 'Ejecutando...' : 'Ejecutar backup ahora' }}
        </button>
      </SectionCard>
    </div>

    <SectionCard title="Historial de backups">
      <template #actions>
        <button type="button" @click="loadLogs" :disabled="loadingLogs" class="text-xs text-primary hover:underline disabled:opacity-50">Actualizar</button>
      </template>

      <div v-if="logs.length === 0" class="text-sm text-gray-400 py-3 text-center">No hay registros aún.</div>
      <div v-else class="bg-gray-900 rounded-xl p-3 font-mono text-[11px] text-green-400 space-y-0.5 max-h-48 overflow-y-auto">
        <div v-for="(line, i) in logs" :key="i" :class="line.includes('ERROR') || line.includes('error') ? 'text-red-400' : ''">{{ line }}</div>
      </div>
    </SectionCard>
  </div>
</template>
