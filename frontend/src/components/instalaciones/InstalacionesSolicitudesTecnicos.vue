<script setup>
import { ref, onMounted } from 'vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import installationsApi from '@/services/installations'
import { formatDateLima } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'

const props = defineProps({
  embedded: { type: Boolean, default: false },
})

const emit = defineEmits(['changed', 'count'])

const goToast = useGoToast()
const loading = ref(true)
const actionId = ref(null)
const rows = ref([])
const rejectModal = ref(null)
const rejectNote = ref('')

function formatFecha(value) {
  if (!value) return '—'
  return formatDateLima(value)
}

function emitCount() {
  emit('count', rows.value.length)
}

async function load() {
  loading.value = true
  try {
    const { data } = await installationsApi.technicianRequestsPending()
    rows.value = data.data?.items ?? []
    emitCount()
  } catch (e) {
    goToast.apiError(e, 'No se pudieron cargar las solicitudes de técnicos.')
    rows.value = []
    emitCount()
  } finally {
    loading.value = false
  }
}

async function approve(row) {
  if (actionId.value) return
  actionId.value = row.request_id
  try {
    await installationsApi.approveTechnicianRequest(row.request_id)
    goToast.success('Solicitud aprobada.')
    await load()
    emit('changed')
  } catch (e) {
    goToast.apiError(e, 'No se pudo aprobar la solicitud.')
  } finally {
    actionId.value = null
  }
}

function openReject(row) {
  rejectNote.value = ''
  rejectModal.value = row
}

function closeReject() {
  if (actionId.value) return
  rejectModal.value = null
  rejectNote.value = ''
}

async function confirmReject() {
  if (!rejectModal.value || actionId.value) return
  const row = rejectModal.value
  actionId.value = row.request_id
  try {
    await installationsApi.rejectTechnicianRequest(row.request_id, {
      review_note: rejectNote.value.trim() || undefined,
    })
    goToast.success('Solicitud rechazada.')
    closeReject()
    await load()
    emit('changed')
  } catch (e) {
    goToast.apiError(e, 'No se pudo rechazar la solicitud.')
  } finally {
    actionId.value = null
  }
}

onMounted(load)

defineExpose({ load, rows })
</script>

<template>
  <section
    class="inst-pendientes-panel"
    :class="{ 'inst-pendientes-panel--embedded': embedded }"
  >
    <header class="inst-pendientes-panel__head">
      <div class="inst-pendientes-panel__head-main">
        <h2 class="inst-pendientes-panel__title">Solicitudes de técnicos</h2>
        <span class="inst-pendientes-panel__count">{{ rows.length }}</span>
      </div>
      <button type="button" class="btn-secondary !text-xs" :disabled="loading" @click="load">
        {{ loading ? '…' : 'Actualizar' }}
      </button>
    </header>

    <div class="inst-pendientes-panel__body">
      <div v-if="loading" class="inst-pendientes-panel__empty">Cargando solicitudes…</div>

      <div v-else-if="!rows.length" class="inst-pendientes-panel__empty">
        No hay solicitudes pendientes de técnicos.
      </div>

      <ul v-else class="inst-pendientes-panel__list">
        <li
          v-for="row in rows"
          :key="row.request_id"
          class="inst-pendientes-tech-card"
        >
          <div class="inst-pendientes-tech-card__head">
            <InstallationCodeBadge :codigo="row.codigo" :ot-code="row.ot_code" />
            <span class="inst-pendientes-tech-card__date">{{ formatFecha(row.solicitud_at) }}</span>
          </div>
          <p class="inst-pendientes-tech-card__tech">{{ row.technician?.name ?? '—' }}</p>
          <p class="inst-pendientes-tech-card__motivo">{{ row.solicitud_motivo }}</p>
          <div class="inst-pendientes-tech-card__actions">
            <button
              type="button"
              class="btn-primary !text-xs !py-1 !px-2.5"
              :disabled="actionId === row.request_id"
              @click="approve(row)"
            >
              Aprobar
            </button>
            <button
              type="button"
              class="btn-secondary !text-xs !py-1 !px-2.5"
              :disabled="actionId === row.request_id"
              @click="openReject(row)"
            >
              Rechazar
            </button>
          </div>
        </li>
      </ul>
    </div>

    <Teleport to="body">
      <div
        v-if="rejectModal"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40"
        @click.self="closeReject"
      >
        <div class="bg-white rounded-xl shadow-xl border border-gray-100 w-full max-w-md p-4">
          <h3 class="text-sm font-bold text-gray-900 mb-1">Rechazar solicitud</h3>
          <p class="text-xs text-gray-600 mb-3">
            La OT volverá a estar disponible para otros técnicos.
          </p>
          <label class="block text-xs font-medium text-gray-700 mb-1">Nota (opcional)</label>
          <textarea
            v-model="rejectNote"
            rows="3"
            class="input !py-2 !text-sm resize-none w-full"
            placeholder="Motivo del rechazo…"
          />
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="btn-secondary !text-xs" :disabled="!!actionId" @click="closeReject">
              Cancelar
            </button>
            <button type="button" class="btn-danger !text-xs" :disabled="!!actionId" @click="confirmReject">
              {{ actionId ? 'Enviando…' : 'Rechazar' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </section>
</template>

<style scoped>
.inst-pendientes-panel {
  display: flex;
  flex-direction: column;
  min-height: 0;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: var(--go-radius-md, 0.5rem);
  background: var(--go-surface, #fff);
}

.inst-pendientes-panel--embedded {
  height: 100%;
}

.inst-pendientes-panel__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.625rem 0.75rem;
  border-bottom: 1px solid var(--go-border, #e5e7eb);
  background: var(--go-surface-soft, #f8fafc);
}

.inst-pendientes-panel__head-main {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
}

.inst-pendientes-panel__title {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--go-text, #111827);
  line-height: 1.25;
}

.inst-pendientes-panel__count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 1.25rem;
  height: 1.25rem;
  padding: 0 0.35rem;
  border-radius: 9999px;
  background: var(--go-primary, #2563eb);
  color: #fff;
  font-size: 0.625rem;
  font-weight: 700;
}

.inst-pendientes-panel__body {
  flex: 1;
  min-height: 0;
  max-height: 60vh;
  overflow-y: auto;
  padding: 0.5rem;
}

.inst-pendientes-panel__empty {
  padding: 1.5rem 0.75rem;
  text-align: center;
  font-size: 0.8125rem;
  color: var(--go-text-muted, #6b7280);
}

.inst-pendientes-panel__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.inst-pendientes-tech-card {
  padding: 0.5rem 0.625rem;
  border: 1px solid var(--go-border, #e5e7eb);
  border-radius: var(--go-radius-sm, 0.375rem);
  background: #fff;
}

.inst-pendientes-tech-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.375rem;
  margin-bottom: 0.25rem;
}

.inst-pendientes-tech-card__date {
  font-size: 0.625rem;
  color: var(--go-text-muted, #6b7280);
  white-space: nowrap;
}

.inst-pendientes-tech-card__tech {
  margin: 0 0 0.25rem;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--go-text, #111827);
}

.inst-pendientes-tech-card__motivo {
  margin: 0 0 0.5rem;
  font-size: 0.6875rem;
  line-height: 1.35;
  color: var(--go-text-muted, #6b7280);
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.inst-pendientes-tech-card__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.375rem;
}
</style>
