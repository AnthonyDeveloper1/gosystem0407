<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import ticketsApi from '@/services/tickets'
import { ticketEstadoBadge, ticketPrioridadBadge, formatAntiguedad, ticketMuestraBanda, ticketBandaClass, ticketTieneComentarioActivo } from '@/utils/ticketDisplay'
import { formatDateTimeLima } from '@/utils/dateFormat'

const route = useRoute()
const router = useRouter()

const loading = ref(true)
const error = ref('')
const actionError = ref('')
const rows = ref([])
const summary = ref({})
const openByDay = ref([])
const catalog = ref({ tipos: [], estados: [], prioridades: [], estados_comentario: [] })

const estadosOperativos = [
  { value: 'en_proceso', label: 'En proceso' },
  { value: 'cerrar', label: 'Cerrar ticket' },
]

const filterEstado = ref(route.query.estado ?? '')
const filterTipo = ref('')
const filterPrioridad = ref('')
const filterClientId = ref(route.query.client_id ?? '')
const search = ref('')

const actionLoadingId = ref(null)
const estadoModal = ref({ open: false, ticket: null, estado: 'en_proceso', resolucion: '' })
const comentarioModal = ref({ open: false, ticket: null, estado: '', motivo: '' })
const selectedDayKey = ref(null)
const selectedTipoFilter = ref('')
const selectedEstadoKpi = ref('')
const showHistorial = ref(false)
const dayTabsRef = ref(null)
const canScrollDayTabsLeft = ref(false)
const canScrollDayTabsRight = ref(false)
const showDayTabsNav = ref(false)
let dayTabsResizeObserver = null

const totalAbiertos = computed(() => summary.value.total_abiertos ?? 0)

function applyBoardEstadoFilter(tickets) {
  let list = tickets ?? []
  if (selectedEstadoKpi.value && selectedEstadoKpi.value !== 'cerrado') {
    list = list.filter((t) => t.estado === selectedEstadoKpi.value)
  }
  return list
}

const visibleOpenByDay = computed(() => {
  return openByDay.value
    .map((group) => {
      const tickets = applyBoardEstadoFilter(group.tickets)
      return { ...group, tickets, count: tickets.length }
    })
    .filter((group) => group.count > 0)
})

const activeDayGroup = computed(() => {
  const days = visibleOpenByDay.value
  if (!days.length) return null
  const key = selectedDayKey.value ?? days[0]?.fecha
  return days.find((g) => g.fecha === key) ?? days[0]
})

const activeTickets = computed(() => {
  let list = activeDayGroup.value?.tickets ?? []
  if (selectedTipoFilter.value) {
    list = list.filter((t) => t.tipo === selectedTipoFilter.value)
  }
  return list
})

const tipoFilterTabs = computed(() => {
  const tickets = activeDayGroup.value?.tickets ?? []
  const byTipo = {}
  tickets.forEach((t) => {
    byTipo[t.tipo] = (byTipo[t.tipo] || 0) + 1
  })
  const tipos = Object.entries(byTipo)
    .map(([tipo, count]) => {
      const fromCatalog = catalog.value.tipos?.find((item) => item.value === tipo)
      const label = fromCatalog?.label ?? tickets.find((t) => t.tipo === tipo)?.tipo_label ?? tipo
      return { tipo, label, count }
    })
    .sort((a, b) => b.count - a.count || a.label.localeCompare(b.label, 'es'))
  return { total: tickets.length, tipos }
})

const statCards = computed(() => [
  { key: 'abiertos', label: 'Abiertos', value: summary.value.abiertos ?? 0, tone: 'abierto', filter: 'abierto' },
  { key: 'en_proceso', label: 'En proceso', value: summary.value.en_proceso ?? 0, tone: 'en_proceso', filter: 'en_proceso' },
  { key: 'pendiente', label: 'Pendiente cliente', value: summary.value.pendiente_cliente ?? 0, tone: 'pendiente_cliente', filter: 'pendiente_cliente' },
  { key: 'cerrados', label: 'Cerrados hoy', value: summary.value.cerrados_hoy ?? 0, tone: 'cerrado', filter: 'cerrado' },
])

function toggleEstadoKpi(card) {
  if (!card?.filter) return
  if (card.filter === 'cerrado') {
    const next = selectedEstadoKpi.value === 'cerrado' ? '' : 'cerrado'
    selectedEstadoKpi.value = next
    if (next) {
      showHistorial.value = true
      filterEstado.value = 'cerrado'
      load()
    }
    return
  }
  selectedEstadoKpi.value = selectedEstadoKpi.value === card.filter ? '' : card.filter
}

const filteredRows = computed(() => {
  let list = [...rows.value]
  if (filterClientId.value) {
    list = list.filter((r) => String(r.client_id) === String(filterClientId.value))
  }
  return list.sort((a, b) => {
    const ta = new Date(a.ultima_actividad_at || a.created_at || 0).getTime()
    const tb = new Date(b.ultima_actividad_at || b.created_at || 0).getTime()
    return tb - ta
  })
})

function estadoBadge(estado) {
  return ticketEstadoBadge(estado)
}

function prioridadBadge(prioridad) {
  return ticketPrioridadBadge(prioridad)
}

function estadoLabel(value) {
  const found = catalog.value.estados?.find((e) => e.value === value)
  return found?.label ?? String(value).replace(/_/g, ' ')
}

function dayTabTitle(group) {
  if (group.es_hoy) return 'Hoy'
  return group.label ?? group.fecha_display
}

function ticketMapsUrl(ticket) {
  const lat = parseFloat(ticket?.latitud)
  const lng = parseFloat(ticket?.longitud)
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null
  return `https://www.google.com/maps?q=${lat},${lng}`
}

