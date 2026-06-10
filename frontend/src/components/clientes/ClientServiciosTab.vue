<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import SectionCard from '@/components/ui/SectionCard.vue'
import clientsApi from '@/services/clients'
import activeClientsApi from '@/services/activeClients'
import {
  conexionBadge,
  serviceBadge,
  formatDate,
  formatMoney,
  displayVal,
} from '@/utils/clientDisplay'

const props = defineProps({
  clientId: { type: [String, Number], required: true },
  client: { type: Object, required: true },
})

const emit = defineEmits(['updated'])
const router = useRouter()

const catalog = reactive({ routers: [], plans: [], pools: [] })
const siblingServicios = ref([])
const loadingCatalog = ref(true)
const saving = ref(false)
const loadingIps = ref(false)
const successMsg = ref('')
const warnMsg = ref('')
const errorMsg = ref('')
const availableIps = ref([])
const editModalOpen = ref(false)
const detailModalOpen = ref(false)
const tableSearch = ref('')

const form = reactive({
  pppoe_plan_id: '',
  mikrotik_router_id: '',
  modo_cobro: 'prepago',
  tecnologia: 'pppoe',
  precio_base: '',
  precio_referencia: '',
  mikrotik_user: '',
  mikrotik_password: '',
  mikrotik_profile: '',
  ip_pool_id: '',
  ip_pool_address_id: '',
  notas_tecnicas: '',
})

const iconBtn =
  'table-icon-btn inline-flex shrink-0 items-center justify-center w-7 h-7 min-w-[28px] p-0 rounded-lg border border-gray-200 bg-white text-gray-500 hover:text-primary hover:border-primary/30 hover:bg-primary/5 transition-colors disabled:opacity-45 disabled:cursor-not-allowed disabled:hover:text-gray-500 disabled:hover:border-gray-200 disabled:hover:bg-white'

const selectedPlan = computed(() =>
  catalog.plans.find((p) => String(p.id) === String(form.pppoe_plan_id)) ?? null
)

const filteredPlans = computed(() => {
  if (!form.mikrotik_router_id) return catalog.plans
  return catalog.plans.filter((p) => String(p.router_id) === String(form.mikrotik_router_id))
})

const precioTotalDisplay = computed(() => {
  const v = form.precio_referencia
  if (v === '' || v == null) return '—'
  return Number(v).toFixed(2)
})

const metodoLabel = computed(() => (form.tecnologia === 'simple_queue' ? 'Simple Queue' : 'PPPoE'))

const servicioRoutersLabel = computed(() => form.mikrotik_profile || (form.tecnologia === 'pppoe' ? 'pppoe' : '—'))

const redDisplay = computed(() => {
  const red = props.client?.red
  const pending = red?.status === 'pendiente_mapeo'
  return {
    pending,
    clientVlan: pending ? '—' : (red?.client_vlan_id ?? red?.mapping?.client_vlan_id ?? '—'),
    networkVlan: pending ? '—' : (red?.network_vlan_id ?? red?.vlan_id ?? red?.mapping?.vlan_id ?? '—'),
    router: pending ? 'Pendiente de mapeo' : (props.client.router?.name || red?.router?.name || '—'),
    pool: pending ? 'Pendiente de mapeo' : (red?.pool?.nombre || props.client.ip_pool?.nombre || '—'),
    ip: pending ? 'Pendiente de mapeo' : (red?.ip_display || red?.ip_address || props.client.ip_pool_address?.ip || props.client.ip_address || '—'),
    staleNote: red?.stale_data_note || null,
    message: red?.message || null,
  }
})

function planOptionLabel(p) {
  const tech = p.tecnologia === 'simple_queue' ? 'SimpleQ' : 'PPPoE'
  const perfil = p.perfil_mikrotik ? ` · ${p.perfil_mikrotik}` : ''
  return `${p.nombre} · ${tech}${perfil}`
}

function ipOptionLabel(ip) {
  if (ip.is_current) return `${ip.ip} (actual)`
  return ip.ip
}

