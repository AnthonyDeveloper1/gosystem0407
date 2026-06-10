<script setup>
import { computed } from 'vue'
import { formatDateLima } from '@/utils/dateFormat'

const props = defineProps({
  invoice: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  loadError: { type: String, default: '' },
  embedded: { type: Boolean, default: false },
})

const banner = computed(() => props.invoice?.estado_banner ?? { texto: '—', tono: 'neutral' })

function formatMoney(v) {
  if (v == null) return '—'
  const moneda = props.invoice?.moneda ?? props.invoice?.resumen?.moneda ?? 'PEN'
  return `${moneda === 'PEN' ? 'S/' : moneda} ${Number(v).toFixed(2)}`
}

const formatDate = formatDateLima

function formatDoc() {
  const c = props.invoice?.cliente_detalle
  if (!c?.documento) return '—'
  return `${(c.tipo_documento ?? 'DNI').toUpperCase()} ${c.documento}`
}

function estadoRowBadge(estado) {
  const map = {
    pendiente: 'badge-amber',
    pagada: 'badge-green',
    vencida: 'badge-red',
    anulada: 'badge-neutral',
    cortada: 'badge-red-dark',
  }
  return map[estado] ?? 'badge-neutral'
}
</script>

<template>
  <div v-if="loading" :class="['text-center text-gray-400 text-sm', embedded ? 'py-8' : 'py-16']">Cargando factura...</div>

  <div v-else-if="loadError" :class="['text-center px-4', embedded ? 'py-8' : 'py-16']">
    <p class="text-gray-600 font-medium">{{ loadError }}</p>
  </div>

  <div v-else-if="!invoice" :class="['text-center', embedded ? 'py-8' : 'py-16']">
    <p class="text-gray-600 font-medium">No se encontró la factura.</p>
  </div>

  <div v-else class="print-area" :class="['invoice-doc', { 'invoice-doc--embedded': embedded }]">
    <header class="invoice-head">
      <div class="invoice-head__brand">
        <div class="invoice-logo">GO</div>
        <div>
          <p class="invoice-brand-name">{{ invoice.empresa?.nombre ?? 'GO Systems' }}</p>
          <p class="invoice-brand-sub">{{ invoice.empresa?.subtitulo ?? 'Sistema ERP ISP' }}</p>
          <p v-if="invoice.empresa?.ruc" class="invoice-brand-meta">RUC {{ invoice.empresa.ruc }}</p>
        </div>
      </div>
      <div class="invoice-head__meta">
        <p class="invoice-type">Factura interna</p>
        <p class="invoice-number">{{ invoice.numero }}</p>
        <span :class="['invoice-status', `invoice-status--${banner.tono}`]">{{ banner.texto }}</span>
      </div>
    </header>

    <div class="invoice-dates">
      <div><span class="lbl">Emisión</span> {{ formatDate(invoice.fecha_emision) }}</div>
      <div><span class="lbl">Vencimiento / pago</span> {{ formatDate(invoice.fecha_limite_pago) }}</div>
      <div><span class="lbl">Corte estimado</span> {{ formatDate(invoice.fecha_corte) }}</div>
      <div v-if="invoice.fecha_pago"><span class="lbl">Fecha pago</span> {{ formatDate(invoice.fecha_pago) }}</div>
    </div>

    <div class="invoice-panels">
      <section class="invoice-panel">
        <h3>Empresa</h3>
        <p class="font-semibold text-gray-900">{{ invoice.empresa?.nombre }}</p>
        <p class="text-gray-600 text-xs">{{ invoice.empresa?.subtitulo }}</p>
        <p v-if="invoice.empresa?.direccion" class="text-xs text-gray-500 mt-1">{{ invoice.empresa.direccion }}</p>
        <p v-if="invoice.empresa?.telefono" class="text-xs text-gray-500">{{ invoice.empresa.telefono }}</p>
      </section>
      <section class="invoice-panel">
        <h3>Cliente</h3>
        <p class="font-semibold text-gray-900">{{ invoice.cliente_detalle?.nombre ?? invoice.cliente ?? '—' }}</p>
        <p class="text-xs text-gray-600">{{ formatDoc() }}</p>
        <p v-if="invoice.cliente_detalle?.codigo_cliente" class="text-xs text-gray-500">Código: {{ invoice.cliente_detalle.codigo_cliente }}</p>
        <p v-if="invoice.cliente_detalle?.codigo_pago" class="text-xs text-gray-500">Código pago: {{ invoice.cliente_detalle.codigo_pago }}</p>
        <p v-if="invoice.cliente_detalle?.telefono" class="text-xs text-gray-500">Tel: {{ invoice.cliente_detalle.telefono }}</p>
        <p v-if="invoice.cliente_detalle?.direccion" class="text-xs text-gray-500">{{ invoice.cliente_detalle.direccion }}</p>
        <p v-if="invoice.cliente_detalle?.ip_address" class="text-xs font-mono text-primary">IP: {{ invoice.cliente_detalle.ip_address }}</p>
        <p v-if="invoice.cliente_detalle?.plan" class="text-xs mt-1"><span class="text-gray-500">Plan:</span> {{ invoice.cliente_detalle.plan }}</p>
      </section>
    </div>

    <div class="invoice-type-box">
      <span :class="['badge', invoice.tipo_factura === 'proporcional' ? 'badge-primary' : 'badge-neutral']">
        {{ invoice.tipo_label ?? 'Mensual' }}
      </span>
      <span v-if="invoice.ciclo_detalle" class="text-xs text-gray-500">· {{ invoice.ciclo_detalle.nombre }}</span>
      <p class="text-xs text-gray-600 mt-1">{{ invoice.tipo_descripcion }}</p>
    </div>

    <table class="invoice-table">
      <thead>
        <tr>
          <th>Descripción</th>
          <th>Periodo</th>
          <th class="text-right">Precio</th>
          <th class="text-right">Impuesto</th>
          <th class="text-center">Cant.</th>
          <th class="text-right">Total</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(line, i) in invoice.lineas" :key="i">
          <td>{{ line.descripcion }}</td>
          <td class="whitespace-nowrap text-xs">{{ line.periodo }}</td>
          <td class="text-right">{{ formatMoney(line.precio) }}</td>
          <td class="text-right">{{ formatMoney(line.impuesto) }}</td>
          <td class="text-center">{{ line.cantidad }}</td>
          <td class="text-right font-semibold">{{ formatMoney(line.total) }}</td>
        </tr>
      </tbody>
    </table>

    <div class="invoice-totals">
      <div class="invoice-totals__row"><span>Subtotal</span><span>{{ formatMoney(invoice.resumen?.subtotal ?? invoice.subtotal) }}</span></div>
      <div class="invoice-totals__row"><span>IGV ({{ invoice.igv_porcentaje }}%)</span><span>{{ formatMoney(invoice.resumen?.igv ?? invoice.igv) }}</span></div>
      <div v-if="invoice.resumen?.otros" class="invoice-totals__row"><span>Otros impuestos</span><span>{{ formatMoney(invoice.resumen.otros) }}</span></div>
      <div v-if="invoice.resumen?.descuento" class="invoice-totals__row"><span>Descuento</span><span>-{{ formatMoney(invoice.resumen.descuento) }}</span></div>
      <div class="invoice-totals__row invoice-totals__row--total"><span>Total</span><span>{{ formatMoney(invoice.resumen?.total ?? invoice.total) }}</span></div>
    </div>

    <section v-if="embedded && invoice.deuda_resumen?.length" class="invoice-debt invoice-debt--collapsible">
      <details class="invoice-debt-details" open>
        <summary class="invoice-debt-summary">Resumen de deuda ({{ invoice.deuda_resumen.length }})</summary>
        <table class="invoice-debt-table">
          <thead>
            <tr>
              <th>Número</th>
              <th>Emitido</th>
              <th>Venc.</th>
              <th>Total</th>
              <th>Estado</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(d, i) in invoice.deuda_resumen" :key="i">
              <td class="font-mono">{{ d.numero }}</td>
              <td>{{ formatDate(d.emitido) }}</td>
              <td>{{ formatDate(d.vencimiento) }}</td>
              <td>{{ formatMoney(d.total) }}</td>
              <td><span :class="['badge', estadoRowBadge(d.estado)]">{{ d.estado }}</span></td>
            </tr>
          </tbody>
        </table>
      </details>
    </section>
    <section v-else-if="invoice.deuda_resumen?.length" class="invoice-debt">
      <h3 class="text-xs font-bold text-gray-700 mb-2">Resumen de deuda</h3>
      <table class="invoice-debt-table">
        <thead>
          <tr>
            <th>Número</th>
            <th>Emitido</th>
            <th>Vencimiento</th>
            <th>Total</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(d, i) in invoice.deuda_resumen" :key="i">
            <td class="font-mono text-xs">{{ d.numero }}</td>
            <td>{{ formatDate(d.emitido) }}</td>
            <td>{{ formatDate(d.vencimiento) }}</td>
            <td>{{ formatMoney(d.total) }}</td>
            <td><span :class="['badge text-[10px]', estadoRowBadge(d.estado)]">{{ d.estado }}</span></td>
          </tr>
        </tbody>
      </table>
    </section>

    <p v-if="invoice.observacion" class="text-xs text-gray-500 border-t border-gray-100 pt-3 mt-3">
      <span class="font-medium">Observación:</span> {{ invoice.observacion }}
    </p>

    <div class="invoice-actions no-print">
      <slot name="actions" />
    </div>
  </div>
