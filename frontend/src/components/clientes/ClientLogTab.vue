<script setup>
import { ref, onMounted } from 'vue'
import SectionHeaderIcon from '@/components/ui/SectionHeaderIcon.vue'
import activeClientsApi from '@/services/activeClients'

const props = defineProps({
  clientId: { type: [String, Number], required: true },
})

const items = ref([])
const loading = ref(true)
const error = ref('')
const page = ref(1)
const lastPage = ref(1)

async function load(p = 1) {
  loading.value = true
  error.value = ''
  try {
    const { data } = await activeClientsApi.activityLog(props.clientId, { page: p, per_page: 25 })
    items.value = data.data ?? []
    page.value = data.meta?.current_page ?? 1
    lastPage.value = data.meta?.last_page ?? 1
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el historial.'
    items.value = []
  } finally {
    loading.value = false
  }
}

onMounted(() => load(1))
</script>

<template>
  <div class="section-card">
    <header class="section-card-header">
      <div class="section-card-header__main">
        <SectionHeaderIcon title="Historial de actividad" />
        <h3 class="section-card-title">Log de actividad</h3>
      </div>
    </header>

    <div v-if="loading" class="text-center py-10 text-gray-400 text-sm">Cargando historial...</div>
    <template v-else>
      <p v-if="error" class="alert-error mb-3">{{ error }}</p>
      <div v-if="items.length === 0" class="text-center py-8 text-gray-400 text-sm border border-dashed border-gray-200 rounded-lg">
        Sin registros de actividad para este cliente.
      </div>
      <ul v-else class="space-y-3">
        <li
          v-for="item in items"
          :key="item.id"
          class="flex gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2.5"
        >
          <div class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full" :class="item.result === 'ok' ? 'bg-green-500' : 'bg-red-500'" />
          <div class="min-w-0 flex-1">
            <p class="text-sm font-medium text-slate-900">{{ item.action_label }}</p>
            <p v-if="item.message" class="text-xs text-slate-600 mt-0.5">{{ item.message }}</p>
            <p class="text-[11px] text-slate-400 mt-1">
              {{ item.created_at }}<span v-if="item.user_name"> · {{ item.user_name }}</span>
            </p>
          </div>
        </li>
      </ul>
      <div v-if="lastPage > 1" class="flex justify-center gap-2 mt-4">
        <button type="button" class="btn-secondary !text-xs" :disabled="page <= 1 || loading" @click="load(page - 1)">Anterior</button>
        <span class="text-xs text-gray-500 self-center">Página {{ page }} / {{ lastPage }}</span>
        <button type="button" class="btn-secondary !text-xs" :disabled="page >= lastPage || loading" @click="load(page + 1)">Siguiente</button>
      </div>
    </template>
  </div>
</template>
