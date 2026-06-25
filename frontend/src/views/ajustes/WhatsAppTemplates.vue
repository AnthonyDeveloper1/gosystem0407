<script setup>
import { computed, onMounted, ref } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import messageTemplatesApi from '@/services/messageTemplates'
import { useAuthStore } from '@/store/auth'
import { formatDateTimeLima } from '@/utils/dateFormat'
import { renderTemplatePreview } from '@/utils/messageTemplateSamples'

const auth = useAuthStore()
const loading = ref(true)
const saving = ref(false)
const togglingId = ref(null)
const testingId = ref(null)
const templates = ref([])
const events = ref([])
const variableGroups = ref([])
const listError = ref('')
const formError = ref('')
const formMsg = ref('')
const testMsg = ref('')
const testError = ref('')
const lastTestPreview = ref(null)

const modalOpen = ref(false)
const modalMode = ref('view')
const editingId = ref(null)

const emptyForm = () => ({
  code: '',
  name: '',
  event: '',
  active: true,
  description: '',
  content: '',
  available_variables: [],
  sort_order: '',
})

const form = ref(emptyForm())

const canEdit = computed(() => auth.isAdmin)

const modalTitle = computed(() => {
  if (modalMode.value === 'create') return 'Nueva plantilla'
  if (modalMode.value === 'edit') return 'Editar plantilla'
  return 'Ver plantilla'
})

const contentLength = computed(() => form.value.content?.length ?? 0)

const previewRendered = computed(() => renderTemplatePreview(form.value.content))

const eventLabelMap = computed(() => {
  const map = {}
  for (const item of events.value) {
    map[item.value] = item.label
  }
  return map
})

function eventLabel(event) {
  if (!event) return '—'
  return eventLabelMap.value[event] ?? event
}

function formattedUpdatedAt(value) {
  if (!value) return '—'
  return formatDateTimeLima(value)
}

function applyMeta(meta) {
  events.value = meta?.events ?? []
  variableGroups.value = meta?.variable_groups ?? []
}

async function loadTemplates() {
  loading.value = true
  listError.value = ''
  try {
    const { data } = await messageTemplatesApi.list()
    templates.value = data.data ?? []
    applyMeta(data.meta ?? {})
  } catch {
    listError.value = 'No se pudieron cargar las plantillas.'
  } finally {
    loading.value = false
  }
}

function openCreate() {
  if (!canEdit.value) return
  modalMode.value = 'create'
  editingId.value = null
  form.value = emptyForm()
  formError.value = ''
  formMsg.value = ''
  testMsg.value = ''
  testError.value = ''
  lastTestPreview.value = null
  modalOpen.value = true
}

function openView(item) {
  modalMode.value = 'view'
  editingId.value = item.id
  fillForm(item)
  formError.value = ''
  formMsg.value = ''
  testMsg.value = ''
  testError.value = ''
  lastTestPreview.value = null
  modalOpen.value = true
}

function openEdit(item) {
  if (!canEdit.value) return
  modalMode.value = 'edit'
  editingId.value = item.id
  fillForm(item)
  formError.value = ''
  formMsg.value = ''
  testMsg.value = ''
  testError.value = ''
  lastTestPreview.value = null
  modalOpen.value = true
}

function fillForm(item) {
  form.value = {
    code: item.code ?? '',
    name: item.name ?? '',
    event: item.event ?? '',
    active: item.active ?? true,
    description: item.description ?? '',
    content: item.content ?? '',
    available_variables: [...(item.available_variables ?? [])],
    sort_order: item.sort_order ?? '',
  }
}

function closeModal() {
  modalOpen.value = false
}

function insertVariable(variable) {
  if (!canEdit.value || modalMode.value === 'view') return
  form.value.content = `${form.value.content || ''}${variable}`
}

