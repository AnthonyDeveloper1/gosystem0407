<script setup>
import { ref, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import InvoiceDetailView from '@/components/facturacion/InvoiceDetailView.vue'
import billingApi from '@/services/billing'
import { useAuthStore } from '@/store/auth'
import { formatDateLima } from '@/utils/dateFormat'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const rows = ref([])
const stats = ref({})
const loading = ref(true)
const actionLoading = ref(false)
const generating = ref(false)
const error = ref('')
const success = ref('')
const filterEstado = ref('')
const search = ref('')
const confirmModal = ref(null)
const obsForm = ref('')
const invoiceModalOpen = ref(false)
const invoiceDetail = ref(null)
const invoiceLoading = ref(false)
const invoiceLoadError = ref('')
const generateCiclo = ref('all')
const generateOpen = ref(false)
const ciclosActivos = ref([])
const clientFilterId = ref(null)

const filteredRows = computed(() => {
  const q = search.value.trim().toLowerCase()
  return rows.value.filter((r) => {
    if (filterEstado.value && r.estado !== filterEstado.value) return false
    if (!q) return true
    const hay = [r.numero, r.cliente, r.documento, r.plan].join(' ').toLowerCase()
    return hay.includes(q)
  })
})

function estadoBadge(estado) {
  const map = {
    pendiente: { label: 'Pendiente', cls: 'badge-amber' },
    pagada: { label: 'Pagada', cls: 'badge-green' },
    vencida: { label: 'Vencida', cls: 'badge-red' },
    anulada: { label: 'Anulada', cls: 'badge-neutral' },
    cortada: { label: 'Cortada', cls: 'badge-red-dark' },
  }
  return map[estado] ?? { label: estado, cls: 'badge-neutral' }
}

function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

function formatDoc(row) {
  if (!row.documento) return '—'
  return `${(row.tipo_documento ?? 'DNI').toUpperCase()} ${row.documento}`
}

const formatDate = formatDateLima

async function verFactura(row) {
  invoiceModalOpen.value = true
  invoiceDetail.value = null
  invoiceLoadError.value = ''
  invoiceLoading.value = true
  try {
    const { data } = await billingApi.showFactura(row.id)
    if (!data?.data) {
      invoiceLoadError.value = 'No se encontró la factura.'
      return
    }
    invoiceDetail.value = data.data
  } catch (e) {
    if (e.response?.status === 404) {
      invoiceLoadError.value = 'No se encontró la factura.'
    } else {
      invoiceLoadError.value = e.response?.data?.message ?? 'No se pudo cargar la factura.'
    }
  } finally {
    invoiceLoading.value = false
  }
}

function closeInvoiceModal() {
  invoiceModalOpen.value = false
  invoiceDetail.value = null
  invoiceLoadError.value = ''
  invoiceLoading.value = false
}

function printInvoiceModal() {
  window.print()
}

async function loadCiclosActivos() {
  try {
    const { data } = await billingApi.getCiclos()
    ciclosActivos.value = (data.data?.ciclos ?? []).filter((c) => c.estado === 'activo')
  } catch {
    ciclosActivos.value = []
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = {
      estado: filterEstado.value || undefined,
      search: search.value || undefined,
      client_id: clientFilterId.value || undefined,
    }
    const { data } = await billingApi.listFacturas(params)
    rows.value = data.data ?? []
    stats.value = data.stats ?? {}
  } catch {
    error.value = 'No se pudieron cargar las facturas.'
  } finally {
    loading.value = false
  }
}

async function generarPeriodo() {
  if (!auth.isAdmin) return
  generating.value = true
  error.value = ''
  success.value = ''
  generateOpen.value = false
  try {
    const { data } = await billingApi.generarPeriodo({ ciclo: generateCiclo.value })
    success.value = data.message ?? 'Facturas generadas.'
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo generar el periodo.'
  } finally {
    generating.value = false
  }
}

function openConfirmModal(type, row) {
  obsForm.value = ''
  confirmModal.value = { type, row }
}

function closeConfirmModal() {
  confirmModal.value = null
  actionLoading.value = false
}

async function confirmAction() {
  if (!confirmModal.value?.row) return
  actionLoading.value = true
  error.value = ''
  try {
    const { row, type } = confirmModal.value
    const payload = obsForm.value.trim() ? { observacion: obsForm.value.trim() } : {}
    if (type === 'pagar') {
      await billingApi.pagarFactura(row.id, payload)
      success.value = 'Factura marcada como pagada.'
    } else if (type === 'anular') {
      await billingApi.anularFactura(row.id, payload)
      success.value = 'Factura anulada.'
    }
    closeConfirmModal()
    if (invoiceModalOpen.value && invoiceDetail.value?.id === row.id) {
      await verFactura(row)
    }
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo completar la acción.'
    actionLoading.value = false
  }
}

function clearClientFilter() {
  clientFilterId.value = null
  router.replace({ name: 'FacturasInternas', query: {} })
  load()
}

watch(
  () => route.query.cliente_id,
  (id) => {
    clientFilterId.value = id ? Number(id) : null
    load()
  },
  { immediate: true },
)

loadCiclosActivos()
</script>

<template>
  <div class="page-content">
    <ModuleHeader eyebrow="Facturación" title="Facturas internas" subtitle="Comprobantes internos por ciclo y proporcionales.">
      <template #actions>
        <div v-if="auth.isAdmin" class="relative">
          <button type="button" class="btn-primary !text-xs" :disabled="generating" @click="generateOpen = !generateOpen">
            {{ generating ? 'Generando...' : 'Generar facturas ▾' }}
          </button>
          <div v-if="generateOpen" class="absolute right-0 top-full mt-1 z-20 w-56 bg-white border border-gray-200 rounded-xl shadow-lg py-1 text-xs">
            <button
              v-for="c in ciclosActivos"
              :key="c.id"
              type="button"
              class="w-full text-left px-3 py-2 hover:bg-primary/5"
              @click="generateCiclo = c.codigo; generarPeriodo()"
            >
              Generar {{ c.nombre }}
            </button>
            <button
              v-if="ciclosActivos.length"
              type="button"
              class="w-full text-left px-3 py-2 hover:bg-primary/5 border-t border-gray-100"
              @click="generateCiclo = 'all'; generarPeriodo()"
            >
              Generar todos los ciclos activos
            </button>
            <p v-if="!ciclosActivos.length" class="px-3 py-2 text-gray-500">No hay ciclos activos.</p>
          </div>
        </div>
        <button type="button" class="btn-secondary !text-xs" :disabled="loading" @click="load">Actualizar</button>
      </template>
    </ModuleHeader>

    <div v-if="clientFilterId" class="mb-3 flex items-center gap-2 text-xs bg-primary-50 border border-primary-100 rounded-lg px-3 py-2">
      <span class="text-gray-700">Filtrando facturas del cliente #{{ clientFilterId }}</span>
      <button type="button" class="text-primary font-medium hover:underline" @click="clearClientFilter">Ver todas</button>
    </div>

    <div v-if="error" class="alert-error">{{ error }}</div>
    <div v-if="success" class="alert-success">{{ success }}</div>

    <div class="stat-cards mb-3">
      <div class="stat-card"><p class="text-lg font-bold text-gray-900">{{ stats.total ?? 0 }}</p><p class="text-[11px] text-gray-500">Total</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-amber-600">{{ stats.pendientes ?? 0 }}</p><p class="text-[11px] text-gray-500">Pendientes</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-green-600">{{ stats.pagadas ?? 0 }}</p><p class="text-[11px] text-gray-500">Pagadas</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-red-600">{{ stats.vencidas ?? 0 }}</p><p class="text-[11px] text-gray-500">Vencidas</p></div>
      <div class="stat-card"><p class="text-lg font-bold text-primary">{{ formatMoney(stats.total_pendiente) }}</p><p class="text-[11px] text-gray-500">Total pendiente</p></div>
    </div>

    <div class="filters-bar mb-3">
      <input v-model="search" type="search" class="input !py-1.5" placeholder="Buscar número, cliente..." @keyup.enter="load" />
      <select v-model="filterEstado" class="input !py-1.5 lg:max-w-[160px]" @change="load">
        <option value="">Todos los estados</option>
        <option value="pendiente">Pendiente</option>
        <option value="pagada">Pagada</option>
        <option value="vencida">Vencida</option>
        <option value="anulada">Anulada</option>
      </select>
    </div>

    <div class="card-table">
      <div v-if="loading" class="text-center py-8 text-gray-400 text-sm">Cargando...</div>
      <div v-else-if="!filteredRows.length" class="text-center py-8 text-gray-400 text-sm">No hay facturas registradas.</div>
      <div v-else class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>Número</th>
              <th>Cliente</th>
              <th>Documento</th>
              <th>Plan</th>
              <th>Tipo</th>
              <th>Periodo</th>
              <th>Emisión</th>
              <th>Vencimiento</th>
              <th>Total</th>
              <th>Estado</th>
              <th class="w-32">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in filteredRows" :key="row.id">
              <td class="font-mono text-xs">{{ row.numero }}</td>
              <td class="font-medium text-xs max-w-[100px] truncate" :title="row.cliente">{{ row.cliente ?? '—' }}</td>
              <td class="text-xs whitespace-nowrap">{{ formatDoc(row) }}</td>
              <td class="text-xs max-w-[80px] truncate" :title="row.plan">{{ row.plan ?? '—' }}</td>
              <td>
                <span :class="['badge text-[10px]', row.tipo_factura === 'proporcional' ? 'badge-primary' : 'badge-neutral']">
                  {{ row.tipo_label ?? 'Mensual' }}
                </span>
              </td>
              <td class="text-xs whitespace-nowrap">{{ row.periodo_label }}</td>
              <td class="text-xs">{{ formatDate(row.fecha_emision) }}</td>
              <td class="text-xs">{{ formatDate(row.fecha_limite_pago) }}</td>
              <td class="text-xs font-semibold whitespace-nowrap">{{ formatMoney(row.total) }}</td>
              <td><span :class="['badge text-[10px]', estadoBadge(row.estado).cls]">{{ estadoBadge(row.estado).label }}</span></td>
              <td>
                <div class="flex items-center gap-1">
                  <button
                    type="button"
                    class="inv-action inv-action--view"
                    title="Ver factura"
                    @click="verFactura(row)"
                  >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span class="hidden sm:inline">Ver factura</span>
                  </button>
                  <button
                    v-if="row.estado_db === 'pendiente' || row.estado === 'vencida'"
                    type="button"
                    class="inv-action inv-action--pay"
                    title="Marcar pagada"
                    @click="openConfirmModal('pagar', row)"
                  >
                    ✓
                  </button>
                  <button
                    v-if="auth.isAdmin && row.estado_db !== 'anulada' && row.estado_db !== 'pagada'"
                    type="button"
                    class="inv-action inv-action--void"
                    title="Anular"
                    @click="openConfirmModal('anular', row)"
                  >
                    ✕
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <Teleport to="body">
      <div
        v-if="invoiceModalOpen"
        class="invoice-modal-overlay fixed inset-0 z-50 flex items-center justify-center p-4"
        @click.self="closeInvoiceModal"
      >
        <div class="modal-backdrop absolute inset-0 bg-black/40 no-print" aria-hidden="true" />
        <div
          class="invoice-modal-panel relative bg-white rounded-2xl border border-primary/15 shadow-xl w-full flex flex-col"
          role="dialog"
          aria-modal="true"
          aria-labelledby="invoice-modal-title"
        >
          <div class="invoice-modal-header no-print shrink-0 border-b border-gray-100 flex items-center justify-between gap-2">
            <div class="min-w-0">
              <p class="text-[9px] font-semibold uppercase tracking-wide text-primary leading-tight">Factura interna</p>
              <h3 id="invoice-modal-title" class="text-xs font-bold text-gray-900 truncate leading-tight">
                {{ invoiceDetail?.numero ?? 'Detalle de factura' }}
              </h3>
            </div>
            <button
              type="button"
              class="no-print text-gray-400 hover:text-gray-600 text-xl leading-none shrink-0 p-1"
              aria-label="Cerrar"
              @click="closeInvoiceModal"
            >
              ✕
            </button>
          </div>

          <div class="invoice-modal-body invoice-modal-body--scroll">
            <InvoiceDetailView
              :invoice="invoiceDetail"
              :loading="invoiceLoading"
              :load-error="invoiceLoadError"
              embedded
            />
          </div>

          <div class="invoice-modal-footer no-print shrink-0 border-t border-gray-100 bg-white flex flex-wrap justify-end gap-2">
            <button type="button" class="btn-secondary !text-xs !py-1.5 !px-3" @click="closeInvoiceModal">Cerrar</button>
            <button
              type="button"
              class="btn-secondary !text-xs !py-1.5 !px-3 opacity-60 cursor-not-allowed"
              disabled
              title="Próximamente"
            >
              PDF próximamente
            </button>
            <button
              type="button"
              class="btn-primary !text-xs !py-1.5 !px-3"
              :disabled="invoiceLoading || !invoiceDetail"
              @click="printInvoiceModal"
            >
              Imprimir
            </button>
          </div>
        </div>
      </div>

      <div v-if="confirmModal" class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-black/40" @click.self="closeConfirmModal">
        <div class="relative bg-white rounded-2xl shadow-xl border border-gray-100 w-full max-w-md">
          <div class="px-4 py-3 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-sm font-bold text-gray-900">
              {{ confirmModal.type === 'pagar' ? 'Marcar como pagada' : 'Anular factura' }}
            </h3>
            <button type="button" class="text-gray-400" @click="closeConfirmModal">✕</button>
          </div>
          <div class="p-4 text-sm space-y-2">
            <p class="text-gray-700">{{ confirmModal.type === 'pagar' ? '¿Confirmar pago?' : '¿Anular esta factura?' }}</p>
            <p class="font-mono text-xs text-gray-500">{{ confirmModal.row.numero }} — {{ confirmModal.row.cliente }}</p>
            <textarea v-model="obsForm" rows="2" class="input !py-1.5 !text-sm resize-none w-full" placeholder="Observación opcional" />
          </div>
          <div class="px-4 py-3 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" class="btn-secondary !text-xs" @click="closeConfirmModal">Cancelar</button>
            <button type="button" class="btn-primary !text-xs" :disabled="actionLoading" @click="confirmAction">
              {{ actionLoading ? 'Procesando...' : 'Confirmar' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.badge { @apply inline-flex px-2 py-0.5 rounded-md font-medium; }
.badge-green { @apply bg-green-50 text-green-700 border border-green-100; }
.badge-amber { @apply bg-amber-50 text-amber-700 border border-amber-100; }
.badge-red { @apply bg-red-50 text-red-700 border border-red-100; }
.badge-red-dark { @apply bg-red-100 text-red-900 border border-red-200; }
.badge-neutral { @apply bg-gray-50 text-gray-600 border border-gray-100; }
.badge-primary { @apply bg-primary-50 text-primary border border-primary-200; }
.inv-action {
  @apply inline-flex items-center gap-1 px-1.5 py-1 rounded-md text-[10px] font-medium border transition-colors;
}
.inv-action--view {
  @apply border-primary/20 text-primary bg-primary-50 hover:bg-primary-100;
}
.inv-action--pay {
  @apply border-green-200 text-green-700 bg-green-50 hover:bg-green-100 w-7 justify-center;
}
.inv-action--void {
  @apply border-red-200 text-red-700 bg-red-50 hover:bg-red-100 w-7 justify-center;
}

.invoice-modal-panel {
  max-width: min(900px, calc(100% - 2rem));
  max-height: 82vh;
  display: flex;
  flex-direction: column;
}

.invoice-modal-header {
  padding: 10px 18px;
}

.invoice-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  padding: 14px 18px;
  overflow-y: auto;
  overflow-x: hidden;
}

.invoice-modal-footer {
  padding: 10px 18px;
}
</style>