function serviceEstadoBadge(c) {
  const svc = serviceBadge(c)
  if (c?.service_status === 'suspendido') return { label: 'Suspendido', cls: 'badge-amber' }
  if (c?.service_status === 'cortado') return { label: 'Cortado', cls: 'badge-red' }
  const conn = conexionBadge(c)
  if (conn.label === 'Consultando...' && svc.label === 'Activo') {
    return { label: 'Activo', cls: svc.cls }
  }
  return conn
}

function mapClientToServiceRow(c, isCurrent = false) {
  if (!c?.id) return null
  const costo = c.precio_referencia ?? c.plan?.precio_total
  return {
    id: c.codigo ?? `CLI-${String(c.id).padStart(5, '0')}`,
    clientId: c.id,
    plan: c.plan?.nombre ?? '—',
    costo,
    costoLabel: costo != null ? formatMoney(costo) : '—',
    ip: c.ip_pool_address?.ip ?? c.ip_address ?? '—',
    router: c.router?.name ?? '—',
    instalado: formatDate(c.fecha_instalacion ?? c.instalado_at ?? c.created_at),
    direccion: displayVal(c.direccion),
    estado: serviceEstadoBadge(c),
    isCurrent,
    raw: c,
  }
}

const serviceRow = computed(() => mapClientToServiceRow(props.client, true))

function estadoFromLookup(svc) {
  if (svc.conexion_label === 'Online') return { label: 'Online', cls: 'badge-green' }
  if (svc.estado_label?.toLowerCase().includes('suspend')) {
    return { label: svc.estado_label, cls: 'badge-amber' }
  }
  if (svc.estado_label?.toLowerCase().includes('pendiente')) {
    return { label: svc.estado_label, cls: 'badge-amber' }
  }
  return { label: svc.estado_label ?? '—', cls: 'badge-neutral' }
}

function mapLookupServicioToRow(svc) {
  return {
    id: svc.codigo ?? `CLI-${String(svc.id).padStart(5, '0')}`,
    clientId: svc.id,
    plan: svc.plan ?? '—',
    costoLabel: '—',
    ip: svc.ip_address ?? '—',
    router: svc.router ?? '—',
    instalado: formatDate(svc.fecha_instalacion ?? svc.instalado_at),
    direccion: displayVal(svc.direccion),
    estado: estadoFromLookup(svc),
    isCurrent: String(svc.id) === String(props.clientId),
    raw: null,
  }
}

const tableRows = computed(() => {
  const rows = siblingServicios.value.length
    ? siblingServicios.value.map(mapLookupServicioToRow)
    : (serviceRow.value ? [serviceRow.value] : [])

  const q = tableSearch.value.trim().toLowerCase()
  if (!q) return rows
  return rows.filter((row) => {
    const haystack = [row.id, row.plan, row.ip, row.router, row.direccion].join(' ').toLowerCase()
    return haystack.includes(q)
  })
})

async function loadSiblingServicios() {
  const doc = props.client?.documento
  const tipo = props.client?.tipo_documento ?? 'dni'
  if (!doc) {
    siblingServicios.value = []
    return
  }
  try {
    const { data } = await clientsApi.lookupByDocumento(tipo, doc)
    siblingServicios.value = data.data?.found ? (data.data.servicios ?? []) : []
  } catch {
    siblingServicios.value = []
  }
}

function goNuevoServicio() {
  const doc = props.client?.documento
  if (!doc) return
  router.push({ name: 'ClienteRegistrar', query: { documento: doc, modo: 'servicio' } })
}

function goServiceDetail(row) {
  if (!row?.clientId) return
  router.push({ name: 'ClienteActivoDetalle', params: { id: row.clientId } })
}