</template>

<style scoped>
.invoice-doc { @apply bg-white rounded-2xl border border-gray-100 shadow-sm p-5 md:p-6; }
.invoice-doc--embedded { @apply rounded-none border-0 shadow-none p-0; }
.invoice-head { @apply flex flex-col md:flex-row md:justify-between gap-4 pb-4 border-b border-gray-100; }
.invoice-head__brand { @apply flex gap-3 items-center; }
.invoice-logo { @apply w-12 h-12 rounded-xl bg-primary text-white font-bold text-lg flex items-center justify-center; }
.invoice-brand-name { @apply text-base font-bold text-gray-900; }
.invoice-brand-sub { @apply text-xs text-gray-500; }
.invoice-brand-meta { @apply text-[11px] text-gray-400; }
.invoice-head__meta { @apply text-right; }
.invoice-type { @apply text-[10px] uppercase tracking-wide text-primary font-semibold; }
.invoice-number { @apply text-lg font-bold font-mono text-gray-900; }
.invoice-status { @apply inline-block mt-1 px-3 py-1 rounded-lg text-xs font-bold uppercase; }
.invoice-status--pendiente { @apply bg-amber-50 text-amber-800 border border-amber-200; }
.invoice-status--pagado { @apply bg-green-50 text-green-800 border border-green-200; }
.invoice-status--vencida { @apply bg-red-50 text-red-800 border border-red-200; }
.invoice-status--anulada { @apply bg-gray-100 text-gray-600 border border-gray-200; }
.invoice-status--cortada { @apply bg-red-100 text-red-900 border border-red-300; }
.invoice-dates { @apply grid grid-cols-2 md:grid-cols-4 gap-2 py-3 text-xs; }
.invoice-dates .lbl { @apply text-gray-500 block text-[10px]; }
.invoice-panels { @apply grid md:grid-cols-2 gap-3 my-3; }
.invoice-panel { @apply bg-gray-50 rounded-xl border border-gray-100 p-3; }
.invoice-panel h3 { @apply text-[10px] font-bold uppercase tracking-wide text-gray-500 mb-2; }
.invoice-type-box { @apply mb-3 p-2 rounded-lg bg-primary-50 border border-primary-100; }
.invoice-table { @apply w-full text-xs border-collapse; }
.invoice-table th { @apply text-left py-2 px-2 border-b border-gray-200 text-gray-500 font-semibold; }
.invoice-table td { @apply py-2 px-2 border-b border-gray-50 text-gray-800; }
.invoice-totals { @apply ml-auto max-w-xs mt-4 space-y-1 text-sm; }
.invoice-totals__row { @apply flex justify-between gap-4 text-gray-700; }
.invoice-totals__row--total { @apply font-bold text-gray-900 text-base pt-2 border-t border-gray-200; }
.invoice-debt { @apply mt-4 pt-4 border-t border-gray-100; }
.invoice-debt-table { @apply w-full text-xs; }
.invoice-debt-table th { @apply text-left py-1 text-gray-500 font-medium; }
.invoice-debt-table td { @apply py-1 text-gray-700; }
.invoice-actions { @apply flex flex-wrap gap-2 mt-6 pt-4 border-t border-gray-100; }
.badge { @apply inline-flex px-2 py-0.5 rounded-md font-medium; }
.badge-green { @apply bg-green-50 text-green-700 border border-green-100; }
.badge-amber { @apply bg-amber-50 text-amber-700 border border-amber-100; }
.badge-red { @apply bg-red-50 text-red-700 border border-red-100; }
.badge-red-dark { @apply bg-red-100 text-red-900 border border-red-200; }
.badge-neutral { @apply bg-gray-50 text-gray-600 border border-gray-100; }
.badge-primary { @apply bg-primary-50 text-primary border border-primary-200; }

