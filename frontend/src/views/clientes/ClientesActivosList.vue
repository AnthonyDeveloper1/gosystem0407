<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, RouterLink } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import WhatsappPhoneLink from '@/components/ui/WhatsappPhoneLink.vue'
import InstallationActionsMenu from '@/components/instalaciones/InstallationActionsMenu.vue'
import ClientRowActions from '@/components/clientes/ClientRowActions.vue'
import activeClientsApi from '@/services/activeClients'
import { openWhatsapp } from '@/utils/whatsapp'
import { formatDateLima, formatTimeLima } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const router = useRouter()

const rows = ref([])
const loading = ref(true)
const conexionLoading = ref(false)
const lastConexionUpdate = ref(null)
const error = ref('')
const actionLoading = ref(false)
const search = ref('')
const filterEstado = ref('')
const selectedIds = ref(new Set())
const modal = ref(null)

const TOOL_ICONS = {
  ficha: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
  editar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>',
  mapa: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
  imprimir: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>',
  suspender: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
  reactivar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
  liberar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>',
  pppoe: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>',
  test: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
  facturacion: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
  tickets: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/></svg>',
  cancelar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>',
  eliminar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>',
  bloqueada: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>',
  columnas: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/></svg>',
}

const STORAGE_KEY_COLUMNS = 'go_clients_visible_columns'

const COLUMN_DEFS = [
  { key: 'sel', label: 'Sel.', locked: true },
  { key: 'nombre', label: 'Nombre', locked: true },
  { key: 'estado', label: 'Estado' },
  { key: 'deuda', label: 'Deuda' },
  { key: 'codigo_pago', label: 'Cód. pago' },
  { key: 'telefono', label: 'Teléfono' },
  { key: 'documento', label: 'Documento' },
  { key: 'servicio', label: 'Servicio' },
  { key: 'ip', label: 'IP' },
  { key: 'est_comercial', label: 'Est. comercial' },
  { key: 'plan', label: 'Plan internet' },
  { key: 'modo', label: 'Modo' },
  { key: 'costo_mensual', label: 'Costo mensual' },
  { key: 'conexion', label: 'Status' },
  { key: 'router', label: 'Router' },
  { key: 'creado', label: 'Creado' },
  { key: 'acciones', label: 'Acciones', locked: true },
]

const DEFAULT_VISIBLE_COLUMNS = {
  sel: true,
  nombre: true,
  estado: true,
  deuda: true,
  codigo_pago: true,
  telefono: true,
  documento: true,
  servicio: false,
  ip: true,
  conexion: true,
  est_comercial: true,
  plan: true,
  modo: true,
  costo_mensual: true,
  router: false,
  creado: false,
  acciones: true,
}

function loadVisibleColumns() {
  const merged = { ...DEFAULT_VISIBLE_COLUMNS }
  try {
    const raw = localStorage.getItem(STORAGE_KEY_COLUMNS)
    if (raw) {
      const parsed = JSON.parse(raw)
      COLUMN_DEFS.forEach((col) => {
        if (typeof parsed[col.key] === 'boolean') merged[col.key] = parsed[col.key]
      })
    }
  } catch {
    /* usar defaults */
  }
  merged.sel = true
  merged.nombre = true
  merged.acciones = true
  return merged
}

const visibleColumns = ref(loadVisibleColumns())
const showColumnsModal = ref(false)

function isColVisible(key) {
  return visibleColumns.value[key] === true
}

const visibleColumnCount = computed(() => COLUMN_DEFS.filter((c) => isColVisible(c.key)).length)

function persistVisibleColumns() {
  localStorage.setItem(STORAGE_KEY_COLUMNS, JSON.stringify(visibleColumns.value))
}

watch(visibleColumns, persistVisibleColumns, { deep: true })

function toggleColumn(key) {
  const col = COLUMN_DEFS.find((c) => c.key === key)
  if (!col || col.locked) return
  visibleColumns.value[key] = !visibleColumns.value[key]
}

function restoreDefaultColumns() {
  visibleColumns.value = { ...DEFAULT_VISIBLE_COLUMNS }
  persistVisibleColumns()
}

function openColumnsModal() {
  showColumnsModal.value = true
}

function closeColumnsModal() {
  showColumnsModal.value = false
}

const cancelarForm = ref({ retirarMikrotik: false })

function menuItem(key, label, tone) {
  return { key, label, tone, icon: TOOL_ICONS[key] ?? '' }
}

function serviceBadge(row) {
  if (row?.estado === 'moroso') return { label: 'Moroso', cls: 'badge-red' }
  if (row.service_status === 'suspendido') return { label: 'Suspendido', cls: 'badge-amber' }
  if (row.service_status === 'cortado') return { label: 'Cortado', cls: 'badge-red' }
  return { label: 'Activo', cls: 'badge-green' }
}

/** Filtro superior «Estado servicio» — service_status + moroso comercial. */
function matchesServiceEstadoFilter(row, filterValue) {
  if (!filterValue) return true
  switch (filterValue) {
    case 'activo':
      return row.service_status === 'activo'
    case 'suspendido':
      return row.service_status === 'suspendido'
    case 'cortado':
      return row.service_status === 'cortado'
    case 'moroso':
      return row.estado === 'moroso'
    default:
      return true
  }
}

function comercialBadge(row) {
  const map = {
    al_dia: { label: 'Al día', cls: 'badge-green' },
    suspendido: { label: 'Suspendido', cls: 'badge-amber' },
    deuda: { label: 'Deuda', cls: 'badge-red' },
    factura_pendiente: { label: 'Factura pend.', cls: 'badge-amber' },
  }
  return map[row.estado_comercial] ?? { label: row.estado_comercial ?? '—', cls: 'badge-neutral' }
}

