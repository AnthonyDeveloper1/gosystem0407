<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import ProspectoFichaModal from '@/components/ventas/ProspectoFichaModal.vue'
import VentasIconBtn from '@/components/ventas/VentasIconBtn.vue'
import ventasApi from '@/services/ventas'
import { useAuthStore } from '@/store/auth'
import { useGoToast } from '@/composables/useGoToast'
import {
  sellerMisVentasEstadoBadgeClass,
  sellerMisVentasEstadoGroup,
  sellerMisVentasEstadoLabel,
  ventasEstadoBadgeClass,
  ventasEstadoLabel,
} from '@/utils/ventasDisplay'
import {
  currentLimaMonthYear,
  formatDateTimeLima,
  formatMonthYearLima,
  monthBoundsLima,
} from '@/utils/dateFormat'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const goToast = useGoToast()
const listMode = computed(() => route.meta.listMode ?? 'all')
const isOfficeList = computed(() => !!route.meta.officeList)
const isConvertidosView = computed(() => listMode.value === 'convertidos')
const isPendientesView = computed(() => isOfficeList.value && listMode.value === 'pendientes')
const isRevisionView = computed(() => isOfficeList.value && listMode.value === 'observados')
const isSellerView = computed(() => !isOfficeList.value && listMode.value === 'all')
const showProspectCards = computed(() => isSellerView.value || isPendientesView.value)

const titles = {
  all: { title: 'Mis ventas', subtitle: 'Clientes y prospectos que registraste.' },
  observados: { title: 'Observados', subtitle: 'Prospectos observados por atención al cliente.' },
  rechazados: { title: 'Rechazados', subtitle: 'Prospectos rechazados en validación.' },
  aprobados: { title: 'Aprobados', subtitle: 'Prospectos aprobados pendientes de registro como cliente.' },
  pendientes: {
    title: 'Pendientes',
    subtitle: 'Prospectos registrados por vendedoras, pendientes de revisión y registro.',
  },
  convertidos: {
    title: 'Finalizados',
    subtitle: 'Prospectos que ya fueron registrados como cliente formal.',
  },
}

const header = computed(() => {
  const base = titles[listMode.value] ?? titles.all
  if (listMode.value === 'observados' && isOfficeList.value) {
    return {
      title: base.title,
      subtitle: 'Prospectos observados o rechazados en validación.',
    }
  }
  return base
})

const canValidate = computed(() => auth.hasRole(['admin', 'supervisor', 'atencion_cliente']))
const canDelete = computed(() => auth.hasRole(['admin', 'supervisor']))

const DELETABLE_ESTADOS = ['pendiente_validacion', 'observado', 'rechazado', 'en_registro']
const DELETE_CONFIRM = '¿Eliminar este prospecto? Esta acción eliminará el registro y sus evidencias asociadas.'

const selectedIds = ref([])
const deleting = ref(false)

const searchPlaceholder = computed(() => {
  if (isSellerView.value) return 'Buscar por DNI, nombre o celular...'
  if (isConvertidosView.value) return 'Buscar por DNI, nombre, vendedora, cliente...'
  return 'Buscar por DNI, nombre, celular, vendedora...'
})

const items = ref([])
const loading = ref(true)
const error = ref('')
const search = ref('')
const estadoFilter = ref('todos')
const detailOpen = ref(false)
const detailLoading = ref(false)
const detailData = ref(null)
const sellerMonth = ref(currentLimaMonthYear())

const sellerMonthLabel = computed(() =>
  formatMonthYearLima(sellerMonth.value.year, sellerMonth.value.month),
)

const sellerIsCurrentMonth = computed(() => {
  const current = currentLimaMonthYear()
  return (
    sellerMonth.value.year === current.year && sellerMonth.value.month === current.month
  )
})

const sellerCanNextMonth = computed(() => {
  const current = currentLimaMonthYear()
  if (sellerMonth.value.year < current.year) return true
  if (sellerMonth.value.year === current.year && sellerMonth.value.month < current.month) {
    return true
  }
  return false
})

