<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import InstallationActionsMenu from '@/components/instalaciones/InstallationActionsMenu.vue'
import InstallationStatusBadge from '@/components/instalaciones/InstallationStatusBadge.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import InstalacionesSolicitudesTecnicos from '@/components/instalaciones/InstalacionesSolicitudesTecnicos.vue'
import TecnicoAltaCard from '@/components/tecnico/TecnicoAltaCard.vue'
import installationsApi from '@/services/installations'
import tecnicoApi from '@/services/tecnico'
import tecnicoInstalacion from '@/services/tecnicoInstalacion'
import api from '@/services/api'
import { useAuthStore } from '@/store/auth'
import { formatDateLima } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'
import {
  INSTALLATION_BUCKETS,
  resolveInstallationBucket,
  displayInstallationEstado,
  matchesInstallationBucket,
} from '@/lib/installationBuckets'
import {
  installationListRowToAltaCard,
  installationCardVariant,
} from '@/utils/tecnicoAltaCard'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const tecnicoMode = computed(() => Boolean(route.meta.tecnicoMode))
const activeBucket = computed(() => (tecnicoMode.value ? 'solicitudes' : resolveInstallationBucket(route)))
const bucketMeta = computed(() => INSTALLATION_BUCKETS[activeBucket.value] ?? INSTALLATION_BUCKETS.solicitudes)
const isPendientesTray = computed(() => !tecnicoMode.value && activeBucket.value === 'solicitudes')
const pageTitle = computed(() => {
  if (tecnicoMode.value) return 'Mis instalaciones'
  if (isPendientesTray.value) return 'Pendientes de instalación'
  return bucketMeta.value.title
})
const tecnicoJornadaStats = ref(null)

const tecnicoEnCurso = computed(() => {
  const s = tecnicoJornadaStats.value ?? {}
  return (s.en_camino ?? 0) + (s.en_proceso ?? 0)
})

const tecnicoHighlights = computed(() => {
  const s = tecnicoJornadaStats.value ?? {}
  return [
    { key: 'hoy', label: 'Hoy', value: s.asignadas_hoy ?? 0, tone: 'blue', period: 'hoy' },
    { key: 'curso', label: 'En curso', value: tecnicoEnCurso.value, tone: 'indigo', estado: 'en_curso' },
    { key: 'listas', label: 'Listas hoy', value: s.finalizadas_dia ?? 0, tone: 'green', estado: 'finalizadas', period: 'hoy' },
  ]
})

const tecnicoJornadaChips = computed(() => {
  const s = tecnicoJornadaStats.value ?? {}
  return [
    { key: 'pendientes', label: 'Pendientes', value: s.pendientes ?? 0, estado: 'por_hacer' },
    { key: 'en_camino', label: 'En camino', value: s.en_camino ?? 0, estado: 'en_curso' },
    { key: 'en_proceso', label: 'En proceso', value: s.en_proceso ?? 0, estado: 'en_curso' },
    { key: 'observadas', label: 'Observadas', value: s.observadas ?? 0, estado: 'observadas' },
  ]
})

const hasTecnicoActiveFilters = computed(
  () =>
    Boolean(search.value.trim())
    || tecnicoEstadoFilter.value !== 'todas'
    || tecnicoPeriodFilter.value !== 'todos'
    || tecnicoSort.value !== 'prioridad',
)

const pageSubtitle = computed(() => {
  if (tecnicoMode.value) return ''
  if (isPendientesTray.value) return 'Instalaciones por asignar y solicitudes de técnicos por aprobar.'
  return bucketMeta.value.subtitle
})
const listBasePath = computed(() => (tecnicoMode.value ? '/tecnico/instalaciones' : '/instalaciones'))
const canAdminPurge = computed(() => !tecnicoMode.value && (auth.isAdmin || auth.isSupervisor))
const DELETE_ALL_PHRASE = 'ELIMINAR TODO'

const rows = ref([])
const catalogTecnicos = ref([])
const pendingSummary = ref({ pendientes_count: 0, items: [] })
const loading = ref(true)
const error = ref('')
const showFilters = ref(true)
const selectedIds = ref(new Set())
const modal = ref(null)
const actionLoading = ref(false)

const search = ref('')
const filterTecnico = ref('')
const filterTecnologia = ref('')
const periodFilter = ref('todos')
const dateFrom = ref('')
const dateTo = ref('')

const tecnicoEstadoFilter = ref('todas')
const tecnicoPeriodFilter = ref('todos')
const tecnicoSort = ref('prioridad')

const tecnicoEstadoTabs = [
  { key: 'todas', label: 'Todas' },
  { key: 'por_hacer', label: 'Por hacer' },
  { key: 'en_curso', label: 'En curso' },
  { key: 'observadas', label: 'Observadas' },
  { key: 'finalizadas', label: 'Listas' },
]

const tecnicoPeriodTabs = [
  { key: 'todos', label: 'Todas' },
  { key: 'hoy', label: 'Hoy' },
  { key: 'semana', label: 'Semana' },
]

const tecnicoSortTabs = [
  { key: 'prioridad', label: 'Prioridad' },
  { key: 'fecha', label: 'Fecha' },
]

const atenderForm = reactive({
  factibilidad: 'pendiente',
  cobertura: false,
  tecnico_id: '',
  fecha: '',
  hora_inicio: '09:00',
  hora_fin: '11:00',
  notas: '',
})

const reprogramarForm = reactive({ fecha: '', hora_inicio: '09:00', hora_fin: '11:00', motivo: '' })
const rechazarForm = reactive({ motivo: '' })
const cancelarForm = reactive({ confirmado: false, motivo: '' })

const periodOptions = [
  { value: 'todos', label: 'Todos' },
  { value: 'hoy', label: 'Hoy' },
  { value: 'semana', label: 'Esta semana' },
  { value: 'mes', label: 'Este mes' },
  { value: '7d', label: 'Últimos 7 días' },
  { value: '30d', label: 'Últimos 30 días' },
  { value: 'sin_programar', label: 'Sin programar' },
  { value: 'rango', label: 'Rango' },
]

const ACTION_ICONS = {
  ficha: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
  atender: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5"/></svg>',
  reprogramar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
  rechazar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>',
  cancelar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>',
  eliminar: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>',
  bloqueada: '<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>',
}

function menuItem(key, label, tone) {
  return { key, label, tone, icon: ACTION_ICONS[key] ?? '' }
}

function displayEstado(row) {
  return displayInstallationEstado(row)
}

function estadoTone(row) {
  const map = {
    Pendiente: 'pendiente',
    Programada: 'programada',
    'En camino': 'en_camino',
    'En proceso': 'en_proceso',
    Observado: 'observado',
    Finalizado: 'finalizado',
    Instalada: 'instalada',
    Completada: 'completada',
    Rechazada: 'rechazada',
    Cancelada: 'cancelada',
  }
  return map[displayEstado(row)] ?? 'neutral'
}

function isOperativo(row) {
  const e = displayEstado(row)
  return e === 'Pendiente' || e === 'Programada'
}

function hasAssignedTechnician(row) {
  return Boolean(row.installation?.tecnico?.id ?? row.installation?.tecnico_id ?? row.tecnico_id)
}

function summaryItemAsRow(item) {
  return {
    id: item.id,
    codigo: item.codigo,
    ot_code: item.ot_code,
    nombre_razon_social: item.nombre_razon_social,
    estado: item.estado,
    installation: {
      estado: item.installation_estado ?? item.installation?.estado,
      fecha_programada: item.programada,
      hora_inicio: item.hora_inicio,
      tecnico: item.tecnico ?? item.installation?.tecnico ?? null,
      tecnico_id: item.tecnico_id ?? item.installation?.tecnico?.id ?? null,
    },
  }
}

function canTechnicianStart(row) {
  return tecnicoMode.value && isOperativo(row) && hasAssignedTechnician(row)
}

function primaryActionLabel(row) {
  if (canTechnicianStart(row)) return 'Iniciar'
  if (tecnicoMode.value) return 'Continuar'
  return 'Ver detalle'
}

function isCompletedInstallation(row) {
  const e = displayEstado(row)
  return ['Instalada', 'Completada', 'Finalizado'].includes(e)
}

