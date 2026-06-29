<script setup>
import { ref, reactive, computed, onMounted, watch, shallowRef } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import LocationMapModal from '@/components/ui/LocationMapModal.vue'
import InitialEvidenceCard from '@/components/clientes/InitialEvidenceCard.vue'
import AbonadoFoundCard from '@/components/clientes/AbonadoFoundCard.vue'
import VentasLeadQuickCreateModal from '@/components/ventas/VentasLeadQuickCreateModal.vue'
import ventasApi from '@/services/ventas'
import leadsApi from '@/services/leads'
import zonesApi from '@/services/zones'
import clientsApi from '@/services/clients'
import clientEvidenceApi from '@/services/clientEvidence'
import settingsApi from '@/services/settings'
import { useSettingsStore } from '@/store/settings'
import { isValidPeruWhatsapp, stripPhoneDigits } from '@/utils/whatsapp'
import { todayLimaDateString } from '@/utils/dateFormat'
import { leadOrigenLabel } from '@/utils/leadsDisplay'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const settingsStore = useSettingsStore()
const route = useRoute()

const leadId = ref(null)
const selectedLead = ref(null)
const leadSearch = ref('')
const leadSearchResults = ref([])
const leadSearchLoading = ref(false)
const showLeadCreateModal = ref(false)
const showLeadDetails = ref(false)
let leadSearchTimer = null

const hasLeadSelected = computed(() => Boolean(selectedLead.value && leadId.value))
const leadHasProspect = computed(() =>
  Boolean(selectedLead.value?.prospect_id || selectedLead.value?.estado === 'convertido'),
)
const canSubmitProspect = computed(() =>
  hasLeadSelected.value && puedeRegistrarProspecto.value && !leadHasProspect.value,
)

const showDniField = computed(() => hasLeadSelected.value && resolveDni().length !== 8)
const showNombresField = computed(() => hasLeadSelected.value && !resolveNombreParts().nombres)
const showApellidosField = computed(() => hasLeadSelected.value && !resolveNombreParts().apellidos)
const showCelularField = computed(() => hasLeadSelected.value && !resolveCelular())
const showDireccionField = computed(() => hasLeadSelected.value && !resolveDireccionFromLead())
const showZonaField = computed(() => hasLeadSelected.value && !resolveZona())
const showNombreCompletoField = computed(() => showNombresField.value && showApellidosField.value)

const nombreCompletoMissing = computed({
  get() {
    const { nombres, apellidos } = resolveNombreParts()
    return [nombres, apellidos].filter(Boolean).join(' ')
  },
  set(value) {
    const parts = String(value ?? '').trim().split(/\s+/).filter(Boolean)
    if (!parts.length) {
      form.nombres = ''
      form.apellidos = ''
      return
    }
    if (parts.length === 1) {
      form.nombres = parts[0]
      form.apellidos = ''
      return
    }
    form.apellidos = parts.pop() ?? ''
    form.nombres = parts.join(' ')
  },
})

const hasMissingLeadFields = computed(() =>
  showDniField.value
  || showNombresField.value
  || showApellidosField.value
  || showCelularField.value
  || showDireccionField.value
  || showZonaField.value,
)

const saving = ref(false)
const saved = ref(false)
const savedProspect = ref(null)
const fieldErrors = reactive({
  latitud: '',
  longitud: '',
  fachada: '',
  recibo: '',
  celular_adicional_1: '',
  celular_adicional_2: '',
})
const evidenceWarning = ref('')
const whatsappNotice = ref('')
const gdAvailable = ref(true)
const gpsError = ref('')
const mapOpen = ref(false)
const catalog = reactive({ plans: [], zones: [] })

const facadePhoto = shallowRef(null)
const receiptPhoto = shallowRef(null)
const loadingReniec = ref(false)
const loadingAbonadoLookup = ref(false)
const reniecError = ref('')
const abonadoLookup = ref(null)

const puedeRegistrarProspecto = computed(() => {
  if (!abonadoLookup.value?.found) return true
  const limite = abonadoLookup.value?.limite_servicios
  return limite?.puede_agregar_servicio !== false
})

const limiteBloqueoMsg = computed(() => {
  if (!abonadoLookup.value?.found) return ''
  const limite = abonadoLookup.value?.limite_servicios
  if (limite?.puede_agregar_servicio === false) {
    return limite.motivo ?? 'No se puede registrar el prospecto. El abonado alcanzó el máximo de servicios permitidos.'
  }
  return ''
})

const form = reactive({
  dni: '',
  nombres: '',
  apellidos: '',
  celular: '',
  celular_adicional_1: '',
  celular_adicional_2: '',
  direccion: '',
  referencia: '',
  zona: '',
  fecha_tentativa_instalacion: '',
  turno_tentativo_instalacion: '',
  latitud: '',
  longitud: '',
  pppoe_plan_id: '',
  nota_validacion: '',
})

