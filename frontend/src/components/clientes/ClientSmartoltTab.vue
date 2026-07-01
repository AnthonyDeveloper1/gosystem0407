<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import activeClientsApi from '@/services/activeClients'
import { useGoToast } from '@/composables/useGoToast'

const props = defineProps({
  clientId: { type: [String, Number], required: true },
})

const goToast = useGoToast()
const loading = ref(true)
const refreshing = ref(false)
const saving = ref(false)
const resyncing = ref(false)
const error = ref('')
const detail = ref(null)

const form = reactive({
  ssid_wifi: '',
  clave_wifi: '',
  confirm_wifi: '',
  selected_ports: [],
})

const smartolt = computed(() => detail.value?.smartolt ?? {})
const wifiContext = computed(() => detail.value?.wifi_context ?? {})
const syncContext = computed(() => detail.value?.sync_context ?? {})
const ports = computed(() => wifiContext.value?.ports ?? [])
const selectablePorts = computed(() => ports.value.filter((p) => p.discovered && p.port))
const tr069Ready = computed(() => wifiContext.value?.tr069_ready ?? false)
const canApplyCustom = computed(() => Boolean(wifiContext.value?.can_apply_custom))

function normalizeBaseSsid(ssid) {
  return String(ssid || '')
    .replace(/\s+2\.?4\s*g$/i, '')
    .replace(/\s+5\s*g$/i, '')
    .trim()
}

const ssidPreview = computed(() => {
  const base = normalizeBaseSsid(form.ssid_wifi)
  if (!base || selectablePorts.value.length < 2) return []

  return selectablePorts.value.map((port) => {
    const is24 = port.port === 'wifi_0/1' || String(port.band ?? '').includes('2.4')
    return {
      port: port.port,
      label: port.label ?? (is24 ? 'Wireless LAN 1 (2.4 GHz)' : 'Wireless LAN 2 (5 GHz)'),
      ssid: is24 ? `${base} 2.4G` : `${base} 5G`,
    }
  })
})

function displaySsid(port) {
  return port.ssid_display ?? port.ssid ?? '—'
}

function displayPassword(port) {
  if (port.password_display) return port.password_display
  if (port.password_masked) return port.password_masked
  return '—'
}

function applyFormDefaults(ctx = {}) {
  const defaults = ctx.form_defaults ?? {}
  const discovered = (ctx.ports ?? []).filter((p) => p.discovered && p.port)

  if (defaults.selected_ports?.length) {
    form.selected_ports = [...defaults.selected_ports]
  } else if (discovered.length) {
    form.selected_ports = discovered.map((p) => p.port)
  }

  const ssid = defaults.ssid_wifi
    ?? normalizeBaseSsid(discovered.find((p) => p.ssid)?.ssid ?? '')
  if (ssid) form.ssid_wifi = ssid

  const password = defaults.clave_wifi
    ?? discovered.find((p) => p.password)?.password
    ?? ''
  if (password) {
    form.clave_wifi = password
    form.confirm_wifi = password
  }
}

function applyDetailFromResponse(payload, wifiContextPayload = null) {
  if (!payload) return
  detail.value = {
    ...(detail.value ?? {}),
    smartolt: payload.smartolt ?? payload.data?.smartolt ?? detail.value?.smartolt,
    wifi_context: wifiContextPayload ?? payload.wifi_context ?? detail.value?.wifi_context,
    sync_context: payload.sync_context ?? detail.value?.sync_context,
  }
  applyFormDefaults(detail.value?.wifi_context ?? {})
}

async function load(refresh = false) {
  if (refresh) refreshing.value = true
  else loading.value = true
  error.value = ''

  try {
    const { data } = await activeClientsApi.smartolt(props.clientId, { refresh })
    detail.value = data.data ?? data
    applyFormDefaults(detail.value?.wifi_context ?? {})
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar SmartOLT.'
    detail.value = null
  } finally {
    loading.value = false
    refreshing.value = false
  }
}

function togglePort(portId) {
  const idx = form.selected_ports.indexOf(portId)
  if (idx >= 0) form.selected_ports.splice(idx, 1)
  else form.selected_ports.push(portId)
}

async function saveWifi() {
  if (saving.value) return
  if (form.clave_wifi !== form.confirm_wifi) {
    goToast.error('Las contraseñas WiFi no coinciden.')
    return
  }
  if (!canApplyCustom.value) {
    goToast.error('No hay puertos WiFi disponibles en SmartOLT.')
    return
  }

  saving.value = true
  try {
    const { data: res } = await activeClientsApi.aplicarWifi(props.clientId, {
      modo: 'custom',
      ssid_wifi: form.ssid_wifi.trim(),
      clave_wifi: form.clave_wifi,
      wifi_ports: [...form.selected_ports],
    })
    applyDetailFromResponse(res.data ?? res, res.wifi_context)
    goToast.success(res.message ?? 'WiFi actualizado correctamente.')
  } catch (e) {
    goToast.apiError(e, 'No se pudo aplicar el WiFi.')
  } finally {
    saving.value = false
  }
}

async function resyncConfig() {
  if (resyncing.value) return
  resyncing.value = true
  try {
    const { data: res } = await activeClientsApi.resyncSmartolt(props.clientId)
    goToast.success(res.message ?? 'ONU resincronizada con la OLT.')
    detail.value = res.data ?? detail.value
  } catch (e) {
    goToast.apiError(e, 'No se pudo resincronizar la ONU.')
  } finally {
    resyncing.value = false
  }
}

onMounted(async () => {
  await load(false)
})
</script>

