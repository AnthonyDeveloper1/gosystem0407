<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import tecnicoApi from '@/services/tecnico'

const route = useRoute()
const installationId = computed(() => Number(route.params.id))

const loading = ref(true)
const acting = ref(false)
const error = ref('')
const detail = ref(null)
const evidences = ref([])

const showObserveModal = ref(false)
const showFinalizeModal = ref(false)
const observeMotivo = ref('')
const finalizeComentario = ref('')

const actions = computed(() => detail.value?.acciones_disponibles ?? {})
const isReadOnly = computed(() => ['finalizado', 'completado'].includes(detail.value?.estado))

const evidenciasIniciales = computed(() =>
  evidences.value.filter((ev) => ev.origin === 'REGISTRO' || String(ev.type).startsWith('REGISTRO_')),
)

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

function formatDateTime(iso) {
  if (!iso) return '—'
  try {
    return new Date(iso).toLocaleString('es-PE', {
      dateStyle: 'short',
      timeStyle: 'short',
    })
  } catch {
    return iso
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [{ data: showData }, { data: evData }] = await Promise.all([
      tecnicoApi.show(installationId.value),
      tecnicoApi.evidence(installationId.value),
    ])
    detail.value = showData.data
    evidences.value = evData.data ?? []
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar el detalle.'
  } finally {
    loading.value = false
  }
}

async function runAction(fn) {
  acting.value = true
  error.value = ''
  try {
    await fn()
    await load()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo completar la acción.'
  } finally {
    acting.value = false
  }
}

function openObserve() {
  observeMotivo.value = detail.value?.motivo_observacion_tecnica ?? ''
  showObserveModal.value = true
}

function openFinalize() {
  finalizeComentario.value = ''
  showFinalizeModal.value = true
}

function markOnWay() {
  return runAction(() => tecnicoApi.enCamino(installationId.value))
}

function startInstall() {
  return runAction(() => tecnicoApi.iniciar(installationId.value))
}

async function confirmObserve() {
  if (!observeMotivo.value.trim()) {
    error.value = 'Ingrese el motivo de observación técnica.'
    return
  }
  await runAction(async () => {
    await tecnicoApi.observar(installationId.value, observeMotivo.value.trim())
    showObserveModal.value = false
  })
}

async function confirmFinalize() {
  await runAction(async () => {
    await tecnicoApi.finalizar(installationId.value, {
      comentario_final: finalizeComentario.value.trim() || null,
    })
    showFinalizeModal.value = false
  })
}