const minFechaTentativa = computed(() => todayLimaDateString())

const turnoVentasOptions = [
  { value: '', label: '— Seleccione —' },
  { value: 'manana', label: 'Mañana' },
  { value: 'tarde', label: 'Tarde' },
]

function resolveDni() {
  return String(form.dni || selectedLead.value?.dni || '').replace(/\D/g, '').slice(0, 8)
}

function resolveNombreParts() {
  const nombres = String(form.nombres ?? '').trim()
  const apellidos = String(form.apellidos ?? '').trim()
  if (nombres || apellidos) return { nombres, apellidos }

  const parts = String(selectedLead.value?.nombre ?? '').trim().split(/\s+/).filter(Boolean)
  if (!parts.length) return { nombres: '', apellidos: '' }
  if (parts.length === 1) return { nombres: parts[0], apellidos: '' }
  return { nombres: parts.slice(0, -1).join(' '), apellidos: parts.at(-1) ?? '' }
}

function resolveCelular() {
  return String(form.celular || selectedLead.value?.celular || '').trim()
}

function resolveZona() {
  return String(form.zona || selectedLead.value?.zona || '').trim()
}

function resolveDireccionFromLead() {
  const fromForm = String(form.direccion ?? '').trim()
  if (fromForm) return fromForm
  const fromLead = String(selectedLead.value?.direccion ?? '').trim()
  if (fromLead) return fromLead
  return String(selectedLead.value?.referencia ?? '').trim()
}

function buildReferenciaPayload() {
  const nota = String(form.nota_validacion ?? '').trim()
  const direccion = resolveDireccionFromLead()
  const leadRef = String(selectedLead.value?.referencia ?? '').trim()
  const parts = []
  if (leadRef && leadRef !== direccion) parts.push(leadRef)
  const extraRef = String(form.referencia ?? '').trim()
  if (extraRef) parts.push(extraRef)
  if (nota) parts.push(nota)
  return parts.length ? parts.join(' · ') : null
}

function locateGps() {
  gpsError.value = ''
  if (!navigator.geolocation) {
    gpsError.value = 'Tu navegador no soporta geolocalización.'
    return
  }
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      form.latitud = String(pos.coords.latitude)
      form.longitud = String(pos.coords.longitude)
    },
    () => { gpsError.value = 'No se pudo obtener la ubicación GPS.' }
  )
}

function openMap() {
  mapOpen.value = true
}

function onMapConfirm({ lat, lng }) {
  form.latitud = String(lat)
  form.longitud = String(lng)
  mapOpen.value = false
}

async function uploadEvidence(prospectId, file, type, title) {
  const formData = new FormData()
  formData.append('image', file)
  formData.append('type', type)
  formData.append('title', title)
  await ventasApi.uploadEvidence(prospectId, formData)
}

function clearFieldErrors() {
  fieldErrors.latitud = ''
  fieldErrors.longitud = ''
  fieldErrors.fachada = ''
  fieldErrors.recibo = ''
  fieldErrors.celular_adicional_1 = ''
  fieldErrors.celular_adicional_2 = ''
}

function celularDigits(phone) {
  const digits = stripPhoneDigits(phone)
  if (digits.length === 11 && digits.startsWith('51')) return digits.slice(2)
  return digits
}

function validateOptionalCelular(value, fieldKey, label) {
  const trimmed = String(value ?? '').trim()
  if (!trimmed) return null
  if (!isValidPeruWhatsapp(trimmed)) {
    fieldErrors[fieldKey] = `${label} no tiene un formato válido para Perú.`
    return `${label} no tiene un formato válido para Perú.`
  }
  return null
}

function validateUniqueCelulares() {
  const entries = [
    { value: resolveCelular(), label: 'Celular principal' },
    { value: form.celular_adicional_1, label: 'Celular adicional 1', field: 'celular_adicional_1' },
    { value: form.celular_adicional_2, label: 'Celular adicional 2', field: 'celular_adicional_2' },
  ].filter((item) => String(item.value ?? '').trim())

  const seen = new Map()
  for (const item of entries) {
    const digits = celularDigits(item.value)
    if (!digits) continue
    if (seen.has(digits)) {
      const message = 'Los números de celular no deben repetirse.'
      if (item.field) fieldErrors[item.field] = message
      const prev = seen.get(digits)
      if (prev?.field) fieldErrors[prev.field] = message
      return message
    }
    seen.set(digits, item)
  }
  return null
}

function hasValidCoordinates() {
  const lat = parseFloat(form.latitud)
  const lng = parseFloat(form.longitud)
  return Number.isFinite(lat) && Number.isFinite(lng)
}