<template>
  <div class="client-smartolt-tab space-y-4">
    <div class="section-card">
      <header class="section-card-header">
        <div class="section-card-header__main">
          <SectionHeaderIcon title="SmartOLT" />
          <h3 class="section-card-title">SmartOLT — ONU y aprovisionamiento</h3>
        </div>
        <button type="button" class="btn-secondary !text-xs" :disabled="loading || refreshing" @click="load(true)">
          {{ refreshing ? 'Actualizando…' : 'Actualizar en vivo' }}
        </button>
      </header>

      <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando datos SmartOLT…</div>
      <template v-else>
        <p v-if="error" class="alert-error mb-3">{{ error }}</p>

        <div v-if="!detail?.linked" class="text-center py-8 text-gray-400 text-sm border border-dashed border-gray-200 rounded-lg">
          {{ detail?.message ?? 'Este cliente no tiene una ONU SmartOLT vinculada.' }}
        </div>

        <template v-else>
          <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5">
              <p class="text-[11px] uppercase tracking-wide text-slate-500">Serial ONU</p>
              <p class="text-sm font-semibold text-slate-900 mt-0.5">{{ smartolt.sn ?? '—' }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5">
              <p class="text-[11px] uppercase tracking-wide text-slate-500">Tipo ONU</p>
              <p class="text-sm font-semibold text-slate-900 mt-0.5">{{ smartolt.onu_type ?? '—' }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5">
              <p class="text-[11px] uppercase tracking-wide text-slate-500">TR069</p>
              <p class="text-sm font-semibold mt-0.5" :class="tr069Ready ? 'text-green-700' : 'text-amber-700'">
                {{ tr069Ready ? 'Listo' : 'Pendiente' }}
              </p>
            </div>
          </div>

          <div
            v-if="syncContext.needs_resync"
            class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-900"
          >
            <p class="font-medium">Sincronización pendiente con la OLT</p>
            <p class="mt-1">{{ syncContext.message }}</p>
            <button
              type="button"
              class="btn-secondary !text-xs mt-2"
              :disabled="resyncing"
              @click="resyncConfig"
            >
              {{ resyncing ? 'Resincronizando…' : 'Resincronizar configuración' }}
            </button>
          </div>
        </template>
      </template>
    </div>

    <div v-if="detail?.linked" class="section-card">
      <header class="section-card-header">
        <div class="section-card-header__main">
          <SectionHeaderIcon title="WiFi" />
          <h3 class="section-card-title">Cambiar WiFi del router</h3>
        </div>
      </header>

      <div v-if="ports.length" class="space-y-2 mb-4">
        <p class="text-xs text-slate-500">Redes actuales en SmartOLT:</p>
        <div
          v-for="(port, idx) in ports"
          :key="port.port ?? `port-${idx}`"
          class="rounded-lg border border-slate-200 bg-white px-3 py-2.5"
        >
          <p class="text-sm font-semibold text-slate-900">{{ port.label ?? 'WiFi' }}</p>
          <div class="mt-2 grid sm:grid-cols-3 gap-2 text-xs">
            <div><span class="text-slate-500">Puerto</span><p class="font-medium">{{ port.port ?? '—' }}</p></div>
            <div><span class="text-slate-500">SSID</span><p class="font-medium">{{ displaySsid(port) }}</p></div>
            <div><span class="text-slate-500">Clave</span><p class="font-medium">{{ displayPassword(port) }}</p></div>
          </div>
        </div>
      </div>

      <p v-if="!tr069Ready" class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 mb-3">
        TR069 pendiente. El cambio de WiFi estará disponible cuando termine el aprovisionamiento.
      </p>
      <p v-else-if="!canApplyCustom" class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 mb-3">
        No se detectaron redes WiFi. Pulse «Actualizar en vivo» para volver a leerlas.
      </p>

      <div v-if="canApplyCustom" class="space-y-3 max-w-xl">
        <p class="text-xs text-slate-600">Edite el nombre y la contraseña. Los valores actuales ya están cargados.</p>

        <div v-if="selectablePorts.length" class="space-y-1">
          <p class="text-xs font-medium text-slate-600">Redes a actualizar</p>
          <label v-for="port in selectablePorts" :key="port.port" class="flex items-center gap-2 text-sm">
            <input type="checkbox" :checked="form.selected_ports.includes(port.port)" @change="togglePort(port.port)" />
            <span>{{ port.label }} ({{ port.port }})</span>
          </label>
        </div>

        <label class="block">
          <span class="text-xs font-medium text-slate-600">Nombre base WiFi</span>
          <input v-model="form.ssid_wifi" type="text" class="input-field mt-1" maxlength="100" placeholder="Ej. GOO!" />
          <span class="text-[11px] text-slate-500 mt-1 block">En dual band: «nombre 2.4G» y «nombre 5G».</span>
        </label>

        <div v-if="ssidPreview.length" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs space-y-1">
          <p class="font-medium text-slate-700">Vista previa:</p>
          <p v-for="row in ssidPreview" :key="row.port" class="text-slate-600">
            {{ row.label }} → <span class="font-semibold text-slate-900">{{ row.ssid }}</span>
          </p>
        </div>

        <label class="block">
          <span class="text-xs font-medium text-slate-600">Contraseña WiFi</span>
          <input v-model="form.clave_wifi" type="text" class="input-field mt-1" maxlength="100" autocomplete="off" />
        </label>
        <label class="block">
          <span class="text-xs font-medium text-slate-600">Confirmar contraseña</span>
          <input v-model="form.confirm_wifi" type="text" class="input-field mt-1" maxlength="100" autocomplete="off" />
        </label>

        <button
          type="button"
          class="btn-primary !text-xs"
          :disabled="saving || !form.ssid_wifi || form.clave_wifi.length < 8 || form.selected_ports.length === 0"
          @click="saveWifi"
        >
          {{ saving ? 'Guardando…' : 'Guardar cambios WiFi' }}
        </button>
      </div>
    </div>
  </div>
</template>
