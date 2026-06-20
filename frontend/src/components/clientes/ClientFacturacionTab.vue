<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import billingApi from '@/services/billing'
import { formatDateLima } from '@/utils/dateFormat'

const props = defineProps({
  clientId: { type: [String, Number], required: true },
})

const router = useRouter()

const rows = ref([])
const loading = ref(true)
const error = ref('')

const summary = computed(() => {
  const pendientes = rows.value.filter((r) => r.estado === 'pendiente')
  const pagadas = rows.value.filter((r) => r.estado === 'pagada')
  const vencidas = rows.value.filter((r) => r.estado === 'vencida' || r.vencida)

  return {
    pendiente: pendientes.reduce((s, r) => s + Number(r.total || 0), 0),
    pagado: pagadas.reduce((s, r) => s + Number(r.total || 0), 0),
    countPendientes: pendientes.length,
    countPagadas: pagadas.length,
    countVencidas: vencidas.length,
  }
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

function goDetalle(row) {
  router.push({ name: 'FacturaDetalle', params: { id: row.id } })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await billingApi.listFacturas({ client_id: props.clientId })
    rows.value = data.data ?? []
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar las facturas del cliente.'
    rows.value = []
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="section-card">
    <header class="section-card-header">
      <div class="section-card-header__main">
        <SectionHeaderIcon title="Facturación del cliente" />
        <h3 class="section-card-title">Facturación del cliente</h3>
      </div>
    </header>

    <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando facturación...</div>
    <template v-else>
      <p v-if="error" class="alert-error mb-3">{{ error }}</p>

      <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2">
          <p class="text-[11px] text-amber-700 font-semibold uppercase">Pendiente</p>
          <p class="text-lg font-bold text-amber-900">{{ formatMoney(summary.pendiente) }}</p>
          <p class="text-[11px] text-amber-700">{{ summary.countPendientes }} recibo(s)</p>
        </div>
        <div class="rounded-lg border border-green-200 bg-green-50 px-3 py-2">
          <p class="text-[11px] text-green-700 font-semibold uppercase">Pagado</p>
          <p class="text-lg font-bold text-green-900">{{ formatMoney(summary.pagado) }}</p>
          <p class="text-[11px] text-green-700">{{ summary.countPagadas }} recibo(s)</p>
        </div>
        <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2">
          <p class="text-[11px] text-red-700 font-semibold uppercase">Vencidas</p>
          <p class="text-lg font-bold text-red-900">{{ summary.countVencidas }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
          <p class="text-[11px] text-slate-600 font-semibold uppercase">Total recibos</p>
          <p class="text-lg font-bold text-slate-900">{{ rows.length }}</p>
        </div>
      </div>

      <div v-if="rows.length === 0" class="text-center py-8 text-gray-400 text-sm border border-dashed border-gray-200 rounded-lg">
        Este cliente aún no tiene recibos generados.
      </div>

      <div v-else class="card-table">
        <table class="compact-table">
          <thead>
            <tr>
              <th>Número</th>
              <th>Periodo</th>
              <th>Monto</th>
              <th>Estado</th>
              <th>Vence</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <td class="font-mono text-xs">{{ row.numero }}</td>
              <td class="text-xs">{{ row.periodo_label || row.periodo || '—' }}</td>
              <td class="text-xs font-medium">{{ formatMoney(row.total) }}</td>
              <td>
                <span class="badge text-[10px]" :class="estadoBadge(row.estado).cls">
                  {{ estadoBadge(row.estado).label }}
                </span>
              </td>
              <td class="text-xs text-gray-500">{{ formatDateLima(row.fecha_limite_pago) }}</td>
              <td>
                <button type="button" class="btn-secondary !text-xs !py-1 !px-2" @click="goDetalle(row)">Ver</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>