onMounted(load)
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader
      eyebrow="Portal técnico"
      :title="detail?.cliente?.nombre ?? 'Detalle de instalación'"
      :subtitle="detail?.codigo ?? ''"
    >
      <template #actions>
        <RouterLink to="/tecnico/instalaciones" class="btn-secondary !text-sm">Volver al listado</RouterLink>
      </template>
    </ModuleHeader>

    <div v-if="loading" class="card-compact text-center py-10 text-gray-400 text-sm">Cargando...</div>

    <template v-else-if="detail">
      <p v-if="error" class="text-sm text-red-600 bg-red-50 border border-red-200 rounded px-3 py-2 mb-4">
        {{ error }}
      </p>

      <div class="flex flex-wrap items-center gap-2 mb-4">
        <span :class="['badge text-sm', badgeClass(detail.estado)]">{{ detail.estado_label }}</span>
        <span v-if="isReadOnly" class="text-xs text-gray-500">Solo lectura</span>
      </div>

      <div class="grid lg:grid-cols-2 gap-4 mb-4">
        <SectionCard title="Datos del cliente" body-class="space-y-2 text-sm">
          <p><span class="text-gray-500">Documento:</span> {{ detail.cliente?.documento }}</p>
          <p><span class="text-gray-500">Celular:</span> {{ detail.cliente?.celular ?? '—' }}</p>
          <p><span class="text-gray-500">Dirección:</span> {{ detail.cliente?.direccion ?? '—' }}</p>
          <p><span class="text-gray-500">Referencia:</span> {{ detail.cliente?.referencia ?? '—' }}</p>
          <p><span class="text-gray-500">Plan contratado:</span> {{ detail.plan?.nombre ?? '—' }}</p>
          <p v-if="detail.cliente?.latitud">
            <span class="text-gray-500">Ubicación:</span>
            {{ detail.cliente.latitud }}, {{ detail.cliente.longitud }}
          </p>
        </SectionCard>

        <SectionCard title="Programación y asignación" body-class="space-y-2 text-sm">
          <p><span class="text-gray-500">Fecha programada:</span> {{ detail.fecha_programada ?? 'Por programar' }}</p>
          <p><span class="text-gray-500">Turno:</span> {{ detail.turno_label ?? '—' }}</p>
          <p><span class="text-gray-500">Prioridad:</span> {{ detail.prioridad_label ?? 'Normal' }}</p>
          <p><span class="text-gray-500">Duración estimada:</span> {{ detail.duracion_estimada_label ?? '—' }}</p>
          <p><span class="text-gray-500">Técnico asignado:</span> {{ detail.tecnico?.name ?? '—' }}</p>
          <p v-if="detail.referencia_instalacion">
            <span class="text-gray-500">Referencia para llegar:</span>
            {{ detail.referencia_instalacion }}
          </p>
          <p v-if="detail.observacion_instalacion">
            <span class="text-gray-500">Obs. para técnico:</span>
            {{ detail.observacion_instalacion }}
          </p>
          <p v-if="detail.cliente?.notas_atencion">
            <span class="text-gray-500">Obs. atención al cliente:</span>
            {{ detail.cliente.notas_atencion }}
          </p>
        </SectionCard>
      </div>

      <SectionCard
        v-if="detail.motivo_observacion_tecnica || detail.comentario_final"
        title="Historial técnico"
        body-class="space-y-2 text-sm"
        class="mb-4"
      >
        <div v-if="detail.motivo_observacion_tecnica" class="bg-orange-50 border border-orange-100 rounded-lg p-3">
          <p class="text-xs font-medium text-orange-800 mb-1">Observación técnica</p>
          <p class="text-gray-800">{{ detail.motivo_observacion_tecnica }}</p>
          <p v-if="detail.observado_at" class="text-xs text-gray-500 mt-2">
            {{ formatDateTime(detail.observado_at) }}
            <span v-if="detail.observado_por?.name"> · {{ detail.observado_por.name }}</span>
          </p>
        </div>
        <div v-if="detail.comentario_final" class="bg-green-50 border border-green-100 rounded-lg p-3">
          <p class="text-xs font-medium text-green-800 mb-1">Comentario final</p>
          <p class="text-gray-800">{{ detail.comentario_final }}</p>
          <p v-if="detail.finalized_at" class="text-xs text-gray-500 mt-2">
            {{ formatDateTime(detail.finalized_at) }}
            <span v-if="detail.finalized_by?.name"> · {{ detail.finalized_by.name }}</span>
          </p>
        </div>
      </SectionCard>

      <SectionCard v-if="!isReadOnly" title="Acciones" body-class="flex flex-wrap items-center gap-1">
        <IconBtn
          v-if="actions.en_camino"
          title="Marcar en camino"
          variant="primary"
          :disabled="acting"
          @click="markOnWay"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5-5 5M6 12h12" />
          </svg>
        </IconBtn>
        <IconBtn
          v-if="actions.iniciar"
          title="Iniciar instalación"
          variant="primary"
          :disabled="acting"
          @click="startInstall"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </IconBtn>
        <IconBtn
          v-if="actions.observar"
          title="Observar"
          variant="warning"
          :disabled="acting"
          @click="openObserve"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
          </svg>
        </IconBtn>
        <IconBtn
          v-if="actions.finalizar"
          title="Finalizar instalación"
          variant="success"
          :disabled="acting"
          @click="openFinalize"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </IconBtn>
        <span v-if="!actions.en_camino && !actions.iniciar && !actions.observar && !actions.finalizar" class="text-sm text-gray-500">
          Sin acciones disponibles.
        </span>
      </SectionCard>

      <SectionCard title="Evidencias iniciales" body-class="space-y-3 mt-4">
        <div v-if="evidenciasIniciales.length" class="grid grid-cols-2 md:grid-cols-3 gap-3">
          <a
            v-for="ev in evidenciasIniciales"
            :key="ev.id"
            :href="ev.file_url"
            target="_blank"
            rel="noopener"
            class="block border rounded-lg overflow-hidden hover:shadow-sm"
          >
            <img :src="ev.thumbnail_url || ev.file_url" :alt="ev.title" class="w-full h-28 object-cover" />
            <p class="text-xs p-2 text-gray-600">{{ ev.type_label }}</p>
          </a>
        </div>
        <p v-else class="text-sm text-gray-500">Sin evidencias iniciales registradas.</p>
      </SectionCard>
    </template>

    <p v-else class="text-sm text-red-600">{{ error || 'Instalación no encontrada.' }}</p>

    <!-- Modal Observar -->
    <Teleport to="body">
      <div v-if="showObserveModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/40" @click="showObserveModal = false" />
        <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md p-5">
          <h3 class="text-base font-semibold text-gray-900 mb-1">Observar instalación</h3>
          <p class="text-xs text-gray-500 mb-3"><InstallationCodeBadge :codigo="detail?.codigo" :ot-code="detail?.ot_code" /></p>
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
          <p class="text-xs text-gray-500 mb-3"><InstallationCodeBadge :codigo="detail?.codigo" :ot-code="detail?.ot_code" /></p>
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