async function uploadRequiredEvidences(prospectId) {
  if (!gdAvailable.value) {
    return 'No se pudieron guardar las evidencias (servidor sin GD/Imagick).'
  }

  try {
    await uploadEvidence(prospectId, facadePhoto.value, 'REGISTRO_FACHADA', 'Fachada registrada')
  } catch (e) {
    return e.response?.data?.message ?? 'La foto de fachada es obligatoria.'
  }

  try {
    await uploadEvidence(prospectId, receiptPhoto.value, 'RECIBO_AGUA_LUZ', 'Recibo agua/luz')
  } catch (e) {
    return e.response?.data?.message ?? 'El recibo de luz o agua es obligatorio.'
  }

  return null
}

function resetAbonadoLookup() {
  abonadoLookup.value = null
}

function applyAbonadoPersonalData(abonado) {
  if (!abonado) return
  const full = String(abonado.nombre_razon_social ?? '').trim()
  if (full) {
    const parts = full.split(/\s+/).filter(Boolean)
    if (parts.length === 1) {
      form.nombres = parts[0]
      form.apellidos = ''
    } else {
      form.apellidos = parts.pop()
      form.nombres = parts.join(' ')
    }
  }
  if (abonado.telefono_1 && !form.celular) form.celular = abonado.telefono_1
}

async function checkDocumentoInterno() {
  const doc = String(form.dni || selectedLead.value?.dni || '').replace(/\D/g, '')
  if (doc.length !== 8) {
    resetAbonadoLookup()
    return
  }
  if (form.dni !== doc) form.dni = doc

  loadingAbonadoLookup.value = true
  try {
    const { data } = await clientsApi.lookupByDocumento('dni', doc)
    const result = data.data
    if (result?.found) {
      abonadoLookup.value = result
      applyAbonadoPersonalData(result.abonado)
    } else {
      resetAbonadoLookup()
    }
  } catch {
    resetAbonadoLookup()
  } finally {
    loadingAbonadoLookup.value = false
  }
}

async function onDniBlur() {
  await checkDocumentoInterno()
  if (!abonadoLookup.value?.found) {
    await lookupDni(false)
  }
}

async function lookupDni(manual = false) {
  reniecError.value = ''
  const dni = resolveDni()
  if (form.dni !== dni) form.dni = dni

  if (dni.length !== 8) {
    if (manual) reniecError.value = 'Ingrese un DNI de 8 dígitos.'
    return
  }

  if (abonadoLookup.value?.found) {
    if (manual) {
      reniecError.value = 'Este DNI ya pertenece a un abonado registrado en el sistema.'
    }
    return
  }

  if (!manual && !settingsStore.reniecEnabled) return

  loadingReniec.value = true
  try {
    const { data } = await settingsApi.lookupDni(dni)
    if (data.nombres) form.nombres = data.nombres
    if (data.apellidos) form.apellidos = data.apellidos
    if (!data.nombres && !data.apellidos) {
      reniecError.value = 'DNI no encontrado. Complete manualmente.'
    }
  } catch (e) {
    reniecError.value = e.response?.data?.message ?? 'Consulta DNI no disponible. Complete manualmente.'
  } finally {
    loadingReniec.value = false
  }
}

function isPhotoReady(file) {
  if (!file) return false
  const size = file.size ?? file?.raw?.size
  return typeof size === 'number' && size > 0
}

function validate() {
  clearFieldErrors()
  let firstError = null

  if (!hasLeadSelected.value) {
    return 'Seleccione un contacto primero.'
  }

  const dni = resolveDni()
  if (dni.length !== 8) firstError = firstError ?? 'El DNI debe tener 8 dígitos.'
  if (!puedeRegistrarProspecto.value) {
    firstError = firstError ?? (limiteBloqueoMsg.value || 'No se puede registrar el prospecto por la política comercial de servicios.')
  }
  const { nombres, apellidos } = resolveNombreParts()
  if (!nombres) firstError = firstError ?? 'Ingrese el nombre del contacto.'
  if (!apellidos && showApellidosField.value) firstError = firstError ?? 'Ingrese los apellidos.'
  if (!resolveCelular()) firstError = firstError ?? 'El contacto debe tener celular.'
  firstError = validateOptionalCelular(form.celular_adicional_1, 'celular_adicional_1', 'Celular adicional 1') ?? firstError
  firstError = validateOptionalCelular(form.celular_adicional_2, 'celular_adicional_2', 'Celular adicional 2') ?? firstError
  firstError = validateUniqueCelulares() ?? firstError
  if (!resolveDireccionFromLead()) firstError = firstError ?? 'Ingrese la dirección.'

  if (!hasValidCoordinates()) {
    if (!String(form.latitud ?? '').trim() || !Number.isFinite(parseFloat(form.latitud))) {
      fieldErrors.latitud = 'La latitud es obligatoria'
      firstError = firstError ?? 'La latitud es obligatoria'
    }
    if (!String(form.longitud ?? '').trim() || !Number.isFinite(parseFloat(form.longitud))) {
      fieldErrors.longitud = 'La longitud es obligatoria'
      firstError = firstError ?? 'La longitud es obligatoria'
    }
  }

  if (!isPhotoReady(facadePhoto.value)) {
    fieldErrors.fachada = 'La foto de fachada es obligatoria'
    firstError = firstError ?? 'La foto de fachada es obligatoria'
  }
  if (!isPhotoReady(receiptPhoto.value)) {
    fieldErrors.recibo = 'El recibo de luz o agua es obligatorio'
    firstError = firstError ?? 'El recibo de luz o agua es obligatorio'
  }

  return firstError
}

