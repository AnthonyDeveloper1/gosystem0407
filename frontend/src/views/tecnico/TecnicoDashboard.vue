<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import tecnicoApi from '@/services/tecnico'
import { useAuthStore } from '@/store/auth'

const auth = useAuthStore()
const loading = ref(true)
const error = ref('')
const stats = ref({
  asignadas_hoy: 0,
  pendientes: 0,
  en_camino: 0,
  en_proceso: 0,
  observadas: 0,
  finalizadas_dia: 0,
})

const firstName = computed(() => auth.user?.name?.split(' ')[0] ?? 'técnico')

const cards = [
  { key: 'asignadas_hoy', label: 'Asignadas hoy', tone: 'sky' },
  { key: 'pendientes', label: 'Pendientes', tone: 'amber' },
  { key: 'en_camino', label: 'En camino', tone: 'blue' },
  { key: 'en_proceso', label: 'En proceso', tone: 'indigo' },
  { key: 'observadas', label: 'Observadas', tone: 'orange' },
  { key: 'finalizadas_dia', label: 'Finalizadas hoy', tone: 'green' },
]

onMounted(async () => {
  try {
    const { data } = await tecnicoApi.resumen()
    stats.value = { ...stats.value, ...(data.data ?? {}) }
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el resumen.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Portal técnico"
      :title="`Hola, ${firstName}`"
      subtitle="Resumen de tus instalaciones asignadas."
    >
      <template #actions>
        <RouterLink to="/tecnico/instalaciones" class="btn-primary !py-2 !px-4 !text-sm">
          Ver mis instalaciones
        </RouterLink>
      </template>
    </ModuleHeader>

    <div v-if="loading" class="card-compact text-center py-10 text-gray-400 text-sm">
      Cargando resumen...
    </div>

    <p v-else-if="error" class="text-sm text-red-600 bg-red-50 border border-red-200 rounded-xl px-4 py-3">
      {{ error }}
    </p>

    <div v-else class="grid grid-cols-2 lg:grid-cols-3 gap-3">
      <div
        v-for="card in cards"
        :key="card.key"
        class="card-compact"
      >
        <p class="text-xs text-gray-500 mb-1">{{ card.label }}</p>
        <p class="text-2xl font-bold text-gray-900">{{ stats[card.key] ?? 0 }}</p>
      </div>
    </div>
  </div>
</template>
