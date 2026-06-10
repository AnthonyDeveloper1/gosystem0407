<script setup>
import { computed, reactive, ref, watch } from 'vue'
import installationsApi from '@/services/installations'
import smartoltPortal from '@/services/smartoltPortal'

const props = defineProps({
  installationId: { type: [Number, String], required: true },
  smartolt: { type: Object, default: null },
  networkAssignment: { type: Object, default: null },
  clientName: { type: String, default: '' },
  clientAddress: { type: String, default: '' },
})

const emit = defineEmits(['updated'])

const localSmartolt = ref(props.smartolt ?? {})
const localNetwork = ref(props.networkAssignment ?? null)
const showPicker = ref(false)
const pendingLoading = ref(false)
const pendingItems = ref([])
const pendingNotice = ref('')
const pendingPayload = ref(null)
const pendingDiagnostics = ref(null)
const selectedSn = ref('')
const linking = ref(false)
const linkError = ref('')
const linkSuccess = ref('')

const showAuthorize = ref(false)
const authorizeStep = ref('form')
const presetsLoading = ref(false)
const authorizationPresets = ref([])
const presetsNotice = ref('')
const authorizing = ref(false)
const authorizeError = ref('')
const authorizeSuccess = ref('')
const authorizeConfirmText = ref('')
const authorizeDiagnostics = ref(null)
const authorizeForm = reactive({
  authorization_preset_id: '',
  name: '',
  address_or_comment: '',
  external_id: '',
})

watch(() => props.smartolt, (value) => {
  localSmartolt.value = value ?? {}
}, { deep: true })

watch(() => props.networkAssignment, (value) => {
  localNetwork.value = value ?? null
}, { deep: true })

const isLinked = computed(() => Boolean(localSmartolt.value?.linked))
const isAuthorized = computed(() => Boolean(localSmartolt.value?.authorized))

const filteredPresets = computed(() => {
  const oltId = localSmartolt.value?.olt_id
  if (!oltId) return authorizationPresets.value
  return authorizationPresets.value.filter((preset) => !preset.olt_id || String(preset.olt_id) === String(oltId))
})

const selectedPreset = computed(() =>
  filteredPresets.value.find((preset) => preset.id === authorizeForm.authorization_preset_id) ?? null,
)

const selectedPending = computed(() =>
  pendingItems.value.find((row) => row.sn === selectedSn.value) ?? null,
)

const canConfirmAuthorize = computed(() => authorizeConfirmText.value.trim().toUpperCase() === 'AUTORIZAR')

function applySmartoltUpdate(payload) {
  if (payload?.smartolt) {
    localSmartolt.value = payload.smartolt
  } else if (payload?.installation?.smartolt) {
    localSmartolt.value = payload.installation.smartolt
  }
  if (payload?.network_assignment) {
    localNetwork.value = payload.network_assignment
  } else if (payload?.installation?.network_assignment) {
    localNetwork.value = payload.installation.network_assignment
  }
  emit('updated', payload)
}

function applyPendingPayload(data) {
  pendingPayload.value = data ?? null
  pendingItems.value = data?.items ?? []
  pendingDiagnostics.value = data?.diagnostics ?? null
  pendingNotice.value = data?.notice ?? ''

  if (data?.notice) {
    pendingNotice.value = data.notice
  } else if (data?.source === 'live') {
    pendingNotice.value = `ONUs pendientes actualizadas desde SmartOLT en vivo (${data.total ?? pendingItems.value.length} registros).`
  } else if (!pendingItems.value.length && data?.message) {
    pendingNotice.value = data.message
  }
}

async function loadPendingOnus() {
  pendingLoading.value = true
  linkError.value = ''
  pendingDiagnostics.value = null
  try {
    const res = await smartoltPortal.getPendingOnus({ force: true })
    applyPendingPayload(res.data?.data)
    showPicker.value = true
    if (!selectedSn.value && pendingItems.value.length === 1) {
      selectedSn.value = pendingItems.value[0].sn
    }
  } catch (e) {
    linkError.value = e.response?.data?.message ?? 'No se pudieron cargar las ONUs pendientes.'
    pendingItems.value = []
    pendingPayload.value = null
    pendingDiagnostics.value = null
  } finally {
    pendingLoading.value = false
  }
}

