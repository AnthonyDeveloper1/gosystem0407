<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import WizardStepper from '@/components/ui/WizardStepper.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import LocationMapModal from '@/components/ui/LocationMapModal.vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import clientsApi from '@/services/clients'
import clientEvidenceApi from '@/services/clientEvidence'
import billingApi from '@/services/billing'
import settingsApi from '@/services/settings'
import ventasApi from '@/services/ventas'
import { useSettingsStore } from '@/store/settings'
import InitialEvidenceCard from '@/components/clientes/InitialEvidenceCard.vue'
import InheritedProspectEvidencePanel from '@/components/clientes/InheritedProspectEvidencePanel.vue'
import AbonadoFoundCard from '@/components/clientes/AbonadoFoundCard.vue'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const route = useRoute()
const router = useRouter()
const settingsStore = useSettingsStore()

const steps = [
  { key: 'abonado', label: 'Abonado', subtitle: 'Datos personales' },
  { key: 'plan', label: 'Plan e instalación', subtitle: 'Plan · Router · Técnico' },
  { key: 'conexion', label: 'Conexión', subtitle: 'PPPoE · IP' },
  { key: 'avisos', label: 'Avisos', subtitle: 'WA · Email' },
]

const currentStep = ref(0)
const saving = ref(false)
const saved = ref(false)
const savedClient = ref(null)
const error = ref('')
const stepError = ref('')
const loadingCatalog = ref(true)
const loadingReniec = ref(false)
const reniecError = ref('')
const gpsError = ref('')
const mapOpen = ref(false)
const loadingIps = ref(false)
const loadingNextIp = ref(false)
const ipSuggestMsg = ref('')
const ipSuggestError = ref('')
const facadePhoto = ref(null)
const receiptPhoto = ref(null)
const evidenceWarning = ref('')
const whatsappNotice = ref('')
const gdAvailable = ref(true)
const abonadoLookup = ref(null)
const registrationMode = ref('new')
const loadingAbonadoLookup = ref(false)
const abonadoSystemMsg = ref('')
const prospectPrefillNotice = ref('')
const prospectPrefillError = ref('')
const convertedClientId = ref(null)
const loadingProspectPrefill = ref(false)
const prospectPrefillData = ref(null)

const isFromProspect = computed(() => prospectPrefillData.value != null)

const pageSubtitle = computed(() => {
  if (isAdditionalService.value) {
    return 'Nuevo servicio para abonado existente — pre-alta interna'
  }
  if (prospectPrefillNotice.value) {
    return 'Complete el registro del prospecto aprobado — pre-alta interna'
  }
  return 'Pre-alta interna — no se crea nada en MikroTik'
})

const personalFieldsLocked = computed(() => registrationMode.value === 'additional_service')
const isAdditionalService = computed(() => registrationMode.value === 'additional_service')

const catalog = reactive({ routers: [], plans: [], pools: [], tecnicos: [] })

const turnoOptions = [
  { value: 'coordinar', label: 'Coordinar con cliente' },
  { value: 'manana', label: 'Mañana' },
  { value: 'tarde', label: 'Tarde' },
  { value: 'todo_el_dia', label: 'Todo el día' },
]

const billingGlobal = ref(null)
const availableIps = ref([])

const form = reactive({
  nombre_razon_social: '',
  tipo_documento: 'dni',
  documento: '',
  email: '',
  telefono_1: '',
  telefono_2: '',
  telefono_3: '',
  direccion: '',
  referencia: '',
  latitud: '',
  longitud: '',
  tecnologia: 'pppoe',
  modo_cobro: 'prepago',
  mikrotik_router_id: '',
  pppoe_plan_id: '',
  usuario_pppoe: '',
  password_pppoe: '',
  ip_pool_id: '',
  ip_pool_address_id: '',
  notas_tecnicas: '',
  aviso_whatsapp: true,
  aviso_email: true,
  fecha_programada_instalacion: '',
  turno_instalacion: 'coordinar',
  tecnico_id: '',
  prioridad_instalacion: 'normal',
  duracion_estimada_instalacion: '',
  referencia_instalacion: '',
  observacion_instalacion: '',
})

const selectedTurnoLabel = computed(() =>
  turnoOptions.find((o) => o.value === form.turno_instalacion)?.label ?? 'Coordinar con cliente',
)

const selectedPlan = computed(() =>
  catalog.plans.find((p) => String(p.id) === String(form.pppoe_plan_id)) ?? null
)

const selectedRouter = computed(() =>
  catalog.routers.find((r) => String(r.id) === String(form.mikrotik_router_id)) ?? null
)

const filteredPlans = computed(() => {
  if (!form.mikrotik_router_id) return catalog.plans
  return catalog.plans.filter((p) => !p.router_id || String(p.router_id) === String(form.mikrotik_router_id))
})

const selectedIp = computed(() =>
  availableIps.value.find((a) => String(a.id) === String(form.ip_pool_address_id)) ?? null
)

const billingGlobalDisplay = computed(() => {
  const defaults = {
    modo_facturacion: 'prepago',
    dia_limite_pago: 5,
    dia_corte: 6,
    dia_generacion_factura: 30,
    moneda: 'PEN',
  }
  const cfg = { ...defaults, ...(billingGlobal.value ?? {}) }
  const modo = cfg.modo_facturacion === 'postpago' ? 'Postpago' : 'Prepago'
  return {
    modalidad: `${modo} mensual según configuración global`,
    diaLimitePago: cfg.dia_limite_pago,
    corteDesde: cfg.dia_corte,
    diaGeneracion: cfg.dia_generacion_factura,
    ciclo: 'Mensual',
    moneda: cfg.moneda === 'PEN' ? 'Soles (PEN)' : cfg.moneda,
  }
})

const copyNotice = ref('')

const selectedPool = computed(() =>
  catalog.pools.find((p) => String(p.id) === String(form.ip_pool_id)) ?? null,
)

const poolEstadoClass = {
  activo: 'tech-badge tech-badge--success',
  inactivo: 'tech-badge tech-badge--muted',
}

const ipAssignmentStatus = computed(() => {
  if (selectedIp.value?.ip) {
    return {
      badge: 'IP seleccionada',
      badgeClass: 'wizard-ip-status__badge--success',
      detail: `IP asignada: ${selectedIp.value.ip}${selectedPool.value ? ` · Pool: ${selectedPool.value.nombre}` : ''}`,
    }
  }
  if (selectedPool.value) {
    return {
      badge: 'Pool seleccionado',
      badgeClass: 'wizard-ip-status__badge--warning',
      detail: `Pool: ${selectedPool.value.nombre}`,
    }
  }
  return {
    badge: 'Pendiente de IP / Pool',
    badgeClass: 'wizard-ip-status__badge--pending',
    detail: 'La asignación automática por SmartOLT se implementará más adelante. Por ahora seleccione manualmente el pool y la IP para este cliente.',
  }
})