/* Modal embebido: compacto en pantalla; impresión sin cambios */
@media screen {
  .invoice-doc--embedded .invoice-head {
    @apply flex-row justify-between gap-2 pb-2 mb-0;
  }
  .invoice-doc--embedded .invoice-logo {
    @apply w-9 h-9 rounded-lg text-sm;
  }
  .invoice-doc--embedded .invoice-brand-name {
    @apply text-sm leading-tight;
  }
  .invoice-doc--embedded .invoice-brand-sub,
  .invoice-doc--embedded .invoice-brand-meta {
    @apply text-[10px] leading-tight;
  }
  .invoice-doc--embedded .invoice-head__meta {
    @apply text-right shrink-0;
  }
  .invoice-doc--embedded .invoice-type {
    @apply text-[9px];
  }
  .invoice-doc--embedded .invoice-number {
    @apply text-sm leading-tight;
  }
  .invoice-doc--embedded .invoice-status {
    @apply mt-0.5 px-2 py-0.5 rounded-md text-[10px];
  }
  .invoice-doc--embedded .invoice-dates {
    @apply grid-cols-2 sm:grid-cols-4 gap-x-2 gap-y-0.5 py-1.5 text-[11px] leading-snug;
  }
  .invoice-doc--embedded .invoice-dates .lbl {
    @apply inline text-[9px] mr-0.5;
  }
  .invoice-doc--embedded .invoice-panels {
    @apply gap-2 my-1.5;
  }
  .invoice-doc--embedded .invoice-panel {
    @apply rounded-lg p-2;
  }
  .invoice-doc--embedded .invoice-panel h3 {
    @apply mb-1 text-[9px];
  }
  .invoice-doc--embedded .invoice-panel p {
    @apply leading-snug;
  }
  .invoice-doc--embedded .invoice-type-box {
    @apply mb-1.5 px-2 py-1 rounded-md;
  }
  .invoice-doc--embedded .invoice-type-box p {
    @apply mt-0.5 leading-snug;
  }
  .invoice-doc--embedded .invoice-table {
    @apply text-[12px];
  }
  .invoice-doc--embedded .invoice-table th {
    @apply py-1 px-1.5 text-[10px];
  }
  .invoice-doc--embedded .invoice-table td {
    @apply py-1 px-1.5;
  }
  .invoice-doc--embedded .invoice-totals {
    @apply mt-2 space-y-0.5 text-xs;
  }
  .invoice-doc--embedded .invoice-totals__row--total {
    @apply text-sm pt-1;
  }
  .invoice-doc--embedded .invoice-debt {
    @apply mt-2 pt-2;
  }
  .invoice-doc--embedded .invoice-debt-summary {
    @apply text-[11px] font-bold text-gray-700 cursor-pointer list-none;
  }
  .invoice-doc--embedded .invoice-debt-summary::-webkit-details-marker {
    display: none;
  }
  .invoice-doc--embedded .invoice-debt-details[open] .invoice-debt-table {
    @apply mt-1.5;
  }
  .invoice-doc--embedded .invoice-debt-table {
    @apply text-[11px];
  }
  .invoice-doc--embedded .invoice-debt-table th,
  .invoice-doc--embedded .invoice-debt-table td {
    @apply py-0.5;
  }
  .invoice-doc--embedded .badge {
    @apply px-1.5 py-0 text-[10px];
  }
  .invoice-doc--embedded .invoice-actions {
    @apply hidden;
  }
}

@media print {
  .invoice-doc { box-shadow: none; border: none; }
  .invoice-doc--embedded .invoice-actions {
    display: none !important;
  }
  .invoice-debt-details summary {
    display: none !important;
  }
  .invoice-debt-details .invoice-debt-table {
    display: table !important;
  }
}
</style>