function getMenuSections(row) {
  const e = displayEstado(row)

  if (tecnicoMode.value) {
    if (['Instalada', 'Completada', 'Finalizado'].includes(e)) {
      return [{ title: 'Gestión', items: [menuItem('ficha', 'Ver detalle', 'ficha')] }]
    }
    return [{
      title: 'Gestión',
      items: [
        menuItem('ficha', 'Ver detalle', 'ficha'),
        menuItem('atender', e === 'Pendiente' || e === 'Programada' ? 'Atender' : 'Continuar', 'atender'),
      ],
    }]
  }

  if (e === 'Finalizado') {
    return [{
      title: 'Gestión',
      items: [
        menuItem('ficha', 'Ficha', 'ficha'),
        menuItem('atender', 'Completar activación', 'atender'),
      ],
    }]
  }

  if (['En camino', 'En proceso', 'Observado'].includes(e)) {
    return [
      {
        title: 'Gestión',
        items: [menuItem('ficha', 'Ficha', 'ficha')],
      },
      {
        title: 'Peligro',
        items: [menuItem('eliminar', 'Eliminar', 'eliminar')],
      },
    ]
  }

  if (e === 'Instalada' || e === 'Completada') {
    return [{
      title: 'Gestión',
      items: [
        menuItem('ficha', 'Ficha', 'ficha'),
        { key: 'bloqueada', label: 'Bloqueada', tone: 'muted', disabled: true, icon: ACTION_ICONS.bloqueada },
      ],
    }]
  }

  if (e === 'Rechazada' || e === 'Cancelada') {
    return [
      { title: 'Gestión', items: [menuItem('ficha', 'Ficha', 'ficha')] },
      { title: 'Peligro', items: [menuItem('eliminar', 'Eliminar', 'eliminar')] },
    ]
  }

  return [
    {
      title: 'Gestión',
      items: [
        menuItem('ficha', 'Ficha', 'ficha'),
        menuItem('atender', 'Atender', 'atender'),
        menuItem('reprogramar', 'Reprogramar', 'neutral'),
      ],
    },
    {
      title: 'Decisión',
      items: [
        menuItem('rechazar', 'Rechazar', 'rechazar'),
        menuItem('cancelar', 'Cancelar', 'cancelar'),
      ],
    },
    {
      title: 'Peligro',
      items: [menuItem('eliminar', 'Eliminar', 'eliminar')],
    },
  ]
}

function onToolbarAction(actionKey) {
  if (!selectedRow.value || actionKey === 'bloqueada') return
  openAction(actionKey, selectedRow.value)
}

function parseDate(value) {
  if (!value) return null
  const d = new Date(value.includes('T') ? value : `${value}T12:00:00`)
  return Number.isNaN(d.getTime()) ? null : d
}

function startOfDay(d) {
  const x = new Date(d)
  x.setHours(0, 0, 0, 0)
  return x
}

function rowDate(row) {
  const inst = row.installation
  return parseDate(inst?.fecha_programada ?? inst?.fecha) ?? parseDate(row.created_at)
}

function matchesPeriod(row) {
  const d = rowDate(row)
  if (!d && periodFilter.value === 'sin_programar') return true
  if (!d) return periodFilter.value === 'todos' || periodFilter.value === 'sin_programar'

  const today = startOfDay(new Date())
  const diffDays = Math.floor((today - startOfDay(d)) / 86400000)

  switch (periodFilter.value) {
    case 'todos': return true
    case 'hoy': return diffDays === 0
    case 'semana': {
      const weekStart = new Date(today)
      weekStart.setDate(today.getDate() - today.getDay())
      return d >= weekStart
    }
    case 'mes':
      return d.getMonth() === today.getMonth() && d.getFullYear() === today.getFullYear()
    case '7d': return diffDays >= 0 && diffDays <= 6
    case '30d': return diffDays >= 0 && diffDays <= 29
    case 'sin_programar': return !(row.installation?.fecha_programada ?? row.installation?.fecha)
    case 'rango': {
      const from = dateFrom.value ? parseDate(dateFrom.value) : null
      const to = dateTo.value ? parseDate(dateTo.value) : null
      if (from && d < startOfDay(from)) return false
      if (to) {
        const end = startOfDay(to)
        end.setHours(23, 59, 59, 999)
        if (d > end) return false
      }
      return Boolean(from || to)
    }
    default: return true
  }
}

function matchesTecnicoEstado(row) {
  const e = displayEstado(row)
  switch (tecnicoEstadoFilter.value) {
    case 'por_hacer':
      return ['Pendiente', 'Programada'].includes(e)
    case 'en_curso':
      return ['En camino', 'En proceso'].includes(e)
    case 'observadas':
      return e === 'Observado'
    case 'finalizadas':
      return ['Instalada', 'Completada', 'Finalizado'].includes(e)
    default:
      return true
  }
}

function matchesTecnicoPeriod(row) {
  if (tecnicoPeriodFilter.value === 'todos') return true
  const d = rowDate(row)
  if (!d) return false
  const today = startOfDay(new Date())
  if (tecnicoPeriodFilter.value === 'hoy') {
    return startOfDay(d).getTime() === today.getTime()
  }
  if (tecnicoPeriodFilter.value === 'semana') {
    const weekStart = new Date(today)
    weekStart.setDate(today.getDate() - today.getDay())
    return d >= weekStart
  }
  return true
}

function tecnicoEstadoSortRank(row) {
  const order = {
    'En camino': 0,
    'En proceso': 1,
    Observado: 2,
    Programada: 3,
    Pendiente: 4,
    Finalizado: 5,
    Completada: 6,
    Instalada: 7,
    Rechazada: 8,
    Cancelada: 9,
  }
  return order[displayEstado(row)] ?? 10
}

function tecnicoRowsAfterSearchPeriod(list) {
  const q = search.value.trim().toLowerCase()
  return list.filter((row) => {
    if (q) {
      const haystack = [
        row.nombre_razon_social,
        row.documento,
        row.telefono_1,
        row.codigo,
        row.ot_code,
        row.installation?.ot_code,
        row.direccion,
      ].join(' ').toLowerCase()
      if (!haystack.includes(q)) return false
    }
    if (!matchesTecnicoPeriod(row)) return false
    return true
  })
}

const tecnicoTabCounts = computed(() => {
  const base = tecnicoRowsAfterSearchPeriod(rows.value)
  return {
    todas: base.length,
    por_hacer: base.filter((r) => ['Pendiente', 'Programada'].includes(displayEstado(r))).length,
    en_curso: base.filter((r) => ['En camino', 'En proceso'].includes(displayEstado(r))).length,
    observadas: base.filter((r) => displayEstado(r) === 'Observado').length,
    finalizadas: base.filter((r) => ['Instalada', 'Completada', 'Finalizado'].includes(displayEstado(r))).length,
  }
})

function applyTecnicoHighlight(item) {
  if (item.estado) tecnicoEstadoFilter.value = item.estado
  if (item.period) tecnicoPeriodFilter.value = item.period
}

function clearTecnicoFilters() {
  search.value = ''
  tecnicoEstadoFilter.value = 'todas'
  tecnicoPeriodFilter.value = 'todos'
  tecnicoSort.value = 'prioridad'
}

const tecnicos = computed(() => {
  const names = new Set(['Sin asignar'])
  rows.value.forEach((r) => {
    const name = r.installation?.tecnico?.name
    if (name) names.add(name)
  })
  return [...names].sort((a, b) => (a === 'Sin asignar' ? -1 : a.localeCompare(b)))
})

function canShowTechnicianAction(row) {
  const e = displayEstado(row)
  return !['Instalada', 'Completada', 'Finalizado', 'Rechazada', 'Cancelada'].includes(e)
}

const tecnicoCardRows = computed(() =>
  filteredRows.value.map((row) => ({
    ...installationListRowToAltaCard(row, displayEstado),
    _variant: installationCardVariant(displayEstado(row)),
    _actionLabel: primaryActionLabel(row),
    _showAction: canShowTechnicianAction(row),
  })),
)

function onTecnicoCardAction(cardRow) {
  const row = filteredRows.value.find((r) => r.id === cardRow.client_id)
  if (!row) return
  if (canTechnicianStart(row)) {
    iniciarInstalacion(row)
  } else {
    goToAtender(row)
  }
}