function sellerPrevMonth() {
  let { year, month } = sellerMonth.value
  month -= 1
  if (month < 1) {
    month = 12
    year -= 1
  }
  sellerMonth.value = { year, month }
  load()
}

function sellerNextMonth() {
  if (!sellerCanNextMonth.value) return
  let { year, month } = sellerMonth.value
  month += 1
  if (month > 12) {
    month = 1
    year += 1
  }
  sellerMonth.value = { year, month }
  load()
}

function sellerGoCurrentMonth() {
  sellerMonth.value = currentLimaMonthYear()
  load()
}

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return items.value
  return items.value.filter((p) =>
    [
      p.nombre_completo,
      p.dni,
      p.celular,
      p.direccion,
      p.zona,
      p.registered_by_name,
      p.client_codigo,
      p.client_nombre,
      p.converted_by_name,
      p.observacion_motivo,
      p.motivo_rechazo,
    ]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q))
  )
})

const displayedItems = computed(() => {
  if (!isRevisionView.value || estadoFilter.value === 'todos') {
    return filtered.value
  }
  return filtered.value.filter((p) => p.estado === estadoFilter.value)
})

const emptyMessage = computed(() => {
  if (isSellerView.value) {
    if (search.value.trim() && items.value.length > 0) {
      return 'No hay resultados para tu búsqueda en este mes.'
    }
    return 'No tienes ventas registradas en este mes.'
  }
  if (isConvertidosView.value) return 'No hay prospectos finalizados.'
  return 'No hay prospectos en esta vista.'
})

function listParams() {
  if (listMode.value === 'observados' && isOfficeList.value) {
    return { estados: ['observado', 'rechazado'] }
  }
  if (listMode.value === 'observados') {
    return { estado: 'observado' }
  }
  if (listMode.value === 'aprobados') {
    return { estado: 'aprobado' }
  }
  if (listMode.value === 'pendientes') {
    return { estados: ['pendiente_validacion', 'en_registro'] }
  }
  if (listMode.value === 'rechazados') {
    return { estado: 'rechazado' }
  }
  if (listMode.value === 'convertidos') {
    return { estados: ['finalizado', 'instalado'] }
  }
  if (isSellerView.value) {
    const bounds = monthBoundsLima(sellerMonth.value.year, sellerMonth.value.month)
    return { fecha_inicio: bounds.inicio, fecha_fin: bounds.fin }
  }
  return {}
}

function needsSellerCorrection(row) {
  return row.estado === 'observado' || row.estado === 'rechazado'
}

function motivoText(row) {
  if (row.estado === 'observado') return row.observacion_motivo
  if (row.estado === 'rechazado') return row.motivo_rechazo
  return null
}

function shortAddress(address, maxLength = 52) {
  const text = String(address ?? '').trim()
  if (!text) return '—'
  if (text.length <= maxLength) return text
  return `${text.slice(0, maxLength - 1)}…`
}

function isSellerPendienteCard(row) {
  return sellerMisVentasEstadoGroup(row?.estado) === 'pendiente'
}

function prospectCardEstadoBadgeClass(row) {
  if (isSellerView.value) return sellerMisVentasEstadoBadgeClass(row.estado)
  return ventasEstadoBadgeClass(row.estado)
}

function prospectCardEstadoLabel(row) {
  if (isSellerView.value) return sellerMisVentasEstadoLabel(row)
  return ventasEstadoLabel(row)
}

function isProspectCardPendiente(row) {
  if (isSellerView.value) return isSellerPendienteCard(row)
  return row?.estado === 'pendiente_validacion'
}

function isRowDeletable(row) {
  if (!canDelete.value || row.client_id) return false
  return DELETABLE_ESTADOS.includes(row.estado)
}

const selectableRows = computed(() => displayedItems.value.filter(isRowDeletable))
const showBulkActions = computed(() => canDelete.value && !isConvertidosView.value)
const hasSelection = computed(() => selectedIds.value.length > 0)
const allSelectableSelected = computed(() => {
  const rows = selectableRows.value
  if (!rows.length) return false
  return rows.every((row) => selectedIds.value.includes(row.id))
})