function openTicketMaps(ticket) {
  const url = ticketMapsUrl(ticket)
  if (url) window.open(url, '_blank', 'noopener,noreferrer')
}

function selectDay(fecha) {
  selectedDayKey.value = fecha
  scrollActiveDayIntoView()
}

function updateDayTabsScrollState() {
  const el = dayTabsRef.value
  if (!el) {
    canScrollDayTabsLeft.value = false
    canScrollDayTabsRight.value = false
    showDayTabsNav.value = false
    return
  }
  const overflow = el.scrollWidth > el.clientWidth + 2
  showDayTabsNav.value = overflow
  canScrollDayTabsLeft.value = el.scrollLeft > 2
  canScrollDayTabsRight.value = el.scrollLeft + el.clientWidth < el.scrollWidth - 2
}

function scrollDayTabs(direction) {
  const el = dayTabsRef.value
  if (!el) return
  const amount = Math.max(180, el.clientWidth * 0.75)
  el.scrollBy({ left: direction * amount, behavior: 'smooth' })
  window.setTimeout(updateDayTabsScrollState, 280)
}

function scrollActiveDayIntoView() {
  nextTick(() => {
    const el = dayTabsRef.value
    if (!el) return
    const active = el.querySelector('.day-tab--active')
    active?.scrollIntoView({ inline: 'nearest', block: 'nearest', behavior: 'smooth' })
    updateDayTabsScrollState()
  })
}

function bindDayTabsObserver() {
  dayTabsResizeObserver?.disconnect()
  const el = dayTabsRef.value
  if (!el || typeof ResizeObserver === 'undefined') {
    updateDayTabsScrollState()
    return
  }
  dayTabsResizeObserver = new ResizeObserver(() => updateDayTabsScrollState())
  dayTabsResizeObserver.observe(el)
  updateDayTabsScrollState()
}

function syncSelectedDay() {
  const days = visibleOpenByDay.value
  if (!days.length) {
    selectedDayKey.value = null
    return
  }
  const fechaQuery = route.query.fecha
  if (fechaQuery && days.some((d) => d.fecha === fechaQuery)) {
    selectedDayKey.value = fechaQuery
    return
  }
  if (!days.some((d) => d.fecha === selectedDayKey.value)) {
    selectedDayKey.value = days[0].fecha
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = {}
    if (filterEstado.value) params.estado = filterEstado.value
    if (filterTipo.value) params.tipo = filterTipo.value
    if (filterPrioridad.value) params.prioridad = filterPrioridad.value
    if (filterClientId.value) params.client_id = filterClientId.value
    if (search.value.trim()) params.q = search.value.trim()

    const [listRes, sumRes, openRes] = await Promise.all([
      ticketsApi.list(params),
      ticketsApi.summary(),
      ticketsApi.openByDay(),
    ])
    rows.value = listRes.data?.data ?? []
    summary.value = sumRes.data?.data ?? {}
    openByDay.value = openRes.data?.data ?? sumRes.data?.data?.abiertos_por_dia ?? []
    syncSelectedDay()
    scrollActiveDayIntoView()
    bindDayTabsObserver()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar los tickets.'
  } finally {
    loading.value = false
  }
}

async function loadCatalog() {
  try {
    const { data } = await ticketsApi.catalog()
    catalog.value = data?.data ?? catalog.value
  } catch {
    /* optional */
  }
}

function goDetalle(row) {
  router.push({ name: 'TicketDetalle', params: { id: row.id } })
}

function goNuevo() {
  const query = filterClientId.value ? { client_id: filterClientId.value } : {}
  router.push({ name: 'TicketNuevo', query })
}

function selectTipoFilter(tipo) {
  selectedTipoFilter.value = tipo
}

function muestraBanda(ticket) {
  return ticketMuestraBanda(ticket)
}

function bandaClass(ticket) {
  return ticketBandaClass(ticket.estado)
}

function openEstadoModal(ticket) {
  actionError.value = ''
  estadoModal.value = {
    open: true,
    ticket,
    estado: ticket.estado === 'en_proceso' ? 'en_proceso' : 'en_proceso',
    resolucion: '',
  }
}

function closeEstadoModal() {
  estadoModal.value = { open: false, ticket: null, estado: 'en_proceso', resolucion: '' }
}

function openComentarioModal(ticket) {
  actionError.value = ''
  const comentarioEstados = catalog.value.estados_comentario ?? []
  const current = comentarioEstados.find((e) => e.value === ticket.estado)
  comentarioModal.value = {
    open: true,
    ticket,
    estado: current?.value ?? comentarioEstados[0]?.value ?? 'pendiente_cliente',
    motivo: ticket.seguimiento_motivo ?? '',
  }
}

function closeComentarioModal() {
  comentarioModal.value = { open: false, ticket: null, estado: '', motivo: '' }
}

function isCerrarEstadoSeleccionado() {
  return estadoModal.value.estado === 'cerrar'
}

function tieneComentarioActivo(ticket) {
  return ticketTieneComentarioActivo(ticket)
}

async function applyEstadoModal() {
  const { ticket, estado, resolucion } = estadoModal.value
  if (!ticket?.id || !estado) return

  if (estado === 'cerrar') {
    if (!resolucion.trim()) {
      actionError.value = 'Indique por qué se cierra el ticket.'
      return
    }
    actionLoadingId.value = ticket.id
    actionError.value = ''
    try {
      await ticketsApi.cerrar(ticket.id, resolucion.trim())
      closeEstadoModal()
      await load()
    } catch (e) {
      actionError.value = e.response?.data?.message ?? 'No se pudo cerrar el ticket.'
    } finally {
      actionLoadingId.value = null
    }
    return
  }

  actionLoadingId.value = ticket.id
  actionError.value = ''
  try {
    await ticketsApi.changeSeguimiento(ticket.id, {
      estado: 'en_proceso',
      motivo: null,
    })
    closeEstadoModal()
    await load()
  } catch (e) {
    actionError.value = e.response?.data?.message ?? 'No se pudo poner el ticket en proceso.'
  } finally {
    actionLoadingId.value = null
  }
}