function selectPool(pool) {
  if (!pool?.id) return
  form.ip_pool_id = String(pool.id)
}

function selectIp(ip) {
  if (!ip?.id) return
  form.ip_pool_address_id = String(ip.id)
  ipSuggestMsg.value = ''
  ipSuggestError.value = ''
}

function isPoolRowSelected(poolId) {
  return String(form.ip_pool_id) === String(poolId)
}

function isIpRowSelected(ipId) {
  return String(form.ip_pool_address_id) === String(ipId)
}

function poolMetric(pool, key) {
  if (key === 'disponibles') return Number(pool.disponibles ?? pool.disponibles_count ?? 0)
  if (key === 'ocupadas') return Number(pool.ocupadas ?? pool.ocupadas_count ?? 0)
  if (key === 'reservadas') return Number(pool.reservadas ?? pool.reservadas_count ?? 0)
  return 0
}

const connectionSummary = computed(() => ({
  plan: selectedPlan.value?.nombre ?? '—',
  router: selectedRouter.value?.name ?? 'Pendiente / por mapeo PON',
  pool: selectedPool.value?.nombre ?? 'Pendiente',
  ip: selectedIp.value?.ip ?? 'Pendiente',
  estado: selectedIp.value?.ip ? 'IP reservada' : (selectedPool.value ? 'Pool seleccionado' : 'Preparado'),
}))

function randomPassword(len = 10) {
  const chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'
  let p = ''
  for (let i = 0; i < len; i++) p += chars[Math.floor(Math.random() * chars.length)]
  return p
}

function suggestPppoeUser() {
  if (form.documento) {
    form.usuario_pppoe = String(form.documento).replace(/\D/g, '')
  }
}

function suggestPassword() {
  form.password_pppoe = randomPassword()
}

function ensureConnectionCredentials() {
  if (form.documento) suggestPppoeUser()
  if (!form.password_pppoe) suggestPassword()
}

async function copyCredential(value, label) {
  if (!value) return
  try {
    await navigator.clipboard.writeText(String(value))
    copyNotice.value = `${label} copiado.`
    setTimeout(() => { copyNotice.value = '' }, 2000)
  } catch {
    copyNotice.value = `No se pudo copiar ${label.toLowerCase()}.`
  }
}

watch(() => form.documento, () => {
  if (!form.usuario_pppoe && form.documento) suggestPppoeUser()
})

watch(currentStep, (step) => {
  if (step === 2) ensureConnectionCredentials()
})

watch(() => form.tipo_documento, () => {
  resetAbonadoLookup()
})

watch(() => form.documento, (val, oldVal) => {
  if (val !== oldVal && oldVal !== undefined) {
    const len = form.tipo_documento === 'dni' ? 8 : 11
    const digits = String(val || '').replace(/\D/g, '')
    if (digits.length !== len) resetAbonadoLookup()
  }
})

watch(() => form.pppoe_plan_id, (id) => {
  const plan = catalog.plans.find((p) => String(p.id) === String(id))
  if (plan?.tecnologia) form.tecnologia = plan.tecnologia
})

watch(() => form.ip_pool_id, async (poolId) => {
  form.ip_pool_address_id = ''
  availableIps.value = []
  ipSuggestMsg.value = ''
  ipSuggestError.value = ''
  if (!poolId) return
  loadingIps.value = true
  try {
    const { data } = await clientsApi.poolAddressesDisponibles(poolId)
    availableIps.value = data.data ?? []
  } catch {
    availableIps.value = []
  } finally {
    loadingIps.value = false
  }
})

async function pickNextFreeIp() {
  ipSuggestMsg.value = ''
  ipSuggestError.value = ''

  if (!form.ip_pool_id) {
    ipSuggestError.value = 'Seleccione una pool primero.'
    return
  }

  loadingNextIp.value = true
  try {
    const { data } = await clientsApi.siguienteIp(form.ip_pool_id)
    const addr = data?.data
    if (!addr?.id) {
      ipSuggestError.value = data?.message ?? 'No hay IPs disponibles en esta pool.'
      return
    }

    if (!availableIps.value.some((a) => String(a.id) === String(addr.id))) {
      availableIps.value = [...availableIps.value, addr].sort((a, b) =>
        a.ip.localeCompare(b.ip, undefined, { numeric: true }),
      )
    }

    form.ip_pool_address_id = String(addr.id)
    ipSuggestMsg.value = `IP sugerida: ${addr.ip}`
  } catch (e) {
    ipSuggestError.value = e.response?.data?.message ?? 'No hay IPs disponibles en esta pool.'
  } finally {
    loadingNextIp.value = false
  }
}

async function loadCatalog() {
  loadingCatalog.value = true
  try {
    const { data } = await clientsApi.catalog()
    catalog.routers = data.routers ?? []
    catalog.plans = data.plans ?? []
    catalog.pools = data.pools ?? []
    catalog.tecnicos = data.tecnicos ?? []
    if (catalog.routers.length === 1) form.mikrotik_router_id = String(catalog.routers[0].id)
  } catch {
    error.value = 'No se pudo cargar catálogo (routers, planes, pools).'
  } finally {
    loadingCatalog.value = false
  }
}

function syncModoCobroFromGlobal() {
  form.modo_cobro = billingGlobal.value?.modo_facturacion === 'postpago' ? 'postpago' : 'prepago'
}

async function loadBillingGlobal() {
  try {
    const { data } = await billingApi.getConfig()
    billingGlobal.value = data.data?.configuracion ?? null
  } catch {
    billingGlobal.value = null
  } finally {
    syncModoCobroFromGlobal()
  }
}