function debtBadge(row) {
  const amount = Math.max(0, Number(row?.debt_amount ?? 0))
  if (amount <= 0) {
    return { label: formatMoney(amount), cls: 'badge-debt-zero' }
  }
  return { label: formatMoney(amount), cls: 'badge-debt' }
}

function conexionBadge(row) {
  const map = {
    online: { label: 'Online', cls: 'badge-green' },
    offline: { label: 'Offline', cls: 'badge-red' },
    error_rb: { label: 'Error RB', cls: 'badge-red' },
    sin_router: { label: 'Sin router', cls: 'badge-neutral' },
    sin_datos: { label: 'Sin IP/usuario', cls: 'badge-neutral' },
    consultando: { label: 'Consultando...', cls: 'badge-amber' },
    pendiente: { label: 'Consultando...', cls: 'badge-amber' },
  }
  return map[row.estado_conexion] ?? { label: 'Consultando...', cls: 'badge-amber' }
}

function formatConexionUpdated(iso) {
  if (!iso) return ''
  const sec = Math.floor((Date.now() - new Date(iso).getTime()) / 1000)
  if (sec < 5) return 'Actualizado hace unos segundos'
  if (sec < 60) return `Actualizado hace ${sec} seg`
  const min = Math.floor(sec / 60)
  if (min < 60) return `Actualizado hace ${min} min`
  return `Actualizado ${formatTimeLima(iso)}`
}

const PAGE_SIZE = 50

const colFilters = ref({
  nombre: '',
  codigo_pago: '',
  documento: '',
  ip: '',
  estado: '',
  plan: '',
  router: '',
})

const filteredRows = computed(() => {
  const q = search.value.trim().toLowerCase()
  return rows.value.filter((row) => {
    if (!matchesServiceEstadoFilter(row, filterEstado.value)) return false
    if (!q) return true
    const hay = [row.nombre_razon_social, row.documento, row.telefono_1, row.ip_address, row.servicio, row.codigo, row.codigo_pago].join(' ').toLowerCase()
    return hay.includes(q)
  })
})

const tableFilteredRows = computed(() => {
  let list = filteredRows.value
  const f = colFilters.value

  if (f.nombre.trim()) {
    const q = f.nombre.trim().toLowerCase()
    list = list.filter((r) => (r.nombre_razon_social ?? '').toLowerCase().includes(q))
  }
  if (f.codigo_pago.trim()) {
    const q = f.codigo_pago.trim().toLowerCase()
    list = list.filter((r) => String(r.codigo_pago ?? '').toLowerCase().includes(q))
  }
  if (f.documento.trim()) {
    const q = f.documento.trim().toLowerCase()
    list = list.filter((r) => {
      const doc = String(r.documento ?? '').toLowerCase()
      const full = `${(r.tipo_documento ?? 'dni').toUpperCase()} ${r.documento ?? ''}`.toLowerCase()
      return doc.includes(q) || full.includes(q)
    })
  }
  if (f.ip.trim()) {
    const q = f.ip.trim().toLowerCase()
    list = list.filter((r) => String(r.ip_address ?? '').toLowerCase().includes(q))
  }
  if (f.estado) {
    list = list.filter((r) => matchesServiceEstadoFilter(r, f.estado))
  }
  if (f.plan.trim()) {
    const q = f.plan.trim().toLowerCase()
    list = list.filter((r) => (r.plan?.nombre ?? '').toLowerCase().includes(q))
  }
  if (f.router.trim()) {
    const q = f.router.trim().toLowerCase()
    list = list.filter((r) => (r.router?.name ?? '').toLowerCase().includes(q))
  }
  return list
})

const page = ref(1)

const totalPages = computed(() => Math.max(1, Math.ceil(tableFilteredRows.value.length / PAGE_SIZE)))

const paginatedRows = computed(() => {
  const start = (page.value - 1) * PAGE_SIZE
  return tableFilteredRows.value.slice(start, start + PAGE_SIZE)
})

const paginationLabel = computed(() => {
  const total = tableFilteredRows.value.length
  if (!total) return '0 clientes'
  const start = (page.value - 1) * PAGE_SIZE + 1
  const end = Math.min(page.value * PAGE_SIZE, total)
  return `${start}–${end} de ${total} cliente(s)`
})

const emptyTableMessage = computed(() => {
  if (loading.value) return null
  if (rows.value.length === 0) {
    return {
      title: 'No hay clientes activos instalados',
      hint: 'Los clientes aparecen aquí después de completar una instalación.',
    }
  }
  return {
    title: 'No hay clientes que coincidan con los filtros',
    hint: 'Pruebe limpiar la búsqueda, el filtro Estado servicio o los filtros de columna.',
  }
})

watch([search, filterEstado, colFilters], () => {
  page.value = 1
}, { deep: true })

function clearColFilters() {
  colFilters.value = {
    nombre: '',
    codigo_pago: '',
    documento: '',
    ip: '',
    estado: '',
    plan: '',
    router: '',
  }
}

function clearAllFilters() {
  search.value = ''
  filterEstado.value = ''
  clearColFilters()
  page.value = 1
}