const filteredRows = computed(() => {
  const q = search.value.trim().toLowerCase()
  let list = rows.value.filter((row) => {
    if (!tecnicoMode.value && !matchesInstallationBucket(row, activeBucket.value)) return false
    if (q) {
      const haystack = [row.nombre_razon_social, row.documento, row.telefono_1, row.codigo, row.ot_code, row.installation?.ot_code].join(' ').toLowerCase()
      if (!haystack.includes(q)) return false
    }
    if (filterTecnico.value && row.installation?.tecnico?.name !== filterTecnico.value) return false
    if (filterTecnologia.value && row.tecnologia !== filterTecnologia.value) return false
    if (tecnicoMode.value) {
      if (!matchesTecnicoEstado(row)) return false
      if (!matchesTecnicoPeriod(row)) return false
    } else if (!matchesPeriod(row)) {
      return false
    }
    return true
  })

  if (tecnicoMode.value) {
    list = [...list]
    if (tecnicoSort.value === 'prioridad') {
      list.sort((a, b) => tecnicoEstadoSortRank(a) - tecnicoEstadoSortRank(b))
    } else {
      list.sort((a, b) => {
        const da = rowDate(a)?.getTime() ?? Number.MAX_SAFE_INTEGER
        const db = rowDate(b)?.getTime() ?? Number.MAX_SAFE_INTEGER
        return da - db
      })
    }
  }

  return list
})

const pendingWithoutTechnicianRows = computed(() =>
  filteredRows.value.filter((row) => !hasAssignedTechnician(row)),
)

const stats = computed(() => {
  const base = filteredRows.value
  const today = startOfDay(new Date())
  return {
    total: base.length,
    pendientes: base.filter((r) => displayEstado(r) === 'Pendiente').length,
    programadas: base.filter((r) => ['Programada', 'En camino', 'En proceso'].includes(displayEstado(r))).length,
    instaladas: base.filter((r) => ['Instalada', 'Completada', 'Finalizado'].includes(displayEstado(r))).length,
    rechazadas: base.filter((r) => displayEstado(r) === 'Rechazada').length,
    hoy: base.filter((r) => {
      const d = rowDate(r)
      return d && startOfDay(d).getTime() === today.getTime()
    }).length,
  }
})

const selectedCount = computed(() => selectedIds.value.size)

const selectedRow = computed(() => {
  if (selectedIds.value.size !== 1) return null
  const id = [...selectedIds.value][0]
  return filteredRows.value.find((r) => r.id === id) ?? rows.value.find((r) => r.id === id) ?? null
})

const selectionMessage = computed(() => {
  if (selectedCount.value === 0) return 'Selecciona una instalación primero.'
  if (selectedCount.value === 1) return '1 seleccionado'
  return 'Selecciona solo una instalación para usar estas acciones.'
})

const actionsMenuDisabled = computed(() => selectedCount.value !== 1)

const toolbarMenuSections = computed(() =>
  selectedRow.value ? getMenuSections(selectedRow.value) : [],
)

function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

function formatDoc(row) {
  if (!row.documento) return '—'
  return `${(row.tipo_documento ?? '').toUpperCase()} ${row.documento}`
}

function formatTecnologia(v) {
  if (!v) return '—'
  return v === 'pppoe' ? 'PPPoE' : 'SimpleQ'
}

function formatProgramada(row) {
  const inst = row.installation
  const fecha = inst?.fecha_programada ?? inst?.fecha
  if (!fecha) return '—'
  const dateStr = formatDateLima(fecha)
  if (inst?.turno_label) return `${dateStr} · ${inst.turno_label}`
  if (inst?.hora_inicio) return `${dateStr} ${inst.hora_inicio}`
  return dateStr
}

function formatDireccion(v) {
  if (!v) return '—'
  return v.length > 32 ? `${v.slice(0, 32)}…` : v
}

function selectRow(id) {
  if (selectedIds.value.has(id)) {
    selectedIds.value = new Set()
    return
  }
  selectedIds.value = new Set([id])
}

function clearFilters() {
  search.value = ''
  filterTecnico.value = ''
  filterTecnologia.value = ''
  periodFilter.value = 'todos'
  dateFrom.value = ''
  dateTo.value = ''
  if (tecnicoMode.value) clearTecnicoFilters()
}

function resetActionForms(row) {
  const fechaProgramada = row.installation?.fecha_programada ?? row.installation?.fecha ?? ''
  const fechaVentas = row.fecha_tentativa_ventas_iso ?? ''
  Object.assign(atenderForm, {
    factibilidad: 'pendiente',
    cobertura: false,
    tecnico_id: row.installation?.tecnico?.id ?? '',
    fecha: fechaProgramada || fechaVentas,
    hora_inicio: row.installation?.hora_inicio ?? '09:00',
    hora_fin: row.installation?.hora_fin ?? '11:00',
    notas: '',
  })
  Object.assign(reprogramarForm, {
    fecha: fechaProgramada || fechaVentas,
    hora_inicio: row.installation?.hora_inicio ?? '09:00',
    hora_fin: row.installation?.hora_fin ?? '11:00',
    motivo: '',
  })
  rechazarForm.motivo = ''
  cancelarForm.confirmado = false
  cancelarForm.motivo = ''
}

async function goToAtender(row) {
  const base = `${listBasePath.value}/${row.id}`
  if (!tecnicoMode.value) {
    router.push(`${base}/atender`)
    return
  }
  try {
    const { data: res } = await tecnicoInstalacion.fase(row.id)
    router.push(res.data?.path ?? `${base}/evidencias`)
  } catch {
    const ready = row.installation?.evidencias_campo_at
    router.push(ready ? `${base}/atender` : `${base}/evidencias`)
  }
}

function openAction(type, row) {
  if (type === 'atender') {
    if (canTechnicianStart(row)) {
      iniciarInstalacion(row)
    } else {
      goToAtender(row)
    }
    return
  }
  if (tecnicoMode.value && type === 'ficha') {
    goToAtender(row)
    return
  }
  if (type === 'eliminar' && isCompletedInstallation(row)) {
    modal.value = { type: 'eliminar_bloqueado', row }
    return
  }
  resetActionForms(row)
  modal.value = { type, row }
}

async function iniciarInstalacion(row) {
  error.value = ''
  actionLoading.value = true
  try {
    if (!tecnicoMode.value) {
      goToAtender(row)
      return
    }
    const instEstado = row.installation?.estado
    if (!['finalizado', 'completado'].includes(instEstado)) {
      await installationsApi.iniciar(row.id)
    }
    goToAtender(row)
  } catch (e) {
    goToast.apiError(e, 'No se pudo iniciar la instalación.')
  } finally {
    actionLoading.value = false
  }
}

function closeModal() {
  modal.value = null
  actionLoading.value = false
}

async function confirmEliminar() {
  if (!modal.value?.row) return
  actionLoading.value = true
  error.value = ''
  try {
    await installationsApi.eliminar(modal.value.row.id)
    closeModal()
    goToast.success('Instalación eliminada correctamente.')
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo eliminar la instalación.')
  } finally {
    actionLoading.value = false
  }
}

function openAdminPurge(row) {
  modal.value = { type: 'eliminar_completo', row }
}

function openDeleteAll() {
  deleteAllPhrase.value = ''
  modal.value = { type: 'eliminar_todos' }
}

const deleteAllPhrase = ref('')

async function confirmAdminPurge() {
  if (!modal.value?.row) return
  actionLoading.value = true
  error.value = ''
  try {
    const row = modal.value.row
    const installationId = row.installation?.id ?? row.installation_id ?? null
    await installationsApi.eliminarConCliente({
      installationId,
      clientId: row.id,
    })
    closeModal()
    goToast.success('Instalación, cliente y registros relacionados eliminados correctamente.')
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo eliminar la instalación y el cliente.')
  } finally {
    actionLoading.value = false
  }
}

async function confirmDeleteAll() {
  if (deleteAllPhrase.value.trim() !== DELETE_ALL_PHRASE) {
    error.value = 'Debes escribir exactamente ELIMINAR TODO para continuar.'
    return
  }
  actionLoading.value = true
  error.value = ''
  try {
    const { data } = await installationsApi.eliminarTodosConClientes(deleteAllPhrase.value.trim())
    closeModal()
    const total = Object.values(data.summary ?? {}).reduce((sum, n) => sum + Number(n || 0), 0)
    goToast.success(`Limpieza completada. ${total} registro(s) afectado(s).`)
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo eliminar todas las instalaciones.')
  } finally {
    actionLoading.value = false
  }
}