function applyProspectToForm(p) {
  const nombre = String(p.nombre_completo ?? '').trim()
    || [p.nombres, p.apellidos].filter(Boolean).join(' ').trim()

  form.tipo_documento = 'dni'
  form.documento = String(p.dni ?? '').replace(/\D/g, '').slice(0, 8)
  form.nombre_razon_social = nombre
  form.telefono_1 = String(p.celular ?? '')
  form.direccion = String(p.direccion ?? '')

  const refParts = [p.referencia, p.zona ? `Zona: ${p.zona}` : null].filter(Boolean)
  form.referencia = refParts.join(' · ')
  if (refParts.length) form.referencia_instalacion = refParts.join(' · ')

  form.latitud = p.latitud != null && p.latitud !== '' ? String(p.latitud) : ''
  form.longitud = p.longitud != null && p.longitud !== '' ? String(p.longitud) : ''

  if (p.pppoe_plan_id) {
    form.pppoe_plan_id = String(p.pppoe_plan_id)
    const plan = catalog.plans.find((pl) => String(pl.id) === String(p.pppoe_plan_id))
    if (plan?.router_id) form.mikrotik_router_id = String(plan.router_id)
    if (plan?.tecnologia) form.tecnologia = plan.tecnologia
  }

  if (p.fecha_tentativa_instalacion_iso) {
    form.fecha_programada_instalacion = p.fecha_tentativa_instalacion_iso
  } else if (p.fecha_tentativa_instalacion) {
    const parts = String(p.fecha_tentativa_instalacion).split('/')
    if (parts.length === 3) {
      form.fecha_programada_instalacion = `${parts[2]}-${parts[1]}-${parts[0]}`
    }
  }

  if (p.turno_tentativo_instalacion && ['manana', 'tarde'].includes(p.turno_tentativo_instalacion)) {
    form.turno_instalacion = p.turno_tentativo_instalacion
  }

  return { nombre, evidence: p.evidence ?? [] }
}

function prospectIdFromRoute() {
  return parseInt(String(route.query.prospect_id ?? ''), 10)
}

async function loadProspectPrefill(prospectId) {
  prospectPrefillNotice.value = ''
  prospectPrefillError.value = ''
  convertedClientId.value = null
  loadingProspectPrefill.value = true

  try {
    const { data } = await ventasApi.altaProspect(prospectId)
    const p = data?.data
    if (!p) {
      prospectPrefillError.value = 'No se encontró el prospecto. Puede completar el registro manualmente.'
      return
    }

    const { nombre } = applyProspectToForm(p)
    prospectPrefillData.value = p
    prospectPrefillNotice.value = nombre
      ? `Datos precargados desde prospecto aprobado: ${nombre}. Revise las evidencias heredadas y complete el registro.`
      : 'Datos precargados desde prospecto aprobado. Revise las evidencias heredadas y complete el registro.'

    if (form.documento.length === 8) {
      try {
        await checkDocumentoInterno()
      } catch {
        /* lookup opcional */
      }
    }
  } catch (e) {
    const payload = e.response?.data
    const clientId = payload?.data?.client_id
    if (clientId) {
      convertedClientId.value = clientId
      prospectPrefillError.value = payload?.message ?? 'Este prospecto ya fue convertido en cliente.'
    } else {
      prospectPrefillError.value = payload?.message
        ?? 'No se pudo cargar el prospecto. Puede completar el registro manualmente.'
    }
  } finally {
    loadingProspectPrefill.value = false
  }
}

function applyAbonadoPersonalData(abonado) {
  if (!abonado) return
  form.nombre_razon_social = abonado.nombre_razon_social ?? form.nombre_razon_social
  if (abonado.email) form.email = abonado.email
  if (abonado.telefono_1 && !form.telefono_1) form.telefono_1 = abonado.telefono_1
}

function clearServiceOnlyFields() {
  form.direccion = ''
  form.referencia = ''
  form.latitud = ''
  form.longitud = ''
  form.pppoe_plan_id = ''
  form.mikrotik_router_id = catalog.routers.length === 1 ? String(catalog.routers[0].id) : ''
  form.usuario_pppoe = ''
  form.password_pppoe = ''
  form.ip_pool_id = ''
  form.ip_pool_address_id = ''
  form.notas_tecnicas = ''
  facadePhoto.value = null
  receiptPhoto.value = null
  availableIps.value = []
  ipSuggestMsg.value = ''
  ipSuggestError.value = ''
}

function resetAbonadoLookup() {
  abonadoLookup.value = null
  abonadoSystemMsg.value = ''
  registrationMode.value = 'new'
}

async function checkDocumentoInterno() {
  const tipo = form.tipo_documento
  const doc = String(form.documento || '').replace(/\D/g, '')
  const requiredLen = tipo === 'dni' ? 8 : 11

  if (doc.length !== requiredLen) {
    resetAbonadoLookup()
    return
  }

  if (form.documento !== doc) form.documento = doc

  loadingAbonadoLookup.value = true
  try {
    const { data } = await clientsApi.lookupByDocumento(tipo, doc)
    const result = data.data
    if (result?.found) {
      abonadoLookup.value = result
      applyAbonadoPersonalData(result.abonado)
      abonadoSystemMsg.value = 'Datos encontrados en el sistema.'
    } else {
      resetAbonadoLookup()
    }
  } catch {
    resetAbonadoLookup()
  } finally {
    loadingAbonadoLookup.value = false
  }
}

function startAdditionalService() {
  const limite = abonadoLookup.value?.limite_servicios
  if (limite && !limite.puede_agregar_servicio) {
    stepError.value = limite.motivo ?? 'Este abonado ya alcanzó el máximo de servicios permitidos.'
    goToast.error(stepError.value)
    return
  }
  registrationMode.value = 'additional_service'
  clearServiceOnlyFields()
  stepError.value = ''
  reniecError.value = ''
  abonadoSystemMsg.value = 'Se agregará un nuevo servicio al abonado existente.'
}

function useExistingAbonado() {
  startAdditionalService()
}

function viewAbonadoFicha() {
  const list = abonadoLookup.value?.servicios ?? []
  const target = list.find((s) => s.estado === 'activo' || s.estado === 'instalada') ?? list[0]
  if (target?.id) {
    router.push({ name: 'ClienteActivoDetalle', params: { id: target.id } })
  }
}

async function onDocumentoBlur() {
  await checkDocumentoInterno()
  if (!abonadoLookup.value?.found && form.tipo_documento === 'dni') {
    await lookupDni(false)
  }
}

async function lookupDni(manual = false) {
  reniecError.value = ''
  if (form.tipo_documento !== 'dni') return

  const dni = String(form.documento || '').replace(/\D/g, '').slice(0, 8)
  if (dni !== form.documento) form.documento = dni

  if (dni.length !== 8) {
    if (manual) reniecError.value = 'Ingrese un DNI de 8 dígitos.'
    return
  }

  if (abonadoLookup.value?.found) {
    if (manual) {
      reniecError.value = 'Este DNI ya pertenece a un abonado registrado. Puedes agregar un nuevo servicio a este abonado.'
    }
    return
  }

  // Autocompletado al salir del campo: solo si está activada la consulta en tiempo real
  if (!manual && !settingsStore.reniecEnabled) return

  loadingReniec.value = true
  try {
    const { data } = await settingsApi.lookupDni(dni)
    const nombre = [data.nombres, data.apellidos].filter(Boolean).join(' ').trim()
    if (nombre) {
      form.nombre_razon_social = nombre
    } else {
      reniecError.value = 'DNI no encontrado en RENIEC. Complete manualmente.'
    }
  } catch (e) {
    reniecError.value = e.response?.data?.message ?? 'RENIEC no disponible. Complete manualmente.'
  } finally {
    loadingReniec.value = false
  }
}