function rowToolsSections(row) {
  const suspended = row?.service_status === 'suspendido'
  return [
    {
      title: 'Herramientas',
      items: [
        menuItem('ficha', 'Ver ficha del cliente', 'ficha'),
        menuItem('editar', 'Editar cliente', 'neutral'),
        menuItem('mapa', 'Ver en mapa', 'neutral'),
        menuItem('imprimir', 'Imprimir instalación', 'neutral'),
      ],
    },
    {
      title: 'Red / MikroTik',
      items: [
        suspended
          ? menuItem('reactivar', 'Reactivar servicio', 'reactivar')
          : menuItem('suspender', 'Suspender servicio', 'rechazar'),
        menuItem('liberar_ip', 'Liberar IP', 'cancelar'),
        menuItem('actualizar_pppoe', 'Reenviar / actualizar PPPoE', 'pppoe'),
        menuItem('test_mikrotik', 'Test conexión MikroTik', 'test'),
      ],
    },
    {
      title: 'Facturación',
      items: [
        menuItem('facturacion', 'Ver facturas / facturación', 'facturacion'),
        menuItem('historial_pagos', 'Historial de pagos', 'neutral'),
        menuItem('cobrar_productos', 'Cobrar otros productos', 'neutral'),
      ],
    },
    {
      title: 'Soporte',
      items: [menuItem('tickets', 'Historial de tickets', 'tickets')],
    },
    {
      title: 'Peligro',
      items: [
        menuItem('cancelar', 'Cancelar cliente', 'cancelar'),
        menuItem('eliminar', 'Eliminar sistema + MikroTik', 'eliminar'),
      ],
    },
  ]
}

const selectedCount = computed(() => selectedIds.value.size)

const selectedRow = computed(() => {
  if (selectedIds.value.size !== 1) return null
  const id = [...selectedIds.value][0]
  return filteredRows.value.find((r) => r.id === id) ?? rows.value.find((r) => r.id === id) ?? null
})

const selectionMessage = computed(() => {
  if (selectedCount.value === 0) return 'Seleccione un cliente primero.'
  if (selectedCount.value === 1) return '1 seleccionado'
  return `${selectedCount.value} seleccionados`
})

const toolsMenuSections = computed(() => {
  const tableSection = {
    title: 'Tabla',
    items: [menuItem('columnas_visibles', 'Columnas visibles', 'neutral')],
  }

  if (selectedCount.value !== 1) {
    return [
      tableSection,
      {
        title: 'Herramientas',
        items: [menuItem('bloqueada', 'Seleccione un cliente primero.', 'muted')],
      },
    ]
  }

  const row = selectedRow.value
  const suspended = row?.service_status === 'suspendido'

  return [
    tableSection,
    {
      title: 'Herramientas',
      items: [
        menuItem('ficha', 'Ver ficha del cliente', 'ficha'),
        menuItem('editar', 'Editar cliente', 'neutral'),
        menuItem('mapa', 'Ver en mapa', 'neutral'),
        menuItem('imprimir', 'Imprimir instalación', 'neutral'),
      ],
    },
    {
      title: 'Red / MikroTik',
      items: [
        suspended
          ? menuItem('reactivar', 'Reactivar servicio', 'reactivar')
          : menuItem('suspender', 'Suspender servicio', 'rechazar'),
        menuItem('liberar_ip', 'Liberar IP', 'cancelar'),
        menuItem('actualizar_pppoe', 'Reenviar / actualizar PPPoE', 'pppoe'),
        menuItem('test_mikrotik', 'Test conexión MikroTik', 'test'),
      ],
    },
    {
      title: 'Facturación',
      items: [
        menuItem('facturacion', 'Facturación / rescate', 'facturacion'),
        menuItem('historial_pagos', 'Historial de pagos', 'neutral'),
        menuItem('cobrar_productos', 'Cobrar otros productos', 'neutral'),
      ],
    },
    {
      title: 'Soporte',
      items: [menuItem('tickets', 'Historial de tickets', 'tickets')],
    },
    {
      title: 'Peligro',
      items: [
        menuItem('cancelar', 'Cancelar cliente', 'cancelar'),
        menuItem('eliminar', 'Eliminar sistema + MikroTik', 'eliminar'),
      ],
    },
  ]
})

function selectRow(id) {
  if (selectedIds.value.has(id)) {
    selectedIds.value = new Set()
    return
  }
  selectedIds.value = new Set([id])
}

function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

function formatDoc(row) {
  if (!row.documento) return '—'
  return `${(row.tipo_documento ?? 'DNI').toUpperCase()} ${row.documento}`
}

/** Solo número en tabla (sin prefijo DNI/RUC). No altera datos. */
function formatDocTable(row) {
  if (!row?.documento) return '—'
  const v = String(row.documento).trim().replace(/^(DNI|RUC)\s+/i, '')
  return v || '—'
}

function formatModo(v) {
  if (!v) return '—'
  return v === 'prepago' ? 'Prepago' : 'Postpago'
}

function formatTecnologia(v) {
  if (!v) return '—'
  return v === 'pppoe' ? 'PPPoE' : 'SimpleQ'
}

const formatDate = formatDateLima

function stubAction(label) {
  goToast.info(`«${label}» — disponible en la siguiente fase.`)
}