async function submitAction(type) {
  if (!modal.value?.row) return
  actionLoading.value = true
  error.value = ''
  const clientId = modal.value.row.id

  try {
    if (type === 'atender') {
      await installationsApi.programar(clientId, {
        factibilidad: atenderForm.factibilidad,
        cobertura_verificada: atenderForm.cobertura,
        tecnico_id: atenderForm.tecnico_id || null,
        fecha_programada_instalacion: atenderForm.fecha || null,
        hora_inicio: atenderForm.hora_inicio,
        hora_fin: atenderForm.hora_fin,
        notas: atenderForm.notas,
      })
      goToast.success('Pre-instalación registrada correctamente.')
    } else if (type === 'reprogramar') {
      if (!reprogramarForm.fecha) {
        error.value = 'Indique la nueva fecha.'
        return
      }
      await installationsApi.reprogramar(clientId, reprogramarForm)
      goToast.success('Instalación reprogramada.')
    } else if (type === 'rechazar') {
      await installationsApi.rechazar(clientId, rechazarForm.motivo.trim())
      goToast.success('Solicitud rechazada.')
    } else if (type === 'cancelar') {
      await installationsApi.cancelar(clientId, {
        motivo: cancelarForm.motivo,
        confirmado: true,
      })
      goToast.success('Solicitud cancelada.')
    }
    closeModal()
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo completar la acción.')
  } finally {
    actionLoading.value = false
  }
}

async function loadCatalog() {
  if (tecnicoMode.value) return
  try {
    const { data } = await api.get('/clients/catalog')
    catalogTecnicos.value = data.tecnicos ?? []
  } catch {
    catalogTecnicos.value = []
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    if (tecnicoMode.value) {
      const params = {}
      const q = search.value.trim()
      if (q) params.q = q
      const [listRes, summaryRes, resumenRes] = await Promise.all([
        tecnicoApi.listInstalaciones(params),
        installationsApi.summary().catch(() => ({ data: { data: { pendientes_count: 0, items: [] } } })),
        tecnicoApi.resumen().catch(() => ({ data: { data: null } })),
      ])
      rows.value = listRes.data?.data ?? []
      pendingSummary.value = summaryRes.data?.data ?? summaryRes.data ?? { pendientes_count: 0, items: [] }
      tecnicoJornadaStats.value = resumenRes.data?.data ?? null
    } else {
      const listParams = { bucket: activeBucket.value }
      const [listRes, summaryRes] = await Promise.all([
        installationsApi.list(listParams),
        installationsApi.summary().catch(() => ({ data: { data: { pendientes_count: 0, items: [] } } })),
      ])
      rows.value = listRes.data?.data ?? listRes.data ?? []
      pendingSummary.value = summaryRes.data?.data ?? summaryRes.data ?? { pendientes_count: 0, items: [] }
    }
    selectedIds.value = new Set()
  } catch {
    error.value = 'No se pudieron cargar las instalaciones.'
  } finally {
    loading.value = false
  }
}

function applyTecnicoTabFromRoute() {
  if (!tecnicoMode.value) return
  const tab = String(route.query.tab ?? '').trim()
  if (tab && tecnicoEstadoTabs.some((item) => item.key === tab)) {
    tecnicoEstadoFilter.value = tab
  }
}

onMounted(async () => {
  await loadCatalog()
  applyTecnicoTabFromRoute()
  await load()
})

watch(
  () => route.query.tab,
  () => {
    if (tecnicoMode.value) applyTecnicoTabFromRoute()
  },
)

watch(
  () => route.path,
  (path, prev) => {
    if (path !== prev && (path.startsWith('/instalaciones') || path.startsWith('/tecnico/instalaciones'))) {
      load()
    }
  },
)

watch(
  () => route.path,
  (path, prev) => {
    if (path !== prev && path.startsWith('/instalaciones')) {
      load()
    }
  },
)
</script>