function locateGps() {
  gpsError.value = ''
  if (!navigator.geolocation) {
    gpsError.value = 'No se pudo obtener la ubicación. Puede marcarla manualmente en el mapa.'
    return
  }
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      form.latitud = pos.coords.latitude.toFixed(7)
      form.longitud = pos.coords.longitude.toFixed(7)
      gpsError.value = ''
    },
    () => {
      gpsError.value = 'No se pudo obtener la ubicación. Puede marcarla manualmente en el mapa.'
    }
  )
}

function openMap() {
  gpsError.value = ''
  mapOpen.value = true
}

function onMapConfirm({ lat, lng }) {
  form.latitud = lat
  form.longitud = lng
}

function validateStep(step) {
  stepError.value = ''
  if (step === 0) {
    if (!form.nombre_razon_social.trim()) return 'Nombre / Razón social es obligatorio.'
    if (!form.documento.trim()) return 'Número de documento es obligatorio.'
    if (form.tipo_documento === 'dni' && form.documento.length !== 8) return 'DNI debe tener 8 dígitos.'
    if (form.tipo_documento === 'ruc' && form.documento.length !== 11) return 'RUC debe tener 11 dígitos.'
    if (!form.pppoe_plan_id) return 'Selecciona un plan'
    if (!form.telefono_1.trim()) return 'Teléfono 1 es obligatorio.'
    if (!form.direccion.trim()) return 'Dirección es obligatoria.'
  }
  if (step === 1) {
    if (!form.tecnologia) return 'Seleccione tecnología.'
    if (!form.mikrotik_router_id) return 'Seleccione router.'
    if (!form.pppoe_plan_id) return 'Seleccione plan.'
  }
  if (step === 2) {
    if (form.tecnologia === 'pppoe') {
      if (!form.usuario_pppoe.trim()) return 'Usuario PPPoE es obligatorio.'
      if (!form.password_pppoe.trim()) return 'Password PPPoE es obligatorio.'
    }
  }
  return null
}

function nextStep() {
  const err = validateStep(currentStep.value)
  if (err) {
    stepError.value = err
    goToast.error(err)
    return
  }
  if (currentStep.value < steps.length - 1) currentStep.value++
}

function prevStep() {
  stepError.value = ''
  if (currentStep.value > 0) currentStep.value--
}

function goStep(i) {
  if (i <= currentStep.value) currentStep.value = i
}

async function uploadRegistrationEvidence(clientId, file, type, title) {
  const formData = new FormData()
  formData.append('image', file)
  formData.append('type', type)
  formData.append('origin', 'REGISTRO')
  formData.append('title', title)
  await clientEvidenceApi.upload(clientId, formData)
}

async function uploadInitialEvidences(clientId) {
  const warnings = []

  if (facadePhoto.value) {
    if (!gdAvailable.value) {
      warnings.push(
        'No se pudo procesar la imagen porque el servidor no tiene GD/Imagick habilitado. El cliente fue registrado sin la foto de fachada.'
      )
    } else {
      try {
        await uploadRegistrationEvidence(clientId, facadePhoto.value, 'REGISTRO_FACHADA', 'Fachada registrada')
      } catch (e) {
        warnings.push(
          e.response?.data?.message ?? 'Cliente registrado, pero no se pudo guardar la foto de fachada.'
        )
      }
    }
  }

  if (receiptPhoto.value) {
    if (!gdAvailable.value) {
      warnings.push(
        'No se pudo procesar la imagen porque el servidor no tiene GD/Imagick habilitado. El cliente fue registrado sin el recibo agua/luz.'
      )
    } else {
      try {
        await uploadRegistrationEvidence(clientId, receiptPhoto.value, 'RECIBO_AGUA_LUZ', 'Recibo agua/luz')
      } catch (e) {
        warnings.push(
          e.response?.data?.message ?? 'Cliente registrado, pero no se pudo guardar el recibo agua/luz.'
        )
      }
    }
  }

  return warnings
}

async function savePreAlta() {
  const err = validateStep(2)
  if (err) {
    stepError.value = err
    currentStep.value = 2
    goToast.error(err)
    return
  }

  saving.value = true
  error.value = ''
  stepError.value = ''
  evidenceWarning.value = ''
  try {
    const payload = {
      ...form,
      mikrotik_router_id: Number(form.mikrotik_router_id),
      pppoe_plan_id: Number(form.pppoe_plan_id),
      ip_pool_id: form.ip_pool_id ? Number(form.ip_pool_id) : null,
      ip_pool_address_id: form.ip_pool_address_id ? Number(form.ip_pool_address_id) : null,
      latitud: form.latitud ? parseFloat(form.latitud) : null,
      longitud: form.longitud ? parseFloat(form.longitud) : null,
      fecha_programada_instalacion: form.fecha_programada_instalacion || null,
      turno_instalacion: form.turno_instalacion || 'coordinar',
      tecnico_id: form.tecnico_id ? Number(form.tecnico_id) : null,
      prioridad_instalacion: form.prioridad_instalacion || 'normal',
      duracion_estimada_instalacion: form.duracion_estimada_instalacion || null,
      referencia_instalacion: form.referencia_instalacion?.trim() || null,
      observacion_instalacion: form.observacion_instalacion?.trim() || null,
    }
    const prospectId = prospectIdFromRoute()
    if (prospectId > 0) {
      payload.prospect_id = prospectId
    }
    const { data } = await clientsApi.createPreAlta(payload)
    savedClient.value = data.data
    whatsappNotice.value = data.whatsapp_notice ?? ''
    saved.value = true
    goToast.success(data.message ?? 'Cliente registrado correctamente.')

    if (savedClient.value?.id && (facadePhoto.value || receiptPhoto.value)) {
      const warnings = await uploadInitialEvidences(savedClient.value.id)
      if (warnings.length) {
        evidenceWarning.value = warnings.join(' ')
        goToast.warn(evidenceWarning.value)
      }
    }
  } catch (e) {
    goToast.apiError(e, 'Error al guardar pre-alta.')
  } finally {
    saving.value = false
  }
}