async function refreshConexiones() {
  if (!rows.value.length) return
  conexionLoading.value = true
  rows.value = rows.value.map((r) => ({ ...r, estado_conexion: 'consultando' }))
  try {
    const { data } = await activeClientsApi.conexiones()
    const items = data.data?.items ?? []
    const map = Object.fromEntries(items.map((i) => [i.cliente_id, i.estado_conexion]))
    rows.value = rows.value.map((r) => ({
      ...r,
      estado_conexion: map[r.id] ?? 'offline',
    }))
    lastConexionUpdate.value = data.data?.consulted_at ?? new Date().toISOString()
  } catch {
    rows.value = rows.value.map((r) => ({
      ...r,
      estado_conexion: 'error_rb',
    }))
  } finally {
    conexionLoading.value = false
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await activeClientsApi.list()
    rows.value = (data.data ?? []).map((r) => ({ ...r, estado_conexion: 'consultando' }))
    selectedIds.value = new Set()
  } catch {
    error.value = 'No se pudieron cargar los clientes activos.'
  } finally {
    loading.value = false
  }
  await refreshConexiones()
}

function openModal(type, row = selectedRow.value) {
  if (!row) return
  cancelarForm.value = { retirarMikrotik: false }
  error.value = ''
  modal.value = { type, row }
}

function closeModal() {
  modal.value = null
  actionLoading.value = false
}

async function onRowAction(key, row) {
  if (!row) return
  selectedIds.value = new Set([row.id])

  switch (key) {
    case 'ficha':
      openModal('ficha', row)
      break
    case 'whatsapp':
      openWhatsapp(row.telefono_1)
      break
    case 'mapa':
      router.push(`/clientes/activos/${row.id}/mapa`)
      break
    case 'editar':
    case 'imprimir':
    case 'facturacion':
      router.push({ name: 'FacturasInternas', query: { cliente_id: String(row.id) } })
      break
    case 'historial_pagos':
    case 'cobrar_productos':
      stubAction(key)
      break
    case 'tickets':
      router.push({
        name: 'ClienteActivoDetalle',
        params: { id: row.id },
        query: { tab: 'tickets' },
      })
      break
    case 'suspender':
      openModal('suspender', row)
      break
    case 'reactivar':
      openModal('reactivar', row)
      break
    case 'liberar_ip':
      openModal('liberar_ip', row)
      break
    case 'actualizar_pppoe':
      openModal('actualizar_pppoe', row)
      break
    case 'test_mikrotik':
      await runAction('test_mikrotik', row)
      break
    case 'cancelar':
      openModal('cancelar', row)
      break
    case 'eliminar':
      openModal('eliminar', row)
      break
    default:
      break
  }
}

async function onToolAction(key) {
  if (key === 'columnas_visibles') {
    openColumnsModal()
    return
  }
  if (selectedCount.value !== 1) return
  await onRowAction(key, selectedRow.value)
}

function eliminarSoloSistema(row) {
  if (!row?.id) return true
  if (!row.router?.id && !row.router_id) return true
  const pppoe = String(row.usuario_pppoe || row.servicio || '').trim()
  return !pppoe
}

function validateEliminarCliente(row) {
  if (!row?.id) return 'Cliente inválido.'
  return null
}

function formatEliminarSummary(summary) {
  if (!summary || typeof summary !== 'object') return ''
  const parts = []
  if (summary.prospects) parts.push(`${summary.prospects} prospecto(s)`)
  if (summary.installations) parts.push(`${summary.installations} instalación(es)`)
  if (summary.invoices) parts.push(`${summary.invoices} factura(s)`)
  if (summary.pagos) parts.push(`${summary.pagos} pago(s)`)
  if (summary.clients) parts.push(`${summary.clients} cliente(s)`)
  return parts.length ? ` Se eliminaron: ${parts.join(', ')}.` : ''
}