async function applyComentario() {
  const { ticket, estado, motivo } = comentarioModal.value
  if (!ticket?.id || !estado) return
  if (!motivo.trim()) {
    actionError.value = 'Indique el motivo del comentario.'
    return
  }

  actionLoadingId.value = ticket.id
  actionError.value = ''
  try {
    await ticketsApi.changeSeguimiento(ticket.id, {
      estado,
      motivo: motivo.trim(),
    })
    closeComentarioModal()
    await load()
  } catch (e) {
    actionError.value = e.response?.data?.message ?? 'No se pudo guardar el comentario.'
  } finally {
    actionLoadingId.value = null
  }
}

async function quitarSeguimiento(ticket) {
  if (!ticket?.id) return

  actionLoadingId.value = ticket.id
  actionError.value = ''
  try {
    await ticketsApi.changeSeguimiento(ticket.id, { limpiar: true })
    if (estadoModal.value.ticket?.id === ticket.id) {
      closeEstadoModal()
    }
    if (comentarioModal.value.ticket?.id === ticket.id) {
      closeComentarioModal()
    }
    await load()
  } catch (e) {
    actionError.value = e.response?.data?.message ?? 'No se pudo quitar el seguimiento.'
  } finally {
    actionLoadingId.value = null
  }
}

async function quitarComentarioDesdeModal() {
  const { ticket } = comentarioModal.value
  if (!ticket?.id) return
  await quitarSeguimiento(ticket)
}

watch(() => route.query.estado, (v) => {
  filterEstado.value = v ?? ''
  load()
})

watch(() => route.query.client_id, (v) => {
  filterClientId.value = v ?? ''
  load()
})

watch(() => route.query.fecha, (v) => {
  if (v && visibleOpenByDay.value.some((d) => d.fecha === v)) {
    selectedDayKey.value = v
    scrollActiveDayIntoView()
  }
})

watch(selectedEstadoKpi, () => {
  syncSelectedDay()
  if (selectedTipoFilter.value) {
    const exists = (activeDayGroup.value?.tickets ?? []).some((t) => t.tipo === selectedTipoFilter.value)
    if (!exists) selectedTipoFilter.value = ''
  }
})

watch(visibleOpenByDay, () => {
  syncSelectedDay()
})

watch(openByDay, () => {
  scrollActiveDayIntoView()
  bindDayTabsObserver()
})

watch(selectedDayKey, () => {
  if (!selectedTipoFilter.value) return
  const exists = (activeDayGroup.value?.tickets ?? []).some((t) => t.tipo === selectedTipoFilter.value)
  if (!exists) selectedTipoFilter.value = ''
})

onMounted(async () => {
  await loadCatalog()
  await load()
  bindDayTabsObserver()
})

onBeforeUnmount(() => {
  dayTabsResizeObserver?.disconnect()
})
</script>