function syncFromClient(c) {
  if (!c) return
  form.pppoe_plan_id = c.pppoe_plan_id ? String(c.pppoe_plan_id) : (c.plan?.id ? String(c.plan.id) : '')
  form.mikrotik_router_id = c.router_id ? String(c.router_id) : (c.router?.id ? String(c.router.id) : '')
  form.modo_cobro = c.modo_cobro || 'prepago'
  form.tecnologia = c.tecnologia || 'pppoe'
  form.precio_base = c.plan?.precio_base != null ? String(c.plan.precio_base) : ''
  form.precio_referencia =
    c.precio_referencia != null
      ? String(c.precio_referencia)
      : c.plan?.precio_total != null
        ? String(c.plan.precio_total)
        : ''
  form.mikrotik_user = c.usuario_pppoe ?? c.mikrotik_user ?? c.servicio ?? ''
  form.mikrotik_password = c.mikrotik_password ?? ''
  form.mikrotik_profile = c.mikrotik_profile ?? c.plan?.perfil_mikrotik ?? ''
  form.ip_pool_id = c.ip_pool?.id ? String(c.ip_pool.id) : (c.ip_pool_address?.ip_pool_id ? String(c.ip_pool_address.ip_pool_id) : '')
  form.ip_pool_address_id = c.ip_pool_address?.id ? String(c.ip_pool_address.id) : ''
  form.notas_tecnicas = c.notas_tecnicas ?? ''
}

function openEdit() {
  syncFromClient(props.client)
  if (form.ip_pool_id) loadPoolIps(form.ip_pool_id)
  editModalOpen.value = true
}

function closeEdit() {
  editModalOpen.value = false
}

function openDetail(row = null) {
  if (row && !row.isCurrent) {
    goServiceDetail(row)
    return
  }
  detailModalOpen.value = true
}

function closeDetail() {
  detailModalOpen.value = false
}

async function loadCatalog() {
  loadingCatalog.value = true
  try {
    const { data } = await clientsApi.catalog()
    catalog.routers = data.routers ?? []
    catalog.plans = data.plans ?? []
    catalog.pools = data.pools ?? []
  } catch {
    errorMsg.value = 'No se pudo cargar catálogos (planes, routers, pools).'
  } finally {
    loadingCatalog.value = false
  }
}

async function loadPoolIps(poolId) {
  if (!poolId) {
    availableIps.value = []
    return
  }
  loadingIps.value = true
  try {
    const { data } = await activeClientsApi.poolAddresses(props.clientId, poolId)
    availableIps.value = data.data ?? []
  } catch {
    availableIps.value = []
    errorMsg.value = 'No se pudieron cargar las IPs del pool.'
  } finally {
    loadingIps.value = false
  }
}

watch(
  () => props.client,
  (c) => {
    syncFromClient(c)
    if (form.ip_pool_id) loadPoolIps(form.ip_pool_id)
    loadSiblingServicios()
  },
  { immediate: true, deep: true }
)

watch(() => form.pppoe_plan_id, (id) => {
  const plan = catalog.plans.find((p) => String(p.id) === String(id))
  if (!plan) return
  if (plan.router_id) form.mikrotik_router_id = String(plan.router_id)
  form.tecnologia = plan.tecnologia || form.tecnologia
  form.mikrotik_profile = plan.perfil_mikrotik || form.mikrotik_profile
  form.precio_base = plan.precio_base != null ? String(plan.precio_base) : ''
  if (!form.precio_referencia || form.precio_referencia === '') {
    form.precio_referencia = plan.precio_total != null ? String(plan.precio_total) : ''
  }
})

watch(() => form.ip_pool_id, async (poolId, prev) => {
  if (poolId === prev) return
  const keepCurrent = poolId && props.client?.ip_pool_address?.ip_pool_id === Number(poolId)
  if (!keepCurrent) form.ip_pool_address_id = ''
  await loadPoolIps(poolId)
  if (keepCurrent && props.client?.ip_pool_address?.id) {
    form.ip_pool_address_id = String(props.client.ip_pool_address.id)
  }
})

onMounted(loadCatalog)