async function submit() {
  const err = validate()
  if (err) {
    goToast.error(err)
    return
  }

  saving.value = true
  evidenceWarning.value = ''
  try {
    const { nombres, apellidos } = resolveNombreParts()
    const payload = {
      dni: resolveDni(),
      nombres,
      apellidos: apellidos || (nombres ? '.' : ''),
      celular: resolveCelular(),
      celular_adicional_1: form.celular_adicional_1.trim() || null,
      celular_adicional_2: form.celular_adicional_2.trim() || null,
      direccion: resolveDireccionFromLead(),
      referencia: buildReferenciaPayload(),
      zona: resolveZona() || null,
      fecha_tentativa_instalacion: form.fecha_tentativa_instalacion || null,
      turno_tentativo_instalacion: form.turno_tentativo_instalacion || null,
      latitud: form.latitud ? parseFloat(form.latitud) : null,
      longitud: form.longitud ? parseFloat(form.longitud) : null,
      pppoe_plan_id: form.pppoe_plan_id ? Number(form.pppoe_plan_id) : null,
      lead_id: leadId.value ? Number(leadId.value) : null,
    }
    const { data } = await ventasApi.create(payload)
    savedProspect.value = data.data
    whatsappNotice.value = data.whatsapp_notice ?? ''

    const evidenceError = await uploadRequiredEvidences(savedProspect.value.id)
    if (evidenceError) {
      evidenceWarning.value = evidenceError
      goToast.warn(evidenceError)
    }

    saved.value = true
    goToast.success(data.message ?? 'Prospecto registrado correctamente.')
  } catch (e) {
    goToast.apiError(e, 'No se pudo registrar el prospecto.')
  } finally {
    saving.value = false
  }
}

function resetLeadPersonalFields() {
  form.dni = ''
  form.nombres = ''
  form.apellidos = ''
  form.celular = ''
  form.direccion = ''
  form.referencia = ''
  form.zona = ''
  resetAbonadoLookup()
  reniecError.value = ''
}

function resetForm() {
  saved.value = false
  savedProspect.value = null
  leadId.value = null
  selectedLead.value = null
  leadSearch.value = ''
  leadSearchResults.value = []
  showLeadDetails.value = false
  resetLeadPersonalFields()
  form.celular_adicional_1 = ''
  form.celular_adicional_2 = ''
  form.fecha_tentativa_instalacion = ''
  form.turno_tentativo_instalacion = ''
  form.latitud = ''
  form.longitud = ''
  form.pppoe_plan_id = ''
  form.nota_validacion = ''
  facadePhoto.value = null
  receiptPhoto.value = null
  gpsError.value = ''
  clearFieldErrors()
  evidenceWarning.value = ''
  whatsappNotice.value = ''
}

watch(facadePhoto, (file) => {
  if (file) fieldErrors.fachada = ''
})

watch(receiptPhoto, (file) => {
  if (file) fieldErrors.recibo = ''
})

async function applyLeadPrefill(id) {
  const { data } = await leadsApi.convertPrefill(id)
  const prefill = data.data ?? {}
  if (prefill.dni) form.dni = prefill.dni
  if (prefill.nombres) form.nombres = prefill.nombres
  if (prefill.apellidos) form.apellidos = prefill.apellidos
  if (prefill.celular) form.celular = prefill.celular
  if (prefill.direccion) form.direccion = prefill.direccion
  if (prefill.referencia) form.referencia = prefill.referencia
  if (prefill.zona) form.zona = prefill.zona
  if (prefill.pppoe_plan_id) form.pppoe_plan_id = String(prefill.pppoe_plan_id)
  if (prefill.dni) {
    await checkDocumentoInterno()
  }
}