<template>
  <div class="page-content tickets-page" data-module="app">
    <ModuleHeader
      eyebrow="Soporte / Averías"
      title="Tickets de atención"
      subtitle="Organice y dé seguimiento a reportes de clientes."
    >
      <template #actions>
        <div class="tickets-header-actions">
          <button
            type="button"
            class="btn-header"
            :class="{ 'btn-header--active': showHistorial }"
            @click="showHistorial = !showHistorial"
          >
            Historial
          </button>
          <button type="button" class="btn-nuevo-ticket" @click="goNuevo">
            + Nuevo ticket
          </button>
        </div>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error mb-4">{{ error }}</div>

    <div class="stats-board">
      <button
        v-for="card in statCards"
        :key="card.key"
        type="button"
        class="tk-stat-card"
        :class="[
          `tk-stat-card--${card.tone}`,
          { 'tk-stat-card--active': selectedEstadoKpi === card.filter },
        ]"
        @click="toggleEstadoKpi(card)"
      >
        <span class="tk-stat-card__label">{{ card.label }}</span>
        <span class="tk-stat-card__value">{{ card.value }}</span>
      </button>
    </div>

    <!-- Tickets abiertos por día -->
    <div class="open-board">
      <div class="open-board__head">
        <div class="open-board__head-title">
          <h3 class="open-board__title">Tickets abiertos</h3>
          <span class="open-board__sub">{{ totalAbiertos }} en seguimiento</span>
        </div>

        <div v-if="visibleOpenByDay.length" class="day-tabs-wrap">
          <button
            v-if="showDayTabsNav"
            type="button"
            class="day-tabs-nav day-tabs-nav--prev"
            :disabled="!canScrollDayTabsLeft"
            aria-label="Ver días anteriores"
            @click="scrollDayTabs(-1)"
          >
            ‹
          </button>

          <div ref="dayTabsRef" class="day-tabs" @scroll="updateDayTabsScrollState">
            <button
              v-for="group in visibleOpenByDay"
              :key="group.fecha"
              type="button"
              class="day-tab"
              :class="{ 'day-tab--active': selectedDayKey === group.fecha }"
              @click="selectDay(group.fecha)"
            >
              <span class="day-tab__label">
                <span class="day-tab__name">{{ dayTabTitle(group) }}</span>
                <span v-if="group.es_hoy && group.fecha_display" class="day-tab__fecha">{{ group.fecha_display }}</span>
              </span>
              <span class="day-tab__count">{{ group.count }}</span>
            </button>
          </div>

          <button
            v-if="showDayTabsNav"
            type="button"
            class="day-tabs-nav day-tabs-nav--next"
            :disabled="!canScrollDayTabsRight"
            aria-label="Ver días siguientes"
            @click="scrollDayTabs(1)"
          >
            ›
          </button>
        </div>

        <div v-if="visibleOpenByDay.length && tipoFilterTabs.total" class="tipo-tabs-wrap">
          <p class="tipo-tabs__hint">Por tipo · {{ dayTabTitle(activeDayGroup) }}</p>
          <div class="tipo-tabs">
            <button
              type="button"
              class="day-tab tipo-tab"
              :class="{ 'day-tab--active': !selectedTipoFilter }"
              @click="selectTipoFilter('')"
            >
              <span class="day-tab__label">
                <span class="day-tab__name">Todos</span>
              </span>
              <span class="day-tab__count">{{ tipoFilterTabs.total }}</span>
            </button>
            <button
              v-for="tab in tipoFilterTabs.tipos"
              :key="tab.tipo"
              type="button"
              class="day-tab tipo-tab"
              :class="{ 'day-tab--active': selectedTipoFilter === tab.tipo }"
              @click="selectTipoFilter(tab.tipo)"
            >
              <span class="day-tab__label">
                <span class="day-tab__name">{{ tab.label }}</span>
              </span>
              <span class="day-tab__count">{{ tab.count }}</span>
            </button>
          </div>
        </div>
      </div>

      <div v-if="loading" class="open-board__empty">Cargando...</div>
      <div v-else-if="!openByDay.length" class="open-board__empty">No hay tickets abiertos en este momento.</div>
      <div v-else-if="!visibleOpenByDay.length" class="open-board__empty">
        No hay tickets abiertos con el filtro seleccionado.
      </div>

      <div v-else class="open-board__list">
        <article
          v-for="ticket in activeTickets"
          :key="ticket.id"
          class="open-row"
          :class="{ 'open-row--has-banda': muestraBanda(ticket) }"
        >
          <span class="open-row__num">{{ ticket.numero }}</span>

          <div class="open-row__content open-row__content--single">
            <span class="open-row__cliente" :title="ticket.cliente">{{ ticket.cliente || '—' }}</span>
            <span class="open-row__dot">·</span>
            <span class="open-row__asunto" :title="ticket.asunto">{{ ticket.asunto || '—' }}</span>
            <span class="open-row__dot">·</span>
            <span class="open-row__tipo">{{ ticket.tipo_label }}</span>
            <span class="open-row__dot">·</span>
            <span class="open-row__tel">{{ ticket.telefono || '—' }}</span>
            <button
              v-if="ticketMapsUrl(ticket)"
              type="button"
              class="open-row__maps"
              title="Abrir en Google Maps"
              @click.stop="openTicketMaps(ticket)"
            >
              Maps
            </button>
            <span v-if="ticket.direccion" class="open-row__dir" :title="ticket.direccion">{{ ticket.direccion }}</span>
          </div>

          <div class="open-row__actions">
            <div class="open-row__meta" aria-label="Prioridad y estado del ticket">
              <div class="open-row__meta-item">
                <span class="open-row__meta-k">Prioridad</span>
                <span class="open-row__meta-v" :class="`open-row__meta-v--prio-${ticket.prioridad}`">
                  {{ prioridadBadge(ticket.prioridad).label }}
                </span>
              </div>
              <div class="open-row__meta-item">
                <span class="open-row__meta-k">Estado</span>
                <span class="open-row__meta-v" :class="`open-row__meta-v--estado-${ticket.estado}`">
                  {{ estadoBadge(ticket.estado).label }}
                </span>
              </div>
            </div>
            <button type="button" class="tk-btn tk-btn--ghost" @click="goDetalle(ticket)">Ver</button>
            <button
              type="button"
              class="tk-btn tk-btn--ghost"
              :disabled="actionLoadingId === ticket.id"
              @click="openComentarioModal(ticket)"
            >
              Comentario
            </button>
            <button
              type="button"
              class="tk-btn tk-btn--primary"
              :disabled="actionLoadingId === ticket.id"
              @click="openEstadoModal(ticket)"
            >
              Cambio de estado
            </button>
          </div>

          <div
            v-if="muestraBanda(ticket)"
            class="open-row__banda"
            :class="bandaClass(ticket)"
          >
            <span class="open-row__banda-estado">{{ ticket.estado_label }}</span>
            <span v-if="ticket.seguimiento_motivo" class="open-row__banda-motivo">{{ ticket.seguimiento_motivo }}</span>
            <span v-if="ticket.seguimiento_at" class="open-row__banda-fecha">{{ formatDateTimeLima(ticket.seguimiento_at) }}</span>
            <button
              type="button"
              class="open-row__banda-quitar"
              title="Quitar seguimiento"
              :disabled="actionLoadingId === ticket.id"
              @click.stop="quitarSeguimiento(ticket)"
            >
              ×
            </button>
          </div>
        </article>

        <p v-if="!activeTickets.length" class="open-board__empty open-board__empty--inline">
          <template v-if="selectedTipoFilter && activeDayGroup?.tickets?.length">
            No hay tickets de este tipo en {{ dayTabTitle(activeDayGroup) }}.
          </template>
          <template v-else>
            No hay tickets para este día{{ selectedEstadoKpi && selectedEstadoKpi !== 'cerrado' ? ' con el estado seleccionado' : '' }}.
          </template>
        </p>
      </div>
    </div>

    <div v-show="showHistorial" class="historial-panel">
      <div class="section-card historial-filters mb-5">
        <div class="section-card-body grid grid-cols-1 md:grid-cols-5 gap-4">
        <div>
          <label class="field__label">Estado</label>
          <select v-model="filterEstado" class="input !py-2 !text-sm" @change="load">
            <option value="">Todos</option>
            <option v-for="e in catalog.estados" :key="e.value" :value="e.value">{{ e.label }}</option>
          </select>
        </div>
        <div>
          <label class="field__label">Tipo</label>
          <select v-model="filterTipo" class="input !py-2 !text-sm" @change="load">
            <option value="">Todos</option>
            <option v-for="t in catalog.tipos" :key="t.value" :value="t.value">{{ t.label }}</option>
          </select>
        </div>
        <div>
          <label class="field__label">Prioridad</label>
          <select v-model="filterPrioridad" class="input !py-2 !text-sm" @change="load">
            <option value="">Todas</option>
            <option v-for="p in catalog.prioridades" :key="p.value" :value="p.value">{{ p.label }}</option>
          </select>
        </div>
        <div class="md:col-span-2">
          <label class="field__label">Buscar</label>
          <div class="flex gap-2">
            <input
              v-model="search"
              type="search"
              class="input !py-2 !text-sm flex-1"
              placeholder="N° ticket, DNI, nombre..."
              @keyup.enter="load"
            />
            <button type="button" class="btn-secondary" @click="load">Buscar</button>
          </div>
        </div>
      </div>
    </div>

      <div class="section-card historial-table">
        <div class="section-card-header">
          <h3 class="section-card-title text-sm">Historial completo</h3>
        </div>
      <div class="overflow-x-auto">
        <table class="go-table w-full text-sm">
          <thead>
            <tr>
              <th>N°</th>
              <th>Cliente</th>
              <th>Atención</th>
              <th>Tipo</th>
              <th>Prioridad</th>
              <th>Estado</th>
              <th>Asunto</th>
              <th>Antigüedad</th>
              <th>Última actividad</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="10" class="text-center text-gray-400 py-8">Cargando...</td>
            </tr>
            <tr v-else-if="!filteredRows.length">
              <td colspan="10" class="text-center text-gray-400 py-8">No hay tickets con estos filtros.</td>
            </tr>
            <tr v-for="row in filteredRows" :key="row.id" class="hover:bg-slate-50/80">
              <td class="font-mono text-xs">{{ row.numero }}</td>
              <td>
                <div class="font-medium">{{ row.cliente }}</div>
                <div class="text-xs text-gray-500">{{ row.documento }}</div>
              </td>
              <td class="text-xs whitespace-nowrap">
                <span class="badge bg-gray-100 text-gray-700">
                  {{ row.fecha_atencion_label ?? '—' }}
                </span>
              </td>
              <td>{{ row.tipo_label }}</td>
              <td><span class="badge" :class="prioridadBadge(row.prioridad).cls">{{ prioridadBadge(row.prioridad).label }}</span></td>
              <td><span class="badge" :class="estadoBadge(row.estado).cls">{{ estadoBadge(row.estado).label }}</span></td>
              <td class="max-w-[200px] truncate" :title="row.asunto">{{ row.asunto }}</td>
              <td>{{ formatAntiguedad(row.antiguedad_horas) }}</td>
              <td class="text-xs whitespace-nowrap">{{ formatDateTimeLima(row.ultima_actividad_at || row.created_at) }}</td>
              <td>
                <button type="button" class="btn-secondary !text-xs !py-1 !px-2" @click="goDetalle(row)">Ver</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      </div>
    </div>

    <!-- Modal cambio de estado: solo En proceso o Cerrar -->
    <Teleport to="body">
      <div v-if="estadoModal.open" class="tk-modal-backdrop" @click.self="closeEstadoModal">
        <div class="tk-modal">
          <h4 class="tk-modal__title">Cambio de estado</h4>
          <p class="tk-modal__sub">
            {{ estadoModal.ticket?.numero }}
            · <strong>{{ estadoModal.ticket?.cliente || 'Sin nombre' }}</strong>
          </p>
          <p v-if="estadoModal.ticket?.asunto" class="tk-modal__sub tk-modal__sub--muted">
            {{ estadoModal.ticket.asunto }}
          </p>
          <div v-if="actionError" class="alert-error mb-3 text-sm">{{ actionError }}</div>
          <p class="tk-modal__label">Acción</p>
          <div class="tk-pill-grid tk-pill-grid--2">
            <button
              v-for="e in estadosOperativos"
              :key="e.value"
              type="button"
              class="tk-pill tk-pill--pick"
              :class="[
                { 'tk-pill--pick-active': estadoModal.estado === e.value },
                { 'tk-pill--cerrar': e.value === 'cerrar', 'tk-pill--proceso': e.value === 'en_proceso' },
              ]"
              @click="estadoModal.estado = e.value"
            >
              {{ e.label }}
            </button>
          </div>
          <template v-if="isCerrarEstadoSeleccionado()">
            <label class="tk-modal__label mt-3">¿Por qué se cierra? *</label>
            <textarea
              v-model="estadoModal.resolucion"
              rows="4"
              class="tk-modal__input"
              placeholder="Describa la resolución o motivo del cierre..."
            />
          </template>
          <p v-else class="tk-modal__hint">
            El ticket pasará a <strong>En proceso</strong> con franja gris en la fila.
          </p>
          <div class="tk-modal__actions">
            <button type="button" class="tk-btn tk-btn--primary" :disabled="!estadoModal.estado || actionLoadingId" @click="applyEstadoModal">
              Guardar
            </button>
            <button type="button" class="tk-btn tk-btn--ghost" @click="closeEstadoModal">Cancelar</button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Modal comentario: franja con motivo -->
    <Teleport to="body">
      <div v-if="comentarioModal.open" class="tk-modal-backdrop" @click.self="closeComentarioModal">
        <div class="tk-modal tk-modal--wide">
          <h4 class="tk-modal__title">Comentario</h4>
          <p class="tk-modal__sub">
            {{ comentarioModal.ticket?.numero }}
            · <strong>{{ comentarioModal.ticket?.cliente || 'Sin nombre' }}</strong>
          </p>
          <p v-if="comentarioModal.ticket?.asunto" class="tk-modal__sub tk-modal__sub--muted">
            {{ comentarioModal.ticket.asunto }}
          </p>
          <div v-if="actionError" class="alert-error mb-3 text-sm">{{ actionError }}</div>
          <p class="tk-modal__label">Tipo de seguimiento</p>
          <div class="tk-pill-grid">
            <button
              v-for="e in catalog.estados_comentario ?? []"
              :key="e.value"
              type="button"
              class="tk-pill tk-pill--pick"
              :class="{ 'tk-pill--pick-active': comentarioModal.estado === e.value }"
              @click="comentarioModal.estado = e.value"
            >
              {{ e.label }}
            </button>
          </div>
          <label class="tk-modal__label mt-3">Motivo *</label>
          <textarea
            v-model="comentarioModal.motivo"
            rows="3"
            class="tk-modal__input"
            placeholder="Ej.: No responde llamadas"
            maxlength="500"
          />
          <div class="tk-modal__actions">
            <button type="button" class="tk-btn tk-btn--primary" :disabled="!comentarioModal.estado || actionLoadingId" @click="applyComentario">
              Guardar
            </button>
            <button
              v-if="tieneComentarioActivo(comentarioModal.ticket)"
              type="button"
              class="tk-btn tk-btn--secondary"
              :disabled="actionLoadingId"
              @click="quitarComentarioDesdeModal"
            >
              Quitar comentario
            </button>
            <button type="button" class="tk-btn tk-btn--ghost" @click="closeComentarioModal">Cancelar</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.tickets-page {
  max-width: 80rem;
  @apply space-y-5;
}