<template>
  <div class="page-content" :class="{ 'tecnico-module tecnico-module--wide tecnico-instalaciones': tecnicoMode }" data-module="app">
    <ModuleHeader
      :eyebrow="tecnicoMode ? 'Portal técnico' : 'Instalaciones'"
      :title="pageTitle"
      :subtitle="pageSubtitle"
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push(tecnicoMode ? '/tecnico/inicio' : '/dashboard')">
          {{ tecnicoMode ? 'Dashboard' : 'Inicio' }}
        </button>
        <RouterLink
          v-if="tecnicoMode"
          to="/tecnico/solicitar-altas"
          class="btn-primary !text-xs !no-underline"
        >
          Solicitar altas
        </RouterLink>
        <button type="button" class="btn-secondary !text-xs" :disabled="loading" @click="load">Actualizar</button>
        <button
          v-if="!tecnicoMode"
          type="button"
          class="btn-secondary !text-xs"
          @click="showFilters = !showFilters"
        >
          {{ showFilters ? 'Ocultar filtros' : 'Filtros' }}
        </button>
        <button
          v-if="canAdminPurge"
          type="button"
          class="btn-danger !text-xs"
          :disabled="loading || actionLoading || !rows.length"
          @click="openDeleteAll"
        >
          Eliminar todos
        </button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error">{{ error }}</div>

    <template v-if="isPendientesTray">
      <div v-show="showFilters" class="filters-bar mb-3">
        <input v-model="search" type="search" class="input !py-1.5" placeholder="Buscar OT, cliente o dirección…" />
        <select v-model="filterTecnologia" class="input !py-1.5 lg:max-w-[140px]">
          <option value="">Tecnología</option>
          <option value="pppoe">PPPoE</option>
          <option value="simple_queue">SimpleQ</option>
        </select>
        <button type="button" class="btn-secondary !text-xs" @click="clearFilters">Limpiar</button>
      </div>

      <div class="inst-pendientes-tray">
        <div class="inst-pendientes-tray__grid">
          <InstalacionesSolicitudesTecnicos
            embedded
            class="inst-pendientes-tray__col inst-pendientes-tray__col--tech"
            @changed="load"
          />

          <section class="inst-pendientes-panel inst-pendientes-tray__col inst-pendientes-tray__col--assign">
            <header class="inst-pendientes-panel__head">
              <div class="inst-pendientes-panel__head-main">
                <h2 class="inst-pendientes-panel__title">Instalaciones pendientes de asignación</h2>
                <span class="inst-pendientes-panel__count">{{ pendingWithoutTechnicianRows.length }}</span>
              </div>
            </header>

            <div class="inst-pendientes-panel__body">
              <div v-if="loading" class="inst-pendientes-panel__empty">Cargando instalaciones…</div>

              <div v-else-if="!pendingWithoutTechnicianRows.length" class="inst-pendientes-panel__empty">
                No hay instalaciones pendientes sin técnico asignado.
              </div>

              <ul v-else class="inst-pendientes-panel__list">
                <li
                  v-for="row in pendingWithoutTechnicianRows"
                  :key="row.id"
                  class="inst-pendientes-assign-card"
                >
                  <div class="inst-pendientes-assign-card__head">
                    <InstallationCodeBadge :codigo="row.codigo" :ot-code="row.ot_code ?? row.installation?.ot_code" />
                    <InstallationStatusBadge :label="displayEstado(row)" />
                  </div>
                  <p class="inst-pendientes-assign-card__client">{{ row.nombre_razon_social || '—' }}</p>
                  <p class="inst-pendientes-assign-card__meta">
                    <span>{{ formatProgramada(row) }}</span>
                  </p>
                  <p class="inst-pendientes-assign-card__address">{{ formatDireccion(row.direccion) }}</p>
                  <div class="inst-pendientes-assign-card__actions">
                    <button
                      type="button"
                      class="btn-primary !text-xs !py-1 !px-2.5"
                      @click="goToAtender(row)"
                    >
                      Ver detalle
                    </button>
                  </div>
                </li>
              </ul>
            </div>
          </section>
        </div>
      </div>
    </template>

    <template v-else>
    <section v-if="tecnicoMode" class="tecnico-inst-panel mb-3">
      <div class="tecnico-inst-panel__bar" />
      <div class="tecnico-inst-panel__inner">
        <div class="tecnico-inst-panel__top">
          <h2 class="tecnico-inst-panel__title">Tu jornada</h2>
          <RouterLink to="/tecnico/solicitar-altas" class="tecnico-inst-panel__link">+ Altas</RouterLink>
        </div>

        <div class="tecnico-inst-panel__highlights">
          <button
            v-for="item in tecnicoHighlights"
            :key="item.key"
            type="button"
            class="tecnico-inst-panel__highlight"
            :class="`tecnico-inst-panel__highlight--${item.tone}`"
            @click="applyTecnicoHighlight(item)"
          >
            <span class="tecnico-inst-panel__highlight-val">{{ item.value }}</span>
            <span class="tecnico-inst-panel__highlight-lbl">{{ item.label }}</span>
          </button>
        </div>

        <div class="tecnico-inst-panel__chips">
          <button
            v-for="chip in tecnicoJornadaChips"
            :key="chip.key"
            type="button"
            class="tecnico-inst-panel__chip"
            :class="{ 'tecnico-inst-panel__chip--active': tecnicoEstadoFilter === chip.estado }"
            @click="tecnicoEstadoFilter = chip.estado"
          >
            {{ chip.label }} <strong>{{ chip.value }}</strong>
          </button>
        </div>
      </div>
    </section>

    <div v-if="!tecnicoMode" class="stat-cards">
      <div class="stat-card"><p class="text-lg font-bold text-gray-900">{{ stats.total }}</p><p class="text-[11px] text-gray-500">Total</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-amber-600">{{ stats.pendientes }}</p><p class="text-[11px] text-gray-500">Pendientes</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-primary">{{ stats.programadas }}</p><p class="text-[11px] text-gray-500">Programadas</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-green-600">{{ stats.instaladas }}</p><p class="text-[11px] text-gray-500">Instaladas</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-red-600">{{ stats.rechazadas }}</p><p class="text-[11px] text-gray-500">Rechazadas</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-gray-800">{{ stats.hoy }}</p><p class="text-[11px] text-gray-500">Hoy</p></div>
    </div>

    <div
      v-if="tecnicoMode"
      class="tecnico-portal-search mb-2"
    >
      <input
        v-model="search"
        type="search"
        class="input"
        placeholder="Buscar cliente, DNI, teléfono o código…"
      />
      <button
        v-if="hasTecnicoActiveFilters"
        type="button"
        class="btn-secondary !text-xs shrink-0"
        @click="clearTecnicoFilters"
      >
        Limpiar
      </button>
    </div>

    <div
      v-else
      v-show="showFilters"
      class="filters-bar"
    >
      <input
        v-model="search"
        type="search"
        class="input !py-1.5"
        placeholder="Buscar nombre, DNI, teléfono o código..."
      />
      <select v-model="filterTecnico" class="input !py-1.5 lg:max-w-[160px]">
        <option value="">Técnico</option>
        <option v-for="t in tecnicos.filter((x) => x !== 'Sin asignar')" :key="t" :value="t">{{ t }}</option>
      </select>
      <select v-model="filterTecnologia" class="input !py-1.5 lg:max-w-[140px]">
        <option value="">Tecnología</option>
        <option value="pppoe">PPPoE</option>
        <option value="simple_queue">SimpleQ</option>
      </select>
      <button type="button" class="btn-secondary !text-xs" @click="clearFilters">Limpiar</button>
    </div>

    <div v-if="tecnicoMode" class="tecnico-inst-filters mb-3">
      <div class="tecnico-inst-filters__row">
        <span class="tecnico-inst-filters__label">Estado</span>
        <div class="tecnico-inst-filters__tabs">
          <button
            v-for="tab in tecnicoEstadoTabs"
            :key="tab.key"
            type="button"
            class="tecnico-inst-filters__tab"
            :class="{ 'tecnico-inst-filters__tab--active': tecnicoEstadoFilter === tab.key }"
            @click="tecnicoEstadoFilter = tab.key"
          >
            {{ tab.label }}
            <span class="tecnico-inst-filters__count">{{ tecnicoTabCounts[tab.key] ?? 0 }}</span>
          </button>
        </div>
      </div>
      <div class="tecnico-inst-filters__row">
        <span class="tecnico-inst-filters__label">Fecha</span>
        <div class="tecnico-inst-filters__tabs">
          <button
            v-for="tab in tecnicoPeriodTabs"
            :key="tab.key"
            type="button"
            class="tecnico-inst-filters__tab"
            :class="{ 'tecnico-inst-filters__tab--active': tecnicoPeriodFilter === tab.key }"
            @click="tecnicoPeriodFilter = tab.key"
          >
            {{ tab.label }}
          </button>
        </div>
        <span class="tecnico-inst-filters__sep" />
        <span class="tecnico-inst-filters__label">Orden</span>
        <div class="tecnico-inst-filters__tabs">
          <button
            v-for="tab in tecnicoSortTabs"
            :key="tab.key"
            type="button"
            class="tecnico-inst-filters__tab"
            :class="{ 'tecnico-inst-filters__tab--active': tecnicoSort === tab.key }"
            @click="tecnicoSort = tab.key"
          >
            {{ tab.label }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="!tecnicoMode" class="filters-row">
      <button
        v-for="opt in periodOptions"
        :key="opt.value"
        type="button"
        :class="[
          'px-2.5 py-1 rounded-lg text-[11px] font-medium border transition-colors',
          periodFilter === opt.value ? 'bg-primary text-white border-primary' : 'bg-white text-gray-600 border-gray-200 hover:border-gray-300',
        ]"
        @click="periodFilter = opt.value"
      >
        {{ opt.label }}
      </button>
      <template v-if="periodFilter === 'rango'">
        <input v-model="dateFrom" type="date" class="input !py-1 !w-auto text-xs" />
        <span class="text-xs text-gray-400">—</span>
        <input v-model="dateTo" type="date" class="input !py-1 !w-auto text-xs" />
      </template>
    </div>

    <div :class="tecnicoMode ? 'section-card tecnico-altas-panel' : 'card-table'">
      <div
        class="toolbar-go toolbar-go--in-card flex-col sm:flex-row sm:items-center sm:justify-between"
        :class="{ 'tecnico-altas-panel__head': tecnicoMode }"
      >
        <div>
          <h2 class="text-sm font-bold text-slate-800">
            {{ tecnicoMode ? 'Mis instalaciones' : 'Lista de instalaciones' }}
          </h2>
          <p class="text-[11px] text-slate-500 mt-0.5">
            {{ tecnicoMode
              ? `${filteredRows.length} instalación(es) asignadas a ti`
              : 'Bandeja operativa de pre-instalación · validación y programación.' }}
          </p>
        </div>
        <div v-if="!tecnicoMode" class="flex flex-wrap items-center gap-2 sm:justify-end shrink-0">
          <span
            :class="[
              'text-[11px] font-medium',
              selectedCount === 1 ? 'text-primary' : selectedCount > 1 ? 'text-amber-600' : 'text-gray-400',
            ]"
          >
            {{ selectionMessage }}
          </span>
          <span class="text-[11px] text-gray-400 hidden sm:inline">·</span>
          <span class="text-[11px] text-gray-400">{{ filteredRows.length }} registro(s)</span>
          <InstallationActionsMenu
            :sections="toolbarMenuSections"
            :disabled="actionsMenuDisabled"
            @action="onToolbarAction"
          />
        </div>
      </div>

      <div v-if="loading" class="text-center py-8 text-gray-400 text-sm">Cargando...</div>

      <div v-else-if="!filteredRows.length" class="text-center py-8">
        <p class="text-gray-500 text-sm">
          {{ tecnicoMode && hasTecnicoActiveFilters
            ? 'Ninguna instalación coincide con los filtros.'
            : 'No hay instalaciones para mostrar.' }}
        </p>
        <button
          v-if="tecnicoMode && hasTecnicoActiveFilters"
          type="button"
          class="btn-secondary !py-2 !px-4 !text-sm mt-3"
          @click="clearTecnicoFilters"
        >
          Ver todas
        </button>
        <button v-else-if="!tecnicoMode" type="button" class="btn-primary !py-2 !px-4 !text-sm mt-3" @click="router.push('/clientes/registrar')">Registrar pre-alta</button>
      </div>

      <div v-else-if="tecnicoMode" class="tecnico-alta-cards">
        <TecnicoAltaCard
          v-for="card in tecnicoCardRows"
          :key="card.client_id"
          :row="card"
          :variant="card._variant"
          :action-label="card._actionLabel"
          :show-action="card._showAction"
          :action-secondary="displayEstado(filteredRows.find((r) => r.id === card.client_id)) !== 'Pendiente'"
          @action="onTecnicoCardAction"
        />
      </div>

      <div v-else class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th class="w-8" title="Seleccionar">Sel.</th>
              <th>OT</th>
              <th>Cliente</th>
              <th>Doc.</th>
              <th>Plan</th>
              <th>Tecnología</th>
              <th>Router</th>
              <th>Estado</th>
              <th>Programada</th>
              <th>Técnico</th>
              <th>Dirección</th>
              <th>Costo</th>
              <th class="w-24">Acción</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in filteredRows"
              :key="row.id"
              :class="selectedIds.has(row.id) ? 'bg-primary/5' : ''"
            >
              <td>
                <input
                  type="checkbox"
                  :checked="selectedIds.has(row.id)"
                  :aria-label="`Seleccionar ${row.codigo}`"
                  @change="selectRow(row.id)"
                />
              </td>
              <td><InstallationCodeBadge :codigo="row.codigo" :ot-code="row.ot_code ?? row.installation?.ot_code" /></td>
              <td class="font-medium whitespace-nowrap max-w-[140px] truncate" :title="row.nombre_razon_social">{{ row.nombre_razon_social || '—' }}</td>
              <td class="text-xs whitespace-nowrap">{{ formatDoc(row) }}</td>
              <td class="text-xs max-w-[100px] truncate" :title="row.plan?.nombre">{{ row.plan?.nombre ?? '—' }}</td>
              <td class="text-xs">{{ formatTecnologia(row.tecnologia) }}</td>
              <td class="text-xs">{{ row.router?.name ?? '—' }}</td>
              <td>
                <InstallationStatusBadge :label="displayEstado(row)" />
              </td>
              <td class="text-xs whitespace-nowrap">{{ formatProgramada(row) }}</td>
              <td class="text-xs">{{ row.installation?.tecnico?.name ?? '—' }}</td>
              <td class="text-xs max-w-[120px] truncate" :title="row.direccion">{{ formatDireccion(row.direccion) }}</td>
              <td class="text-xs whitespace-nowrap">{{ formatMoney(row.precio_referencia) }}</td>
              <td>
                <div class="flex flex-col items-start gap-1">
                  <button
                    v-if="isOperativo(row) || (!tecnicoMode && ['En camino', 'En proceso', 'Observado'].includes(displayEstado(row)))"
                    type="button"
                    class="btn-primary !text-[10px] !py-1 !px-2 whitespace-nowrap"
                    :disabled="actionLoading"
                    @click="canTechnicianStart(row) ? iniciarInstalacion(row) : goToAtender(row)"
                  >
                    {{ primaryActionLabel(row) }}
                  </button>
                  <button
                    v-if="canAdminPurge"
                    type="button"
                    class="btn-danger !text-[10px] !py-1 !px-2 whitespace-nowrap"
                    :disabled="actionLoading"
                    @click="openAdminPurge(row)"
                  >
                    Eliminar
                  </button>
                  <span v-if="!isOperativo(row) && !canAdminPurge" class="text-gray-300 text-xs">—</span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    </template>

    <!-- Modales -->
    <Teleport to="body">
      <div v-if="modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="closeModal">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 w-full max-w-lg max-h-[90vh] overflow-y-auto">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between sticky top-0 bg-white z-10">
            <div>
              <p class="text-[11px] text-gray-400"><InstallationCodeBadge :codigo="modal.row.codigo" :ot-code="modal.row.ot_code ?? modal.row.installation?.ot_code" /></p>
              <h3 class="text-sm font-bold text-gray-900">
                <template v-if="modal.type === 'ficha'">Ficha de pre-instalación</template>
                <template v-else-if="modal.type === 'atender'">Atender caso — Pre-instalación</template>
                <template v-else-if="modal.type === 'reprogramar'">Reprogramar instalación</template>
                <template v-else-if="modal.type === 'rechazar'">Rechazar solicitud</template>
                <template v-else-if="modal.type === 'cancelar'">Cancelar instalación</template>
                <template v-else-if="modal.type === 'eliminar'">Eliminar instalación</template>
                <template v-else-if="modal.type === 'eliminar_completo'">Eliminar instalación y cliente</template>
                <template v-else-if="modal.type === 'eliminar_todos'">Eliminar todas las instalaciones</template>
                <template v-else-if="modal.type === 'eliminar_bloqueado'">No se puede eliminar</template>
              </h3>
            </div>
            <button type="button" class="text-gray-400 hover:text-gray-600 text-lg leading-none" @click="closeModal">✕</button>
          </div>

          <!-- Ficha -->
          <div v-if="modal.type === 'ficha'" class="p-4 space-y-3 text-sm">
            <div class="flex items-center gap-2 mb-2">
              <InstallationStatusBadge :label="displayEstado(modal.row)" />
              <span class="text-xs text-gray-400">{{ modal.row.nombre_razon_social }}</span>
            </div>
            <div class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
              <div><span class="text-gray-500 text-xs block">Documento</span><p>{{ formatDoc(modal.row) }}</p></div>
              <div><span class="text-gray-500 text-xs block">Teléfono</span><p>{{ modal.row.telefono_1 ?? '—' }}</p></div>
              <div class="col-span-2"><span class="text-gray-500 text-xs block">Dirección</span><p>{{ modal.row.direccion ?? '—' }}</p></div>
              <div><span class="text-gray-500 text-xs block">Plan</span><p>{{ modal.row.plan?.nombre ?? '—' }}</p></div>
              <div><span class="text-gray-500 text-xs block">Tecnología</span><p>{{ formatTecnologia(modal.row.tecnologia) }}</p></div>
              <div><span class="text-gray-500 text-xs block">Router</span><p>{{ modal.row.router?.name ?? '—' }}</p></div>
              <div><span class="text-gray-500 text-xs block">IP reservada</span><p class="font-mono text-xs">{{ modal.row.ip_address ?? '—' }}</p></div>
              <div><span class="text-gray-500 text-xs block">Programada</span><p>{{ formatProgramada(modal.row) }}</p></div>
              <div><span class="text-gray-500 text-xs block">Técnico</span><p>{{ modal.row.installation?.tecnico?.name ?? '—' }}</p></div>
              <div><span class="text-gray-500 text-xs block">Costo ref.</span><p>{{ formatMoney(modal.row.precio_referencia) }}</p></div>
            </div>
            <p class="text-[11px] text-gray-400 pt-2 border-t border-gray-100">Gestión interna · sin activación en MikroTik.</p>
            <div v-if="isOperativo(modal.row) || (!tecnicoMode && ['En camino', 'En proceso', 'Observado'].includes(displayEstado(modal.row)))" class="flex flex-wrap gap-2 pt-1">
              <button
                type="button"
                class="btn-primary !text-xs"
                @click="canTechnicianStart(modal.row) ? iniciarInstalacion(modal.row) : goToAtender(modal.row)"
              >
                {{ canTechnicianStart(modal.row) ? 'Iniciar instalación' : 'Ver detalle' }}
              </button>
              <button type="button" class="btn-secondary !text-xs" @click="openAction('reprogramar', modal.row)">Reprogramar</button>
            </div>
          </div>

          <!-- Atender -->
          <div v-else-if="modal.type === 'atender'" class="p-4 space-y-3">
            <p class="text-xs text-gray-500">Validación de factibilidad, datos y programación para el área de pre-instalación.</p>
            <div class="card-compact !p-3 text-xs space-y-1">
              <p><span class="text-gray-400">Cliente:</span> <strong>{{ modal.row.nombre_razon_social }}</strong></p>
              <p><span class="text-gray-400">Tel:</span> {{ modal.row.telefono_1 }} · <span class="text-gray-400">Dir:</span> {{ modal.row.direccion }}</p>
            </div>
            <div>
              <label class="field__label">Factibilidad</label>
              <select v-model="atenderForm.factibilidad" class="input !py-2 !text-sm">
                <option value="pendiente">Pendiente de llamada</option>
                <option value="factible">Factible</option>
                <option value="no_factible">No factible</option>
              </select>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
              <input v-model="atenderForm.cobertura" type="checkbox" class="rounded border-gray-300 text-primary accent-primary" />
              Cobertura / dirección verificada
            </label>
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="field__label">Técnico asignado</label>
                <select v-model="atenderForm.tecnico_id" class="input !py-2 !text-sm">
                  <option value="">Sin asignar</option>
                  <option v-for="t in catalogTecnicos" :key="t.id" :value="t.id">{{ t.name }}</option>
                </select>
              </div>
              <div>
                <label class="field__label">Fecha programada</label>
                <input v-model="atenderForm.fecha" type="date" class="input !py-2 !text-sm" />
                <p
                  v-if="modal.row?.fecha_tentativa_ventas"
                  class="text-[11px] text-sky-800 bg-sky-50 border border-sky-100 rounded px-2 py-1.5 mt-1.5"
                >
                  Ventas indicó: <strong>{{ modal.row.fecha_tentativa_ventas }}</strong>. Confirme o cambie la fecha.
                </p>
              </div>
              <div>
                <label class="field__label">Hora inicio</label>
                <input v-model="atenderForm.hora_inicio" type="time" class="input !py-2 !text-sm" />
              </div>
              <div>
                <label class="field__label">Hora fin</label>
                <input v-model="atenderForm.hora_fin" type="time" class="input !py-2 !text-sm" />
              </div>
            </div>
            <div>
              <label class="field__label">Notas de pre-instalación</label>
              <textarea v-model="atenderForm.notas" rows="2" class="input !py-2 !text-sm resize-none" placeholder="Resultado de llamada, observaciones..." />
            </div>
          </div>

          <!-- Reprogramar -->
          <div v-else-if="modal.type === 'reprogramar'" class="p-4 space-y-3">
            <div class="grid grid-cols-2 gap-2">
              <div class="col-span-2">
                <label class="field__label">Nueva fecha</label>
                <input v-model="reprogramarForm.fecha" type="date" class="input !py-2 !text-sm" />
              </div>
              <div>
                <label class="field__label">Hora inicio</label>
                <input v-model="reprogramarForm.hora_inicio" type="time" class="input !py-2 !text-sm" />
              </div>
              <div>
                <label class="field__label">Hora fin</label>
                <input v-model="reprogramarForm.hora_fin" type="time" class="input !py-2 !text-sm" />
              </div>
              <div class="col-span-2">
                <label class="field__label">Motivo del cambio</label>
                <input v-model="reprogramarForm.motivo" type="text" class="input !py-2 !text-sm" placeholder="Opcional" />
              </div>
            </div>
          </div>

          <!-- Rechazar -->
          <div v-else-if="modal.type === 'rechazar'" class="p-4 space-y-3">
            <p class="text-sm text-orange-700 bg-orange-50 border border-orange-100 rounded-xl px-3 py-2">El registro pasará a estado <strong>Rechazada</strong>.</p>
            <div>
              <label class="field__label">Motivo del rechazo *</label>
              <textarea v-model="rechazarForm.motivo" rows="3" class="input !py-2 !text-sm resize-none" placeholder="Sin cobertura, datos incorrectos, cliente no confirma..." />
            </div>
          </div>

          <!-- Cancelar -->
          <div v-else-if="modal.type === 'cancelar'" class="p-4 space-y-3">
            <p class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-xl px-3 py-2">El registro pasará a estado <strong>Cancelada</strong>.</p>
            <div>
              <label class="field__label">Motivo (opcional)</label>
              <textarea v-model="cancelarForm.motivo" rows="2" class="input !py-2 !text-sm resize-none" />
            </div>
            <label class="flex items-start gap-2 text-sm text-gray-700 cursor-pointer">
              <input v-model="cancelarForm.confirmado" type="checkbox" class="mt-0.5 rounded border-gray-300 text-primary accent-primary" />
              Confirmo cancelar esta solicitud de instalación
            </label>
          </div>

          <!-- Eliminar -->
          <div v-else-if="modal.type === 'eliminar'" class="p-4 space-y-4">
            <div class="inline-flex items-center gap-2 rounded-lg bg-gray-50 border border-gray-100 px-3 py-1.5 text-xs">
              <span class="font-semibold text-gray-900">{{ modal.row.nombre_razon_social }}</span>
              <span class="text-gray-300">·</span>
              <InstallationCodeBadge :codigo="modal.row.codigo" :ot-code="modal.row.ot_code ?? modal.row.installation?.ot_code" />
            </div>

            <p class="text-sm text-gray-700">
              Esta acción eliminará la instalación del panel y ejecutará limpieza técnica relacionada.
            </p>

            <div class="rounded-xl border border-orange-200 bg-orange-50/80 px-3 py-3 text-sm text-orange-900">
              <p class="font-medium mb-2">Se limpiará cuando exista:</p>
              <ul class="space-y-1 text-[13px] list-disc pl-4 marker:text-orange-400">
                <li>Conexión PPPoE/SimpleQ ligada a la suscripción.</li>
                <li>IP pool asociada.</li>
                <li>Puerto NAP / puerto físico ocupado.</li>
                <li>Equipos de inventario asignados a esta instalación.</li>
                <li>Fotos, firmas, hojas y evidencias guardadas.</li>
              </ul>
            </div>

            <p class="text-xs text-gray-600">
              También se elimina el cliente pendiente si queda sin suscripciones, sin facturas y sigue como instalación/pre-alta.
            </p>

            <p class="text-xs text-gray-400 border-t border-gray-100 pt-3">
              No se tocan clientes reales con facturas, servicios o instalación completada.
            </p>
          </div>

          <!-- Eliminar completo (admin) -->
          <div v-else-if="modal.type === 'eliminar_completo'" class="p-4 space-y-4">
            <div class="inline-flex items-center gap-2 rounded-lg bg-gray-50 border border-gray-100 px-3 py-1.5 text-xs">
              <span class="font-semibold text-gray-900">{{ modal.row.nombre_razon_social }}</span>
              <span class="text-gray-300">·</span>
              <InstallationCodeBadge :codigo="modal.row.codigo" :ot-code="modal.row.ot_code ?? modal.row.installation?.ot_code" />
            </div>
            <p class="text-sm text-red-800 bg-red-50 border border-red-100 rounded-xl px-3 py-3">
              ¿Seguro que deseas eliminar esta instalación y el cliente asociado? Esta acción eliminará también el registro relacionado en ventas si existe.
            </p>
            <ul class="text-xs text-gray-600 space-y-1 list-disc pl-4">
              <li>Instalación y cliente asociado</li>
              <li>Facturas, pagos y evidencias del cliente</li>
              <li>Asignación IP y logs operativos relacionados</li>
              <li>Prospecto vinculado en portal vendedora (si existe)</li>
            </ul>
            <p class="text-xs text-gray-400">No toca usuarios, planes, zonas, routers, pools ni configuración. No ejecuta acciones en MikroTik.</p>
          </div>

          <!-- Eliminar todos (admin) -->
          <div v-else-if="modal.type === 'eliminar_todos'" class="p-4 space-y-4">
            <p class="text-sm text-red-800 bg-red-50 border border-red-100 rounded-xl px-3 py-3">
              Esto eliminará <strong>todas</strong> las instalaciones, clientes asociados y prospectos relacionados.
              Escribe <strong>{{ DELETE_ALL_PHRASE }}</strong> para continuar.
            </p>
            <div>
              <label class="field__label">Confirmación</label>
              <input
                v-model="deleteAllPhrase"
                type="text"
                class="input !py-2 !text-sm font-mono"
                placeholder="ELIMINAR TODO"
                autocomplete="off"
              />
            </div>
            <p class="text-xs text-gray-400">Solo para limpieza de datos de prueba. La operación usa transacción y hace rollback si falla.</p>
          </div>

          <!-- Eliminar bloqueado (completada) -->
          <div v-else-if="modal.type === 'eliminar_bloqueado'" class="p-4 space-y-3">
            <div class="inline-flex items-center gap-2 rounded-lg bg-gray-50 border border-gray-100 px-3 py-1.5 text-xs">
              <span class="font-semibold text-gray-900">{{ modal.row.nombre_razon_social }}</span>
              <span class="text-gray-300">·</span>
              <InstallationCodeBadge :codigo="modal.row.codigo" :ot-code="modal.row.ot_code ?? modal.row.installation?.ot_code" />
            </div>
            <p class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-xl px-3 py-3">
              Esta instalación ya está completada. Para retirar el servicio use
              <strong>Clientes activos &gt; Herramientas &gt; Cancelar cliente</strong>
              o <strong>Eliminar sistema + MikroTik</strong>.
            </p>
          </div>

          <div class="px-4 py-3 border-t border-gray-100 flex justify-end gap-2 sticky bottom-0 bg-white">
            <button type="button" class="btn-secondary !text-xs" @click="closeModal">
              {{ modal.type === 'eliminar_bloqueado' ? 'Entendido' : 'Cancelar' }}
            </button>
            <button
              v-if="modal.type === 'eliminar'"
              type="button"
              class="btn-danger !text-xs !py-2 !px-4"
              :disabled="actionLoading"
              @click="confirmEliminar"
            >
              {{ actionLoading ? 'Eliminando...' : 'Sí, eliminar y limpiar' }}
            </button>
            <button
              v-else-if="modal.type === 'eliminar_completo'"
              type="button"
              class="btn-danger !text-xs !py-2 !px-4"
              :disabled="actionLoading"
              @click="confirmAdminPurge"
            >
              {{ actionLoading ? 'Eliminando...' : 'Sí, eliminar' }}
            </button>
            <button
              v-else-if="modal.type === 'eliminar_todos'"
              type="button"
              class="btn-danger !text-xs !py-2 !px-4"
              :disabled="actionLoading || deleteAllPhrase.trim() !== DELETE_ALL_PHRASE"
              @click="confirmDeleteAll"
            >
              {{ actionLoading ? 'Eliminando...' : 'Eliminar todo' }}
            </button>
            <button
              v-else-if="modal.type !== 'ficha' && modal.type !== 'eliminar_bloqueado'"
              type="button"
              class="btn-primary !text-xs !py-2 !px-4"
              :disabled="actionLoading || (modal.type === 'rechazar' && !rechazarForm.motivo.trim()) || (modal.type === 'cancelar' && !cancelarForm.confirmado)"
              @click="submitAction(modal.type)"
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
.field__label {
  @apply block text-xs font-medium text-gray-600 mb-1;
}