async function linkOnuRow(row) {
  if (!row || linking.value) return
  selectedSn.value = row.sn
  await linkSelectedOnu(row)
}

async function linkSelectedOnu(rowOverride = null) {
  const row = rowOverride ?? selectedPending.value
  if (!row || linking.value) return
  linking.value = true
  linkError.value = ''
  linkSuccess.value = ''
  try {
    const res = await installationsApi.smartoltLinkOnu(props.installationId, {
      sn: row.sn,
      olt_id: row.olt_id,
      olt_name: row.olt,
      board: row.board,
      port: row.port,
      pon_type: row.pon_type,
      onu_type: row.onu_type,
      raw: row.raw ?? null,
    })
    applySmartoltUpdate(res.data?.data)
    linkSuccess.value = res.data?.message ?? 'ONU vinculada.'
    showPicker.value = false
    selectedSn.value = ''
  } catch (e) {
    linkError.value = e.response?.data?.message ?? 'No se pudo vincular la ONU.'
  } finally {
    linking.value = false
  }
}

function startChangeOnu() {
  if (isAuthorized.value) return
  showPicker.value = true
  loadPendingOnus()
}

async function openAuthorizeFlow() {
  showAuthorize.value = true
  authorizeStep.value = 'form'
  authorizeError.value = ''
  authorizeSuccess.value = ''
  authorizeConfirmText.value = ''
  authorizeForm.authorization_preset_id = ''
  authorizeForm.name = props.clientName || (localSmartolt.value?.sn ? `ONU-${localSmartolt.value.sn}` : '')
  authorizeForm.address_or_comment = props.clientAddress || ''
  authorizeForm.external_id = localSmartolt.value?.sn || ''
  presetsLoading.value = true
  authorizeError.value = ''
  try {
    const res = await smartoltPortal.getAuthorizationPresets()
    const payload = res.data?.data ?? {}
    authorizationPresets.value = payload.items ?? []
    presetsNotice.value = payload.notice ?? ''

    if (!authorizationPresets.value.length) {
      presetsNotice.value = 'No hay preajustes configurados. Configure uno en Configuración → SmartOLT.'
    } else if (!presetsNotice.value) {
      presetsNotice.value = `Preajustes disponibles: ${authorizationPresets.value.length}.`
    }

    if (!authorizeForm.authorization_preset_id && filteredPresets.value.length === 1) {
      authorizeForm.authorization_preset_id = filteredPresets.value[0].id
    }
  } catch (e) {
    const status = e.response?.status
    if (status === 403) {
      authorizeError.value = 'No tiene permiso para leer preajustes de autorización. Contacte al administrador.'
    } else {
      authorizeError.value = e.response?.data?.message ?? 'No se pudieron cargar los preajustes.'
    }
    authorizationPresets.value = []
    presetsNotice.value = ''
  } finally {
    presetsLoading.value = false
  }
}

function goAuthorizeConfirm() {
  if (!authorizeForm.authorization_preset_id || !authorizeForm.name.trim()) {
    authorizeError.value = 'Seleccione un preajuste y nombre para la ONU.'
    return
  }
  authorizeStep.value = 'confirm'
  authorizeError.value = ''
  authorizeConfirmText.value = ''
}

async function submitAuthorize() {
  if (!canConfirmAuthorize.value || authorizing.value) return
  authorizing.value = true
  authorizeError.value = ''
  try {
    const res = await installationsApi.smartoltAuthorizeOnu(props.installationId, {
      authorization_preset_id: authorizeForm.authorization_preset_id,
      name: authorizeForm.name.trim(),
      address_or_comment: authorizeForm.address_or_comment.trim() || null,
      external_id: authorizeForm.external_id.trim() || null,
    })
    const payload = res.data ?? {}
    if (!payload.success) {
      authorizeDiagnostics.value = payload.data?.diagnostics ?? null
      authorizeError.value = payload.message ?? 'SmartOLT rechazó la autorización.'
      return
    }
    authorizeSuccess.value = payload.message ?? 'ONU autorizada correctamente.'
    authorizeDiagnostics.value = payload.data?.smartolt?.authorization_response?.diagnostics
      ?? payload.data?.diagnostics
      ?? null
    applySmartoltUpdate(payload.data)
    authorizeStep.value = 'result'
    showAuthorize.value = false
  } catch (e) {
    const payload = e.response?.data ?? {}
    authorizeDiagnostics.value = payload.data?.diagnostics ?? null
    if (e.response?.status === 403) {
      authorizeError.value = payload.message ?? 'No tiene permiso para autorizar esta instalación.'
    } else {
      authorizeError.value = payload.message ?? e.response?.data?.message ?? 'No se pudo autorizar la ONU.'
    }
  } finally {
    authorizing.value = false
  }
}
</script>