async function selectLead(lead) {
  if (!lead?.can_convert && lead?.estado === 'convertido') {
    goToast.warn('Este lead ya fue convertido a prospecto.')
    return
  }
  leadId.value = String(lead.id)
  selectedLead.value = lead
  leadSearch.value = ''
  leadSearchResults.value = []
  resetLeadPersonalFields()
  try {
    const { data } = await leadsApi.show(lead.id)
    selectedLead.value = data.data
    await applyLeadPrefill(lead.id)
  } catch (e) {
    goToast.apiError(e, 'No se pudo cargar el contacto.')
    clearSelectedLead()
  }
}

function clearSelectedLead() {
  leadId.value = null
  selectedLead.value = null
  resetLeadPersonalFields()
}

async function searchLeads() {
  const q = leadSearch.value.trim()
  if (q.length < 2) {
    leadSearchResults.value = []
    return
  }
  leadSearchLoading.value = true
  try {
    const { data } = await leadsApi.list({ q, solo_convertibles: 1 })
    leadSearchResults.value = (data.data ?? []).slice(0, 8)
  } catch {
    leadSearchResults.value = []
  } finally {
    leadSearchLoading.value = false
  }
}

function onLeadCreated(lead) {
  selectLead(lead)
}

async function loadLeadFromQuery() {
  const queryLeadId = route.query.lead_id
  if (!queryLeadId) return
  try {
    const { data } = await leadsApi.show(queryLeadId)
    await selectLead(data.data)
  } catch (e) {
    goToast.apiError(e, 'No se pudo cargar el contacto.')
  }
}

watch(leadSearch, () => {
  clearTimeout(leadSearchTimer)
  leadSearchTimer = setTimeout(searchLeads, 300)
})

onMounted(async () => {
  await settingsStore.loadConfig()
  try {
    const { data } = await ventasApi.catalog()
    catalog.plans = data.data?.plans ?? []
  } catch {
    catalog.plans = []
  }
  try {
    const { data } = await zonesApi.select()
    catalog.zones = data.data ?? []
  } catch {
    catalog.zones = []
  }
  try {
    const { data } = await clientEvidenceApi.capabilities()
    gdAvailable.value = data.data?.available ?? true
  } catch {
    gdAvailable.value = true
  }
  await loadLeadFromQuery()
})
</script>