const showSelectColumn = computed(() => showBulkActions.value)
const showDeleteInActions = computed(() => canDelete.value && !isConvertidosView.value)

function clearSelection() {
  selectedIds.value = []
}

function toggleRowSelection(id) {
  if (selectedIds.value.includes(id)) {
    selectedIds.value = selectedIds.value.filter((v) => v !== id)
  } else {
    selectedIds.value = [...selectedIds.value, id]
  }
}

function toggleSelectAll() {
  if (allSelectableSelected.value) {
    clearSelection()
  } else {
    selectedIds.value = selectableRows.value.map((row) => row.id)
  }
}

async function confirmDeleteOne(row) {
  if (!isRowDeletable(row) || deleting.value) return
  if (!confirm(DELETE_CONFIRM)) return

  deleting.value = true
  error.value = ''
  try {
    const { data } = await ventasApi.remove(row.id)
    selectedIds.value = selectedIds.value.filter((id) => id !== row.id)
    if (detailData.value?.id === row.id) closeDetail()
    await load()
    goToast.success(data?.message || 'Prospecto eliminado correctamente.')
  } catch (e) {
    goToast.apiError(e, 'No se pudo eliminar el prospecto.')
  } finally {
    deleting.value = false
  }
}

async function confirmDeleteSelected() {
  if (!hasSelection.value || deleting.value) return
  const count = selectedIds.value.length
  if (!confirm(`¿Eliminar ${count} prospecto(s) seleccionado(s)? Esta acción eliminará los registros y sus evidencias asociadas.`)) {
    return
  }

  deleting.value = true
  error.value = ''
  try {
    const { data } = await ventasApi.removeBulk(selectedIds.value)
    const failed = data?.failed ?? []
    clearSelection()
    if (detailOpen.value && detailData.value && !data?.deleted?.includes(detailData.value.id)) {
      // keep modal if still exists
    } else if (detailData.value?.id && data?.deleted?.includes(detailData.value.id)) {
      closeDetail()
    }
    await load()
    if (failed.length) {
      error.value = failed.map((f) => `#${f.id}: ${f.message}`).join(' · ')
      goToast.warn('Algunos prospectos no pudieron eliminarse.')
    } else {
      error.value = ''
      goToast.success(data?.message || 'Prospecto(s) eliminado(s) correctamente.')
    }
  } catch (e) {
    goToast.apiError(e, 'No se pudieron eliminar los prospectos seleccionados.')
  } finally {
    deleting.value = false
  }
}

async function openDetail(row) {
  detailOpen.value = true
  detailLoading.value = true
  detailData.value = null
  try {
    const { data } = await ventasApi.show(row.id)
    detailData.value = data.data ?? row
  } catch {
    detailData.value = row
  } finally {
    detailLoading.value = false
  }
}

function closeDetail() {
  detailOpen.value = false
  detailData.value = null
}

function viewClientFicha(row) {
  if (!row.client_id) return
  router.push({ name: 'ClienteActivoDetalle', params: { id: String(row.client_id) } })
}

function onFichaError(message) {
  if (message) {
    error.value = message
  }
}

async function onFichaApproved({ prospect, message }) {
  error.value = ''
  goToast.success(message || 'Prospecto aprobado. Continúe con el registro.')
  if (prospect) {
    detailData.value = prospect
    detailOpen.value = true
  }
  await refreshListKeepDetail()
}

async function refreshListKeepDetail() {
  const currentId = detailData.value?.id
  try {
    const { data } = await ventasApi.list(listParams())
    items.value = data.data ?? []
    if (currentId) {
      const row = items.value.find((item) => item.id === currentId)
      if (row && detailData.value) {
        detailData.value = {
          ...detailData.value,
          ...row,
          evidence: detailData.value.evidence ?? row.evidence,
        }
      }
    }
  } catch (e) {
    console.error('[VentasProspectosList] Error actualizando listado:', e?.response?.data ?? e)
  }
}