async function save() {
  saving.value = true
  errorMsg.value = ''
  successMsg.value = ''
  warnMsg.value = ''
  try {
    const payload = {
      pppoe_plan_id: Number(form.pppoe_plan_id),
      mikrotik_router_id: Number(form.mikrotik_router_id),
      modo_cobro: form.modo_cobro,
      tecnologia: form.tecnologia,
      precio_referencia: form.precio_referencia !== '' ? Number(form.precio_referencia) : null,
      mikrotik_user: form.mikrotik_user || null,
      mikrotik_password: form.mikrotik_password || null,
      mikrotik_profile: form.mikrotik_profile || null,
      ip_pool_id: form.ip_pool_id ? Number(form.ip_pool_id) : null,
      ip_pool_address_id: form.ip_pool_address_id ? Number(form.ip_pool_address_id) : null,
      notas_tecnicas: form.notas_tecnicas || null,
    }
    const { data } = await activeClientsApi.updateServicio(props.clientId, payload)
    successMsg.value = data.message ?? 'Servicio actualizado correctamente.'
    if (data.mikrotik_pending) {
      warnMsg.value =
        'Los cambios fueron guardados en el sistema. La sincronización con MikroTik se realizará en una fase posterior o desde una acción manual.'
    }
    emit('updated', data.data)
    syncFromClient(data.data)
    if (form.ip_pool_id) await loadPoolIps(form.ip_pool_id)
    closeEdit()
  } catch (e) {
    errorMsg.value = e.response?.data?.message ?? 'No se pudo guardar el servicio.'
  } finally {
    saving.value = false
  }
}

const equiposColumns = ['ID', 'N° SERIE', 'MAC', 'EQUIPO', 'FECHA', 'ESTADO', 'ACCIONES']
</script>

