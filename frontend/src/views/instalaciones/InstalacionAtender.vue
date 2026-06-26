<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import WizardStepper from '@/components/ui/WizardStepper.vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import LocationMapModal from '@/components/ui/LocationMapModal.vue'
import installationsApi from '@/services/installations'
import clientsApi from '@/services/clients'
import InstallationSmartoltSection from '@/components/instalaciones/InstallationSmartoltSection.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import { useAuthStore } from '@/store/auth'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const clientId = computed(() => route.params.id)
const tecnicoMode = computed(() => Boolean(route.meta.tecnicoMode))
const listBasePath = computed(() => (tecnicoMode.value ? '/tecnico/instalaciones' : '/instalaciones'))
const canManageSmartolt = computed(() => auth.hasRole(['admin', 'supervisor', 'tecnico']))
const installationEstado = computed(() => data.value?.installation?.estado ?? '')
const isFieldFinalized = computed(() => ['finalizado', 'completado'].includes(installationEstado.value))

const showObserveModal = ref(false)
const observeMotivo = ref('')

const steps = [
  { key: 'planta', label: 'Validación', subtitle: 'Cliente · Dirección' },
  { key: 'pppoe', label: 'Servicio', subtitle: 'Plan · Router · PPPoE' },
  { key: 'equipos', label: 'Evidencias', subtitle: 'Fotos · Equipos' },
  { key: 'cierre', label: 'Finalizar', subtitle: 'Confirmación · Activación' },
]

const currentStep = ref(0)
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const stepError = ref('')
const data = ref(null)
const catalog = reactive({ routers: [] })
const mapOpen = ref(false)
const confirmOpen = ref(false)
const completed = ref(false)

const planta = reactive({
  mufa: '',
  caja_nap: '',
  puerto: '',
  etiqueta_cliente: '',
})

const pppoe = reactive({
  tipo_cliente: 'PPPoE',
  ip_fija: '',
  router_id: '',
  usuario_pppoe: '',
  password_pppoe: '',
  perfil_pppoe: '',
  servicio_pppoe: 'pppoe',
})

const equipos = reactive({
  equipo_principal: '',
  categoria: '',
  propiedad: '',
  modelo_onu: '',
  potencia_rx: '',
  modelo_router: '',
  ip_router: '',
  usuario_router: '',
  password_router: '',
  ssid_wifi: '',
  clave_wifi: '',
  canal_wifi: '',
  observaciones: '',
  materiales: [],
})

const cierre = reactive({
  fecha_instalacion: '',
  hora_instalacion: '',
  comentario_final: '',
  latitud: '',
  longitud: '',
  codigo_informado: '',
})

const materialesRows = ref([])

function randomPassword(len = 10) {
  const chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'
  let p = ''
  for (let i = 0; i < len; i++) p += chars[Math.floor(Math.random() * chars.length)]
  return p
}

function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

function formatTecnologia(v) {
  if (!v) return '—'
  return v === 'pppoe' ? 'PPPoE' : 'SimpleQ'
}

function onSmartoltUpdated(payload) {
  if (!data.value?.installation || !payload) return
  if (payload.installation?.smartolt) {
    data.value.installation.smartolt = payload.installation.smartolt
  } else if (payload.smartolt) {
    data.value.installation.smartolt = payload.smartolt
  }
  if (payload.installation?.network_assignment) {
    data.value.installation.network_assignment = payload.installation.network_assignment
  } else if (payload.network_assignment) {
    data.value.installation.network_assignment = payload.network_assignment
  }
}

