<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import InvoiceDetailView from '@/components/facturacion/InvoiceDetailView.vue'
import billingApi from '@/services/billing'
import { useAuthStore } from '@/store/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const invoice = ref(null)
const loading = ref(true)
const error = ref('')
const actionLoading = ref(false)
const confirmModal = ref(null)
const obsForm = ref('')

async function loadInvoice() {
  const id = route.params.id
  if (!id) {
    error.value = 'No se encontró la factura.'
    loading.value = false
    return
  }

  loading.value = true
  error.value = ''
  invoice.value = null
  try {
    const { data } = await billingApi.showFactura(id)
    invoice.value = data.data ?? null
    if (!invoice.value) {
      error.value = 'No se encontró la factura.'
    }
  } catch (e) {
    if (e.response?.status === 404) {
      error.value = 'No se encontró la factura.'
    } else {
      error.value = e.response?.data?.message ?? 'No se pudo cargar la factura.'
    }
  } finally {
    loading.value = false
  }
}

function goBack() {
  if (window.history.length > 1) {
    router.back()
  } else {
    router.push('/facturacion/facturas')
  }
}

function printInvoice() {
  window.print()
}

function openConfirm(type) {
  obsForm.value = ''
  confirmModal.value = type
}

function closeConfirm() {
  confirmModal.value = null
}

async function confirmAction() {
  if (!invoice.value?.id || !confirmModal.value) return
  actionLoading.value = true
  error.value = ''
  try {
    const payload = obsForm.value.trim() ? { observacion: obsForm.value.trim() } : {}
    if (confirmModal.value === 'pagar') {
      await billingApi.pagarFactura(invoice.value.id, payload)
    } else {
      await billingApi.anularFactura(invoice.value.id, payload)
    }
    closeConfirm()
    await loadInvoice()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo completar la acción.'
  } finally {
    actionLoading.value = false
  }
}

const canPagar = () => Boolean(invoice.value?.puede_pagar)
const canAnular = () => Boolean(invoice.value?.puede_anular && auth.isAdmin)

watch(() => route.params.id, loadInvoice)
onMounted(loadInvoice)
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader class="no-print" eyebrow="Facturación" title="Detalle de factura" :subtitle="invoice?.numero ?? ''">
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="goBack">Volver</button>
      </template>
    </ModuleHeader>

    <div v-if="error" class="alert-error no-print mb-3">{{ error }}</div>

    <InvoiceDetailView :invoice="invoice" :loading="loading">
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="goBack">Volver</button>
        <button type="button" class="btn-secondary !text-xs" @click="printInvoice">Imprimir</button>
        <button type="button" class="btn-secondary !text-xs opacity-60 cursor-not-allowed" disabled title="Próximamente">
          PDF próximamente
        </button>
        <button
          v-if="canPagar() && invoice?.estado_db !== 'pagada'"
          type="button"
          class="btn-primary !text-xs !bg-green-600 hover:!bg-green-700"
          @click="openConfirm('pagar')"
        >
          Marcar como pagada
        </button>
        <button
          v-if="canAnular()"
          type="button"
          class="btn-secondary !text-xs !text-red-700 !border-red-200"
          @click="openConfirm('anular')"
        >
          Anular factura
        </button>
      </template>
    </InvoiceDetailView>

    <Teleport to="body">
      <div v-if="confirmModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 no-print" @click.self="closeConfirm">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 w-full max-w-md">
          <div class="px-4 py-3 border-b border-gray-100">
            <h3 class="text-sm font-bold">{{ confirmModal === 'pagar' ? 'Marcar como pagada' : 'Anular factura' }}</h3>
          </div>
          <div class="p-4 text-sm space-y-2">
            <p>{{ confirmModal === 'pagar' ? '¿Confirmar pago de esta factura?' : '¿Anular esta factura?' }}</p>
            <p class="font-mono text-xs text-gray-500">{{ invoice?.numero }}</p>
            <textarea v-model="obsForm" rows="2" class="input !py-1.5 !text-sm w-full resize-none" placeholder="Observación opcional" />
          </div>
          <div class="px-4 py-3 border-t flex justify-end gap-2">
            <button type="button" class="btn-secondary !text-xs" @click="closeConfirm">Cancelar</button>
            <button type="button" class="btn-primary !text-xs" :disabled="actionLoading" @click="confirmAction">
              {{ actionLoading ? 'Procesando...' : 'Confirmar' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

