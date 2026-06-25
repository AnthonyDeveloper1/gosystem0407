<script setup>
import { ref, reactive, computed, onMounted, watch, shallowRef } from 'vue'
import { RouterLink } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import LocationMapModal from '@/components/ui/LocationMapModal.vue'
import InitialEvidenceCard from '@/components/clientes/InitialEvidenceCard.vue'
import AbonadoFoundCard from '@/components/clientes/AbonadoFoundCard.vue'
import ventasApi from '@/services/ventas'
import zonesApi from '@/services/zones'
import clientsApi from '@/services/clients'
import clientEvidenceApi from '@/services/clientEvidence'
import settingsApi from '@/services/settings'
import { useSettingsStore } from '@/store/settings'
import { isValidPeruWhatsapp, stripPhoneDigits } from '@/utils/whatsapp'
import { todayLimaDateString } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const settingsStore = useSettingsStore()

const saving = ref(false)
const saved = ref(false)
const savedProspect = ref(null)
const error = ref('')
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
const abonadoSystemMsg = ref('')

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
})

const minFechaTentativa = computed(() => todayLimaDateString())

const turnoVentasOptions = [
  { value: '', label: '— Seleccione —' },
  { value: 'manana', label: 'Mañana' },
  { value: 'tarde', label: 'Tarde' },
]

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
    { value: form.celular, label: 'Celular principal' },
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
  abonadoSystemMsg.value = ''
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
  const doc = String(form.dni || '').replace(/\D/g, '')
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
      abonadoSystemMsg.value = 'Abonado encontrado en el sistema.'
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
  const dni = String(form.dni || '').replace(/\D/g, '').slice(0, 8)
  if (dni !== form.dni) form.dni = dni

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

  const dni = String(form.dni).replace(/\D/g, '')
  if (dni.length !== 8) firstError = firstError ?? 'El DNI debe tener 8 dígitos.'
  if (!puedeRegistrarProspecto.value) {
    firstError = firstError ?? (limiteBloqueoMsg.value || 'No se puede registrar el prospecto por la política comercial de servicios.')
  }
  if (!form.nombres.trim()) firstError = firstError ?? 'Ingrese los nombres.'
  if (!form.apellidos.trim()) firstError = firstError ?? 'Ingrese los apellidos.'
  if (!form.celular.trim()) firstError = firstError ?? 'Ingrese el celular / WhatsApp.'
  firstError = validateOptionalCelular(form.celular_adicional_1, 'celular_adicional_1', 'Celular adicional 1') ?? firstError
  firstError = validateOptionalCelular(form.celular_adicional_2, 'celular_adicional_2', 'Celular adicional 2') ?? firstError
  firstError = validateUniqueCelulares() ?? firstError
  if (!form.direccion.trim()) firstError = firstError ?? 'Ingrese la dirección.'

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
  error.value = ''
  evidenceWarning.value = ''
  try {
    const payload = {
      dni: String(form.dni).replace(/\D/g, '').slice(0, 8),
      nombres: form.nombres.trim(),
      apellidos: form.apellidos.trim(),
      celular: form.celular.trim(),
      celular_adicional_1: form.celular_adicional_1.trim() || null,
      celular_adicional_2: form.celular_adicional_2.trim() || null,
      direccion: form.direccion.trim(),
      referencia: form.referencia.trim() || null,
      zona: form.zona.trim() || null,
      fecha_tentativa_instalacion: form.fecha_tentativa_instalacion || null,
      turno_tentativo_instalacion: form.turno_tentativo_instalacion || null,
      latitud: form.latitud ? parseFloat(form.latitud) : null,
      longitud: form.longitud ? parseFloat(form.longitud) : null,
      pppoe_plan_id: form.pppoe_plan_id ? Number(form.pppoe_plan_id) : null,
    }
    const { data } = await ventasApi.create(payload)
    savedProspect.value = data.data
    whatsappNotice.value = data.whatsapp_notice ?? ''

    const evidenceError = await uploadRequiredEvidences(savedProspect.value.id)
    if (evidenceError) {
      goToast.warn(evidenceError)
      return
    }

    saved.value = true
    goToast.success(data.message ?? 'Prospecto registrado correctamente.')
  } catch (e) {
    goToast.apiError(e, 'No se pudo registrar el prospecto.')
  } finally {
    saving.value = false
  }
}