<template>
  <div class="page-content ventas-module ventas-registrar-prospecto" data-module="ventas">
    <ModuleHeader
      eyebrow="Ventas"
      title="Registrar prospecto"
      subtitle="Seleccione un contacto arriba y complete plan, ubicación y evidencias para validación."
    />

    <div v-if="saved" class="card-compact text-center py-8 max-w-lg mx-auto">
      <div class="w-12 h-12 bg-green-100 text-green-600 rounded-full flex items-center justify-center mx-auto mb-3">
        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
      </div>
      <h2 class="text-lg font-bold text-gray-900 mb-1">Prospecto registrado</h2>
      <p class="text-sm text-gray-500 mb-4">Estado: pendiente de validación por atención al cliente.</p>
      <p v-if="savedProspect" class="text-sm text-gray-700 mb-4">
        <strong>{{ savedProspect.nombre_completo }}</strong> · DNI {{ savedProspect.dni }}
      </p>
      <p v-if="evidenceWarning" class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded px-3 py-2 mb-4">
        {{ evidenceWarning }}
      </p>
      <p
        v-if="whatsappNotice"
        :class="[
          'text-sm rounded px-3 py-2 mb-4 border',
          whatsappNotice.includes('no enviado')
            ? 'text-amber-800 bg-amber-50 border-amber-200'
            : 'text-green-700 bg-green-50 border-green-200',
        ]"
      >
        {{ whatsappNotice }}
      </p>
      <div class="flex gap-2 justify-center flex-wrap">
        <button type="button" class="btn-primary !text-sm" @click="resetForm">Registrar otro</button>
        <RouterLink to="/ventas/mis-prospectos" class="btn-secondary !text-sm">Ver mis ventas</RouterLink>
      </div>
    </div>

    <template v-else>
      <SectionCard title="Seleccionar contacto / Lead" body-class="space-y-3" class="mb-3">
        <p class="text-[11px] text-gray-500 -mt-1">
          Todo prospecto nace desde un lead. Busque el contacto o créelo con el botón +.
        </p>

        <template v-if="!hasLeadSelected">
          <div class="ventas-lead-picker__toolbar">
            <label class="ventas-lead-picker__search">
              <svg class="ventas-lead-picker__search-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
              <input
                v-model="leadSearch"
                type="search"
                class="input !py-1.5 !text-sm"
                placeholder="Buscar por nombre, DNI o celular…"
                autocomplete="off"
              />
            </label>
            <button type="button" class="btn-primary !text-xs shrink-0" @click="showLeadCreateModal = true">
              + Crear Lead
            </button>
          </div>

          <p v-if="leadSearchLoading" class="text-xs text-gray-500">Buscando contactos…</p>
          <p v-else-if="leadSearch.trim().length >= 2 && !leadSearchResults.length" class="text-xs text-gray-500">
            No se encontraron contactos convertibles. Use + Crear Lead.
          </p>
          <p v-else-if="leadSearch.trim().length > 0 && leadSearch.trim().length < 2" class="text-xs text-gray-500">
            Escriba al menos 2 caracteres para buscar.
          </p>

          <ul v-if="leadSearchResults.length" class="ventas-lead-picker__results">
            <li v-for="row in leadSearchResults" :key="row.id">
              <button type="button" class="ventas-lead-picker__result" @click="selectLead(row)">
                <span class="ventas-lead-picker__result-name">{{ row.nombre }}</span>
                <span class="ventas-lead-picker__result-meta">
                  {{ row.celular || '—' }}
                  <template v-if="row.dni"> · DNI {{ row.dni }}</template>
                  <template v-if="row.zona"> · {{ row.zona }}</template>
                </span>
              </button>
            </li>
          </ul>
        </template>

        <div v-else class="ventas-lead-chip" role="status" aria-label="Lead seleccionado">
          <span class="ventas-lead-chip__check" aria-hidden="true">
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
              <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
            </svg>
          </span>
          <span class="ventas-lead-chip__name">{{ selectedLead.nombre }}</span>
          <span class="ventas-lead-chip__badge">Lead</span>
          <div class="ventas-lead-chip__actions">
            <RouterLink
              :to="`/ventas/leads/${selectedLead.id}/editar`"
              class="ventas-lead-chip__link"
            >
              Editar
            </RouterLink>
            <button type="button" class="ventas-lead-chip__link" @click="showLeadDetails = true">
              Ver
            </button>
            <button type="button" class="ventas-lead-chip__link ventas-lead-chip__link--muted" @click="clearSelectedLead">
              Cambiar
            </button>
          </div>
        </div>
      </SectionCard>

      <div class="wizard-abonado-layout">
        <div class="wizard-abonado-layout__left space-y-3">
          <SectionCard
            v-if="hasLeadSelected && hasMissingLeadFields"
            title="Datos faltantes del contacto"
            body-class="space-y-3"
          >
            <p class="text-[11px] text-gray-500 -mt-1">
              Complete solo lo obligatorio que falta en el contacto.
            </p>
            <div v-if="showDniField">
              <label class="block text-xs font-medium text-gray-600 mb-1">DNI *</label>
              <div class="flex gap-1">
                <input
                  v-model="form.dni"
                  type="text"
                  class="input flex-1"
                  maxlength="8"
                  inputmode="numeric"
                  placeholder="12345678"
                  @blur="onDniBlur"
                />
                <IconBtn
                  title="Consultar DNI"
                  variant="primary"
                  :disabled="loadingReniec || form.dni.length !== 8"
                  @click="lookupDni(true)"
                >
                  <svg v-if="loadingReniec" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                  </svg>
                  <svg v-else class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                  </svg>
                </IconBtn>
              </div>
              <p v-if="loadingAbonadoLookup" class="text-[11px] text-gray-500 mt-0.5">Buscando en el sistema...</p>
              <p v-if="reniecError" class="text-[11px] text-amber-600 mt-0.5">{{ reniecError }}</p>
            </div>
            <div v-if="showNombreCompletoField">
              <label class="block text-xs font-medium text-gray-600 mb-1">Nombre completo *</label>
              <input v-model="nombreCompletoMissing" type="text" class="input" placeholder="Nombres y apellidos" />
            </div>
            <div v-else-if="showNombresField || showApellidosField" class="form-grid-2">
              <div v-if="showNombresField">
                <label class="block text-xs font-medium text-gray-600 mb-1">Nombres *</label>
                <input v-model="form.nombres" type="text" class="input" />
              </div>
              <div v-if="showApellidosField">
                <label class="block text-xs font-medium text-gray-600 mb-1">Apellidos *</label>
                <input v-model="form.apellidos" type="text" class="input" />
              </div>
            </div>
            <AbonadoFoundCard
              v-if="abonadoLookup?.found"
              :lookup="abonadoLookup"
              :loading="loadingAbonadoLookup"
              :show-actions="false"
              context="prospect"
            />
            <div v-if="showCelularField">
              <label class="block text-xs font-medium text-gray-600 mb-1">Celular / WhatsApp *</label>
              <input v-model="form.celular" type="text" class="input" />
            </div>
            <div v-if="showDireccionField">
              <label class="block text-xs font-medium text-gray-600 mb-1">Dirección *</label>
              <input v-model="form.direccion" type="text" class="input" />
            </div>
            <div v-if="showDireccionField">
              <label class="block text-xs font-medium text-gray-600 mb-1">Referencia</label>
              <input v-model="form.referencia" type="text" class="input" placeholder="Opcional" />
            </div>
            <div v-if="showZonaField">
              <label class="block text-xs font-medium text-gray-600 mb-1">Zona / sector</label>
              <select v-model="form.zona" class="input">
                <option value="">— Seleccione —</option>
                <option v-for="z in catalog.zones" :key="z.id" :value="z.name">{{ z.name }}</option>
              </select>
            </div>
          </SectionCard>

          <SectionCard title="Registrar prospecto" body-class="space-y-3">
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Plan definitivo</label>
              <select v-model="form.pppoe_plan_id" class="input">
                <option value="">— Opcional —</option>
                <option v-for="p in catalog.plans" :key="p.id" :value="String(p.id)">
                  {{ p.nombre }} — S/ {{ Number(p.precio_total).toFixed(2) }}
                </option>
              </select>
            </div>
            <div class="form-grid-2">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Fecha tentativa de instalación</label>
                <input
                  v-model="form.fecha_tentativa_instalacion"
                  type="date"
                  class="input"
                  :min="minFechaTentativa"
                />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Turno tentativo</label>
                <select v-model="form.turno_tentativo_instalacion" class="input">
                  <option v-for="opt in turnoVentasOptions" :key="opt.value || 'none'" :value="opt.value">
                    {{ opt.label }}
                  </option>
                </select>
              </div>
            </div>
            <div class="form-grid-2">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Latitud *</label>
                <input v-model="form.latitud" type="text" class="input font-mono text-xs" readonly />
                <p v-if="fieldErrors.latitud" class="text-[11px] text-red-600 mt-0.5">{{ fieldErrors.latitud }}</p>
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Longitud *</label>
                <input v-model="form.longitud" type="text" class="input font-mono text-xs" readonly />
                <p v-if="fieldErrors.longitud" class="text-[11px] text-red-600 mt-0.5">{{ fieldErrors.longitud }}</p>
              </div>
            </div>
            <div class="flex flex-wrap gap-2">
              <button type="button" class="btn-secondary !text-xs" @click="locateGps">Ubicar GPS</button>
              <button type="button" class="btn-secondary !text-xs" @click="openMap">Ver en mapa</button>
            </div>
            <p v-if="gpsError" class="text-[11px] text-amber-600">{{ gpsError }}</p>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Observación para validación</label>
              <textarea
                v-model="form.nota_validacion"
                rows="2"
                class="input resize-none !text-sm"
                placeholder="Nota opcional para atención al cliente…"
                maxlength="500"
              />
            </div>
          </SectionCard>
        </div>

        <SectionCard title="Evidencias iniciales" body-class="space-y-3" class="wizard-abonado-layout__evidence">
          <p class="text-[11px] text-gray-500 -mt-1">Fachada y recibo de luz o agua son obligatorios.</p>
          <div class="wizard-abonado-evidence-stack">
            <div>
              <InitialEvidenceCard
                v-model="facadePhoto"
                title="Foto de fachada *"
                help-text="Foto del frente del predio."
                input-id="ventas-facade-input"
                :gd-available="gdAvailable"
              />
              <p v-if="fieldErrors.fachada" class="text-[11px] text-red-600 mt-1">{{ fieldErrors.fachada }}</p>
            </div>
            <div>
              <InitialEvidenceCard
                v-model="receiptPhoto"
                title="Recibo agua/luz *"
                help-text="Sube una foto del recibo donde se vea la dirección del predio."
                input-id="ventas-receipt-input"
                :gd-available="gdAvailable"
              />
              <p v-if="fieldErrors.recibo" class="text-[11px] text-red-600 mt-1">{{ fieldErrors.recibo }}</p>
            </div>
          </div>
        </SectionCard>
      </div>

      <p v-if="!hasLeadSelected" class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded px-3 py-2 mt-3">
        Seleccione un contacto primero para registrar el prospecto.
      </p>
      <p v-else-if="leadHasProspect" class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded px-3 py-2 mt-3">
        Este contacto ya tiene un prospecto registrado.
      </p>
      <p v-if="limiteBloqueoMsg" class="text-sm text-red-700 bg-red-50 border border-red-200 rounded px-3 py-2 mt-3">
        {{ limiteBloqueoMsg }}
      </p>

      <div class="flex justify-end mt-4 pt-3 border-t border-gray-100">
        <button
          type="button"
          class="btn-primary !py-2 !px-5 !text-sm"
          :disabled="saving || !canSubmitProspect"
          @click="submit"
        >
          {{ saving ? 'Guardando...' : 'Registrar prospecto' }}
        </button>
      </div>
    </template>

    <VentasLeadQuickCreateModal
      :open="showLeadCreateModal"
      @close="showLeadCreateModal = false"
      @created="onLeadCreated"
    />

    <Teleport to="body">
      <div
        v-if="showLeadDetails && selectedLead"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40"
        @click.self="showLeadDetails = false"
      >
        <div class="bg-white rounded-xl shadow-xl border border-gray-100 w-full max-w-md p-4">
          <h3 class="text-sm font-bold text-gray-900 mb-2">Datos del contacto</h3>
          <dl class="text-xs space-y-1.5">
            <div><dt class="text-gray-500 inline">Nombre: </dt><dd class="inline text-gray-900">{{ selectedLead.nombre }}</dd></div>
            <div><dt class="text-gray-500 inline">Celular: </dt><dd class="inline text-gray-900">{{ selectedLead.celular || '—' }}</dd></div>
            <div><dt class="text-gray-500 inline">DNI: </dt><dd class="inline text-gray-900">{{ selectedLead.dni || '—' }}</dd></div>
            <div><dt class="text-gray-500 inline">Zona: </dt><dd class="inline text-gray-900">{{ selectedLead.zona || '—' }}</dd></div>
            <div><dt class="text-gray-500 inline">Origen: </dt><dd class="inline text-gray-900">{{ leadOrigenLabel(selectedLead.origen) }}</dd></div>
            <div><dt class="text-gray-500 inline">Dirección: </dt><dd class="inline text-gray-900">{{ selectedLead.direccion || '—' }}</dd></div>
            <div v-if="selectedLead.plan_nombre"><dt class="text-gray-500 inline">Plan: </dt><dd class="inline text-gray-900">{{ selectedLead.plan_nombre }}</dd></div>
            <div v-if="selectedLead.comentario"><dt class="text-gray-500 inline">Comentario: </dt><dd class="inline text-gray-900">{{ selectedLead.comentario }}</dd></div>
          </dl>
          <div class="flex justify-end gap-2 mt-4">
            <RouterLink
              :to="`/ventas/leads/${selectedLead.id}/editar`"
              class="btn-secondary !text-xs"
              @click="showLeadDetails = false"
            >
              Editar
            </RouterLink>
            <button type="button" class="btn-secondary !text-xs" @click="showLeadDetails = false">Cerrar</button>
          </div>
        </div>
      </div>
    </Teleport>

    <LocationMapModal
      :open="mapOpen"
      :lat="form.latitud"
      :lng="form.longitud"
      @close="mapOpen = false"
      @confirm="onMapConfirm"
    />
  </div>