<template>
  <div class="inst-smartolt space-y-3">
    <p v-if="linkSuccess" class="text-xs text-green-700 bg-green-50 border border-green-100 rounded-lg px-3 py-2">{{ linkSuccess }}</p>
    <p v-if="authorizeSuccess" class="text-xs text-green-700 bg-green-50 border border-green-100 rounded-lg px-3 py-2">{{ authorizeSuccess }}</p>
    <p v-if="linkError" class="text-xs text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2">{{ linkError }}</p>
    <p v-if="authorizeError" class="text-xs text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2">{{ authorizeError }}</p>

    <template v-if="!isLinked || showPicker">
      <div class="flex flex-wrap gap-2">
        <button type="button" class="btn-secondary !text-xs" :disabled="pendingLoading" @click="loadPendingOnus">
          {{ pendingLoading ? 'Buscando…' : 'Buscar ONU pendiente' }}
        </button>
        <button v-if="isLinked && !isAuthorized" type="button" class="btn-secondary !text-xs" @click="showPicker = false">
          Cancelar cambio
        </button>
      </div>

      <p v-if="pendingNotice" class="text-xs text-amber-800">{{ pendingNotice }}</p>

      <div
        v-if="showPicker && (pendingDiagnostics || pendingPayload) && !pendingItems.length && !pendingLoading"
        class="text-xs text-gray-600 bg-white border border-gray-100 rounded-lg px-3 py-2 space-y-1"
      >
        <p class="font-medium text-gray-800">Diagnóstico de búsqueda</p>
        <p><span class="font-medium">Endpoint:</span> {{ pendingDiagnostics?.endpoint || pendingPayload?.endpoint || '/api/smartolt/pending-onus' }}</p>
        <p><span class="font-medium">Status code:</span> {{ pendingDiagnostics?.status_code ?? '—' }}</p>
        <p><span class="font-medium">Total registros:</span> {{ pendingDiagnostics?.total_records ?? pendingPayload?.total ?? 0 }}</p>
        <p><span class="font-medium">Fuente:</span> {{ pendingPayload?.source_label || (pendingPayload?.source === 'live' ? 'SmartOLT en vivo' : 'Caché') }}</p>
        <p class="break-all">
          <span class="font-medium">Mensaje:</span>
          {{ pendingDiagnostics?.smartolt_message || pendingPayload?.message || 'SmartOLT no devolvió ONUs pendientes.' }}
        </p>
      </div>

      <p v-else-if="showPicker && !pendingLoading && !pendingItems.length" class="text-xs text-gray-500">
        No se encontraron ONUs pendientes en SmartOLT.
      </p>

      <div v-if="showPicker && pendingItems.length" class="overflow-x-auto border border-gray-100 rounded-lg">
        <table class="inst-smartolt-table">
          <thead>
            <tr>
              <th></th>
              <th>SN / MAC</th>
              <th>OLT</th>
              <th>OLT ID</th>
              <th>Board</th>
              <th>Port</th>
              <th>Tipo PON</th>
              <th>Tipo ONU</th>
              <th>Estado</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in pendingItems" :key="row.sn">
              <td><input v-model="selectedSn" type="radio" :value="row.sn"></td>
              <td class="font-mono text-xs">{{ row.sn }}</td>
              <td>{{ row.olt || '—' }}</td>
              <td>{{ row.olt_id || '—' }}</td>
              <td>{{ row.board || '—' }}</td>
              <td>{{ row.port || '—' }}</td>
              <td>{{ row.pon_type || '—' }}</td>
              <td>{{ row.onu_type || '—' }}</td>
              <td>{{ row.status || '—' }}</td>
              <td>
                <button
                  type="button"
                  class="btn-primary !text-[10px] !px-2 !py-1"
                  :disabled="linking"
                  @click="linkOnuRow(row)"
                >
                  Vincular
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <button
        v-if="showPicker && selectedSn && pendingItems.length"
        type="button"
        class="btn-primary !text-xs"
        :disabled="linking"
        @click="linkSelectedOnu()"
      >
        {{ linking ? 'Vinculando…' : 'Vincular ONU seleccionada' }}
      </button>
    </template>

    <template v-else>
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 text-sm">
        <div><span class="text-gray-500 text-xs">SN / MAC</span><p class="font-mono">{{ localSmartolt.sn || '—' }}</p></div>
        <div><span class="text-gray-500 text-xs">OLT</span><p>{{ localSmartolt.olt_name || '—' }}</p></div>
        <div><span class="text-gray-500 text-xs">Board</span><p>{{ localSmartolt.board || '—' }}</p></div>
        <div><span class="text-gray-500 text-xs">Port</span><p>{{ localSmartolt.port || '—' }}</p></div>
        <div><span class="text-gray-500 text-xs">Tipo PON</span><p>{{ localSmartolt.pon_type || '—' }}</p></div>
        <div><span class="text-gray-500 text-xs">Tipo ONU</span><p>{{ localSmartolt.onu_type || '—' }}</p></div>
        <div><span class="text-gray-500 text-xs">Estado</span><p>{{ localSmartolt.status || '—' }}</p></div>
        <div v-if="localSmartolt.authorized_at"><span class="text-gray-500 text-xs">Autorizada</span><p>{{ localSmartolt.authorized_at }}</p></div>
      </div>

      <div v-if="localNetwork" class="border border-gray-100 rounded-lg p-3 space-y-2 bg-slate-50/70">
        <p class="text-sm font-medium text-gray-900">Asignación de red</p>
        <p
          v-if="localNetwork.status === 'pendiente_mapeo'"
          class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-2"
        >
          {{ localNetwork.message || 'No existe mapeo de red para esta OLT/PON. Configure OLT + Board + Port en Mapeo PON.' }}
        </p>
        <p
          v-if="localNetwork.stale_data_note"
          class="text-xs text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-2.5 py-2"
        >
          {{ localNetwork.stale_data_note }}
        </p>
        <div class="grid grid-cols-2 lg:grid-cols-3 gap-2 text-sm">
          <div><span class="text-gray-500 text-xs">Estado</span><p>{{ localNetwork.status_label || '—' }}</p></div>
          <div><span class="text-gray-500 text-xs">VLAN cliente / ONT</span><p>{{ localNetwork.status === 'pendiente_mapeo' ? '—' : (localNetwork.client_vlan_id ?? localNetwork.mapping?.client_vlan_id ?? '—') }}</p></div>
          <div><span class="text-gray-500 text-xs">VLAN MikroTik / Red</span><p>{{ localNetwork.status === 'pendiente_mapeo' ? '—' : (localNetwork.network_vlan_id ?? localNetwork.vlan_id ?? localNetwork.mapping?.vlan_id ?? '—') }}</p></div>
          <div><span class="text-gray-500 text-xs">Pool</span><p>{{ localNetwork.status === 'pendiente_mapeo' ? 'Pendiente de mapeo' : (localNetwork.pool?.nombre || '—') }}</p></div>
          <div><span class="text-gray-500 text-xs">IP asignada</span><p class="font-mono text-xs">{{ localNetwork.status === 'pendiente_mapeo' ? 'Pendiente de mapeo' : (localNetwork.ip_display || localNetwork.ip_address || '—') }}</p></div>
          <div><span class="text-gray-500 text-xs">Router</span><p>{{ localNetwork.status === 'pendiente_mapeo' ? 'Pendiente de mapeo' : (localNetwork.router?.name || '—') }}</p></div>
          <div><span class="text-gray-500 text-xs">Origen</span><p class="text-xs">{{ localNetwork.origin || '—' }}</p></div>
        </div>
      </div>

      <div class="flex flex-wrap gap-2 pt-1">
        <button
          v-if="!isAuthorized && !showAuthorize"
          type="button"
          class="btn-primary !text-xs"
          @click="openAuthorizeFlow"
        >
          Autorizar ONU
        </button>
        <button
          v-if="!isAuthorized"
          type="button"
          class="btn-secondary !text-xs"
          @click="startChangeOnu"
        >
          Cambiar ONU
        </button>
      </div>
    </template>

    <div v-if="showAuthorize && !isAuthorized" class="border border-gray-100 rounded-lg p-3 space-y-3 bg-gray-50/60">
      <p class="text-sm font-medium text-gray-900">Autorizar ONU en SmartOLT</p>

      <template v-if="authorizeStep === 'form'">
        <p v-if="presetsLoading" class="text-xs text-gray-500">Cargando preajustes…</p>
        <p v-if="presetsNotice" class="text-xs text-amber-800">{{ presetsNotice }}</p>
        <p
          v-if="!presetsLoading && !filteredPresets.length"
          class="text-xs text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2"
        >
          {{ presetsNotice || 'No hay preajustes configurados. Configure uno en Configuración → SmartOLT.' }}
        </p>
        <label v-else class="block text-xs text-gray-700">
          Preajuste *
          <select v-model="authorizeForm.authorization_preset_id" class="input !py-2 !text-sm mt-1 w-full">
            <option value="">Seleccione preajuste</option>
            <option v-for="preset in filteredPresets" :key="preset.id" :value="preset.id">
              {{ preset.name }} · VLAN {{ preset.vlan }} · {{ preset.zone }}
            </option>
          </select>
        </label>
        <label class="block text-xs text-gray-700">
          Nombre ONU *
          <input v-model="authorizeForm.name" type="text" class="input !py-2 !text-sm mt-1 w-full">
        </label>
        <label class="block text-xs text-gray-700">
          Dirección / comentario
          <input v-model="authorizeForm.address_or_comment" type="text" class="input !py-2 !text-sm mt-1 w-full">
        </label>
        <label class="block text-xs text-gray-700">
          ID externo
          <input v-model="authorizeForm.external_id" type="text" class="input !py-2 !text-sm mt-1 w-full">
        </label>
        <div class="flex gap-2">
          <button
            type="button"
            class="btn-primary !text-xs"
            :disabled="!filteredPresets.length"
            @click="goAuthorizeConfirm"
          >
            Continuar
          </button>
          <button type="button" class="btn-secondary !text-xs" @click="showAuthorize = false">Cancelar</button>
        </div>
      </template>

      <template v-else-if="authorizeStep === 'confirm'">
        <p class="text-sm text-gray-700">
          Esta acción autorizará la ONU en SmartOLT para esta instalación. ¿Deseas continuar?
        </p>
        <label class="block text-xs text-gray-700">
          Escribe AUTORIZAR *
          <input v-model="authorizeConfirmText" type="text" class="input !py-2 !text-sm mt-1 w-full font-mono uppercase" placeholder="AUTORIZAR">
        </label>
        <div class="flex gap-2">
          <button type="button" class="btn-primary !text-xs" :disabled="!canConfirmAuthorize || authorizing" @click="submitAuthorize">
            {{ authorizing ? 'Autorizando…' : 'Autorizar en SmartOLT' }}
          </button>
          <button type="button" class="btn-secondary !text-xs" :disabled="authorizing" @click="authorizeStep = 'form'">Volver</button>
        </div>
      </template>
    </div>

    <div v-if="authorizeDiagnostics" class="text-xs text-gray-600 bg-white border border-gray-100 rounded-lg px-3 py-2">
      <p><span class="font-medium">Endpoint:</span> {{ authorizeDiagnostics.endpoint }} ({{ authorizeDiagnostics.method }})</p>
      <p><span class="font-medium">Status:</span> {{ authorizeDiagnostics.status_code ?? '—' }}</p>
      <p class="break-all"><span class="font-medium">Respuesta:</span> {{ authorizeDiagnostics.response_summary || authorizeDiagnostics.smartolt_message || '—' }}</p>
    </div>
  </div>
</template>

<style scoped>
.inst-smartolt-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.72rem;
}

.inst-smartolt-table th,
.inst-smartolt-table td {
  border-bottom: 1px solid #f3f4f6;
  padding: 0.45rem 0.5rem;
  text-align: left;
  white-space: nowrap;
}

.inst-smartolt-table th {
  background: #f9fafb;
  color: #6b7280;
}
</style>