async function runAction(type, row = modal.value?.row) {
  if (!row) return
  actionLoading.value = true
  error.value = ''
  try {
    let res
    switch (type) {
      case 'suspender':
        res = await activeClientsApi.suspender(row.id)
        break
      case 'reactivar':
        res = await activeClientsApi.reactivar(row.id)
        break
      case 'liberar_ip':
        res = await activeClientsApi.liberarIp(row.id)
        break
      case 'actualizar_pppoe':
        res = await activeClientsApi.actualizarPppoe(row.id)
        break
      case 'test_mikrotik':
        res = await activeClientsApi.testMikrotik(row.id)
        goToast.success(res.data?.data?.connection?.message ?? 'Test de conexión completado.')
        await load()
        closeModal()
        return
      case 'cancelar':
        res = await activeClientsApi.cancelar(row.id, { retirar_mikrotik: cancelarForm.value.retirarMikrotik })
        await load()
        goToast.success(res.data?.message ?? 'Cliente cancelado.')
        closeModal()
        return
      case 'eliminar': {
        const validationError = validateEliminarCliente(row)
        if (validationError) {
          goToast.error(validationError)
          return
        }
        const soloSistema = eliminarSoloSistema(row)
        res = await activeClientsApi.eliminarSistemaMikrotik(row.id, { soloSistema })
        rows.value = rows.value.filter((r) => r.id !== row.id)
        selectedIds.value.delete(row.id)
        await load()
        goToast.success((res.data?.message ?? 'Cliente eliminado correctamente.') + formatEliminarSummary(res.data?.summary))
        closeModal()
        return
      }
      default:
        return
    }
    const updated = res.data?.data
    if (updated) {
      const idx = rows.value.findIndex((r) => r.id === row.id)
      if (idx >= 0) rows.value[idx] = updated
    } else {
      await load()
    }
    goToast.success(res.data?.message ?? 'Acción completada.')
    closeModal()
  } catch (e) {
    if (type === 'eliminar') {
      goToast.apiError(e, 'No se pudo eliminar en MikroTik. El cliente no fue eliminado del sistema.')
    } else {
      goToast.apiError(e, 'No se pudo completar la acción.')
    }
  } finally {
    actionLoading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content clients-module-go" data-module="clients">
    <ModuleHeader
      eyebrow="Clientes"
      title="Listado de Clientes"
      subtitle="Clientes instalados y conectados con MikroTik."
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push('/clientes/registrar')">Registrar Cliente</button>
        <button type="button" class="btn-secondary !text-xs" :disabled="loading || conexionLoading" @click="load">Actualizar</button>
        <span v-if="lastConexionUpdate" class="text-[11px] text-gray-400 whitespace-nowrap">{{ formatConexionUpdated(lastConexionUpdate) }}</span>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error">{{ error }}</div>

    <div class="filters-bar">
      <input v-model="search" type="search" class="input !py-1.5" placeholder="Buscar cliente, IP, documento..." />
      <select v-model="filterEstado" class="input !py-1.5 lg:max-w-[160px]">
        <option value="">Estado servicio</option>
        <option value="activo">Activo</option>
        <option value="suspendido">Suspendido</option>
        <option value="cortado">Cortado</option>
        <option value="moroso">Moroso</option>
      </select>
      <button type="button" class="btn-secondary !text-xs" @click="clearAllFilters">Limpiar</button>
    </div>

    <div class="card-table">
      <div class="toolbar-go toolbar-go--in-card flex-col lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap items-center gap-2">
          <span :class="['clients-selection-hint', { 'clients-selection-hint--active': selectedCount === 1 }]">{{ selectionMessage }}</span>
          <InstallationActionsMenu
            label="Herramientas ▾"
            :sections="toolsMenuSections"
            :disabled="false"
            @action="onToolAction"
          />
          <button type="button" class="btn-secondary !text-xs opacity-60" disabled title="Próximamente">Acción masiva</button>
          <button type="button" class="btn-secondary !text-xs opacity-60" disabled title="Próximamente">Campañas</button>
          <button type="button" class="btn-secondary !text-xs opacity-60" @click="stubAction('Facturación')">Facturación</button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="btn-secondary clients-export-btn" @click="stubAction('CSV')">CSV</button>
          <button type="button" class="btn-secondary clients-export-btn" @click="stubAction('Excel')">Excel</button>
          <button type="button" class="btn-secondary clients-export-btn" @click="stubAction('Imprimir')">Imprimir</button>
          <span class="clients-table-count">{{ tableFilteredRows.length }} cliente(s)</span>
        </div>
      </div>

      <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando clientes...</div>

      <div v-else class="data-table-pro">
        <div class="data-table-pro__scroll">
          <table class="data-table-pro__table">
            <thead>
              <tr class="data-table-pro__head-row">
                <th v-if="isColVisible('sel')" class="w-10">Sel.</th>
                <th v-if="isColVisible('nombre')">Nombre</th>
                <th v-if="isColVisible('estado')">Estado</th>
                <th v-if="isColVisible('deuda')">Deuda</th>
                <th v-if="isColVisible('codigo_pago')">Cód. pago</th>
                <th v-if="isColVisible('telefono')">Teléfono</th>
                <th v-if="isColVisible('documento')">Documento</th>
                <th v-if="isColVisible('servicio')">Servicio</th>
                <th v-if="isColVisible('ip')">IP</th>
                <th v-if="isColVisible('est_comercial')">Est. comercial</th>
                <th v-if="isColVisible('plan')">Plan internet</th>
                <th v-if="isColVisible('modo')">Modo</th>
                <th v-if="isColVisible('costo_mensual')">Costo mensual</th>
                <th v-if="isColVisible('conexion')">Status</th>
                <th v-if="isColVisible('router')">Router</th>
                <th v-if="isColVisible('creado')">Creado</th>
                <th v-if="isColVisible('acciones')" class="data-table-pro__col-actions text-right">Acciones</th>
              </tr>
              <tr class="data-table-pro__filter-row">
                <th v-if="isColVisible('sel')" />
                <th v-if="isColVisible('nombre')"><input v-model="colFilters.nombre" type="text" class="data-table-pro__filter-input" placeholder="Filtrar..." /></th>
                <th v-if="isColVisible('estado')">
                  <select v-model="colFilters.estado" class="data-table-pro__filter-input">
                    <option value="">Todos</option>
                    <option value="activo">Activo</option>
                    <option value="suspendido">Suspendido</option>
                    <option value="cortado">Cortado</option>
                    <option value="moroso">Moroso</option>
                  </select>
                </th>
                <th v-if="isColVisible('deuda')" />
                <th v-if="isColVisible('codigo_pago')"><input v-model="colFilters.codigo_pago" type="text" class="data-table-pro__filter-input" placeholder="Filtrar..." /></th>
                <th v-if="isColVisible('telefono')" />
                <th v-if="isColVisible('documento')"><input v-model="colFilters.documento" type="text" class="data-table-pro__filter-input" placeholder="Filtrar..." /></th>
                <th v-if="isColVisible('servicio')" />
                <th v-if="isColVisible('ip')"><input v-model="colFilters.ip" type="text" class="data-table-pro__filter-input" placeholder="IP..." /></th>
                <th v-if="isColVisible('est_comercial')" />
                <th v-if="isColVisible('plan')"><input v-model="colFilters.plan" type="text" class="data-table-pro__filter-input" placeholder="Plan..." /></th>
                <th v-if="isColVisible('modo')" />
                <th v-if="isColVisible('costo_mensual')" />
                <th v-if="isColVisible('conexion')" />
                <th v-if="isColVisible('router')"><input v-model="colFilters.router" type="text" class="data-table-pro__filter-input" placeholder="Router..." /></th>
                <th v-if="isColVisible('creado')" />
                <th v-if="isColVisible('acciones')" class="data-table-pro__col-actions" />
              </tr>
            </thead>
            <tbody>
              <template v-if="paginatedRows.length">
                <tr
                  v-for="row in paginatedRows"
                  :key="row.id"
                  :class="['data-table-pro__row', { 'data-table-pro__row--selected': selectedIds.has(row.id) }]"
                >
                  <td v-if="isColVisible('sel')">
                    <input
                      type="checkbox"
                      :checked="selectedIds.has(row.id)"
                      :aria-label="`Seleccionar ${row.nombre_razon_social}`"
                      class="rounded border-gray-300 text-primary accent-primary"
                      @change="selectRow(row.id)"
                    />
                  </td>
                  <td v-if="isColVisible('nombre')" class="max-w-[140px]">
                    <RouterLink
                      :to="{ name: 'ClienteActivoDetalle', params: { id: row.id } }"
                      class="client-name-link truncate block"
                      :title="row.nombre_razon_social"
                      @click.stop
                    >
                      {{ row.nombre_razon_social || '—' }}
                    </RouterLink>
                  </td>
                  <td v-if="isColVisible('estado')"><span :class="['badge', serviceBadge(row).cls]">{{ serviceBadge(row).label }}</span></td>
                  <td v-if="isColVisible('deuda')"><span :class="debtBadge(row).cls">{{ debtBadge(row).label }}</span></td>
                  <td v-if="isColVisible('codigo_pago')" class="font-mono text-xs whitespace-nowrap">{{ row.codigo_pago ?? '—' }}</td>
                  <td v-if="isColVisible('telefono')" class="whitespace-nowrap">
                    <span class="client-phone-cell">{{ row.telefono_1 || '—' }}</span>
                  </td>
                  <td v-if="isColVisible('documento')" class="whitespace-nowrap">
                    <span class="client-doc-cell">{{ formatDocTable(row) }}</span>
                  </td>
                  <td v-if="isColVisible('servicio')" class="text-xs font-mono max-w-[110px] truncate" :title="row.servicio">{{ row.servicio ?? '—' }}</td>
                  <td v-if="isColVisible('ip')" class="text-xs font-mono whitespace-nowrap">{{ row.ip_address ?? '—' }}</td>
                  <td v-if="isColVisible('est_comercial')"><span :class="['badge', comercialBadge(row).cls]">{{ comercialBadge(row).label }}</span></td>
                  <td v-if="isColVisible('plan')" class="text-xs max-w-[100px] truncate" :title="row.plan?.nombre">{{ row.plan?.nombre ?? '—' }}</td>
                  <td v-if="isColVisible('modo')" class="text-xs whitespace-nowrap">{{ formatModo(row.modo_cobro) }}</td>
                  <td v-if="isColVisible('costo_mensual')" class="text-xs whitespace-nowrap tabular-nums">{{ formatMoney(row.precio_referencia) }}</td>
                  <td v-if="isColVisible('conexion')"><span :class="['badge', conexionBadge(row).cls]">{{ conexionBadge(row).label }}</span></td>
                  <td v-if="isColVisible('router')" class="text-xs max-w-[90px] truncate" :title="row.router?.name">{{ row.router?.name ?? '—' }}</td>
                  <td v-if="isColVisible('creado')" class="text-xs whitespace-nowrap">{{ formatDate(row.instalado_at ?? row.created_at) }}</td>
                  <td v-if="isColVisible('acciones')" class="data-table-pro__col-actions">
                    <ClientRowActions
                      :sections="rowToolsSections(row)"
                      :phone="row.telefono_1"
                      @action="(key) => onRowAction(key, row)"
                    />
                  </td>
                </tr>
              </template>
              <tr v-else>
                <td :colspan="visibleColumnCount" class="!py-12 !text-center">
                  <p class="text-gray-600 text-sm font-medium">{{ emptyTableMessage?.title }}</p>
                  <p class="text-[11px] text-gray-400 mt-1">{{ emptyTableMessage?.hint }}</p>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="data-table-pro__footer">
          <span>{{ paginationLabel }}</span>
          <div class="flex items-center gap-2">
            <button
              type="button"
              class="btn-secondary !text-[11px] !py-1 !px-2"
              :disabled="page <= 1"
              @click="page = Math.max(1, page - 1)"
            >
              Anterior
            </button>
            <span class="text-gray-600">Página {{ page }} de {{ totalPages }}</span>
            <button
              type="button"
              class="btn-secondary !text-[11px] !py-1 !px-2"
              :disabled="page >= totalPages"
              @click="page = Math.min(totalPages, page + 1)"
            >
              Siguiente
            </button>
          </div>
        </div>
      </div>
    </div>

    <Teleport to="body">
      <div
        v-if="showColumnsModal"
        class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-black/40"
        @click.self="closeColumnsModal"
      >
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 w-full max-w-md" role="dialog" aria-labelledby="columns-modal-title">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <div>
              <h3 id="columns-modal-title" class="text-sm font-bold text-gray-900">Columnas visibles</h3>
              <p class="text-[11px] text-gray-500 mt-0.5">Selecciona qué columnas deseas mostrar en la tabla.</p>
            </div>
            <button type="button" class="text-gray-400 hover:text-gray-600" aria-label="Cerrar" @click="closeColumnsModal">✕</button>
          </div>
          <div class="p-4 max-h-[min(60vh,420px)] overflow-y-auto">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <label
                v-for="col in COLUMN_DEFS"
                :key="col.key"
                :class="[
                  'flex items-center gap-2.5 px-3 py-2 rounded-lg border text-sm cursor-pointer transition-colors',
                  col.locked ? 'border-gray-100 bg-gray-50 cursor-default' : 'border-gray-100 hover:border-primary/20 hover:bg-primary/[0.03]',
                ]"
              >
                <input
                  type="checkbox"
                  class="rounded border-gray-300 text-primary accent-primary shrink-0"
                  :checked="visibleColumns[col.key]"
                  :disabled="col.locked"
                  @change="toggleColumn(col.key)"
                />
                <span :class="col.locked ? 'text-gray-600' : 'text-gray-800'">{{ col.label }}</span>
                <span v-if="col.locked" class="text-[10px] text-gray-400 ml-auto">Fija</span>
              </label>
            </div>
          </div>
          <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap justify-end gap-2">
            <button type="button" class="btn-secondary !text-xs" @click="restoreDefaultColumns">Restaurar por defecto</button>
            <button type="button" class="btn-primary !text-xs" @click="closeColumnsModal">Cerrar</button>
          </div>
        </div>
      </div>
    </Teleport>

    <Teleport to="body">
      <div v-if="modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="closeModal">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 w-full max-w-lg">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <div>
              <template v-if="modal.type === 'eliminar'">
                <h3 class="text-sm font-bold text-gray-900">Eliminar cliente</h3>
              </template>
              <template v-else>
                <p class="text-[11px] text-gray-400 font-mono">{{ modal.row.codigo }}</p>
                <h3 class="text-sm font-bold text-gray-900">{{ modal.row.nombre_razon_social }}</h3>
              </template>
            </div>
            <button type="button" class="text-gray-400 hover:text-gray-600" @click="closeModal">✕</button>
          </div>

          <div v-if="modal.type === 'ficha'" class="p-4 space-y-2 text-sm">
            <div class="grid grid-cols-2 gap-2">
              <div><span class="text-gray-500 text-xs block">Documento</span>{{ formatDoc(modal.row) }}</div>
              <div><span class="text-gray-500 text-xs block">Teléfono</span><WhatsappPhoneLink :phone="modal.row.telefono_1" /></div>
              <div><span class="text-gray-500 text-xs block">Servicio PPPoE</span><span class="font-mono text-xs">{{ modal.row.servicio ?? '—' }}</span></div>
              <div><span class="text-gray-500 text-xs block">IP</span><span class="font-mono text-xs">{{ modal.row.ip_address ?? '—' }}</span></div>
              <div><span class="text-gray-500 text-xs block">Plan</span>{{ modal.row.plan?.nombre ?? '—' }}</div>
              <div><span class="text-gray-500 text-xs block">Router</span>{{ modal.row.router?.name ?? '—' }}</div>
              <div><span class="text-gray-500 text-xs block">Estado servicio</span>{{ serviceBadge(modal.row).label }}</div>
              <div><span class="text-gray-500 text-xs block">Costo ref.</span>{{ formatMoney(modal.row.precio_referencia) }}</div>
              <div><span class="text-gray-500 text-xs block">Fecha instalación</span>{{ formatDate(modal.row.fecha_instalacion ?? modal.row.instalado_at) }}</div>
              <div><span class="text-gray-500 text-xs block">Ciclo facturación</span>{{ modal.row.ciclo_label ?? '—' }}</div>
              <div class="col-span-2" v-if="modal.row.primera_factura">
                <span class="text-gray-500 text-xs block">Primera factura proporcional</span>
                <span class="text-xs">{{ modal.row.primera_factura.periodo_label }} · {{ formatMoney(modal.row.primera_factura.total) }}</span>
                <button
                  v-if="modal.row.primera_factura.factura_id"
                  type="button"
                  class="text-primary text-xs font-medium mt-1 hover:underline block"
                  @click="router.push({ name: 'FacturaDetalle', params: { id: modal.row.primera_factura.factura_id } })"
                >
                  Ver factura
                </button>
              </div>
              <div class="col-span-2 pt-1 border-t border-gray-100">
                <button
                  type="button"
                  class="text-primary text-xs font-medium hover:underline"
                  @click="router.push({ name: 'FacturasInternas', query: { cliente_id: String(modal.row.id) } })"
                >
                  Ver facturas del cliente →
                </button>
              </div>
              <div><span class="text-gray-500 text-xs block">Estado facturación</span>{{ modal.row.facturacion_activa ? 'Activa' : 'Inactiva' }}</div>
            </div>
          </div>

          <div v-else-if="modal.type === 'suspender'" class="p-4">
            <p class="text-sm text-gray-700">¿Deseas suspender el servicio de este cliente?</p>
            <p class="text-[11px] text-gray-400 mt-2">Se agregará la IP a la address-list de corte. No se elimina el PPPoE.</p>
          </div>

          <div v-else-if="modal.type === 'reactivar'" class="p-4">
            <p class="text-sm text-gray-700">¿Deseas reactivar el servicio de este cliente?</p>
            <p class="text-[11px] text-gray-400 mt-2">Se quitará la IP de la address-list de suspensión.</p>
          </div>

          <div v-else-if="modal.type === 'liberar_ip'" class="p-4">
            <p class="text-sm text-orange-700 bg-orange-50 border border-orange-100 rounded-xl px-3 py-2">Esta acción liberará la IP del cliente. ¿Continuar?</p>
          </div>

          <div v-else-if="modal.type === 'actualizar_pppoe'" class="p-4">
            <p class="text-sm text-gray-700">¿Deseas actualizar el PPPoE en MikroTik con los datos actuales del cliente?</p>
          </div>

          <div v-else-if="modal.type === 'cancelar'" class="p-4 space-y-3">
            <p class="text-sm text-gray-700">El cliente pasará a estado <strong>Cancelada</strong>.</p>
            <label class="flex items-center gap-2 text-sm cursor-pointer">
              <input v-model="cancelarForm.retirarMikrotik" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" />
              También retirar de MikroTik y liberar IP
            </label>
          </div>

          <div v-else-if="modal.type === 'eliminar'" class="p-4 space-y-4">
            <div class="inline-flex items-center gap-2 rounded-lg bg-gray-50 border border-gray-100 px-3 py-1.5 text-xs">
              <span class="font-mono text-gray-500">{{ modal.row.codigo }}</span>
              <span class="text-gray-300">·</span>
              <span class="font-semibold text-gray-900">{{ modal.row.nombre_razon_social }}</span>
            </div>

            <div class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
              <div><span class="text-gray-500 text-xs block">DNI</span>{{ formatDoc(modal.row) }}</div>
              <div><span class="text-gray-500 text-xs block">IP fija</span><span class="font-mono text-xs">{{ modal.row.ip_address ?? '—' }}</span></div>
              <div><span class="text-gray-500 text-xs block">Router</span>{{ modal.row.router?.name ?? '—' }}</div>
              <div><span class="text-gray-500 text-xs block">Usuario PPPoE</span><span class="font-mono text-xs">{{ modal.row.usuario_pppoe || modal.row.servicio || '—' }}</span></div>
            </div>

            <p v-if="error && modal.type === 'eliminar'" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-xl px-3 py-2">{{ error }}</p>

            <p class="text-sm text-gray-700">
              <template v-if="eliminarSoloSistema(modal.row)">
                Esta acción eliminará el cliente del sistema y todos sus datos relacionados (instalación, facturas, pagos y prospecto en portal vendedora).
              </template>
              <template v-else>
                Esta acción eliminará el cliente del sistema, su usuario PPPoE en MikroTik y todos los datos relacionados (instalación, facturas, pagos y prospecto en portal vendedora).
              </template>
            </p>

            <p class="text-sm font-medium text-red-700 bg-red-50 border border-red-100 rounded-xl px-3 py-2">
              Esta acción es irreversible.
            </p>

            <div class="rounded-xl border border-red-100 bg-red-50/60 px-3 py-3 text-sm text-red-900">
              <p class="font-medium mb-2">Se realizará:</p>
              <ul class="space-y-1 text-[13px] list-disc pl-4 marker:text-red-300">
                <li>Eliminar cliente del sistema.</li>
                <li v-if="!eliminarSoloSistema(modal.row)">Eliminar usuario PPPoE en MikroTik.</li>
                <li>Liberar IP fija asociada.</li>
                <li>Eliminar instalación, facturas, pagos y evidencias relacionadas.</li>
                <li>Eliminar prospecto del portal vendedora si existe.</li>
              </ul>
            </div>
          </div>

          <div class="px-4 py-3 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" class="btn-secondary !text-xs" @click="closeModal">Cancelar</button>
            <button
              v-if="modal.type === 'eliminar'"
              type="button"
              class="btn-danger !text-xs !py-2 !px-4"
              :disabled="actionLoading"
              @click="runAction('eliminar')"
            >
              {{ actionLoading ? 'Eliminando...' : 'Sí, eliminar cliente' }}
            </button>
            <button
              v-else-if="modal.type !== 'ficha'"
              type="button"
              class="btn-primary !text-xs"
              :disabled="actionLoading"
              @click="runAction(modal.type)"
            >
              {{ actionLoading ? 'Procesando...' : 'Confirmar' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.badge {
  @apply inline-flex px-1.5 py-0.5 rounded text-[10px] font-medium;
}
.badge-green { @apply bg-green-50 text-green-700 border border-green-100; }
.badge-amber { @apply bg-amber-50 text-amber-700 border border-amber-100; }
.badge-red { @apply bg-red-50 text-red-700 border border-red-100; }
.badge-neutral { @apply bg-gray-50 text-gray-600 border border-gray-100; }

.badge-debt {
  @apply inline-block px-1 py-px rounded text-[10px] font-semibold leading-none whitespace-nowrap;
  background-color: #e53935;
  color: #fff;
  border: none;
}

.badge-debt-zero {
  @apply inline-block text-[10px] font-medium text-gray-500 leading-none;
  background: none;
  border: none;
  padding: 0;
}

.btn-danger {
  @apply inline-flex items-center justify-center rounded-xl bg-primary text-white font-semibold
    hover:bg-primary/90 transition-colors disabled:opacity-50 disabled:cursor-not-allowed;
}

.client-name-link {
  font-size: var(--fs-sm);
  font-weight: 600;
  color: var(--go-primary-deep);
  @apply no-underline transition-colors;
}

.client-name-link:hover {
  color: var(--go-primary);
  @apply underline;
}

.client-phone-cell {
  font-size: var(--fs-sm);
  font-weight: 400;
  color: var(--go-text-muted);
}

.client-doc-cell {
  font-size: var(--fs-sm);
  font-weight: 400;
  color: var(--go-text-muted);
  font-variant-numeric: tabular-nums;
}
</style>