.tickets-page :deep(.module-header) {
  border-radius: 1rem !important;
  margin-bottom: 0 !important;
  padding: 0.625rem 1rem !important;
  min-height: auto;
}

.tickets-page :deep(.module-header__actions) {
  gap: 0.5rem;
}

.tickets-page > :deep(.module-header) + * {
  margin-top: 1rem !important;
}

.tickets-header-actions {
  @apply flex flex-wrap items-center gap-2;
}

.btn-header {
  @apply inline-flex items-center justify-center rounded-lg border border-white/80 bg-white
    text-gray-700 text-xs font-semibold px-4 py-1.5 shadow-sm
    hover:bg-gray-50 transition;
}

.btn-header--active {
  @apply bg-white text-[var(--mw-primary-dark,#367fa9)] border-white;
}

.btn-nuevo-ticket {
  @apply inline-flex items-center justify-center rounded-lg border text-white text-xs font-semibold px-4 py-1.5 shadow-sm transition;
  background: var(--mw-primary-darker, #2e6da4);
  border-color: rgba(0, 0, 0, 0.08);
}

.btn-nuevo-ticket:hover {
  background: var(--mw-primary-dark, #367fa9);
}

.historial-panel {
  @apply mt-3 space-y-4;
}

.historial-filters,
.historial-table {
  @apply border-gray-200 shadow-sm rounded-xl overflow-hidden;
}

.stats-board {
  @apply grid grid-cols-2 lg:grid-cols-4 gap-3;
}

.tk-stat-card {
  @apply rounded-xl border px-4 py-3 shadow-sm flex flex-col gap-1 text-left transition cursor-pointer;
  background: #fff;
  border-color: rgb(229 231 235);
}

.tk-stat-card:hover {
  @apply shadow-md;
}

.tk-stat-card--active {
  @apply ring-2 ring-offset-1;
}

.tk-stat-card--abierto {
  background: color-mix(in srgb, var(--mw-primary, #3c8dbc) 10%, white);
  border-color: color-mix(in srgb, var(--mw-primary, #3c8dbc) 28%, white);
}

.tk-stat-card--abierto.tk-stat-card--active {
  box-shadow: 0 0 0 2px white, 0 0 0 4px var(--mw-primary, #3c8dbc);
}

.tk-stat-card--en_proceso {
  background: rgba(243, 244, 246, 0.95);
  border-color: rgba(156, 163, 175, 0.45);
}

.tk-stat-card--en_proceso.tk-stat-card--active {
  @apply ring-gray-400;
}

.tk-stat-card--pendiente_cliente {
  background: rgba(254, 249, 195, 0.55);
  border-color: rgba(251, 191, 36, 0.4);
}

.tk-stat-card--pendiente_cliente.tk-stat-card--active {
  @apply ring-amber-400;
}

.tk-stat-card--cerrado {
  background: rgba(220, 252, 231, 0.55);
  border-color: rgba(34, 197, 94, 0.35);
}

.tk-stat-card--cerrado.tk-stat-card--active {
  @apply ring-green-400;
}

.tk-stat-card__label {
  @apply text-[11px] font-medium text-gray-500;
}

.tk-stat-card__value {
  @apply text-2xl font-bold text-gray-800 leading-none;
}

/* Board — compacto, foco en filas */
.open-board {
  @apply bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden;
}

.open-board__head {
  @apply flex flex-col items-stretch gap-2 px-4 py-3 border-b border-gray-100 bg-gray-50/60;
}

.open-board__head .day-tabs-wrap {
  @apply w-full;
}

.open-board__head-title {
  @apply flex items-baseline gap-2 shrink-0 w-full sm:w-auto;
}

.open-board__title {
  @apply text-sm font-semibold text-gray-800;
}

.open-board__sub {
  @apply text-xs text-gray-500;
}

.day-tabs-wrap {
  @apply flex items-center gap-1.5 flex-1 min-w-0 w-full sm:w-auto;
}

.day-tabs-nav {
  @apply shrink-0 inline-flex items-center justify-center w-8 h-8 rounded-lg
    border border-gray-200 bg-white text-lg font-bold text-gray-600 shadow-sm transition;
}

.day-tabs-nav:hover:not(:disabled) {
  border-color: color-mix(in srgb, var(--mw-primary, #3c8dbc) 45%, transparent);
  color: var(--mw-primary-dark, #367fa9);
  background: color-mix(in srgb, var(--mw-primary, #3c8dbc) 6%, white);
}

.day-tabs-nav:disabled {
  @apply opacity-35 cursor-not-allowed;
}

.day-tabs {
  @apply flex items-center gap-2 flex-1 min-w-0 overflow-x-auto;
  scrollbar-width: none;
}

.day-tabs::-webkit-scrollbar {
  display: none;
}

.day-tab {
  @apply inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 transition shrink-0 shadow-sm;
}

.day-tab:hover {
  border-color: color-mix(in srgb, var(--mw-primary, #3c8dbc) 40%, transparent);
  background: color-mix(in srgb, var(--mw-primary, #3c8dbc) 5%, white);
}

.day-tab__label {
  @apply flex flex-col leading-tight;
}

.day-tab__name {
  @apply text-[11px] font-semibold text-gray-700 whitespace-nowrap;
}

.day-tab__fecha {
  @apply text-[10px] text-gray-400;
}

.day-tab__count {
  @apply text-[10px] font-bold rounded-md px-1.5 py-0.5 bg-gray-100 text-gray-600 min-w-[1.1rem] text-center leading-none;
}

.day-tab--active {
  background: var(--mw-primary, #3c8dbc);
  border-color: var(--mw-primary-dark, #367fa9);
  @apply text-white shadow-sm;
}

.day-tab--active .day-tab__name,
.day-tab--active .day-tab__fecha {
  @apply text-white;
}

.day-tab--active .day-tab__count {
  @apply bg-white/25 text-white;
}

.tipo-tabs-wrap {
  @apply w-full min-w-0 pt-1 border-t border-gray-100;
}

.tipo-tabs__hint {
  @apply text-[10px] font-medium uppercase tracking-wide text-gray-400 mb-1.5;
}

.tipo-tabs {
  @apply flex items-center gap-2 flex-wrap sm:flex-nowrap overflow-x-auto;
  scrollbar-width: none;
}

.tipo-tabs::-webkit-scrollbar {
  display: none;
}

.tipo-tab {
  @apply shrink-0;
}

.open-board__empty {
  @apply text-sm text-gray-400 text-center py-8 px-4;
}

.open-board__empty--inline {
  @apply py-4;
}

.open-board__list {
  @apply flex flex-col gap-1.5 p-2.5;
}

.open-row {
  @apply relative flex flex-nowrap items-center gap-3
    rounded-lg border border-gray-200 bg-white px-3 py-3 transition overflow-hidden;
}

.open-row--has-banda {
  @apply py-5;
}

.open-row:hover {
  border-color: color-mix(in srgb, var(--mw-primary, #3c8dbc) 30%, transparent);
  background: color-mix(in srgb, var(--mw-primary, #3c8dbc) 3%, white);
}

.open-row__num {
  @apply font-mono text-sm text-gray-600 font-bold shrink-0 min-w-[3rem];
}

.open-row__content--single {
  @apply flex flex-nowrap items-center gap-2 min-w-0 flex-1 overflow-x-auto text-sm leading-snug;
  scrollbar-width: thin;
}

.open-row__cliente {
  @apply text-base font-semibold text-gray-900 shrink-0 max-w-[13rem] truncate whitespace-nowrap;
}

.open-row__asunto {
  @apply text-base text-gray-800 shrink-0 max-w-[14rem] truncate whitespace-nowrap;
}

.open-row__tipo {
  @apply text-base font-medium shrink-0 whitespace-nowrap;
  color: var(--mw-primary-dark, #367fa9);
}

.open-row__dot {
  @apply text-gray-300 shrink-0 text-base;
}

.open-row__dot--soft {
  @apply text-gray-200;
}

.open-row__tel {
  @apply font-bold shrink-0 whitespace-nowrap text-base tabular-nums;
  color: var(--mw-primary-dark, #367fa9);
}

.open-row__maps {
  @apply shrink-0 rounded-md border px-2.5 py-1 text-sm font-semibold transition;
  border-color: var(--mw-primary, #3c8dbc);
  color: var(--mw-primary-dark, #367fa9);
  background: color-mix(in srgb, var(--mw-primary, #3c8dbc) 8%, white);
}

.open-row__maps:hover {
  background: color-mix(in srgb, var(--mw-primary, #3c8dbc) 16%, white);
}

.open-row__dir {
  @apply text-sm text-gray-600 shrink-0 max-w-[16rem] truncate whitespace-nowrap;
}

.open-row__actions {
  @apply flex flex-nowrap items-center gap-2 shrink-0;
}

.open-row__meta {
  @apply flex items-center gap-3 shrink-0 pr-2 mr-0.5 border-r border-gray-200;
}

.open-row__meta-item {
  @apply flex flex-col leading-tight select-none;
}

.open-row__meta-k {
  @apply text-[10px] uppercase tracking-wide text-gray-400 font-medium;
}

.open-row__meta-v {
  @apply text-sm font-semibold text-gray-800;
}

.open-row__meta-v--prio-normal {
  @apply text-gray-600;
}

.open-row__meta-v--prio-alta {
  @apply text-amber-700;
}

.open-row__meta-v--prio-urgente {
  @apply text-red-700;
}

.open-row__meta-v--estado-abierto {
  color: var(--mw-primary-dark, #367fa9);
}

.open-row__meta-v--estado-en_proceso {
  @apply text-sky-700;
}

.open-row__meta-v--estado-pendiente_cliente {
  @apply text-amber-700;
}

.open-row__meta-v--estado-reprogramado {
  @apply text-blue-700;
}

.open-row__meta-v--estado-no_responde {
  @apply text-gray-600;
}

.open-row__meta-v--estado-visita_manana {
  @apply text-sky-600;
}

.open-row__meta-v--estado-esperando_materiales {
  @apply text-orange-700;
}

.open-row__banda {
  @apply absolute left-1/2 top-1/2 z-[1]
    flex flex-wrap items-center justify-center gap-x-2 gap-y-0.5 px-3 py-1.5
    text-center rounded-lg border shadow-sm;
  transform: translate(-50%, -50%);
  width: max-content;
  max-width: min(28rem, 68%);
  pointer-events: auto;
  backdrop-filter: blur(2px);
}

.open-row__banda-quitar {
  @apply shrink-0 ml-0.5 inline-flex items-center justify-center w-5 h-5 rounded-full
    text-sm font-bold leading-none text-gray-500 bg-white/80 border border-gray-200
    hover:text-red-600 hover:border-red-200 hover:bg-red-50 transition;
}

.open-row__banda-quitar:disabled {
  @apply opacity-40 cursor-not-allowed;
}

.open-row__banda-estado {
  @apply text-[11px] font-bold uppercase tracking-wide text-gray-800;
}

.open-row__banda-motivo {
  @apply text-xs text-gray-700 max-w-[14rem] truncate;
}

.open-row__banda-fecha {
  @apply text-[10px] text-gray-500 whitespace-nowrap;
}

.open-row__banda--pendiente_cliente {
  background: rgba(254, 249, 195, 0.92);
  border-color: rgba(251, 191, 36, 0.35);
}

.open-row__banda--en_proceso {
  background: rgba(243, 244, 246, 0.92);
  border-color: rgba(156, 163, 175, 0.35);
}

.open-row__banda--no_responde {
  background: rgba(243, 244, 246, 0.92);
  border-color: rgba(107, 114, 128, 0.25);
}

.open-row__banda--reprogramado {
  background: rgba(219, 234, 254, 0.9);
  border-color: rgba(59, 130, 246, 0.3);
}

.open-row__banda--visita_manana {
  background: rgba(224, 242, 254, 0.92);
  border-color: rgba(14, 165, 233, 0.3);
}

.open-row__banda--esperando_materiales {
  background: rgba(255, 237, 213, 0.92);
  border-color: rgba(249, 115, 22, 0.3);
}

.open-row__meta-v--estado-resuelto {
  @apply text-green-700;
}

.open-row__meta-v--estado-cerrado,
.open-row__meta-v--estado-cancelado {
  @apply text-gray-500;
}

.tk-btn {
  @apply rounded-md px-3 py-2 text-sm font-medium transition border;
}

.tk-pill-grid {
  @apply grid grid-cols-2 gap-2;
}

.tk-pill--pick {
  @apply w-full justify-center py-2 text-xs normal-case tracking-normal font-medium text-gray-700 rounded-lg cursor-pointer transition;
}

.tk-pill--pick:hover {
  border-color: color-mix(in srgb, var(--mw-primary, #3c8dbc) 40%, transparent);
  background: color-mix(in srgb, var(--mw-primary, #3c8dbc) 5%, white);
}

.tk-pill--pick-active {
  background: var(--mw-primary, #3c8dbc);
  border-color: var(--mw-primary-dark, #367fa9);
  @apply text-white;
}

.tk-btn--ghost {
  @apply border-gray-200 bg-white text-gray-600 hover:bg-gray-50;
}

.tk-btn--secondary {
  @apply border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100;
}

.tk-btn--primary {
  background: var(--mw-primary, #3c8dbc);
  border-color: var(--mw-primary-dark, #367fa9);
  @apply text-white hover:opacity-90;
}

.tk-btn:disabled {
  @apply opacity-50 cursor-not-allowed;
}

.tk-modal-backdrop {
  @apply fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-[1px];
}

.tk-modal {
  @apply w-full max-w-md bg-white rounded-xl border border-gray-200 shadow-xl p-5 space-y-3;
}

.tk-modal--wide {
  @apply max-w-lg;
}

.tk-pill--cerrar.tk-pill--pick-active {
  background: #dc2626;
  border-color: #b91c1c;
}

.tk-pill--proceso.tk-pill--pick-active {
  background: #6b7280;
  border-color: #4b5563;
}

.tk-modal__title {
  @apply text-base font-semibold text-gray-800;
}

.tk-modal__sub {
  @apply text-xs text-gray-500;
}

.tk-modal__sub--muted {
  @apply text-gray-400 -mt-1;
}

.tk-modal__hint {
  @apply text-xs text-gray-500 mt-1;
}

.tk-modal__label {
  @apply block text-xs font-medium text-gray-600 mb-1;
}

.tk-modal__input {
  @apply w-full rounded-lg border border-gray-200 bg-gray-50/50 px-3 py-2 text-sm outline-none resize-none;
}

.tk-modal__input:focus {
  @apply bg-white;
  border-color: var(--mw-primary, #3c8dbc);
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--mw-primary, #3c8dbc) 20%, transparent);
}

.tk-modal__actions {
  @apply flex flex-wrap gap-2 pt-1;
}
</style>