</template>

<style scoped>
.ventas-lead-picker__toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  align-items: stretch;
}

.ventas-lead-picker__search {
  position: relative;
  flex: 1;
  min-width: 12rem;
}

.ventas-lead-picker__search-icon {
  position: absolute;
  left: 0.625rem;
  top: 50%;
  transform: translateY(-50%);
  width: 1rem;
  height: 1rem;
  color: #9ca3af;
  pointer-events: none;
}

.ventas-lead-picker__search .input {
  padding-left: 2rem;
  width: 100%;
}

.ventas-lead-picker__results {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
  max-height: 14rem;
  overflow-y: auto;
}

.ventas-lead-picker__result {
  width: 100%;
  text-align: left;
  padding: 0.5rem 0.625rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  background: #fff;
  transition: border-color 0.15s, background 0.15s;
}

.ventas-lead-picker__result:hover {
  border-color: var(--go-primary, #2563eb);
  background: #f8fafc;
}

.ventas-lead-picker__result-name {
  display: block;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #111827;
}

.ventas-lead-picker__result-meta {
  display: block;
  margin-top: 0.125rem;
  font-size: 0.6875rem;
  color: #6b7280;
}

.ventas-lead-chip {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.625rem;
  padding: 0.5rem 0.625rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  background: #fff;
  box-shadow: 0 1px 2px rgb(0 0 0 / 0.04);
}

.ventas-lead-chip__check {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 1.125rem;
  height: 1.125rem;
  border-radius: 0.25rem;
  background: var(--go-primary, #2563eb);
  color: #fff;
  flex-shrink: 0;
}

.ventas-lead-chip__name {
  font-size: 0.8125rem;
  font-weight: 600;
  color: #111827;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  flex: 1;
}

.ventas-lead-chip__badge {
  display: inline-flex;
  align-items: center;
  padding: 0.1rem 0.45rem;
  border-radius: 9999px;
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
  font-size: 0.625rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.02em;
  flex-shrink: 0;
}

.ventas-lead-chip__actions {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-left: auto;
  flex-shrink: 0;
}

.ventas-lead-chip__link {
  font-size: 0.6875rem;
  font-weight: 600;
  color: var(--go-primary, #2563eb);
  background: none;
  border: none;
  padding: 0;
  cursor: pointer;
  text-decoration: none;
}

.ventas-lead-chip__link:hover {
  text-decoration: underline;
}

.ventas-lead-chip__link--muted {
  color: #6b7280;
}
</style>