function resetForm() {
  saved.value = false
  savedClient.value = null
  currentStep.value = 0
  Object.assign(form, {
    nombre_razon_social: '', tipo_documento: 'dni', documento: '', email: '',
    telefono_1: '', telefono_2: '', telefono_3: '', direccion: '', referencia: '',
    latitud: '', longitud: '', tecnologia: 'pppoe', modo_cobro: 'prepago',
    mikrotik_router_id: catalog.routers.length === 1 ? String(catalog.routers[0].id) : '',
    pppoe_plan_id: '', usuario_pppoe: '', password_pppoe: '',
    ip_pool_id: '', ip_pool_address_id: '', notas_tecnicas: '',
    aviso_whatsapp: true, aviso_email: true,
    fecha_programada_instalacion: '', turno_instalacion: 'coordinar', tecnico_id: '',
    prioridad_instalacion: 'normal', duracion_estimada_instalacion: '',
    referencia_instalacion: '', observacion_instalacion: '',
  })
  availableIps.value = []
  facadePhoto.value = null
  receiptPhoto.value = null
  prospectPrefillData.value = null
  evidenceWarning.value = ''
  whatsappNotice.value = ''
  resetAbonadoLookup()
  syncModoCobroFromGlobal()
}

onMounted(async () => {
  await settingsStore.loadConfig()
  await Promise.all([loadCatalog(), loadBillingGlobal()])
  try {
    const { data } = await clientEvidenceApi.capabilities()
    gdAvailable.value = data.data?.available ?? true
  } catch {
    gdAvailable.value = true
  }

  const prospectId = prospectIdFromRoute()
  if (prospectId > 0) {
    await loadProspectPrefill(prospectId)
  } else if (route.query.prospect_id) {
    prospectPrefillError.value = 'El identificador del prospecto no es válido.'
  } else {
    const qDoc = route.query.documento
    if (qDoc) {
      form.documento = String(qDoc).replace(/\D/g, '').slice(0, form.tipo_documento === 'dni' ? 8 : 11)
      await checkDocumentoInterno()
      if (route.query.modo === 'servicio' && abonadoLookup.value?.found) {
        startAdditionalService()
      }
    }
  }
})

watch(
  () => route.query.prospect_id,
  async (raw, prev) => {
    if (raw === prev || route.name !== 'ClienteRegistrar') return
    const id = parseInt(String(raw ?? ''), 10)
    if (id > 0) {
      await loadProspectPrefill(id)
    } else if (!raw) {
      prospectPrefillNotice.value = ''
      prospectPrefillError.value = ''
      convertedClientId.value = null
    }
  },
)
</script>