function resetForm() {
  saved.value = false
  savedProspect.value = null
  Object.assign(form, {
    dni: '', nombres: '', apellidos: '', celular: '',
    celular_adicional_1: '', celular_adicional_2: '',
    direccion: '', referencia: '', zona: '', fecha_tentativa_instalacion: '',
    turno_tentativo_instalacion: '',
    latitud: '', longitud: '', pppoe_plan_id: '',
  })
  facadePhoto.value = null
  receiptPhoto.value = null
  evidenceWarning.value = ''
  whatsappNotice.value = ''
  error.value = ''
  clearFieldErrors()
  resetAbonadoLookup()
  reniecError.value = ''
}

watch(facadePhoto, (file) => {
  if (file) fieldErrors.fachada = ''
})

watch(receiptPhoto, (file) => {
  if (file) fieldErrors.recibo = ''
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
})
</script>

<template>
  <div class="page-content ventas-module ventas-registrar-prospecto" data-module="ventas">
    <ModuleHeader
      eyebrow="Ventas"
      title="Registrar prospecto"
      subtitle="Captura un cliente interesado. Quedará pendiente de validación."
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
      <div class="wizard-abonado-layout">
        <div class="wizard-abonado-layout__left space-y-3">
          <SectionCard title="Datos del prospecto" body-class="space-y-3">
            <div class="form-grid-2">
              <div>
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
                <p v-if="abonadoSystemMsg && !abonadoLookup?.found" class="text-[11px] text-blue-600 mt-0.5">{{ abonadoSystemMsg }}</p>
                <p v-if="reniecError" class="text-[11px] text-amber-600 mt-0.5">{{ reniecError }}</p>
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Celular / WhatsApp *</label>
                <input v-model="form.celular" type="text" class="input" />
              </div>
            </div>
            <div class="form-grid-2">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Celular adicional 1</label>
                <input v-model="form.celular_adicional_1" type="text" class="input" />
                <p v-if="fieldErrors.celular_adicional_1" class="text-[11px] text-red-600 mt-0.5">{{ fieldErrors.celular_adicional_1 }}</p>
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Celular adicional 2</label>
                <input v-model="form.celular_adicional_2" type="text" class="input" />
                <p v-if="fieldErrors.celular_adicional_2" class="text-[11px] text-red-600 mt-0.5">{{ fieldErrors.celular_adicional_2 }}</p>
              </div>
            </div>
            <AbonadoFoundCard
              v-if="abonadoLookup?.found"
              :lookup="abonadoLookup"
              :loading="loadingAbonadoLookup"
              :show-actions="false"
              context="prospect"
            />
            <div class="form-grid-2">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Nombres *</label>
                <input v-model="form.nombres" type="text" class="input" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Apellidos *</label>
                <input v-model="form.apellidos" type="text" class="input" />
              </div>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Plan interesado</label>
              <select v-model="form.pppoe_plan_id" class="input">
                <option value="">— Opcional —</option>
                <option v-for="p in catalog.plans" :key="p.id" :value="String(p.id)">
                  {{ p.nombre }} — S/ {{ Number(p.precio_total).toFixed(2) }}
                </option>
              </select>
            </div>
          </SectionCard>

          <SectionCard title="Contacto y ubicación" body-class="space-y-3">
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Dirección *</label>
              <input v-model="form.direccion" type="text" class="input" />
            </div>
            <div class="form-grid-2">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Referencia</label>
                <input v-model="form.referencia" type="text" class="input" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Zona / sector</label>
                <select v-model="form.zona" class="input">
                  <option value="">— Seleccione —</option>
                  <option v-for="z in catalog.zones" :key="z.id" :value="z.name">{{ z.name }}</option>
                </select>
              </div>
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
            <p class="text-[11px] text-gray-500">
              Fecha y turno referenciales de ventas. Atención al cliente los confirmará o ajustará al generar la instalación.
            </p>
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

      <p v-if="limiteBloqueoMsg" class="text-sm text-red-700 bg-red-50 border border-red-200 rounded px-3 py-2 mt-3">
        {{ limiteBloqueoMsg }}
      </p>

      <div class="flex justify-end mt-4 pt-3 border-t border-gray-100">
        <button
          type="button"
          class="btn-primary !py-2 !px-5 !text-sm"
          :disabled="saving || !puedeRegistrarProspecto"
          @click="submit"
        >
          {{ saving ? 'Guardando...' : 'Registrar prospecto' }}
        </button>
      </div>
    </template>

    <LocationMapModal
      :open="mapOpen"
      :lat="form.latitud"
      :lng="form.longitud"
      @close="mapOpen = false"
      @confirm="onMapConfirm"
    />
  </div>
</template>

