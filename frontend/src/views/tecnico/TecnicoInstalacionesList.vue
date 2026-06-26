<script setup>
import { ref, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import tecnicoApi from '@/services/tecnico'

const loading = ref(true)
const acting = ref(false)
const error = ref('')
const actionError = ref('')
const items = ref([])
const filterEstado = ref('')
const search = ref('')

const showObserveModal = ref(false)
const showFinalizeModal = ref(false)
const activeRow = ref(null)
const observeMotivo = ref('')
const finalizeComentario = ref('')

const estadoOptions = [
  { value: '', label: 'Todos' },
  { value: 'pendiente', label: 'Pendiente' },
  { value: 'en_camino', label: 'En camino' },
  { value: 'en_proceso', label: 'En proceso' },
  { value: 'observado', label: 'Observado' },
  { value: 'finalizado', label: 'Finalizado' },
]

function badgeClass(estado) {
  return {
    pendiente: 'bg-amber-100 text-amber-800',
    en_camino: 'bg-sky-100 text-sky-800',
    en_proceso: 'bg-indigo-100 text-indigo-800',
    observado: 'bg-orange-100 text-orange-800',
    finalizado: 'bg-green-100 text-green-800',
    completado: 'bg-green-100 text-green-800',
  }[estado] ?? 'bg-gray-100 text-gray-700'
}

function prioridadBadgeClass(prioridad) {
  return {
    urgente: 'bg-red-100 text-red-800',
    alta: 'bg-orange-100 text-orange-800',
    normal: 'bg-gray-100 text-gray-700',
  }[prioridad] ?? 'bg-gray-100 text-gray-700'
}

function actions(row) {
  return row.acciones_disponibles ?? {}
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = {}
    if (filterEstado.value) params.estado = filterEstado.value
    if (search.value.trim()) params.q = search.value.trim()
    const { data } = await tecnicoApi.list(params)
    items.value = data.data ?? []
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar las instalaciones.'
  } finally {
    loading.value = false
  }
}

async function runQuickAction(fn) {
  acting.value = true
  actionError.value = ''
  try {
    await fn()
    await load()
  } catch (e) {
    actionError.value = e.response?.data?.message ?? 'No se pudo completar la acción.'
  } finally {
    acting.value = false
  }
}

function openObserve(row) {
  activeRow.value = row
  observeMotivo.value = row.motivo_observacion_tecnica ?? ''
  showObserveModal.value = true
}

function openFinalize(row) {
  activeRow.value = row
  finalizeComentario.value = ''
  showFinalizeModal.value = true
}

async function confirmObserve() {
  if (!observeMotivo.value.trim()) {
    actionError.value = 'Ingrese el motivo de observación.'
    return
  }
  const id = activeRow.value?.installation_id
  await runQuickAction(async () => {
    await tecnicoApi.observar(id, observeMotivo.value.trim())
    showObserveModal.value = false
  })
}

async function confirmFinalize() {
  const id = activeRow.value?.installation_id
  await runQuickAction(async () => {
    await tecnicoApi.finalizar(id, {
      comentario_final: finalizeComentario.value.trim() || null,
    })
    showFinalizeModal.value = false
  })
}

function markOnWay(row) {
  return runQuickAction(() => tecnicoApi.enCamino(row.installation_id))
}

function startInstall(row) {
  return runQuickAction(() => tecnicoApi.iniciar(row.installation_id))
}