<template>
  <div class="page-content clients-module-go" data-module="clients">
    <ModuleHeader
      eyebrow="Clientes"
      title="Registrar cliente"
      :subtitle="pageSubtitle"
    >
      <template #actions>
        <button type="button" class="btn-secondary" @click="router.push('/instalaciones')">
          Volver al listado
        </button>
      </template>
    </ModuleHeader>

    <div v-if="loadingCatalog || loadingProspectPrefill" class="card-compact text-center py-8 text-gray-400 text-sm">
      {{ loadingProspectPrefill ? 'Cargando datos del prospecto...' : 'Cargando catálogo...' }}
    </div>

    <template v-else-if="saved">
      <div class="card-compact text-center py-8 max-w-lg mx-auto">
        <div class="w-12 h-12 bg-green-100 text-green-600 rounded-full flex items-center justify-center mx-auto mb-3">
          <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        </div>
        <h2 class="text-lg font-bold text-gray-900 mb-1">Pre-alta registrada</h2>
        <p class="text-sm text-gray-500 mb-4">
          {{ isAdditionalService
            ? 'Nuevo servicio registrado para el abonado. Queda pendiente de instalación.'
            : 'El cliente queda pendiente para instalación. No se creó nada en MikroTik.' }}
        </p>
        <p v-if="savedClient" class="text-sm text-gray-700 mb-4">
          <strong>{{ savedClient.nombre_razon_social }}</strong> · {{ savedClient.documento }}<br>
          Estado: <span class="badge bg-amber-100 text-amber-700">{{ savedClient.estado }}</span>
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
        <div class="flex gap-2 justify-center">
          <button type="button" class="btn-primary !py-2 !px-4 !text-sm" @click="resetForm">Nuevo registro</button>
          <button type="button" class="btn-secondary" @click="router.push('/instalaciones')">Ver instalaciones</button>
        </div>
      </div>
    </template>

    <template v-else>
      <p
        v-if="prospectPrefillNotice"
        class="wizard-prospect-banner mb-3"
      >
        <span class="wizard-evidence-badge">Evidencias heredadas</span>
        <span>Registro desde prospecto aprobado: <strong>{{ prospectPrefillNotice }}</strong></span>
      </p>
      <div
        v-if="prospectPrefillError"
        class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 mb-3 space-y-2"
      >
        <p>{{ prospectPrefillError }}</p>
        <button
          v-if="convertedClientId"
          type="button"
          class="text-xs font-medium text-primary hover:underline"
          @click="router.push({ name: 'ClienteActivoDetalle', params: { id: String(convertedClientId) } })"
        >
          Ver ficha del cliente
        </button>
      </div>

      <WizardStepper variant="bar" :steps="steps" :current="currentStep" @go="goStep" />

      <div v-if="isAdditionalService" class="clients-wizard-banner">
        Se agregará un nuevo servicio al abonado existente. Los datos personales se mantienen del registro previo.
      </div>

      <!-- Paso 1: Abonado -->
      <div v-show="currentStep === 0" class="wizard-abonado-layout">
        <div class="wizard-abonado-layout__left">
        <SectionCard title="Datos personales" body-class="space-y-2">
          <div class="wizard-compact-personal">
            <div class="wizard-compact-personal__row wizard-compact-personal__row--3">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Nombre / Razón social *</label>
                <input
                  v-model="form.nombre_razon_social"
                  type="text"
                  class="input"
                  placeholder="Juan Pérez García"
                  :readonly="personalFieldsLocked"
                  :class="{ 'bg-gray-50': personalFieldsLocked }"
                />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Tipo documento</label>
                <select v-model="form.tipo_documento" class="input">
                  <option value="dni">DNI</option>
                  <option value="ruc">RUC</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Número documento *</label>
                <div class="flex gap-1">
                  <input
                    v-model="form.documento"
                    type="text"
                    class="input flex-1"
                    :maxlength="form.tipo_documento === 'dni' ? 8 : 11"
                    inputmode="numeric"
                    placeholder="12345678"
                    @blur="onDocumentoBlur"
                  />
                  <IconBtn v-if="form.tipo_documento === 'dni'" title="Consultar RENIEC" variant="primary" :disabled="loadingReniec || form.documento.length !== 8" @click="lookupDni(true)">
                    <svg v-if="loadingReniec" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                    <svg v-else class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                  </IconBtn>
                </div>
                <p v-if="reniecError" class="text-[11px] text-amber-600 mt-0.5">{{ reniecError }}</p>
                <p v-if="loadingAbonadoLookup" class="text-[11px] text-gray-500 mt-0.5">Buscando en el sistema...</p>
                <p v-if="abonadoSystemMsg && !abonadoLookup?.found" class="clients-wizard-hint">{{ abonadoSystemMsg }}</p>
              </div>
            </div>
            <div class="wizard-compact-personal__row wizard-compact-personal__row--2">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Email</label>
                <input
                  v-model="form.email"
                  type="email"
                  class="input"
                  placeholder="correo@ejemplo.com"
                  :readonly="personalFieldsLocked"
                  :class="{ 'bg-gray-50': personalFieldsLocked }"
                />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Plan *</label>
                <select v-model="form.pppoe_plan_id" class="input">
                  <option value="">— Seleccionar plan —</option>
                  <option
                    v-for="p in catalog.plans"
                    :key="p.id"
                    :value="String(p.id)"
                  >
                    {{ p.nombre }} — S/ {{ Number(p.precio_total).toFixed(2) }}
                  </option>
                </select>
              </div>
            </div>
            <AbonadoFoundCard
              v-if="abonadoLookup?.found"
              :lookup="abonadoLookup"
              :loading="loadingAbonadoLookup"
              @add-service="startAdditionalService"
              @use-abonado="useExistingAbonado"
              @view-ficha="viewAbonadoFicha"
            />
          </div>
        </SectionCard>

        <SectionCard title="Contacto y ubicación" body-class="space-y-2">
          <div class="wizard-compact-contact">
            <div class="form-grid-3">
              <div><label class="block text-xs font-medium text-gray-600 mb-1">Teléfono 1 *</label><input v-model="form.telefono_1" type="text" class="input" /></div>
              <div><label class="block text-xs font-medium text-gray-600 mb-1">Teléfono 2</label><input v-model="form.telefono_2" type="text" class="input" /></div>
              <div><label class="block text-xs font-medium text-gray-600 mb-1">Teléfono 3</label><input v-model="form.telefono_3" type="text" class="input" /></div>
            </div>
            <div class="wizard-compact-contact__loc">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Dirección *</label>
                <input v-model="form.direccion" type="text" class="input" placeholder="Av. Principal 123" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Latitud</label>
                <input v-model="form.latitud" type="text" class="input font-mono text-xs" readonly placeholder="GPS" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Longitud</label>
                <input v-model="form.longitud" type="text" class="input font-mono text-xs" readonly placeholder="GPS" />
              </div>
            </div>
            <div class="wizard-compact-contact__actions">
              <button
                type="button"
                class="btn-primary !text-xs"
                @click="openMap"
              >
                Ver en mapa
              </button>
              <button
                type="button"
                :class="isFromProspect ? 'btn-secondary !text-xs wizard-compact-contact__gps-secondary' : 'btn-secondary !text-xs'"
                @click="locateGps"
              >
                Ubicar GPS
              </button>
            </div>
            <p v-if="gpsError" class="text-[11px] text-amber-600">{{ gpsError }}</p>
          </div>
        </SectionCard>
        </div>

        <SectionCard
          :title="isFromProspect ? 'Evidencias heredadas del prospecto' : 'Evidencias iniciales'"
          :subtitle="isFromProspect ? 'Estas evidencias fueron registradas por la vendedora y se heredarán al cliente al guardar.' : ''"
          body-class="space-y-2"
          class="wizard-abonado-layout__evidence"
        >
          <template v-if="isFromProspect" #actions>
            <span class="wizard-evidence-badge">Validado en etapa de venta</span>
          </template>
          <InheritedProspectEvidencePanel
            v-if="isFromProspect && prospectPrefillData"
            :prospect="prospectPrefillData"
            v-model:replace-facade="facadePhoto"
            v-model:replace-receipt="receiptPhoto"
            :gd-available="gdAvailable"
          />
          <template v-else>
            <p class="text-[11px] text-gray-500 -mt-1">
              Fotos opcionales para validar el predio. No bloquean el registro si no las tiene.
            </p>
            <div class="wizard-abonado-evidence-stack wizard-abonado-evidence-stack--compact">
              <InitialEvidenceCard
                v-model="facadePhoto"
                title="Foto de fachada"
                help-text="Opcional. Foto del frente del predio."
                input-id="facade-photo-input"
                :gd-available="gdAvailable"
                compact
              />
              <InitialEvidenceCard
                v-model="receiptPhoto"
                title="Recibo agua/luz"
                help-text="Opcional. Foto del recibo con dirección del predio."
                input-id="receipt-photo-input"
                :gd-available="gdAvailable"
                compact
              />
            </div>
          </template>
        </SectionCard>
      </div>

      <!-- Paso 2: Plan e instalación -->
      <div v-show="currentStep === 1" class="wizard-plan-instalacion">
        <div class="wizard-plan-instalacion__main">
          <SectionCard title="Servicio contratado" body-class="space-y-2">
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Plan *</label>
              <select v-model="form.pppoe_plan_id" class="input">
                <option value="">— Seleccionar plan —</option>
                <option v-for="p in filteredPlans" :key="p.id" :value="String(p.id)">{{ p.nombre }} — S/ {{ Number(p.precio_total).toFixed(2) }}</option>
              </select>
              <p v-if="selectedPlan" class="text-[11px] text-gray-500 mt-0.5">Perfil ref.: <span class="font-mono">{{ selectedPlan.perfil_mikrotik }}</span> (solo referencia, no se crea en RB)</p>
            </div>
            <div class="form-grid-2">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Tecnología *</label>
                <select v-model="form.tecnologia" class="input">
                  <option value="pppoe">PPPoE</option>
                  <option value="simple_queue">SimpleQ</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Router / Concentrador *</label>
                <select v-model="form.mikrotik_router_id" class="input">
                  <option value="">— Seleccionar —</option>
                  <option v-for="r in catalog.routers" :key="r.id" :value="String(r.id)">{{ r.name }} ({{ r.host }})</option>
                </select>
              </div>
            </div>
          </SectionCard>

          <SectionCard title="Facturación global" body-class="space-y-2">
            <p class="text-[11px] text-gray-500 -mt-1">
              Configuración de la empresa. No se modifica por cliente en este registro.
            </p>
            <dl class="wizard-billing-global">
              <div>
                <dt>Modalidad</dt>
                <dd>{{ billingGlobalDisplay.modalidad }}</dd>
              </div>
              <div>
                <dt>Día de generación</dt>
                <dd>{{ billingGlobalDisplay.diaGeneracion }}</dd>
              </div>
              <div>
                <dt>Día límite de pago</dt>
                <dd>{{ billingGlobalDisplay.diaLimitePago }}</dd>
              </div>
              <div>
                <dt>Corte desde</dt>
                <dd>{{ billingGlobalDisplay.corteDesde }}</dd>
              </div>
              <div>
                <dt>Ciclo</dt>
                <dd>{{ billingGlobalDisplay.ciclo }}</dd>
              </div>
              <div>
                <dt>Moneda</dt>
                <dd>{{ billingGlobalDisplay.moneda }}</dd>
              </div>
            </dl>
          </SectionCard>
        </div>

        <SectionCard title="Programación técnica" body-class="space-y-2">
          <p class="text-[11px] text-gray-500 -mt-1">
            Programación operativa de la instalación. No define fechas de cobro ni de corte.
          </p>
          <div class="form-grid-2">
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Fecha programada</label>
              <input v-model="form.fecha_programada_instalacion" type="date" class="input !py-2 !text-sm" />
              <p
                v-if="isFromProspect && prospectPrefillData?.fecha_tentativa_instalacion"
                class="text-[11px] text-sky-800 bg-sky-50 border border-sky-100 rounded-lg px-2.5 py-2 mt-2"
              >
                Fecha indicada por ventas: <strong>{{ prospectPrefillData.fecha_tentativa_instalacion }}</strong>.
                Puede confirmarla o cambiarla antes de guardar.
              </p>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Turno de atención</label>
              <select v-model="form.turno_instalacion" class="input !py-2 !text-sm">
                <option v-for="opt in turnoOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
              </select>
              <p
                v-if="isFromProspect && prospectPrefillData?.turno_tentativo_label"
                class="text-[11px] text-sky-800 bg-sky-50 border border-sky-100 rounded-lg px-2.5 py-2 mt-2"
              >
                Turno indicado por ventas: <strong>{{ prospectPrefillData.turno_tentativo_label }}</strong>.
                Puede confirmarlo o cambiarlo antes de guardar.
              </p>
            </div>
          </div>
          <p class="text-[11px] text-sky-800 bg-sky-50 border border-sky-100 rounded-lg px-2.5 py-2">
            La instalación se registrará sin técnico asignado. La asignación se realizará después desde el módulo de instalaciones o podrá quedar disponible para solicitud técnica.
          </p>
        </SectionCard>
      </div>

      <!-- Paso 3: Conexión PPPoE -->
      <div v-show="currentStep === 2" class="wizard-connection-step">
        <div class="wizard-connection-layout wizard-connection-layout--compact">
          <div class="wizard-connection-block wizard-connection-block--ip">
            <h4 class="wizard-connection-block__title">Asignación IP / Pool</h4>

            <div class="wizard-ip-status">
              <div class="wizard-ip-status__head">
                <p class="wizard-ip-status__label">Asignación actual</p>
                <span class="wizard-ip-status__badge" :class="ipAssignmentStatus.badgeClass">
                  {{ ipAssignmentStatus.badge }}
                </span>
              </div>
              <p class="wizard-ip-status__text">{{ ipAssignmentStatus.detail }}</p>
            </div>

            <div class="wizard-ip-desk">
              <section class="wizard-ip-panel">
                <header class="wizard-ip-panel__head">
                  <h5 class="wizard-ip-panel__title">Pools disponibles</h5>
                  <span class="wizard-ip-panel__count">{{ catalog.pools.length }}</span>
                </header>
                <div class="wizard-ip-panel__body">
                  <div v-if="!catalog.pools.length" class="wizard-ip-panel__empty">
                    No hay pools activos en el catálogo.
                  </div>
                  <table v-else class="tech-table wizard-ip-table">
                    <thead>
                      <tr>
                        <th class="w-7">#</th>
                        <th>Pool</th>
                        <th>Rango</th>
                        <th class="text-right">Disp.</th>
                        <th class="text-right">Ocup.</th>
                        <th class="text-right">Res.</th>
                        <th>Estado</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="(pool, idx) in catalog.pools"
                        :key="pool.id"
                        class="tech-row"
                        :class="{ 'tech-row--selected': isPoolRowSelected(pool.id) }"
                        @click="selectPool(pool)"
                      >
                        <td class="tech-table__num">{{ idx + 1 }}</td>
                        <td class="wizard-ip-table__name">{{ pool.nombre }}</td>
                        <td class="tech-table__mono whitespace-nowrap">{{ pool.rango_inicio }} – {{ pool.rango_fin }}</td>
                        <td class="text-right tech-table__metric tech-table__metric--ok">{{ poolMetric(pool, 'disponibles') }}</td>
                        <td class="text-right tech-table__metric tech-table__metric--hot">{{ poolMetric(pool, 'ocupadas') }}</td>
                        <td class="text-right tech-table__metric tech-table__metric--warn">{{ poolMetric(pool, 'reservadas') }}</td>
                        <td>
                          <span :class="poolEstadoClass[pool.estado] ?? 'tech-badge tech-badge--muted'">{{ pool.estado }}</span>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </section>

              <section class="wizard-ip-panel">
                <header class="wizard-ip-panel__head">
                  <h5 class="wizard-ip-panel__title">IPs disponibles</h5>
                  <span v-if="form.ip_pool_id" class="wizard-ip-panel__count">{{ availableIps.length }}</span>
                </header>
                <div class="wizard-ip-panel__body">
                  <div v-if="!form.ip_pool_id" class="wizard-ip-panel__empty">
                    Seleccione un pool para ver IPs disponibles.
                  </div>
                  <div v-else-if="loadingIps" class="wizard-ip-panel__empty">
                    Cargando IPs disponibles...
                  </div>
                  <div v-else-if="!availableIps.length" class="wizard-ip-panel__empty wizard-ip-panel__empty--warn">
                    No hay IPs disponibles en este pool.
                  </div>
                  <table v-else class="tech-table wizard-ip-table">
                    <thead>
                      <tr>
                        <th class="w-7">#</th>
                        <th>IP</th>
                        <th>Estado</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="(ip, idx) in availableIps"
                        :key="ip.id"
                        class="tech-row"
                        :class="{ 'tech-row--selected': isIpRowSelected(ip.id) }"
                        @click="selectIp(ip)"
                      >
                        <td class="tech-table__num">{{ idx + 1 }}</td>
                        <td class="tech-table__mono wizard-ip-table__ip">{{ ip.ip }}</td>
                        <td><span class="tech-badge tech-badge--cyan">{{ ip.estado || 'disponible' }}</span></td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </section>
            </div>

            <div class="wizard-ip-actions">
              <button
                type="button"
                class="btn-secondary wizard-ip-actions__btn"
                :disabled="!form.ip_pool_id || loadingNextIp"
                @click="pickNextFreeIp"
              >
                {{ loadingNextIp ? 'Buscando...' : 'Buscar siguiente IP disponible' }}
              </button>
            </div>

            <p v-if="ipSuggestMsg" class="wizard-ip-manual__hint wizard-ip-manual__hint--ok">{{ ipSuggestMsg }}</p>
            <p v-if="ipSuggestError" class="wizard-ip-manual__hint wizard-ip-manual__hint--warn">{{ ipSuggestError }}</p>
          </div>

          <div class="wizard-connection-sidebar">
            <div class="wizard-connection-block wizard-connection-block--pppoe">
              <h4 class="wizard-connection-block__title">Credenciales PPPoE</h4>
              <p class="wizard-pppoe-hint">
                Solo se guardan en el sistema. No se envían a MikroTik.
              </p>
              <p v-if="copyNotice" class="wizard-pppoe-notice">{{ copyNotice }}</p>

              <div class="wizard-pppoe-fields">
                <div class="wizard-pppoe-field">
                  <label class="wizard-pppoe-field__label">Usuario PPPoE {{ form.tecnologia === 'pppoe' ? '*' : '' }}</label>
                  <div class="wizard-pppoe-field__row">
                    <input v-model="form.usuario_pppoe" type="text" class="input wizard-pppoe-field__input font-mono" placeholder="74076953" />
                    <button type="button" class="btn-secondary wizard-pppoe-field__btn" @click="copyCredential(form.usuario_pppoe, 'Usuario')">Copiar</button>
                  </div>
                </div>
                <div class="wizard-pppoe-field">
                  <label class="wizard-pppoe-field__label">Password PPPoE {{ form.tecnologia === 'pppoe' ? '*' : '' }}</label>
                  <div class="wizard-pppoe-field__row">
                    <input v-model="form.password_pppoe" type="text" class="input wizard-pppoe-field__input font-mono" />
                    <button type="button" class="btn-secondary wizard-pppoe-field__btn" @click="suggestPassword">Generar</button>
                    <button type="button" class="btn-secondary wizard-pppoe-field__btn" @click="copyCredential(form.password_pppoe, 'Password')">Copiar</button>
                  </div>
                </div>
                <div class="wizard-pppoe-field">
                  <label class="wizard-pppoe-field__label">Servicio</label>
                  <input :value="form.tecnologia === 'pppoe' ? 'PPPoE' : 'SimpleQ'" type="text" readonly class="input wizard-pppoe-field__input bg-gray-100" />
                </div>
              </div>
            </div>

            <div class="wizard-connection-block wizard-connection-block--summary">
              <h4 class="wizard-connection-block__title">Resumen</h4>
              <dl class="wizard-billing-global wizard-billing-global--compact">
                <div><dt>Plan</dt><dd>{{ connectionSummary.plan }}</dd></div>
                <div><dt>Router</dt><dd>{{ connectionSummary.router }}</dd></div>
                <div><dt>Pool</dt><dd>{{ connectionSummary.pool }}</dd></div>
                <div><dt>IP</dt><dd class="font-mono text-xs">{{ connectionSummary.ip }}</dd></div>
                <div><dt>Estado conexión</dt><dd>{{ connectionSummary.estado }}</dd></div>
              </dl>
            </div>
          </div>
        </div>
      </div>

      <!-- Paso 4: Avisos -->
      <div v-show="currentStep === 3" class="page-grid-2">
        <SectionCard title="Notificaciones" body-class="space-y-3">
          <label class="flex items-center justify-between py-1 cursor-pointer">
            <span class="text-sm text-gray-700">WhatsApp</span>
            <input v-model="form.aviso_whatsapp" type="checkbox" class="rounded border-gray-300 text-primary" />
          </label>
          <label class="flex items-center justify-between py-1 cursor-pointer">
            <span class="text-sm text-gray-700">Email</span>
            <input v-model="form.aviso_email" type="checkbox" class="rounded border-gray-300 text-primary" />
          </label>
          <p class="text-[11px] text-gray-400">Solo preferencias guardadas. No se envían mensajes en esta fase.</p>
        </SectionCard>

        <SectionCard title="Resumen · Finalizar registro" body-class="space-y-2">
          <dl class="text-sm space-y-1">
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Cliente</dt><dd class="font-medium text-right">{{ form.nombre_razon_social || '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Documento</dt><dd class="text-right">{{ form.tipo_documento.toUpperCase() }} {{ form.documento || '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Plan</dt><dd class="text-right">{{ selectedPlan?.nombre ?? '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Router</dt><dd class="text-right">{{ selectedRouter?.name ?? '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Precio ref.</dt><dd class="text-right">{{ selectedPlan ? `S/ ${Number(selectedPlan.precio_total).toFixed(2)}` : '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">IP reserva</dt><dd class="text-right font-mono text-xs">{{ selectedIp?.ip ?? '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Fecha instalación</dt><dd class="text-right">{{ form.fecha_programada_instalacion || 'Por programar' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Turno</dt><dd class="text-right">{{ selectedTurnoLabel }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Técnico</dt><dd class="text-right">Sin asignar</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500">Estado</dt><dd><span class="badge bg-amber-100 text-amber-700">pendiente_instalacion</span></dd></div>
          </dl>
        </SectionCard>
      </div>

      <!-- Navegación -->
      <div class="clients-wizard-nav flex items-center justify-between mt-4 pt-3">
        <button v-if="currentStep > 0" type="button" class="btn-secondary" @click="prevStep">Anterior</button>
        <span v-else />

        <div class="flex gap-2">
          <button v-if="currentStep < steps.length - 1" type="button" class="btn-primary !py-2 !px-4 !text-sm" @click="nextStep">Siguiente</button>
          <button v-else type="button" class="btn-primary !py-2 !px-5 !text-sm" :disabled="saving" @click="savePreAlta">
            {{ saving ? 'Guardando...' : 'Guardar pre-alta' }}
          </button>
        </div>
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

