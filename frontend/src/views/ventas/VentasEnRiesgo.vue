<script setup>
import { ref, onMounted } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import salesRiskApi from '@/services/salesRisk'
import { formatDateLima } from '@/utils/dateFormat'

const loading = ref(true)
const error = ref('')
const items = ref([])

const formatDate = formatDateLima

function formatMoney(value) {
  return Number(value ?? 0).toFixed(2)
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await salesRiskApi.list()
    items.value = data.data?.items ?? []
  } catch {
    error.value = 'No se pudieron cargar los clientes en riesgo.'
    items.value = []
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page-content ventas-module" data-module="ventas">
    <ModuleHeader
      eyebrow="Ventas"
      title="En riesgo"
      subtitle="Clientes en riesgo de perder comisión"
    />

    <p v-if="error" class="alert-error">{{ error }}</p>

    <div v-if="loading" class="ventas-op-loading">Cargando clientes en riesgo...</div>

    <div v-else-if="!items.length" class="card-compact text-center py-8">
      <p class="text-gray-500 text-sm">No tienes clientes en riesgo en este momento.</p>
    </div>

    <div v-else class="card-table">
      <div class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>Cliente</th>
              <th>Teléfono</th>
              <th>Zona</th>
              <th>Plan</th>
              <th>Fecha instalación</th>
              <th>Mes de permanencia</th>
              <th>Estado factura</th>
              <th class="text-right">Monto pendiente</th>
              <th class="text-right">Días vencido</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in items" :key="`${row.prospect_id}-${row.client_id}`">
              <td class="font-medium text-gray-900">{{ row.client_name ?? row.cliente }}</td>
              <td>{{ row.telefono || '—' }}</td>
              <td>{{ row.zona || '—' }}</td>
              <td>{{ row.plan || '—' }}</td>
              <td class="text-xs text-gray-600">{{ formatDate(row.fecha_instalacion) }}</td>
              <td>{{ row.mes_permanencia }}</td>
              <td>
                <span
                  class="badge"
                  :class="(row.invoice_status ?? row.estado_factura) === 'Vencida' || (row.invoice_status ?? row.estado_factura) === 'Cortada'
                    ? 'bg-red-100 text-red-700'
                    : 'bg-amber-100 text-amber-700'"
                >
                  {{ row.invoice_status ?? row.estado_factura }}
                </span>
              </td>
              <td class="text-right font-medium">S/ {{ formatMoney(row.pending_amount ?? row.monto_pendiente) }}</td>
              <td class="text-right text-gray-600">{{ (row.overdue_days ?? row.dias_vencido) > 0 ? (row.overdue_days ?? row.dias_vencido) : '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