onMounted(load)
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader
      eyebrow="Portal técnico"
      title="Mis instalaciones"
      subtitle="Vista filtrada del módulo central de Instalaciones — solo tus asignaciones."
    >
      <template #actions>
        <RouterLink to="/tecnico/inicio" class="btn-secondary !text-sm">Dashboard</RouterLink>
      </template>
    </ModuleHeader>

    <p v-if="actionError" class="text-sm text-red-600 bg-red-50 border border-red-200 rounded px-3 py-2 mb-3">
      {{ actionError }}
    </p>

    <div class="card-compact mb-4 flex flex-wrap gap-2 items-end">
      <div class="flex-1 min-w-[12rem]">
        <label class="block text-xs text-gray-500 mb-1">Buscar</label>
        <input v-model="search" type="text" class="input !py-2 !text-sm" placeholder="Cliente, DNI, celular..." @keyup.enter="load" />
      </div>
      <div class="min-w-[10rem]">
        <label class="block text-xs text-gray-500 mb-1">Estado</label>
        <select v-model="filterEstado" class="input !py-2 !text-sm" @change="load">
          <option v-for="opt in estadoOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
        </select>
      </div>
      <button type="button" class="btn-primary !py-2 !px-4 !text-sm" @click="load">Filtrar</button>
    </div>

    <div v-if="loading" class="card-compact text-center py-10 text-gray-400 text-sm">Cargando...</div>
    <p v-else-if="error" class="text-sm text-red-600">{{ error }}</p>
    <div v-else-if="!items.length" class="card-compact text-center py-10 text-gray-500 text-sm">
      No tienes instalaciones asignadas con estos filtros.
    </div>
    <div v-else class="card-table">
      <div class="overflow-x-auto">
        <table class="compact-table">
          <thead>
            <tr>
              <th>Cliente</th>
              <th>Celular</th>
              <th>Dirección</th>
              <th>Referencia</th>
              <th>Programada</th>
              <th>Turno</th>
              <th>Prioridad</th>
              <th>Duración est.</th>
              <th>Estado</th>
              <th class="text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in items" :key="row.installation_id">
              <td class="font-medium text-sm">{{ row.cliente_nombre }}</td>
              <td class="text-xs whitespace-nowrap">{{ row.celular ?? '—' }}</td>
              <td class="text-xs max-w-[9rem] truncate" :title="row.direccion">{{ row.direccion ?? '—' }}</td>
              <td class="text-xs max-w-[7rem] truncate" :title="row.referencia">{{ row.referencia ?? '—' }}</td>
              <td class="text-xs whitespace-nowrap">{{ row.fecha_programada ?? '—' }}</td>
              <td class="text-xs whitespace-nowrap">{{ row.turno_label ?? '—' }}</td>
              <td>
                <span :class="['badge text-xs', prioridadBadgeClass(row.prioridad)]">{{ row.prioridad_label }}</span>
              </td>
              <td class="text-xs whitespace-nowrap">{{ row.duracion_estimada_label ?? '—' }}</td>
              <td>
                <span :class="['badge text-xs', badgeClass(row.estado)]">{{ row.estado_label }}</span>
              </td>
              <td class="text-right">
                <div class="inline-flex items-center justify-end gap-0.5">
                  <RouterLink :to="`/tecnico/instalaciones/${row.installation_id}`">
                    <IconBtn title="Ver detalle" variant="primary">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                      </svg>
                    </IconBtn>
                  </RouterLink>
                  <IconBtn
                    v-if="actions(row).en_camino"
                    title="Marcar en camino"
                    variant="primary"
                    :disabled="acting"
                    @click="markOnWay(row)"
                  >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5-5 5M6 12h12" />
                    </svg>
                  </IconBtn>
                  <IconBtn
                    v-if="actions(row).iniciar"
                    title="Iniciar instalación"
                    variant="primary"
                    :disabled="acting"
                    @click="startInstall(row)"
                  >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                  </IconBtn>
                  <IconBtn
                    v-if="actions(row).observar"
                    title="Observar"
                    variant="warning"
                    :disabled="acting"
                    @click="openObserve(row)"
                  >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                  </IconBtn>
                  <IconBtn
                    v-if="actions(row).finalizar"
                    title="Finalizar instalación"
                    variant="success"
                    :disabled="acting"
                    @click="openFinalize(row)"
                  >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                  </IconBtn>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Modal Observar -->
    <Teleport to="body">
      <div v-if="showObserveModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="showObserveModal = false" />
        <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md p-5">
          <h3 class="text-base font-semibold text-gray-900 mb-1">Observar instalación</h3>
          <p class="text-xs text-gray-500 mb-3 flex flex-wrap items-center gap-1">
            {{ activeRow?.cliente_nombre }} ·
            <InstallationCodeBadge :codigo="activeRow?.codigo" :ot-code="activeRow?.ot_code" />
          </p>
          <label class="block text-xs font-medium text-gray-600 mb-1">Motivo de observación técnica *</label>
          <textarea
            v-model="observeMotivo"
            class="input min-h-[100px] text-sm w-full"
            placeholder="Describa el problema o impedimento..."
          />
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="btn-secondary !text-sm" @click="showObserveModal = false">Cancelar</button>
            <button type="button" class="btn-primary !text-sm" :disabled="acting" @click="confirmObserve">Guardar</button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Modal Finalizar -->
    <Teleport to="body">
      <div v-if="showFinalizeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="showFinalizeModal = false" />
        <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md p-5">
          <h3 class="text-base font-semibold text-gray-900 mb-1">Finalizar instalación</h3>
          <p class="text-xs text-gray-500 mb-3 flex flex-wrap items-center gap-1">
            {{ activeRow?.cliente_nombre }} ·
            <InstallationCodeBadge :codigo="activeRow?.codigo" :ot-code="activeRow?.ot_code" />
          </p>
          <label class="block text-xs font-medium text-gray-600 mb-1">Observación final (opcional)</label>
          <textarea
            v-model="finalizeComentario"
            class="input min-h-[80px] text-sm w-full"
            placeholder="Comentario adicional..."
          />
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="btn-secondary !text-sm" @click="showFinalizeModal = false">Cancelar</button>
            <button type="button" class="btn-primary !text-sm" :disabled="acting" @click="confirmFinalize">Finalizar</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