function validateForm() {
  if (!form.value.name.trim()) return 'El nombre de la plantilla es obligatorio.'
  if (!form.value.code.trim()) return 'El código interno es obligatorio.'
  if (!/^[a-z0-9_]+$/.test(form.value.code.trim())) {
    return 'El código solo puede usar minúsculas, números y guiones bajos.'
  }
  if (!form.value.content.trim()) return 'El contenido del mensaje es obligatorio.'
  return ''
}

async function saveTemplate() {
  if (!canEdit.value) return
  const validation = validateForm()
  if (validation) {
    formError.value = validation
    return
  }

  saving.value = true
  formError.value = ''
  formMsg.value = ''

  const payload = {
    code: form.value.code.trim().toLowerCase(),
    name: form.value.name.trim(),
    event: form.value.event || null,
    active: form.value.active,
    description: form.value.description.trim() || null,
    content: form.value.content,
    available_variables: form.value.available_variables,
    sort_order: form.value.sort_order === '' ? null : Number(form.value.sort_order),
  }

  try {
    const response = modalMode.value === 'create'
      ? await messageTemplatesApi.create(payload)
      : await messageTemplatesApi.update(editingId.value, payload)

    formMsg.value = response.data.message ?? 'Guardado correctamente.'
    await loadTemplates()
    modalOpen.value = false
  } catch (error) {
    formError.value = error.response?.data?.message ?? 'Error al guardar la plantilla.'
  } finally {
    saving.value = false
  }
}

async function toggleTemplate(item) {
  if (!canEdit.value) return
  togglingId.value = item.id
  try {
    await messageTemplatesApi.toggleActive(item.id, !item.active)
    await loadTemplates()
  } catch (error) {
    listError.value = error.response?.data?.message ?? 'No se pudo cambiar el estado de la plantilla.'
  } finally {
    togglingId.value = null
  }
}

async function sendTemplateTest(item, contentOverride = null) {
  if (!canEdit.value) return
  testingId.value = item.id
  testMsg.value = ''
  testError.value = ''
  lastTestPreview.value = null

  try {
    const { data } = await messageTemplatesApi.sendTest(item.id, contentOverride)
    if (data.success) {
      testMsg.value = data.message
      lastTestPreview.value = data.preview ?? null
    } else {
      testError.value = data.message ?? 'No se pudo enviar la plantilla de prueba.'
      lastTestPreview.value = data.preview ?? null
    }
  } catch (error) {
    testError.value = error.response?.data?.message ?? 'No se pudo enviar la plantilla de prueba.'
    lastTestPreview.value = error.response?.data?.preview ?? null
  } finally {
    testingId.value = null
  }
}

async function sendCurrentTemplateTest() {
  if (!canEdit.value || !editingId.value) return
  await sendTemplateTest({ id: editingId.value }, form.value.content)
}