function applyData(d) {
  data.value = d
  const w = d.wizard ?? {}

  Object.assign(planta, {
    mufa: w.planta_externa?.mufa ?? '',
    caja_nap: w.planta_externa?.caja_nap ?? '',
    puerto: w.planta_externa?.puerto ?? '',
    etiqueta_cliente: w.planta_externa?.etiqueta_cliente ?? '',
  })

  Object.assign(pppoe, {
    tipo_cliente: w.red_pppoe?.tipo_cliente ?? (d.tecnologia === 'pppoe' ? 'PPPoE' : 'SimpleQ'),
    ip_fija: w.red_pppoe?.ip_fija ?? d.ip_address ?? d.ip_pool_address?.ip ?? '',
    router_id: String(w.red_pppoe?.router_id ?? d.router?.id ?? ''),
    usuario_pppoe: w.red_pppoe?.usuario_pppoe ?? d.usuario_pppoe ?? '',
    password_pppoe: w.red_pppoe?.password_pppoe ?? d.password_pppoe ?? '',
    perfil_pppoe: w.red_pppoe?.perfil_pppoe ?? d.perfil_pppoe ?? d.plan?.perfil_mikrotik ?? '',
    servicio_pppoe: w.red_pppoe?.servicio_pppoe ?? 'pppoe',
  })

  Object.assign(equipos, {
    equipo_principal: w.equipos?.equipo_principal ?? '',
    categoria: w.equipos?.categoria ?? '',
    propiedad: w.equipos?.propiedad ?? '',
    modelo_onu: w.equipos?.modelo_onu ?? '',
    potencia_rx: w.equipos?.potencia_rx ?? '',
    modelo_router: w.equipos?.modelo_router ?? '',
    ip_router: w.equipos?.ip_router ?? '',
    usuario_router: w.equipos?.usuario_router ?? '',
    password_router: w.equipos?.password_router ?? '',
    ssid_wifi: w.equipos?.ssid_wifi ?? '',
    clave_wifi: w.equipos?.clave_wifi ?? '',
    canal_wifi: w.equipos?.canal_wifi ?? '',
    observaciones: w.equipos?.observaciones ?? '',
  })
  materialesRows.value = w.equipos?.materiales ?? []

  const inst = d.installation
  Object.assign(cierre, {
    fecha_instalacion: inst?.fecha ?? new Date().toISOString().slice(0, 10),
    hora_instalacion: inst?.hora_inicio ?? new Date().toTimeString().slice(0, 5),
    comentario_final: inst?.comentario_final ?? '',
    latitud: inst?.latitud_instalacion ?? d.latitud ?? '',
    longitud: inst?.longitud_instalacion ?? d.longitud ?? '',
    codigo_informado: inst?.codigo_informado ?? '',
  })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [{ data: res }, { data: cat }] = await Promise.all([
      installationsApi.show(clientId.value),
      clientsApi.catalog(),
    ])
    applyData(res.data)
    catalog.routers = cat.routers ?? cat.data?.routers ?? []
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar la instalación.'
  } finally {
    loading.value = false
  }
}

function useDniUser() {
  if (data.value?.documento) {
    pppoe.usuario_pppoe = `${data.value.documento}@pppoe`
  }
}

function generateCredentials() {
  if (!pppoe.usuario_pppoe && data.value?.documento) useDniUser()
  pppoe.password_pppoe = randomPassword()
}

function validateStep(step) {
  stepError.value = ''
  if (tecnicoMode.value && step === 1) {
    return ''
  }
  if (step === 1 && data.value?.tecnologia === 'pppoe') {
    if (!pppoe.usuario_pppoe.trim()) return 'Usuario PPPoE es obligatorio.'
    if (!pppoe.password_pppoe.trim()) return 'Password PPPoE es obligatorio.'
    if (!pppoe.perfil_pppoe.trim()) return 'Perfil PPPoE es obligatorio.'
    if (!pppoe.router_id) return 'Router es obligatorio.'
    if (!pppoe.ip_fija.trim()) return 'IP asignada es obligatoria para IP fija.'
  }
  if (step === 3) {
    if (!cierre.comentario_final.trim()) return 'El comentario final del técnico es obligatorio.'
  }
  return ''
}

async function saveCurrentStep() {
  saving.value = true
  stepError.value = ''
  try {
    let res
    if (currentStep.value === 0) {
      res = await installationsApi.paso1(clientId.value, { ...planta })
    } else if (currentStep.value === 1) {
      res = await installationsApi.paso2(clientId.value, {
        ...pppoe,
        router_id: pppoe.router_id ? Number(pppoe.router_id) : null,
      })
    } else if (currentStep.value === 2) {
      res = await installationsApi.paso3(clientId.value, {
        ...equipos,
        materiales: materialesRows.value,
      })
    } else {
      res = await installationsApi.paso4(clientId.value, { ...cierre })
    }
    applyData(res.data.data)
    return true
  } catch (e) {
    goToast.apiError(e, 'No se pudo guardar el paso.')
    return false
  } finally {
    saving.value = false
  }
}