async function load() {
  loading.value = true
  error.value = ''
  items.value = []
  clearSelection()
  try {
    const { data } = await ventasApi.list(listParams())
    items.value = data.data ?? []
  } catch (e) {
    console.error('[VentasProspectosList] Error cargando prospectos:', e?.response?.data ?? e)
    error.value = isConvertidosView.value
      ? 'No se pudieron cargar los prospectos finalizados.'
      : 'No se pudieron cargar los prospectos.'
    items.value = []
  } finally {
    loading.value = false
  }
}

onMounted(load)

watch(
  () => route.fullPath,
  (path, prev) => {
    if (!path.startsWith('/ventas') || path === prev) return
    search.value = ''
    estadoFilter.value = 'todos'
    detailOpen.value = false
    clearSelection()
    if (!route.meta.officeList && route.meta.listMode === 'all') {
      sellerMonth.value = currentLimaMonthYear()
    }
    load()
  },
)
</script>

<template>
  <div class="page-content ventas-module" data-module="ventas">
    <ModuleHeader :eyebrow="'Ventas'" :title="header.title" :subtitle="header.subtitle" />
    <p v-if="error" class="alert-error">{{ error }}</p>

    <div class="section-card">
      <div class="card-compact__body ventas-op-panel__body">
        <div class="ventas-op-toolbar" :class="{ 'ventas-op-toolbar--seller': isSellerView }">
          <div v-if="isSellerView" class="ventas-op-month-filter">
            <button
              type="button"
              class="ventas-op-month-filter__btn"
              title="Mes anterior"
              @click="sellerPrevMonth"
            >
              Mes anterior
            </button>
            <span class="ventas-op-month-filter__label" :title="sellerMonthLabel">
              {{ sellerMonthLabel }}
            </span>
            <button
              v-if="!sellerIsCurrentMonth"
              type="button"
              class="ventas-op-month-filter__btn"
              title="Mes actual"
              @click="sellerGoCurrentMonth"
            >
              Mes actual
            </button>
            <button
              v-if="sellerCanNextMonth"
              type="button"
              class="ventas-op-month-filter__btn"
              title="Mes siguiente"
              @click="sellerNextMonth"
            >
              Mes siguiente
            </button>
          </div>

          <label class="ventas-op-toolbar__search">
            <svg class="ventas-op-toolbar__search-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input
              v-model="search"
              type="search"
              class="ventas-op-toolbar__input"
              :placeholder="searchPlaceholder"
              autocomplete="off"
            />
          </label>

          <span v-if="!loading" class="ventas-op-toolbar__count">
            {{ isSellerView ? `${displayedItems.length} prospecto(s)` : `${displayedItems.length} en bandeja` }}
          </span>
        </div>

        <div v-if="isRevisionView" class="ventas-op-filters">
          <button
            type="button"
            class="ventas-op-filter ventas-op-filter--todos"
            :class="{ 'ventas-op-filter--active': estadoFilter === 'todos' }"
            @click="estadoFilter = 'todos'"
          >
            Todos
          </button>
          <button
            type="button"
            class="ventas-op-filter ventas-op-filter--observado"
            :class="{ 'ventas-op-filter--active': estadoFilter === 'observado' }"
            @click="estadoFilter = 'observado'"
          >
            Observados
          </button>
          <button
            type="button"
            class="ventas-op-filter ventas-op-filter--rechazado"
            :class="{ 'ventas-op-filter--active': estadoFilter === 'rechazado' }"
            @click="estadoFilter = 'rechazado'"
          >
            Rechazados
          </button>
        </div>

        <div v-if="showBulkActions" class="ventas-op-bulk-bar">
          <span class="ventas-op-bulk-bar__count">
            {{ hasSelection ? `${selectedIds.length} seleccionado(s)` : 'Seleccione prospectos para eliminar' }}
          </span>
          <button
            type="button"
            class="ventas-op-bulk-bar__btn"
            :disabled="!hasSelection || deleting"
            @click="confirmDeleteSelected"
          >
            Eliminar seleccionados
          </button>
        </div>

        <div v-if="loading" class="ventas-op-loading">Cargando...</div>

        <div
          v-else-if="displayedItems.length === 0"
          class="ventas-op-empty"
        >
          {{ emptyMessage }}
        </div>

        <div v-else-if="showProspectCards" class="ventas-seller-cards">
          <article
            v-for="row in displayedItems"
            :key="row.id"
            class="ventas-seller-card"
            :class="{
              'ventas-seller-card--pendiente': isProspectCardPendiente(row),
              'ventas-seller-card--correccion': isSellerView && needsSellerCorrection(row),
              'ventas-seller-card--office': isPendientesView,
            }"
            role="button"
            tabindex="0"
            :aria-label="`Ver detalle de ${row.nombre_completo}`"
            @click="openDetail(row)"
            @keyup.enter="openDetail(row)"
          >
            <div class="ventas-seller-card__head">
              <h3 class="ventas-seller-card__name">{{ row.nombre_completo }}</h3>
              <span :class="prospectCardEstadoBadgeClass(row)">
                {{ prospectCardEstadoLabel(row) }}
              </span>
            </div>

            <dl class="ventas-seller-card__meta">
              <div>
                <dt>DNI</dt>
                <dd class="ventas-seller-card__mono">{{ row.dni }}</dd>
              </div>
              <div>
                <dt>Celular</dt>
                <dd>{{ row.celular || '—' }}</dd>
              </div>
              <template v-if="isPendientesView">
                <div class="ventas-seller-card__meta-row">
                  <div>
                    <dt>Vendedora</dt>
                    <dd class="ventas-seller-card__truncate" :title="row.registered_by_name">
                      {{ row.registered_by_name || '—' }}
                    </dd>
                  </div>
                  <div>
                    <dt>Plan</dt>
                    <dd class="ventas-seller-card__truncate" :title="row.plan_nombre">
                      {{ row.plan_nombre || '—' }}
                    </dd>
                  </div>
                </div>
                <div class="ventas-seller-card__meta-wide">
                  <dt>Dirección</dt>
                  <dd class="ventas-seller-card__truncate" :title="row.direccion">
                    {{ shortAddress(row.direccion, 40) }}
                  </dd>
                </div>
                <div class="ventas-seller-card__meta-wide ventas-seller-card__meta-fecha">
                  <dt>Fecha</dt>
                  <dd class="ventas-seller-card__date">{{ formatDateTimeLima(row.created_at) }}</dd>
                </div>
              </template>
              <template v-else>
                <div class="ventas-seller-card__meta-row">
                  <div>
                    <dt>Dirección</dt>
                    <dd class="ventas-seller-card__truncate" :title="row.direccion">{{ shortAddress(row.direccion, 36) }}</dd>
                  </div>
                  <div>
                    <dt>Fecha</dt>
                    <dd class="ventas-seller-card__date">{{ formatDateTimeLima(row.created_at) }}</dd>
                  </div>
                </div>
              </template>
            </dl>

            <p
              v-if="isSellerView && needsSellerCorrection(row) && motivoText(row)"
              class="ventas-seller-card__hint"
            >
              {{ motivoText(row) }}
            </p>

            <div class="ventas-seller-card__foot">
              <button
                type="button"
                class="ventas-seller-card__review-btn"
                @click.stop="openDetail(row)"
              >
                Revisar
              </button>
            </div>
          </article>
        </div>

        <div v-else class="overflow-x-auto ventas-op-table-wrap">
          <table class="ventas-op-table">
            <thead>
              <tr v-if="isConvertidosView">
                <th>Prospecto</th>
                <th>DNI</th>
                <th>Vendedora</th>
                <th>Cliente</th>
                <th>Finalización</th>
                <th>Finalizado por</th>
                <th class="ventas-op-table__col-actions">Acciones</th>
              </tr>
              <tr v-else-if="isRevisionView">
                <th v-if="showSelectColumn" class="ventas-op-table__col-select">
                  <input
                    type="checkbox"
                    :checked="allSelectableSelected && selectableRows.length > 0"
                    :disabled="!selectableRows.length || deleting"
                    aria-label="Seleccionar todos los eliminables"
                    @change="toggleSelectAll"
                  />
                </th>
                <th>Cliente</th>
                <th>DNI</th>
                <th>Vendedora</th>
                <th>Celular</th>
                <th>Dirección</th>
                <th>Plan</th>
                <th>Estado</th>
                <th>Motivo</th>
                <th>Fecha</th>
                <th class="ventas-op-table__col-actions">Acciones</th>
              </tr>
              <tr v-else>
                <th v-if="showSelectColumn" class="ventas-op-table__col-select">
                  <input
                    type="checkbox"
                    :checked="allSelectableSelected && selectableRows.length > 0"
                    :disabled="!selectableRows.length || deleting"
                    aria-label="Seleccionar todos los eliminables"
                    @change="toggleSelectAll"
                  />
                </th>
                <th>Cliente</th>
                <th>DNI</th>
                <th v-if="isOfficeList">Vendedora</th>
                <th>Celular</th>
                <th>Dirección</th>
                <th>Plan</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th
                  v-if="isPendientesView && (canValidate || canDelete)"
                  class="ventas-op-table__col-actions"
                >
                  Acciones
                </th>
                <th
                  v-else-if="!isPendientesView && showDeleteInActions"
                  class="ventas-op-table__col-actions"
                >
                  Acciones
                </th>
              </tr>
            </thead>
            <tbody>
              <template v-if="isConvertidosView">
                <tr v-for="row in displayedItems" :key="row.id" class="ventas-op-table__row">
                  <td class="ventas-op-table__client">{{ row.nombre_completo }}</td>
                  <td class="ventas-op-table__mono">{{ row.dni }}</td>
                  <td class="ventas-op-table__muted">{{ row.registered_by_name || '—' }}</td>
                  <td class="ventas-op-table__cell">
                    <span v-if="row.client_codigo" class="ventas-op-table__mono ventas-op-table__code">{{ row.client_codigo }}</span>
                    <span v-if="row.client_nombre" class="ventas-op-table__muted block">{{ row.client_nombre }}</span>
                    <span v-if="!row.client_codigo">—</span>
                  </td>
                  <td class="ventas-op-table__date">{{ row.converted_at ? formatDateTimeLima(row.converted_at) : '—' }}</td>
                  <td class="ventas-op-table__muted">{{ row.converted_by_name || '—' }}</td>
                  <td class="ventas-op-table__col-actions">
                    <div
                      v-if="row.client_id"
                      class="ventas-icon-actions"
                      role="group"
                      :aria-label="`Acciones para ${row.nombre_completo}`"
                    >
                      <VentasIconBtn
                        variant="client"
                        title="Ver ficha del cliente"
                        @click="viewClientFicha(row)"
                      />
                    </div>
                    <span v-else class="ventas-op-table__muted">—</span>
                  </td>
                </tr>
              </template>

              <template v-else-if="isRevisionView">
                <tr v-for="row in displayedItems" :key="row.id" class="ventas-op-table__row">
                  <td v-if="showSelectColumn" class="ventas-op-table__col-select">
                    <input
                      v-if="isRowDeletable(row)"
                      type="checkbox"
                      :checked="selectedIds.includes(row.id)"
                      :disabled="deleting"
                      :aria-label="`Seleccionar ${row.nombre_completo}`"
                      @change="toggleRowSelection(row.id)"
                    />
                  </td>
                  <td class="ventas-op-table__client">{{ row.nombre_completo }}</td>
                  <td class="ventas-op-table__mono">{{ row.dni }}</td>
                  <td class="ventas-op-table__muted">{{ row.registered_by_name || '—' }}</td>
                  <td class="ventas-op-table__cell">{{ row.celular }}</td>
                  <td class="ventas-op-table__truncate" :title="row.direccion">{{ row.direccion }}</td>
                  <td class="ventas-op-table__cell">{{ row.plan_nombre || '—' }}</td>
                  <td>
                    <span :class="ventasEstadoBadgeClass(row.estado)">
                      {{ ventasEstadoLabel(row) }}
                    </span>
                  </td>
                  <td class="ventas-op-table__motivo">{{ motivoText(row) || '—' }}</td>
                  <td class="ventas-op-table__date">{{ formatDateTimeLima(row.created_at) }}</td>
                  <td class="ventas-op-table__col-actions">
                    <div class="ventas-icon-actions" role="group" :aria-label="`Acciones para ${row.nombre_completo}`">
                      <button type="button" class="ventas-op-review-btn" @click="openDetail(row)">
                        Revisar
                      </button>
                      <VentasIconBtn
                        v-if="isRowDeletable(row)"
                        variant="delete"
                        title="Eliminar prospecto"
                        :disabled="deleting"
                        @click="confirmDeleteOne(row)"
                      />
                    </div>
                  </td>
                </tr>
              </template>

              <template v-else>
                <tr v-for="row in displayedItems" :key="row.id" class="ventas-op-table__row">
                  <td v-if="showSelectColumn" class="ventas-op-table__col-select">
                    <input
                      v-if="isRowDeletable(row)"
                      type="checkbox"
                      :checked="selectedIds.includes(row.id)"
                      :disabled="deleting"
                      :aria-label="`Seleccionar ${row.nombre_completo}`"
                      @change="toggleRowSelection(row.id)"
                    />
                  </td>
                  <td class="ventas-op-table__client">{{ row.nombre_completo }}</td>
                  <td class="ventas-op-table__mono">{{ row.dni }}</td>
                  <td v-if="isOfficeList" class="ventas-op-table__muted">{{ row.registered_by_name || '—' }}</td>
                  <td class="ventas-op-table__cell">{{ row.celular }}</td>
                  <td class="ventas-op-table__truncate" :title="row.direccion">{{ row.direccion }}</td>
                  <td class="ventas-op-table__cell">{{ row.plan_nombre || '—' }}</td>
                  <td>
                    <span :class="ventasEstadoBadgeClass(row.estado)">
                      {{ ventasEstadoLabel(row) }}
                    </span>
                  </td>
                  <td class="ventas-op-table__date">{{ formatDateTimeLima(row.created_at) }}</td>
                  <td
                    v-if="isPendientesView && (canValidate || canDelete)"
                    class="ventas-op-table__col-actions"
                  >
                    <div class="ventas-icon-actions" role="group" :aria-label="`Acciones para ${row.nombre_completo}`">
                      <button
                        v-if="canValidate"
                        type="button"
                        class="ventas-op-review-btn"
                        @click="openDetail(row)"
                      >
                        Revisar
                      </button>
                      <VentasIconBtn
                        v-if="isRowDeletable(row)"
                        variant="delete"
                        title="Eliminar prospecto"
                        :disabled="deleting"
                        @click="confirmDeleteOne(row)"
                      />
                    </div>
                  </td>
                  <td
                    v-else-if="!isPendientesView && showDeleteInActions && isRowDeletable(row)"
                    class="ventas-op-table__col-actions"
                  >
                    <VentasIconBtn
                      variant="delete"
                      title="Eliminar prospecto"
                      :disabled="deleting"
                      @click="confirmDeleteOne(row)"
                    />
                  </td>
                  <td
                    v-else-if="!isPendientesView && showDeleteInActions"
                    class="ventas-op-table__col-actions"
                  >
                    <span class="ventas-op-table__muted">—</span>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <ProspectoFichaModal
      :open="detailOpen"
      :loading="detailLoading"
      :prospect="detailData"
      :validation-mode="isPendientesView && canValidate"
      :is-seller-view="isSellerView"
      @close="closeDetail"
      @refreshed="load"
      @approved="onFichaApproved"
      @error="onFichaError"
    />
  </div>
</template>
