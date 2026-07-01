<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import ClientDetailHeader from '@/components/clientes/ClientDetailHeader.vue'
import ClientDetailTabs from '@/components/clientes/ClientDetailTabs.vue'
import ClientResumenDataCard from '@/components/clientes/ClientResumenDataCard.vue'
import ClientSummaryCards from '@/components/clientes/ClientSummaryCards.vue'
import ClientServiciosTab from '@/components/clientes/ClientServiciosTab.vue'
import ClientEvidenciasTab from '@/components/clientes/ClientEvidenciasTab.vue'
import ClientTicketsTab from '@/components/clientes/ClientTicketsTab.vue'
import ClientFacturacionTab from '@/components/clientes/ClientFacturacionTab.vue'
import ClientEmailSmsTab from '@/components/clientes/ClientEmailSmsTab.vue'
import ClientDocumentosTab from '@/components/clientes/ClientDocumentosTab.vue'
import ClientEstadisticasTab from '@/components/clientes/ClientEstadisticasTab.vue'
import ClientLogTab from '@/components/clientes/ClientLogTab.vue'
import ClientSmartoltTab from '@/components/clientes/ClientSmartoltTab.vue'
import activeClientsApi from '@/services/activeClients'

const DETAIL_TABS = [
  { id: 'resumen', label: 'Resumen' },
  { id: 'servicios', label: 'Servicios' },
  { id: 'facturacion', label: 'Facturación' },
  { id: 'tickets', label: 'Tickets' },
  { id: 'email_sms', label: 'Email & SMS' },
  { id: 'documentos', label: 'Documentos' },
  { id: 'estadisticas', label: 'Estadísticas' },
  { id: 'evidencias', label: 'Evidencias' },
  { id: 'log', label: 'Log' },
  { id: 'smartolt', label: 'Smartolt' },
]

const VALID_TABS = new Set(DETAIL_TABS.map((t) => t.id))

const route = useRoute()

const clientId = computed(() => route.params.id)
const client = ref(null)
const loading = ref(true)
const error = ref('')
const activeTab = ref('resumen')

function resolveTabFromRoute() {
  const tab = String(route.query.tab || '')
  return VALID_TABS.has(tab) ? tab : 'resumen'
}

async function refreshConexion() {
  if (!client.value?.id) return
  try {
    const { data } = await activeClientsApi.conexiones()
    const item = (data.data?.items ?? []).find((i) => i.cliente_id === client.value.id)
    if (item?.estado_conexion) {
      client.value = { ...client.value, estado_conexion: item.estado_conexion }
    }
  } catch {
    /* mantener estado del detalle */
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await activeClientsApi.show(clientId.value)
    client.value = { ...data.data, estado_conexion: data.data?.estado_conexion ?? 'consultando' }
    await refreshConexion()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el detalle del cliente.'
    client.value = null
  } finally {
    loading.value = false
  }
}

function onServicioUpdated(data) {
  client.value = { ...data, estado_conexion: client.value?.estado_conexion ?? 'consultando' }
  refreshConexion()
}

function onClientUpdated(data) {
  client.value = { ...data, estado_conexion: client.value?.estado_conexion ?? 'consultando' }
  refreshConexion()
}

watch(clientId, () => {
  activeTab.value = resolveTabFromRoute()
  load()
})

watch(() => route.query.tab, () => {
  activeTab.value = resolveTabFromRoute()
})

onMounted(() => {
  activeTab.value = resolveTabFromRoute()
  load()
})
</script>

<template>
  <div class="page-content clients-module-go client-detail-page" data-module="clients">
    <div v-if="error" class="alert-error">{{ error }}</div>

    <div v-if="loading" class="text-center py-16 text-gray-400 text-sm">Cargando detalle del cliente...</div>

    <template v-else-if="client">
      <div class="client-detail-page__head">
        <ClientDetailHeader :client="client" />
      </div>

      <div class="client-detail-page__shell">
        <ClientDetailTabs v-model="activeTab" :tabs="DETAIL_TABS" />

        <div class="client-detail-page__panel">
          <div v-if="activeTab === 'resumen'" class="client-tab-summary">
            <div class="client-tab-content client-tab-summary__data">
              <ClientResumenDataCard :client="client" />
            </div>
            <ClientSummaryCards class="client-tab-summary__notifications" :client="client" />
          </div>

          <div v-else-if="activeTab === 'servicios'" class="client-tab-content client-tab-single-column">
            <ClientServiciosTab
              :client-id="clientId"
              :client="client"
              @updated="onServicioUpdated"
            />
          </div>

          <div v-else-if="activeTab === 'evidencias'" class="client-tab-content client-tab-single-column">
            <ClientEvidenciasTab :client-id="clientId" />
          </div>

          <div v-else-if="activeTab === 'tickets'" class="client-tab-content client-tab-single-column">
            <ClientTicketsTab :client-id="clientId" />
          </div>

          <div v-else-if="activeTab === 'facturacion'" class="client-tab-content client-tab-single-column">
            <ClientFacturacionTab :client-id="clientId" />
          </div>

          <div v-else-if="activeTab === 'email_sms'" class="client-tab-content client-tab-single-column">
            <ClientEmailSmsTab :client="client" @updated="onClientUpdated" />
          </div>

          <div v-else-if="activeTab === 'documentos'" class="client-tab-content client-tab-single-column">
            <ClientDocumentosTab :client-id="clientId" />
          </div>

          <div v-else-if="activeTab === 'estadisticas'" class="client-tab-content client-tab-single-column">
            <ClientEstadisticasTab :client-id="clientId" />
          </div>

          <div v-else-if="activeTab === 'log'" class="client-tab-content client-tab-single-column">
            <ClientLogTab :client-id="clientId" />
          </div>

          <div v-else-if="activeTab === 'smartolt'" class="client-tab-content client-tab-single-column">
            <ClientSmartoltTab :client-id="clientId" />
          </div>
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.client-detail-page {
  @apply pb-8;
}

.client-detail-page__head {
  @apply flex flex-col gap-3 mb-3;
}

.client-detail-page__shell {
  width: 100%;
  border-radius: 12px;
  overflow: hidden;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
}

.client-detail-page__panel {
  background: #ffffff;
  border: 1px solid #d8e1ec;
  border-top: none;
  border-radius: 0 0 12px 12px;
  padding: 0.625rem 0.875rem;
  min-height: 12rem;
}

.client-detail-page__placeholder {
  width: 100%;
  max-width: none;
}
</style>