async function nextStep() {
  const err = validateStep(currentStep.value)
  if (err) {
    goToast.error(err)
    return
  }
  const ok = await saveCurrentStep()
  if (ok && currentStep.value < steps.length - 1) {
    currentStep.value += 1
  }
}

async function prevStep() {
  stepError.value = ''
  if (currentStep.value > 0) currentStep.value -= 1
}

async function goStep(i) {
  if (i === currentStep.value) return
  if (i < currentStep.value) {
    currentStep.value = i
    return
  }
  const err = validateStep(currentStep.value)
  if (err) {
    goToast.error(err)
    return
  }
  const ok = await saveCurrentStep()
  if (ok) currentStep.value = i
}

function onMapConfirm({ lat, lng }) {
  cierre.latitud = lat
  cierre.longitud = lng
  mapOpen.value = false
}

function requestCompletar() {
  const err = validateStep(3)
  if (err) {
    stepError.value = err
    goToast.error(err)
    return
  }
  if (tecnicoMode.value) {
    confirmOpen.value = true
    return
  }
  confirmOpen.value = true
}

async function confirmCompletar() {
  confirmOpen.value = false
  saving.value = true
  stepError.value = ''
  error.value = ''
  try {
    await installationsApi.paso4(clientId.value, { ...cierre })
    if (tecnicoMode.value) {
      const { data: res } = await installationsApi.finalizarCampo(clientId.value, {
        comentario_final: cierre.comentario_final,
      })
      applyData(res.data)
      completed.value = true
      goToast.success(res.message ?? 'Instalación finalizada correctamente.')
      return
    }
    const { data: res } = await installationsApi.completar(clientId.value)
    applyData(res.data)
    completed.value = true
    goToast.success(res.message ?? 'Instalación completada y servicio creado en MikroTik.')
  } catch (e) {
    goToast.apiError(e, tecnicoMode.value
      ? 'Error al finalizar la instalación.'
      : 'Error al completar la instalación.')
    await load()
  } finally {
    saving.value = false
  }
}

async function markEnCamino() {
  saving.value = true
  error.value = ''
  try {
    const { data: res } = await installationsApi.enCamino(clientId.value)
    applyData(res.data)
  } catch (e) {
    goToast.apiError(e, 'No se pudo marcar en camino.')
  } finally {
    saving.value = false
  }
}