onMounted(loadTemplates)
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader
      eyebrow="Ajustes"
      title="Plantillas WhatsApp"
      subtitle="Administra los mensajes que usarán los eventos automáticos del sistema."
    />

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <p class="text-sm text-gray-500">
        {{ canEdit ? 'Crea, edita y envía pruebas al número configurado en CRM WhatsApp.' : 'Vista de solo lectura.' }}
      </p>
      <button
        v-if="canEdit"
        type="button"
        class="btn-primary !py-2 !px-4 !text-sm"
        @click="openCreate"
      >
        Nueva plantilla
      </button>
    </div>

    <div v-if="loading" class="card-compact flex items-center gap-3 text-sm text-gray-500">
      <svg class="w-4 h-4 animate-spin flex-shrink-0" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
      </svg>
      Cargando plantillas...
    </div>

    <div v-else class="card-compact overflow-hidden">
      <p v-if="listError" class="text-sm text-red-500 mb-3">{{ listError }}</p>
      <p v-if="testMsg && !modalOpen" class="text-sm text-green-600 mb-3">{{ testMsg }}</p>
      <p v-if="testError && !modalOpen" class="text-sm text-red-500 mb-3">{{ testError }}</p>

      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b border-gray-100">
              <th class="py-3 pr-3 font-semibold">Nombre</th>
              <th class="py-3 pr-3 font-semibold">Código</th>
              <th class="py-3 pr-3 font-semibold">Evento</th>
              <th class="py-3 pr-3 font-semibold">Estado</th>
              <th class="py-3 pr-3 font-semibold">Actualización</th>
              <th class="py-3 font-semibold text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!templates.length">
              <td colspan="6" class="py-8 text-center text-gray-500">No hay plantillas registradas.</td>
            </tr>
            <tr
              v-for="item in templates"
              :key="item.id"
              class="border-b border-gray-50 last:border-0"
            >
              <td class="py-3 pr-3 font-medium text-gray-900">{{ item.name }}</td>
              <td class="py-3 pr-3 text-gray-600 font-mono text-xs">{{ item.code }}</td>
              <td class="py-3 pr-3 text-gray-600">{{ eventLabel(item.event) }}</td>
              <td class="py-3 pr-3">
                <span :class="['badge', item.active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600']">
                  {{ item.active ? 'Activa' : 'Inactiva' }}
                </span>
              </td>
              <td class="py-3 pr-3 text-gray-500 text-xs">{{ formattedUpdatedAt(item.updated_at) }}</td>
              <td class="py-3">
                <div class="flex items-center justify-end gap-2 flex-wrap">
                  <button type="button" class="btn-secondary !py-1.5 !px-3 !text-xs" @click="openView(item)">
                    Ver
                  </button>
                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn-secondary !py-1.5 !px-3 !text-xs"
                    @click="openEdit(item)"
                  >
                    Editar
                  </button>
                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn-secondary !py-1.5 !px-3 !text-xs"
                    :disabled="testingId === item.id"
                    @click="sendTemplateTest(item)"
                  >
                    {{ testingId === item.id ? 'Enviando...' : 'Enviar prueba' }}
                  </button>
                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn-secondary !py-1.5 !px-3 !text-xs"
                    :disabled="togglingId === item.id"
                    @click="toggleTemplate(item)"
                  >
                    {{ togglingId === item.id ? '...' : (item.active ? 'Desactivar' : 'Activar') }}
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div
      v-if="modalOpen"
      class="fixed inset-0 z-40 flex items-center justify-center p-4 bg-black/45"
      @click.self="closeModal"
    >
      <div class="w-full max-w-3xl max-h-[90vh] overflow-y-auto rounded-2xl bg-white shadow-xl border border-gray-100">
        <div class="sticky top-0 z-10 flex items-center justify-between gap-3 px-5 py-4 border-b border-gray-100 bg-white">
          <div>
            <h2 class="text-lg font-bold text-gray-900">{{ modalTitle }}</h2>
            <p v-if="modalMode === 'view'" class="text-xs text-gray-500 mt-0.5">Solo lectura</p>
          </div>
          <button type="button" class="text-gray-400 hover:text-gray-600" aria-label="Cerrar" @click="closeModal">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <div class="p-5 space-y-4">
          <div class="form-grid">
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Nombre de plantilla</label>
              <input v-model="form.name" type="text" class="input" :readonly="modalMode === 'view'" />
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Código interno</label>
              <input
                v-model="form.code"
                type="text"
                class="input font-mono text-sm"
                :readonly="modalMode === 'view'"
                placeholder="ej. instalacion_creada"
              />
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Evento asociado</label>
              <select v-model="form.event" class="input" :disabled="modalMode === 'view'">
                <option value="">Sin evento</option>
                <option v-for="event in events" :key="event.value" :value="event.value">
                  {{ event.label }}
                </option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Orden</label>
              <input v-model="form.sort_order" type="number" min="0" class="input" :readonly="modalMode === 'view'" />
            </div>
          </div>

          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Descripción</label>
            <input v-model="form.description" type="text" class="input" :readonly="modalMode === 'view'" />
          </div>

          <div class="border border-gray-100 rounded-lg p-3 bg-gray-50/70">
            <p class="text-xs font-semibold text-gray-700 mb-2">Variables disponibles</p>
            <div class="space-y-2">
              <div v-for="group in variableGroups" :key="group.label">
                <p class="text-[11px] uppercase tracking-wide text-gray-500 mb-1">{{ group.label }}</p>
                <div class="flex flex-wrap gap-1.5">
                  <button
                    v-for="variable in group.variables"
                    :key="variable"
                    type="button"
                    class="px-2 py-1 rounded-md bg-white border border-gray-200 text-xs font-mono text-gray-700 hover:border-primary/40 hover:text-primary transition-colors"
                    :disabled="modalMode === 'view'"
                    @click="insertVariable(variable)"
                  >
                    {{ variable }}
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="block text-xs font-medium text-gray-600">Contenido del mensaje</label>
              <span class="text-xs text-gray-400">{{ contentLength }} caracteres</span>
            </div>
            <textarea
              v-model="form.content"
              rows="10"
              class="input min-h-[220px] resize-y font-sans leading-relaxed"
              :readonly="modalMode === 'view'"
              placeholder="Escribe el mensaje. Puedes usar variables entre llaves y emojis."
            />
          </div>

          <div v-if="form.content.trim()" class="border border-gray-100 rounded-lg p-3 bg-slate-50">
            <p class="text-xs font-semibold text-gray-700 mb-2">Vista previa con variables de prueba</p>
            <pre class="text-sm text-gray-700 whitespace-pre-wrap font-sans leading-relaxed">{{ previewRendered }}</pre>
          </div>

          <div class="flex items-center justify-between border border-gray-100 rounded-lg px-3 py-2.5">
            <div>
              <p class="text-sm font-medium text-gray-800">Plantilla activa</p>
              <p class="text-xs text-gray-500">Las plantillas inactivas no se usarán en eventos automáticos.</p>
            </div>
            <button
              type="button"
              :class="['relative inline-flex h-6 w-11 items-center rounded-full transition-colors', form.active ? 'bg-primary' : 'bg-gray-200']"
              :disabled="modalMode === 'view'"
              @click="form.active = !form.active"
            >
              <span :class="['inline-block h-4 w-4 transform rounded-full bg-white transition-transform', form.active ? 'translate-x-6' : 'translate-x-1']" />
            </button>
          </div>

          <p v-if="formMsg" class="text-sm text-green-600">{{ formMsg }}</p>
          <p v-if="formError" class="text-sm text-red-500">{{ formError }}</p>
          <p v-if="testMsg" class="text-sm text-green-600">{{ testMsg }}</p>
          <p v-if="testError" class="text-sm text-red-500">{{ testError }}</p>

          <div
            v-if="lastTestPreview"
            class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5 text-xs text-gray-600 space-y-1"
          >
            <p><span class="font-semibold text-gray-700">Destino:</span> {{ lastTestPreview.recipient }}</p>
            <p><span class="font-semibold text-gray-700">Plantilla:</span> {{ lastTestPreview.template_name || lastTestPreview.template_code }}</p>
            <pre class="whitespace-pre-wrap font-sans text-gray-700 leading-relaxed">{{ lastTestPreview.content }}</pre>
          </div>

          <div class="flex items-center justify-end gap-2 pt-2 flex-wrap">
            <button type="button" class="btn-secondary" @click="closeModal">Cerrar</button>
            <button
              v-if="canEdit && editingId && modalMode !== 'create'"
              type="button"
              class="btn-secondary !py-2 !px-4 !text-sm"
              :disabled="testingId === editingId"
              @click="modalMode === 'edit' ? sendCurrentTemplateTest() : sendTemplateTest({ id: editingId })"
            >
              {{ testingId === editingId ? 'Enviando...' : 'Enviar prueba' }}
            </button>
            <button
              v-if="canEdit && modalMode !== 'view'"
              type="button"
              class="btn-primary !py-2 !px-4 !text-sm"
              :disabled="saving"
              @click="saveTemplate"
            >
              {{ saving ? 'Guardando...' : 'Guardar cambios' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
