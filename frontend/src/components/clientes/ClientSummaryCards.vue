<script setup>
import { ref, watch } from 'vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import NotificationSummaryCard from '@/components/clientes/NotificationSummaryCard.vue'
import billingApi from '@/services/billing'
import { buildNotificationCards, resolveCyclePreview } from '@/utils/clientNotificationSummary'

const props = defineProps({
  client: { type: Object, required: true },
})

const cards = ref([])
const loading = ref(true)

async function load() {
  if (!props.client?.id) {
    cards.value = buildNotificationCards(props.client, null, [])
    loading.value = false
    return
  }

  loading.value = true
  let preview = null
  let invoices = []

  try {
    const { data } = await billingApi.getCiclos()
    const cycles = data.data?.ciclos ?? []
    preview = resolveCyclePreview(props.client, cycles)
  } catch (e) {
    console.error('[ClientSummaryCards] Error cargando ciclos de facturación:', e?.response?.data ?? e)
    preview = null
  }

  try {
    const { data } = await billingApi.listFacturas({ client_id: props.client.id })
    invoices = Array.isArray(data.data) ? data.data : []
  } catch (e) {
    console.error('[ClientSummaryCards] Error cargando facturas del cliente:', e?.response?.data ?? e)
    invoices = []
  }

  cards.value = buildNotificationCards(props.client, preview, invoices)
  loading.value = false
}

watch(() => props.client, load, { immediate: true, deep: true })
</script>

<template>
  <SectionCard title="Resumen / Notificaciones" icon="bell" body-class="notification-summary-panel">
    <div v-if="loading" class="text-center py-6 text-gray-400 text-xs">Cargando agenda...</div>
    <div v-else class="notification-summary-grid">
      <NotificationSummaryCard
        v-for="card in cards"
        :key="card.id"
        :title="card.title"
        :value="card.value"
        :subtitle="card.subtitle"
        :icon="card.icon"
        :variant="card.variant"
      />
    </div>
  </SectionCard>
</template>

<style scoped>
:deep(.notification-summary-panel) {
  padding: 0.875rem !important;
}

</style>