async function confirmObserve() {
  if (!observeMotivo.value.trim()) {
    goToast.error('Ingrese el motivo de observación.')
    return
  }
  saving.value = true
  error.value = ''
  try {
    const { data: res } = await installationsApi.observar(clientId.value, observeMotivo.value.trim())
    applyData(res.data)
    showObserveModal.value = false
    observeMotivo.value = ''
  } catch (e) {
    goToast.apiError(e, 'No se pudo marcar como observada.')
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content" data-module="app">
    <nav class="text-[11px] text-gray-400 mb-2">
      <button type="button" class="hover:text-primary" @click="router.push(tecnicoMode ? '/tecnico/inicio' : '/dashboard')">
        {{ tecnicoMode ? 'Portal técnico' : 'Inicio' }}
      </button>
      <span class="mx-1">/</span>
      <button type="button" class="hover:text-primary" @click="router.push(listBasePath)">
        {{ tecnicoMode ? 'Mis instalaciones' : 'Instalaciones' }}
      </button>
      <span class="mx-1">/</span>
      <span class="text-gray-600 inline-flex items-center gap-1.5">
        Atender
        <InstallationCodeBadge v-if="data?.codigo" :codigo="data.codigo" :ot-code="data.ot_code ?? data.installation?.ot_code" />
        <template v-else>#{{ clientId }}</template>
      </span>
    </nav>

    <ModuleHeader
      v-if="data"
      :eyebrow="tecnicoMode ? 'Portal técnico' : 'Instalaciones'"
      :title="tecnicoMode ? `Atender instalación ${data.codigo}` : `Completar instalación ${data.codigo}`"
      :subtitle="tecnicoMode
        ? 'Módulo central de instalaciones · finalización activa al cliente.'
        : 'Wizard técnico · MikroTik se crea solo al finalizar.'"
    >
      <template #actions>
        <button
          v-if="tecnicoMode && installationEstado === 'pendiente'"
          type="button"
          class="btn-secondary !text-xs"
          :disabled="saving"
          @click="markEnCamino"
        >
          En camino
        </button>
        <button
          v-if="tecnicoMode && !isFieldFinalized"
          type="button"
          class="btn-secondary !text-xs"
          :disabled="saving"
          @click="showObserveModal = true"
        >
          Observar
        </button>
        <button type="button" class="btn-secondary !text-xs" @click="router.push(listBasePath)">Volver al listado</button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error">{{ error }}</div>
    <div v-if="loading" class="text-center py-12 text-gray-400 text-sm">Cargando instalación...</div>

    <template v-else-if="data">
      <!-- Chips resumen -->
      <div class="flex flex-wrap gap-2 mb-4">
        <span class="chip">{{ data.nombre_razon_social }}</span>
        <span class="chip">DNI {{ data.documento }}</span>
        <span class="chip">{{ formatTecnologia(data.tecnologia) }}</span>
        <span class="chip">{{ data.plan?.nombre ?? 'Sin plan' }}</span>
        <span class="chip">{{ formatMoney(data.precio_referencia) }}</span>
        <span v-if="data.installation?.error_mikrotik" class="chip chip--error">Error MikroTik</span>
      </div>

      <div v-if="data.installation?.error_mikrotik" class="alert-error mb-4 text-sm">
        {{ data.installation.error_mikrotik }}
      </div>

      <div v-if="completed" class="card-compact mb-4 border border-green-200 bg-green-50/50">
        <p class="text-sm font-semibold text-green-800 mb-2">
          {{ tecnicoMode ? 'Instalación finalizada correctamente.' : 'Cliente activado correctamente.' }}
        </p>
        <p class="text-xs text-gray-600 mb-2">
          {{ tecnicoMode
            ? 'Cliente activo en el flujo central. El prospecto queda finalizado para ventas.'
            : 'Servicio creado en MikroTik.' }}
        </p>
        <div v-if="!tecnicoMode && data?.facturacion_proporcional" class="text-xs space-y-1 border-t border-green-200/60 pt-2 mt-2">
          <p><span class="text-gray-500">Ciclo asignado:</span> {{ data.facturacion_proporcional.ciclo_label }}</p>
          <p><span class="text-gray-500">Primera factura proporcional:</span></p>
          <p class="pl-2">Periodo: {{ data.facturacion_proporcional.periodo_label }}</p>
          <p class="pl-2">Monto: {{ formatMoney(data.facturacion_proporcional.total) }}</p>
          <p class="pl-2">Estado: Pendiente</p>
        </div>
        <button type="button" class="underline text-xs text-primary mt-2" @click="router.push(listBasePath)">Volver al listado</button>
      </div>

      <section class="section-card">
        <header class="section-card-header">
          <div class="section-card-header__main">
            <SectionHeaderIcon title="Atender instalación" />
            <h3 class="section-card-title">Atender instalación</h3>
          </div>
        </header>
        <div class="section-card-body space-y-4">
        <WizardStepper variant="bar" :steps="steps" :current="currentStep" @go="goStep" />

        <SectionCard
          v-if="canManageSmartolt && data.installation?.id"
          title="SmartOLT / ONU"
          body-class="space-y-3"
        >
          <p class="text-[11px] text-gray-400">
            Vincule una ONU pendiente de SmartOLT con esta instalación y autorícela sin finalizar el wizard.
          </p>
          <InstallationSmartoltSection
            :installation-id="data.installation.id"
            :smartolt="data.installation.smartolt"
            :network-assignment="data.installation.network_assignment"
            :client-name="data.nombre_razon_social"
            :client-address="data.direccion"
            @updated="onSmartoltUpdated"
          />
        </SectionCard>

        <SectionCard v-show="currentStep === 0" title="Planta externa" body-class="space-y-3">
          <p class="text-[11px] text-gray-400">Pendiente de integrar con Mapa FTTH / Planta externa.</p>
          <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
              <label class="field__label">Mufa</label>
              <select v-model="planta.mufa" class="input !py-2 !text-sm">
                <option value="">— Seleccionar —</option>
                <option value="mufa-1">Mufa placeholder 1</option>
                <option value="mufa-2">Mufa placeholder 2</option>
              </select>
            </div>
            <div>
              <label class="field__label">Caja NAP</label>
              <select v-model="planta.caja_nap" class="input !py-2 !text-sm">
                <option value="">— Seleccionar —</option>
                <option value="nap-1">NAP placeholder 1</option>
                <option value="nap-2">NAP placeholder 2</option>
              </select>
            </div>
            <div>
              <label class="field__label">Puerto</label>
              <select v-model="planta.puerto" class="input !py-2 !text-sm">
                <option value="">— Seleccionar —</option>
                <option v-for="n in 8" :key="n" :value="String(n)">Puerto {{ n }}</option>
              </select>
            </div>
            <div>
              <label class="field__label">Etiqueta cliente</label>
              <input v-model="planta.etiqueta_cliente" type="text" class="input !py-2 !text-sm" placeholder="Etiqueta en NAP" />
            </div>
          </div>
        </SectionCard>

        <SectionCard v-show="currentStep === 1" title="Red PPPoE" body-class="space-y-3">
          <p class="text-[11px] text-gray-400">
            {{ tecnicoMode
              ? 'Datos técnicos del servicio (solo lectura en portal técnico).'
              : 'Revise los datos técnicos. MikroTik se creará al completar la instalación.' }}
          </p>
          <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
            <div>
              <label class="field__label">Tipo de cliente</label>
              <select v-model="pppoe.tipo_cliente" class="input !py-2 !text-sm">
                <option value="PPPoE">PPPoE</option>
                <option value="SimpleQ">SimpleQ</option>
              </select>
            </div>
            <div>
              <label class="field__label">IP asignada fija/principal *</label>
              <input v-model="pppoe.ip_fija" type="text" class="input !py-2 !text-sm font-mono" placeholder="192.168.x.x" />
            </div>
            <div>
              <label class="field__label">Router lógico ERP *</label>
              <select v-model="pppoe.router_id" class="input !py-2 !text-sm">
                <option value="">— Seleccionar —</option>
                <option v-for="r in catalog.routers" :key="r.id" :value="String(r.id)">{{ r.name }}</option>
              </select>
            </div>
            <div class="col-span-2 lg:col-span-1">
              <label class="field__label">Usuario PPPoE *</label>
              <div class="flex gap-1">
                <input v-model="pppoe.usuario_pppoe" type="text" class="input !py-2 !text-sm flex-1 font-mono" />
                <button type="button" class="btn-secondary !text-[10px] !px-2 whitespace-nowrap" @click="useDniUser">Usar DNI</button>
              </div>
            </div>
            <div class="col-span-2 lg:col-span-1">
              <label class="field__label">Password PPPoE *</label>
              <div class="flex gap-1">
                <input v-model="pppoe.password_pppoe" type="text" class="input !py-2 !text-sm flex-1 font-mono" />
                <button type="button" class="btn-secondary !text-[10px] !px-2 whitespace-nowrap" @click="generateCredentials">Generar</button>
              </div>
            </div>
            <div>
              <label class="field__label">Perfil PPPoE *</label>
              <input v-model="pppoe.perfil_pppoe" type="text" class="input !py-2 !text-sm font-mono" />
            </div>
            <div>
              <label class="field__label">Servicio PPPoE MikroTik</label>
              <input v-model="pppoe.servicio_pppoe" type="text" class="input !py-2 !text-sm font-mono" readonly />
            </div>
          </div>
        </SectionCard>

        <SectionCard v-show="currentStep === 2" title="Asignación de equipos" body-class="space-y-3">
          <p class="text-[11px] text-gray-400">Pendiente de integrar con Almacén / Inventario.</p>
          <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
              <label class="field__label">Equipo principal</label>
              <select v-model="equipos.equipo_principal" class="input !py-2 !text-sm">
                <option value="">— Placeholder —</option>
                <option value="onu">ONU/ONT</option>
                <option value="router">Router</option>
              </select>
            </div>
            <div>
              <label class="field__label">Categoría</label>
              <input v-model="equipos.categoria" type="text" class="input !py-2 !text-sm" placeholder="FTTH" />
            </div>
            <div>
              <label class="field__label">Propiedad del equipo</label>
              <select v-model="equipos.propiedad" class="input !py-2 !text-sm">
                <option value="">—</option>
                <option value="propio">Propio cliente</option>
                <option value="prestamo">Préstamo ISP</option>
              </select>
            </div>
            <div>
              <label class="field__label">Modelo ONU / ONT</label>
              <input v-model="equipos.modelo_onu" type="text" class="input !py-2 !text-sm" />
            </div>
            <div>
              <label class="field__label">Potencia RX (dBm)</label>
              <input v-model="equipos.potencia_rx" type="text" class="input !py-2 !text-sm" placeholder="-20" />
            </div>
            <div>
              <label class="field__label">Modelo router</label>
              <input v-model="equipos.modelo_router" type="text" class="input !py-2 !text-sm" />
            </div>
            <div>
              <label class="field__label">IP del router</label>
              <input v-model="equipos.ip_router" type="text" class="input !py-2 !text-sm font-mono" />
            </div>
            <div>
              <label class="field__label">Usuario acceso router</label>
              <input v-model="equipos.usuario_router" type="text" class="input !py-2 !text-sm" />
            </div>
            <div>
              <label class="field__label">Contraseña acceso router</label>
              <input v-model="equipos.password_router" type="text" class="input !py-2 !text-sm" />
            </div>
            <div>
              <label class="field__label">SSID WiFi</label>
              <input v-model="equipos.ssid_wifi" type="text" class="input !py-2 !text-sm" />
            </div>
            <div>
              <label class="field__label">Clave WiFi</label>
              <input v-model="equipos.clave_wifi" type="text" class="input !py-2 !text-sm" />
            </div>
            <div>
              <label class="field__label">Canal WiFi</label>
              <input v-model="equipos.canal_wifi" type="text" class="input !py-2 !text-sm" />
            </div>
            <div class="col-span-2 lg:col-span-4">
              <label class="field__label">Observaciones router / ONU</label>
              <textarea v-model="equipos.observaciones" rows="2" class="input !py-2 !text-sm resize-none" />
            </div>
          </div>

          <div class="mt-2">
            <p class="text-xs font-medium text-gray-700 mb-2">Materiales usados</p>
            <div class="overflow-x-auto border border-gray-100 rounded-xl">
              <table class="compact-table">
                <thead>
                  <tr>
                    <th>Producto</th>
                    <th>Categoría</th>
                    <th>Stock</th>
                    <th>Cantidad</th>
                    <th>Unidad</th>
                    <th>Acción</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!materialesRows.length">
                    <td colspan="6" class="text-center text-gray-400 text-xs py-4">Sin materiales — integración con almacén pendiente</td>
                  </tr>
                  <tr v-for="(m, i) in materialesRows" :key="i">
                    <td>{{ m.producto ?? '—' }}</td>
                    <td>{{ m.categoria ?? '—' }}</td>
                    <td>{{ m.stock ?? '—' }}</td>
                    <td>{{ m.cantidad ?? '—' }}</td>
                    <td>{{ m.unidad ?? '—' }}</td>
                    <td><span class="text-gray-400 text-xs">—</span></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </SectionCard>

        <SectionCard v-show="currentStep === 3" title="Cierre técnico" body-class="space-y-3">
          <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
              <label class="field__label">Fecha instalación</label>
              <input v-model="cierre.fecha_instalacion" type="date" class="input !py-2 !text-sm" />
            </div>
            <div>
              <label class="field__label">Hora instalación</label>
              <input v-model="cierre.hora_instalacion" type="time" class="input !py-2 !text-sm" />
            </div>
            <div>
              <label class="field__label">Latitud</label>
              <input v-model="cierre.latitud" type="text" class="input !py-2 !text-sm font-mono" />
            </div>
            <div>
              <label class="field__label">Longitud</label>
              <input v-model="cierre.longitud" type="text" class="input !py-2 !text-sm font-mono" />
            </div>
            <div class="col-span-2 lg:col-span-4 flex items-end gap-2">
              <button type="button" class="btn-secondary !text-xs" @click="mapOpen = true">Marcar en mapa</button>
              <span v-if="cierre.latitud && cierre.longitud" class="text-[11px] text-gray-500 font-mono">{{ cierre.latitud }}, {{ cierre.longitud }}</span>
            </div>
            <div class="col-span-2 lg:col-span-4">
              <label class="field__label">Comentario final del técnico *</label>
              <textarea
                v-model="cierre.comentario_final"
                rows="3"
                class="input !py-2 !text-sm resize-none"
                placeholder="Ej: Instalación OK, potencia -20 dBm, cliente navega."
              />
            </div>
            <div>
              <label class="field__label">Código informado por cliente</label>
              <input v-model="cierre.codigo_informado" type="text" class="input !py-2 !text-sm" placeholder="Opcional" />
            </div>
            <div>
              <label class="field__label">Evidencia foto 1</label>
              <input type="file" accept="image/*" class="input !py-1.5 !text-xs" disabled title="Próximamente" />
              <p class="text-[10px] text-gray-400 mt-0.5">Opcional · próximamente</p>
            </div>
            <div>
              <label class="field__label">Evidencia foto 2</label>
              <input type="file" accept="image/*" class="input !py-1.5 !text-xs" disabled title="Próximamente" />
              <p class="text-[10px] text-gray-400 mt-0.5">Opcional · próximamente</p>
            </div>
          </div>
        </SectionCard>

        <div class="flex flex-wrap items-center justify-between gap-2 mt-2 pt-4 border-t border-gray-100">
          <button type="button" class="btn-secondary !text-xs" :disabled="currentStep === 0 || saving" @click="prevStep">Anterior</button>
          <div class="flex gap-2">
            <button
              v-if="currentStep < steps.length - 1"
              type="button"
              class="btn-primary !text-xs"
              :disabled="saving"
              @click="nextStep"
            >
              {{ saving ? 'Guardando...' : 'Siguiente' }}
            </button>
            <button
              v-else
              type="button"
              class="btn-primary !text-xs"
              :disabled="saving || completed || (tecnicoMode && isFieldFinalized)"
              @click="requestCompletar"
            >
              {{ saving ? 'Procesando...' : (tecnicoMode ? 'Finalizar instalación' : 'Completar instalación') }}
            </button>
          </div>
        </div>
        </div>
      </section>
    </template>

    <LocationMapModal
      :open="mapOpen"
      :lat="cierre.latitud"
      :lng="cierre.longitud"
      @close="mapOpen = false"
      @confirm="onMapConfirm"
    />

    <Teleport to="body">
      <div v-if="confirmOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="confirmOpen = false">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 w-full max-w-md p-5">
          <h3 class="text-sm font-bold text-gray-900 mb-2">
            {{ tecnicoMode ? 'Confirmar finalización' : 'Confirmar instalación' }}
          </h3>
          <p class="text-sm text-gray-600 mb-4">
            {{ tecnicoMode
              ? '¿Deseas finalizar la instalación? El cliente quedará activo en el sistema.'
              : '¿Deseas completar la instalación y crear el servicio en MikroTik?' }}
          </p>
          <div class="flex justify-end gap-2">
            <button type="button" class="btn-secondary !text-xs" @click="confirmOpen = false">Cancelar</button>
            <button type="button" class="btn-primary !text-xs" :disabled="saving" @click="confirmCompletar">
              {{ tecnicoMode ? 'Finalizar' : 'Confirmar' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <Teleport to="body">
      <div v-if="showObserveModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="showObserveModal = false" />
        <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md p-5">
          <h3 class="text-base font-semibold text-gray-900 mb-1">Observar instalación</h3>
          <p class="text-xs text-gray-500 mb-3 flex flex-wrap items-center gap-1">
            {{ data?.nombre_razon_social }} ·
            <InstallationCodeBadge :codigo="data?.codigo" :ot-code="data?.ot_code ?? data?.installation?.ot_code" />
          </p>
          <label class="block text-xs font-medium text-gray-600 mb-1">Motivo de observación técnica *</label>
          <textarea
            v-model="observeMotivo"
            class="input min-h-[100px] text-sm w-full"
            placeholder="Describa el problema o impedimento..."
          />
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="btn-secondary !text-sm" @click="showObserveModal = false">Cancelar</button>
            <button type="button" class="btn-primary !text-sm" :disabled="saving" @click="confirmObserve">Guardar</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.field__label {
  @apply block text-xs font-medium text-gray-600 mb-1;
}
.chip {
  @apply inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-medium bg-gray-100 text-gray-700 border border-gray-200;
}
.chip--error {
  @apply bg-red-50 text-red-700 border-red-100;
}
</style>