<template>
  <div class="client-servicios-tab">
    <div v-if="successMsg" class="alert-success">{{ successMsg }}</div>
    <div v-if="warnMsg" class="alert-warning">{{ warnMsg }}</div>
    <div v-if="errorMsg" class="alert-error">{{ errorMsg }}</div>

    <div v-if="loadingCatalog" class="text-center py-10 text-gray-400 text-sm">Cargando servicios...</div>

    <template v-else>
      <SectionCard title="Conexión / Red" icon="network" body-class="space-y-2">
        <dl class="wizard-billing-global">
          <div><dt>Usuario PPPoE</dt><dd class="font-mono text-xs">{{ client.mikrotik_user || '—' }}</dd></div>
          <div><dt>Password PPPoE</dt><dd class="font-mono text-xs">{{ client.mikrotik_password || '—' }}</dd></div>
          <div><dt>Plan</dt><dd>{{ client.plan?.nombre || '—' }}</dd></div>
          <div><dt>VLAN cliente / ONT</dt><dd>{{ redDisplay.clientVlan }}</dd></div>
          <div><dt>VLAN MikroTik / Red</dt><dd>{{ redDisplay.networkVlan }}</dd></div>
          <div><dt>OLT</dt><dd>{{ client.red?.smartolt?.olt_name || client.red?.smartolt?.olt_id || '—' }}</dd></div>
          <div><dt>Board</dt><dd>{{ client.red?.smartolt?.board || '—' }}</dd></div>
          <div><dt>PON</dt><dd>{{ client.red?.smartolt?.port || '—' }}</dd></div>
          <div><dt>Router / concentrador</dt><dd>{{ redDisplay.router }}</dd></div>
          <div><dt>Pool</dt><dd>{{ redDisplay.pool }}</dd></div>
          <div><dt>IP fija</dt><dd class="font-mono text-xs">{{ redDisplay.ip }}</dd></div>
          <div><dt>SN ONU</dt><dd class="font-mono text-xs">{{ client.red?.smartolt?.sn || '—' }}</dd></div>
          <div><dt>Estado red</dt><dd>{{ client.red?.status_label || '—' }}</dd></div>
          <div><dt>Estado SmartOLT</dt><dd>{{ client.red?.smartolt?.status || '—' }}</dd></div>
        </dl>
        <p
          v-if="redDisplay.pending && redDisplay.message"
          class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-2"
        >
          {{ redDisplay.message }}
        </p>
        <p
          v-if="redDisplay.staleNote"
          class="text-[11px] text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-2.5 py-2"
        >
          {{ redDisplay.staleNote }}
        </p>
      </SectionCard>

      <!-- 1. Servicio de Internet -->
      <SectionCard title="Servicio de Internet" icon="network">
        <template #actions>
          <button type="button" class="btn-primary !text-xs !py-1.5 !px-3" @click="goNuevoServicio">
            + Nuevo servicio
          </button>
        </template>

        <div class="client-servicios-tab__toolbar">
          <input
            v-model="tableSearch"
            type="search"
            class="client-servicios-tab__search input"
            placeholder="Buscar plan, IP, router..."
            autocomplete="off"
          />
        </div>

        <div class="data-table-pro client-servicios-tab__table-wrap">
          <div class="data-table-pro__scroll">
            <table class="data-table-pro__table compact-table">
              <thead>
                <tr class="data-table-pro__head-row">
                  <th>ID</th>
                  <th>Plan</th>
                  <th>Costo</th>
                  <th>IP</th>
                  <th>Router</th>
                  <th>Instalado</th>
                  <th>Dirección</th>
                  <th>Estado</th>
                  <th class="data-table-pro__col-actions text-right">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!tableRows.length">
                  <td colspan="9" class="text-center text-gray-400 text-xs py-8">
                    {{ tableSearch ? 'Sin coincidencias.' : 'No hay servicio registrado.' }}
                  </td>
                </tr>
                <tr
                  v-for="row in tableRows"
                  :key="`${row.clientId}-${row.id}`"
                  class="data-table-pro__row"
                  :class="{ 'bg-primary/5': row.isCurrent }"
                >
                  <td class="font-mono text-xs whitespace-nowrap">
                    {{ row.id }}
                    <span v-if="row.isCurrent" class="text-[10px] text-primary ml-1">(actual)</span>
                  </td>
                  <td class="text-xs font-medium text-slate-800">{{ row.plan }}</td>
                  <td class="text-xs whitespace-nowrap">{{ row.costoLabel }}</td>
                  <td class="font-mono text-xs whitespace-nowrap">{{ row.ip }}</td>
                  <td class="text-xs">{{ row.router }}</td>
                  <td class="text-xs whitespace-nowrap">{{ row.instalado }}</td>
                  <td class="text-xs max-w-[140px] truncate" :title="row.direccion">{{ row.direccion }}</td>
                  <td>
                    <span class="badge text-[10px]" :class="row.estado.cls">{{ row.estado.label }}</span>
                  </td>
                  <td class="data-table-pro__col-actions">
                    <div class="table-row-actions justify-end">
                      <button type="button" :class="iconBtn" title="Ver servicio" @click="openDetail(row)">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                          <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                      </button>
                      <button
                        type="button"
                        :class="[iconBtn, '!text-primary']"
                        title="Editar servicio"
                        :disabled="!row.isCurrent"
                        @click="row.isCurrent && openEdit()"
                      >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                      </button>
                      <button type="button" :class="iconBtn" title="Probar conexión — Próximamente" disabled>
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                      </button>
                      <button type="button" :class="iconBtn" title="Más opciones — Próximamente" disabled>
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z" />
                        </svg>
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="tableRows.length" class="client-servicios-tab__footer">
          <button type="button" class="btn-primary !text-xs !py-2 !px-4" @click="openEdit">Editar servicio</button>
        </div>
      </SectionCard>

      <!-- 2. Equipos asignados -->
      <SectionCard title="Equipos asignados" icon="wrench">
        <div class="data-table-pro client-servicios-tab__table-wrap">
          <div class="data-table-pro__scroll">
            <table class="data-table-pro__table compact-table">
              <thead>
                <tr class="data-table-pro__head-row">
                  <th v-for="col in equiposColumns" :key="col">{{ col }}</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td :colspan="equiposColumns.length" class="text-center text-gray-400 text-xs py-8">
                    Ningún equipo asignado.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </SectionCard>
    </template>

    <!-- Detalle (solo lectura) -->
    <Teleport to="body">
      <div v-if="detailModalOpen && serviceRow" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="closeDetail" />
        <div class="client-detail-compact relative bg-white rounded-2xl shadow-xl w-full max-w-lg border border-gray-100 overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between bg-slate-50">
            <div>
              <h3 class="text-sm font-semibold text-slate-800">Detalle del servicio</h3>
              <p class="text-[11px] text-slate-500">{{ serviceRow.id }}</p>
            </div>
            <button type="button" class="text-gray-400 hover:text-gray-600 p-1 text-lg leading-none" @click="closeDetail">×</button>
          </div>
          <dl class="px-4 py-3 grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
            <div><dt class="text-gray-500">Plan</dt><dd class="font-medium text-slate-800">{{ serviceRow.plan }}</dd></div>
            <div><dt class="text-gray-500">Costo</dt><dd class="font-medium">{{ serviceRow.costoLabel }}</dd></div>
            <div><dt class="text-gray-500">IP</dt><dd class="font-mono">{{ serviceRow.ip }}</dd></div>
            <div><dt class="text-gray-500">Router</dt><dd>{{ serviceRow.router }}</dd></div>
            <div><dt class="text-gray-500">Instalado</dt><dd>{{ serviceRow.instalado }}</dd></div>
            <div>
              <dt class="text-gray-500">Estado</dt>
              <dd><span class="badge text-[10px]" :class="serviceRow.estado.cls">{{ serviceRow.estado.label }}</span></dd>
            </div>
            <div class="col-span-2"><dt class="text-gray-500">Dirección</dt><dd>{{ serviceRow.direccion }}</dd></div>
            <div class="col-span-2">
              <dt class="text-gray-500">Usuario PPPoE</dt>
              <dd class="font-mono">{{ displayVal(client.usuario_pppoe ?? client.servicio) }}</dd>
            </div>
          </dl>
          <div class="px-4 py-3 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" class="btn-secondary !text-sm" @click="closeDetail">Cerrar</button>
            <button type="button" class="btn-primary !text-sm" @click="closeDetail(); openEdit()">Editar servicio</button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Edición -->
    <Teleport to="body">
      <div v-if="editModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="closeEdit" />
        <div
          class="client-detail-compact relative bg-white rounded-2xl shadow-xl w-full max-w-4xl max-h-[90vh] border border-gray-100 flex flex-col overflow-hidden"
        >
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between shrink-0 bg-slate-50">
            <div>
              <h3 class="text-sm font-semibold text-slate-800">Editar servicio</h3>
              <p class="text-[11px] text-slate-500">Configuración comercial, técnica y PPPoE</p>
            </div>
            <button type="button" class="text-gray-400 hover:text-gray-600 p-1 text-lg leading-none" @click="closeEdit">×</button>
          </div>

          <div class="overflow-y-auto flex-1 p-4 space-y-4 bg-slate-50/50">
            <SectionCard title="Configuración comercial y técnica" icon="settings" :no-header="false">
              <div class="client-servicios-tab__grid">
                <div class="client-servicios-tab__field client-servicios-tab__field--wide">
                  <label class="client-servicios-tab__label">Plan</label>
                  <select v-model="form.pppoe_plan_id" class="input">
                    <option value="">— Seleccionar plan —</option>
                    <option v-for="p in filteredPlans" :key="p.id" :value="String(p.id)">{{ planOptionLabel(p) }}</option>
                  </select>
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Tipo de cliente</label>
                  <select v-model="form.modo_cobro" class="input">
                    <option value="prepago">Prepago</option>
                    <option value="postpago">Postpago</option>
                  </select>
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Precio base</label>
                  <input v-model="form.precio_base" type="text" class="input" readonly placeholder="—" />
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Total</label>
                  <input v-model="form.precio_referencia" type="number" step="0.01" min="0" class="input" placeholder="—" />
                  <p v-if="selectedPlan?.igv_porcentaje" class="client-servicios-tab__hint">
                    Ref. plan: S/ {{ precioTotalDisplay }} (IGV {{ selectedPlan.igv_porcentaje }}%)
                  </p>
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Router MikroTik</label>
                  <select v-model="form.mikrotik_router_id" class="input">
                    <option value="">— Seleccionar —</option>
                    <option v-for="r in catalog.routers" :key="r.id" :value="String(r.id)">{{ r.name }}</option>
                  </select>
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Tecnología</label>
                  <select v-model="form.tecnologia" class="input">
                    <option value="pppoe">PPPoE</option>
                    <option value="simple_queue">Simple Queue</option>
                  </select>
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Método</label>
                  <input :value="metodoLabel" type="text" class="input bg-gray-50" readonly />
                </div>
              </div>
            </SectionCard>

            <SectionCard title="Conexión PPPoE" icon="network">
              <p class="client-servicios-tab__note">
                Los cambios se guardan solo en el sistema. MikroTik no se modifica desde este formulario.
              </p>
              <div class="client-servicios-tab__grid">
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Usuario PPPoE</label>
                  <input v-model="form.mikrotik_user" type="text" class="input font-mono text-sm" placeholder="—" />
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Contraseña PPPoE</label>
                  <input v-model="form.mikrotik_password" type="text" class="input font-mono text-sm" placeholder="—" />
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Servicio routers</label>
                  <input
                    v-model="form.mikrotik_profile"
                    type="text"
                    class="input font-mono text-sm"
                    :placeholder="servicioRoutersLabel"
                  />
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">Grupo de IP / Pool</label>
                  <select v-model="form.ip_pool_id" class="input">
                    <option value="">— Sin pool —</option>
                    <option v-for="pool in catalog.pools" :key="pool.id" :value="String(pool.id)">{{ pool.nombre }}</option>
                  </select>
                </div>
                <div class="client-servicios-tab__field">
                  <label class="client-servicios-tab__label">IP del cliente</label>
                  <select
                    v-model="form.ip_pool_address_id"
                    class="input font-mono text-sm"
                    :disabled="!form.ip_pool_id || loadingIps"
                  >
                    <option value="">{{ loadingIps ? 'Cargando...' : '— Sin IP —' }}</option>
                    <option v-for="ip in availableIps" :key="ip.id" :value="String(ip.id)">{{ ipOptionLabel(ip) }}</option>
                  </select>
                </div>
                <div class="client-servicios-tab__field client-servicios-tab__field--wide">
                  <label class="client-servicios-tab__label">Notas</label>
                  <textarea v-model="form.notas_tecnicas" rows="2" class="input resize-none" placeholder="Observaciones técnicas" />
                </div>
              </div>
            </SectionCard>
          </div>

          <div class="px-4 py-3 border-t border-gray-100 flex justify-end gap-2 shrink-0 bg-white">
            <button type="button" class="btn-secondary !text-sm" :disabled="saving" @click="closeEdit">Cancelar</button>
            <button type="button" class="btn-primary !text-sm" :disabled="saving" @click="save">
              {{ saving ? 'Guardando...' : 'Guardar cambios del servicio' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.client-servicios-tab {
  @apply space-y-3 w-full max-w-none;
}

.client-servicios-tab__toolbar {
  @apply flex flex-wrap items-center gap-2 mb-3;
}

.client-servicios-tab__search {
  @apply max-w-xs text-sm py-1.5;
}

.client-servicios-tab__table-wrap {
  @apply w-full;
}

.client-servicios-tab__footer {
  @apply flex justify-end mt-3 pt-2 border-t border-slate-100;
}

.client-servicios-tab__grid {
  @apply grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3;
}

.client-servicios-tab__field--wide {
  @apply sm:col-span-2 lg:col-span-3;
}

.client-servicios-tab__label {
  @apply block text-xs font-medium text-gray-600 mb-1;
}

.client-servicios-tab__hint {
  @apply text-[10px] text-gray-400 mt-0.5;
}

.client-servicios-tab__note {
  @apply text-[11px] text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-2.5 py-1.5 -mt-1 mb-3;
}

.table-row-actions {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: nowrap;
}
</style>
