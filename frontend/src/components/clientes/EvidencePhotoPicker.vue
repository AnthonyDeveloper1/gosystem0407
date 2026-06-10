<script setup>
import { ref, watch, onBeforeUnmount } from 'vue'
import { validateImageFile, formatFileSize } from '@/services/clientEvidence'

const props = defineProps({
  modelValue: { type: Object, default: null },
  inputId: { type: String, default: 'evidence-photo-input' },
  disabled: { type: Boolean, default: false },
  showGdHint: { type: Boolean, default: false },
  gdAvailable: { type: Boolean, default: true },
  compact: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'error'])

const fileInput = ref(null)
const previewUrl = ref('')
const localError = ref('')

function revokePreview() {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = ''
  }
}

function setFile(file) {
  localError.value = ''
  const err = validateImageFile(file)
  if (err) {
    localError.value = err
    emit('error', err)
    return
  }
  revokePreview()
  previewUrl.value = URL.createObjectURL(file)
  emit('update:modelValue', file)
}

function onFileChange(e) {
  const file = e.target.files?.[0]
  if (!file) return
  setFile(file)
  e.target.value = ''
}

function changePhoto() {
  fileInput.value?.click()
}

function removePhoto() {
  revokePreview()
  emit('update:modelValue', null)
  localError.value = ''
  if (fileInput.value) fileInput.value.value = ''
}

watch(() => props.modelValue, (file) => {
  if (!file) {
    revokePreview()
  }
})

onBeforeUnmount(revokePreview)
</script>

<template>
  <div class="evidence-photo-picker" :class="{ 'evidence-photo-picker--compact': compact }">
    <input
      :id="inputId"
      ref="fileInput"
      type="file"
      accept="image/*"
      capture="environment"
      class="sr-only"
      :disabled="disabled"
      @change="onFileChange"
    />

    <template v-if="!modelValue">
      <label
        :for="inputId"
        class="evidence-photo-picker__drop"
        :class="{ 'opacity-60 pointer-events-none': disabled }"
      >
        <span :class="compact ? 'text-xs text-gray-600' : 'text-sm text-gray-600'">Seleccionar o tomar foto</span>
        <span v-if="!compact" class="text-[11px] text-gray-400 mt-1">Máx. 8 MB · Se guardará optimizada.</span>
      </label>
      <p v-if="!compact" class="text-[11px] text-gray-400 mt-1">No se seleccionó ninguna imagen</p>
    </template>

    <template v-else>
      <div class="evidence-photo-picker__preview">
        <img :src="previewUrl" alt="Vista previa" class="evidence-photo-picker__thumb" />
        <div class="min-w-0 flex-1">
          <p class="text-xs font-medium text-gray-800 truncate">{{ modelValue.name }}</p>
          <p class="text-[11px] text-gray-500">{{ formatFileSize(modelValue.size) }}</p>
          <div class="flex flex-wrap gap-2 mt-2">
            <button type="button" class="btn-secondary !text-xs !py-1 !px-2" :disabled="disabled" @click="changePhoto">
              Cambiar foto
            </button>
            <button type="button" class="btn-secondary !text-xs !py-1 !px-2" :disabled="disabled" @click="removePhoto">
              Quitar foto
            </button>
          </div>
        </div>
      </div>
    </template>

    <p v-if="localError" class="text-[11px] text-red-600 mt-1">{{ localError }}</p>
    <p
      v-else-if="showGdHint && !gdAvailable"
      class="text-[11px] text-amber-600 mt-1"
    >
      Evidencias fotográficas requieren GD/Imagick para optimizar imágenes.
    </p>
  </div>
</template>

<style scoped>
.evidence-photo-picker__drop {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 12px;
  border: 1px dashed #d1d5db;
  border-radius: 8px;
  cursor: pointer;
  background: #f9fafb;
  transition: border-color 0.15s ease;
}

.evidence-photo-picker__drop:hover {
  border-color: #9ca3af;
}

.evidence-photo-picker__preview {
  display: flex;
  gap: 12px;
  align-items: flex-start;
}

.evidence-photo-picker__thumb {
  width: 96px;
  height: 96px;
  object-fit: cover;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  flex-shrink: 0;
}

.evidence-photo-picker--compact .evidence-photo-picker__drop {
  padding: 8px;
}

.evidence-photo-picker--compact .evidence-photo-picker__thumb {
  width: 72px;
  height: 56px;
}

.evidence-photo-picker--compact .evidence-photo-picker__preview {
  gap: 8px;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  border: 0;
}
</style>