.btn-danger {
  @apply inline-flex items-center justify-center rounded-xl bg-red-700 text-white font-semibold
    hover:bg-red-800 transition-colors disabled:opacity-50 disabled:cursor-not-allowed;
}

.inst-pendientes-tray__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1rem;
  align-items: stretch;
}

@media (min-width: 1024px) {
  .inst-pendientes-tray__grid {
    grid-template-columns: minmax(0, 65fr) minmax(0, 35fr);
  }

  .inst-pendientes-tray__col--assign {
    order: 1;
  }

  .inst-pendientes-tray__col--tech {
    order: 2;
  }
}

.inst-pendientes-panel {
  display: flex;
  flex-direction: column;
  min-height: 0;
  height: 100%;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: var(--go-radius-md, 0.5rem);
  background: var(--go-surface, #fff);
}

.inst-pendientes-panel__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.625rem 0.75rem;
  border-bottom: 1px solid var(--go-border, #e5e7eb);
  background: var(--go-surface-soft, #f8fafc);
}

.inst-pendientes-panel__head-main {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
}

.inst-pendientes-panel__title {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--go-text, #111827);
  line-height: 1.25;
}

.inst-pendientes-panel__count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 1.25rem;
  height: 1.25rem;
  padding: 0 0.35rem;
  border-radius: 9999px;
  background: var(--go-primary, #2563eb);
  color: #fff;
  font-size: 0.625rem;
  font-weight: 700;
}

.inst-pendientes-panel__body {
  flex: 1;
  min-height: 0;
  max-height: 60vh;
  overflow-y: auto;
  padding: 0.5rem;
}

.inst-pendientes-panel__empty {
  padding: 1.5rem 0.75rem;
  text-align: center;
  font-size: 0.8125rem;
  color: var(--go-text-muted, #6b7280);
}

.inst-pendientes-panel__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.inst-pendientes-assign-card {
  padding: 0.5rem 0.625rem;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: var(--go-radius-sm, 0.375rem);
  background: #fff;
}

.inst-pendientes-assign-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.375rem;
  margin-bottom: 0.25rem;
}

.inst-pendientes-assign-card__client {
  margin: 0 0 0.25rem;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--go-text, #111827);
  line-height: 1.3;
}

.inst-pendientes-assign-card__meta {
  margin: 0 0 0.25rem;
  font-size: 0.6875rem;
  color: var(--go-text-muted, #6b7280);
}

.inst-pendientes-assign-card__address {
  margin: 0 0 0.5rem;
  font-size: 0.6875rem;
  line-height: 1.35;
  color: var(--go-text-muted, #6b7280);
}

.inst-pendientes-assign-card__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.375rem;
}

.tecnico-altas-panel {
  padding: 0.625rem;
}

.tecnico-altas-panel__head {
  margin-bottom: 0.5rem;
  padding-bottom: 0.5rem;
  border-bottom: 1px solid var(--go-border, #e5e7eb);
}

.tecnico-inst-panel {
  position: relative;
  border-radius: var(--go-radius-md, 0.5rem);
  border: 1px solid var(--go-border, #e5e7eb);
  background: var(--go-surface, #fff);
  overflow: hidden;
}

.tecnico-inst-panel__bar {
  height: 3px;
  background: linear-gradient(90deg, #4f46e5, #2563eb, #0ea5e9);
}

.tecnico-inst-panel__inner {
  padding: 0.625rem 0.75rem;
}

.tecnico-inst-panel__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.5rem;
}

.tecnico-inst-panel__title {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--go-text, #111827);
}

.tecnico-inst-panel__link {
  font-size: 0.6875rem;
  font-weight: 600;
  color: var(--go-primary, #2563eb);
  text-decoration: none;
}

.tecnico-inst-panel__highlights {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 0.375rem;
  margin-bottom: 0.5rem;
}

.tecnico-inst-panel__highlight {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.125rem;
  padding: 0.375rem 0.25rem;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: var(--go-radius-sm, 0.375rem);
  background: var(--go-surface-soft, #f8fafc);
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s;
}

.tecnico-inst-panel__highlight:hover {
  border-color: #cbd5e1;
  background: #fff;
}

.tecnico-inst-panel__highlight-val {
  font-size: 1.125rem;
  font-weight: 800;
  line-height: 1;
}

.tecnico-inst-panel__highlight-lbl {
  font-size: 0.625rem;
  font-weight: 600;
  color: var(--go-text-muted, #6b7280);
  text-transform: uppercase;
  letter-spacing: 0.03em;
}

.tecnico-inst-panel__highlight--blue .tecnico-inst-panel__highlight-val { color: #2563eb; }
.tecnico-inst-panel__highlight--indigo .tecnico-inst-panel__highlight-val { color: #4f46e5; }
.tecnico-inst-panel__highlight--green .tecnico-inst-panel__highlight-val { color: #16a34a; }

.tecnico-inst-panel__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
}

.tecnico-inst-panel__chip {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.25rem 0.5rem;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: 9999px;
  background: #fff;
  font-size: 0.6875rem;
  color: var(--go-text-muted, #6b7280);
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s;
}

.tecnico-inst-panel__chip strong {
  font-weight: 700;
  color: var(--go-text, #111827);
}

.tecnico-inst-panel__chip:hover {
  border-color: #cbd5e1;
}

.tecnico-inst-panel__chip--active {
  border-color: var(--go-primary, #2563eb);
  background: #eff6ff;
  color: var(--go-primary, #2563eb);
}

.tecnico-inst-panel__chip--active strong {
  color: var(--go-primary, #2563eb);
}

.tecnico-inst-filters {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.tecnico-inst-filters__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem;
}

.tecnico-inst-filters__label {
  font-size: 0.625rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--go-text-muted, #6b7280);
  min-width: 2.5rem;
}

.tecnico-inst-filters__sep {
  width: 1px;
  height: 1rem;
  background: var(--go-border, #e5e7eb);
  margin: 0 0.25rem;
}

.tecnico-inst-filters__tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem;
  flex: 1;
}

.tecnico-inst-filters__tab {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.25rem 0.5rem;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: 9999px;
  background: #fff;
  font-size: 0.6875rem;
  font-weight: 500;
  color: var(--go-text-muted, #6b7280);
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s, color 0.15s;
}

.tecnico-inst-filters__tab:hover {
  border-color: #cbd5e1;
}

.tecnico-inst-filters__tab--active {
  border-color: #6366f1;
  background: linear-gradient(180deg, #4f46e5, #2563eb);
  color: #fff;
}

.tecnico-inst-filters__count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 1rem;
  height: 1rem;
  padding: 0 0.25rem;
  border-radius: 9999px;
  background: rgba(0, 0, 0, 0.08);
  font-size: 0.5625rem;
  font-weight: 700;
}

.tecnico-inst-filters__tab--active .tecnico-inst-filters__count {
  background: rgba(255, 255, 255, 0.25);
}
</style>
