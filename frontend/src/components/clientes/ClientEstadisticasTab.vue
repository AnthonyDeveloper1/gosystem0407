<script setup>
import { ref, onMounted } from 'vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import activeClientsApi from '@/services/activeClients'

const props = defineProps({
  clientId: { type: [String, Number], required: true },
})

const stats = ref(null)
const loading = ref(true)
const error = ref('')

function formatMoney(v) {
  if (v == null) return '—'
  return `S/ ${Number(v).toFixed(2)}`
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await activeClientsApi.estadisticas(props.clientId)
    stats.value = data.data ?? null
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar las estadísticas.'
    stats.value = null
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
        <SectionHeaderIcon title="Estadísticas del cliente" />
        <h3 class="section-card-title">Estadísticas</h3>
      </div>
    </header>

    <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando estadísticas...</div>
    <template v-else-if="stats">
      <p v-if="error" class="alert-error mb-3">{{ error }}</p>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3">
          <p class="text-[11px] text-slate-500 uppercase font-semibold">Meses activo</p>
          <p class="text-2xl font-bold text-slate-900">{{ stats.meses_activo }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3">
          <p class="text-[11px] text-slate-500 uppercase font-semibold">Total facturado</p>
          <p class="text-xl font-bold text-slate-900">{{ formatMoney(stats.total_facturado) }}</p>
        </div>
        <div class="rounded-lg border border-green-200 bg-green-50 px-3 py-3">
          <p class="text-[11px] text-green-700 uppercase font-semibold">Total pagado</p>
          <p class="text-xl font-bold text-green-900">{{ formatMoney(stats.total_pagado) }}</p>
        </div>
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-3">
          <p class="text-[11px] text-amber-700 uppercase font-semibold">Saldo pendiente</p>
          <p class="text-xl font-bold text-amber-900">{{ formatMoney(stats.saldo_pendiente) }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 px-3 py-3">
          <p class="text-[11px] text-slate-500 uppercase font-semibold">Recibos</p>
          <p class="text-sm text-slate-800">{{ stats.facturas_pagadas }} pagados · {{ stats.facturas_pendientes }} pendientes</p>
          <p class="text-xs text-slate-500">{{ stats.facturas_total }} total</p>
        </div>
        <div class="rounded-lg border border-slate-200 px-3 py-3">
          <p class="text-[11px] text-slate-500 uppercase font-semibold">Tickets</p>
          <p class="text-sm text-slate-800">{{ stats.tickets_abiertos }} abiertos · {{ stats.tickets_cerrados }} cerrados</p>
          <p class="text-xs text-slate-500">{{ stats.tickets_total }} total</p>
        </div>
        <div class="rounded-lg border border-slate-200 px-3 py-3">
          <p class="text-[11px] text-slate-500 uppercase font-semibold">Evidencias</p>
          <p class="text-2xl font-bold text-slate-900">{{ stats.evidencias_total }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 px-3 py-3">
          <p class="text-[11px] text-slate-500 uppercase font-semibold">Documentos</p>
          <p class="text-2xl font-bold text-slate-900">{{ stats.documentos_total }}</p>
        </div>
      </div>
    </template>
    <p v-else-if="error" class="alert-error">{{ error }}</p>
  </div>
</template>
