<script setup>
import { computed, ref, watch, onBeforeUnmount, nextTick } from 'vue'
import ImageLightboxModal from '@/components/ui/ImageLightboxModal.vue'
import { validateImageFile, formatFileSize } from '@/services/clientEvidence'
import { compressFieldEvidenceImage } from '@/lib/imageCompress'

const props = defineProps({
  modelValue: { type: Object, default: null },
  inputId: { type: String, default: 'evidence-photo-input' },
  disabled: { type: Boolean, default: false },
  showGdHint: { type: Boolean, default: false },
  gdAvailable: { type: Boolean, default: true },
  compact: { type: Boolean, default: false },
  stacked: { type: Boolean, default: false },
  uploadOnly: { type: Boolean, default: false },
  uploadLabel: { type: String, default: 'Subir foto' },
  previewModal: { type: Boolean, default: false },
  existingImageUrl: { type: String, default: '' },
  existingImageLabel: { type: String, default: 'Foto guardada' },
  compress: { type: Boolean, default: true },
})

const emit = defineEmits(['update:modelValue', 'error', 'compressing'])

const rootRef = ref(null)
const cameraInput = ref(null)
const galleryInput = ref(null)
const previewUrl = ref('')
const localError = ref('')
const lightboxOpen = ref(false)
const optimizing = ref(false)

const hasImage = computed(() => Boolean(props.modelValue || props.existingImageUrl))
const previewSrc = computed(() => previewUrl.value || props.existingImageUrl || '')
const statusLabel = computed(() => {
  if (props.modelValue) return 'Nueva foto lista'
  if (props.existingImageUrl) return props.existingImageLabel
  return ''
})

function revokePreview() {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = ''
  }
}

function syncPreviewFromModel(file) {
  if (!file) {
    revokePreview()
    return
  }
  if (!previewUrl.value) {
    previewUrl.value = URL.createObjectURL(file)
  }
}

async function scrollPickerIntoView() {
  await nextTick()
  requestAnimationFrame(() => {
    rootRef.value?.scrollIntoView({ block: 'center', behavior: 'smooth' })
  })
}

async function setFile(file) {
  localError.value = ''
  const err = validateImageFile(file)
  if (err) {
    localError.value = err
    emit('error', err)
    return
  }

  revokePreview()
  optimizing.value = true
  emit('compressing', true)
  try {
    const prepared = props.compress
      ? await compressFieldEvidenceImage(file)
      : file
    previewUrl.value = URL.createObjectURL(prepared)
    emit('update:modelValue', prepared)
    scrollPickerIntoView()
  } catch (e) {
    const message = e?.message ?? 'No se pudo preparar la imagen.'
    localError.value = message
    emit('error', message)
  } finally {
    optimizing.value = false
    emit('compressing', false)
  }
}

function onFileChange(e) {
  const file = e.target.files?.[0]
  if (e.target) e.target.value = ''
  if (!file || optimizing.value) return
  setFile(file)
}

function openCamera() {
  if (props.disabled) return
  cameraInput.value?.click()
}

function openGallery() {
  if (props.disabled) return
  galleryInput.value?.click()
}

function removePhoto() {
  revokePreview()
  emit('update:modelValue', null)
  localError.value = ''
  if (cameraInput.value) cameraInput.value.value = ''
  if (galleryInput.value) galleryInput.value.value = ''
}

function openPreview() {
  if (!previewSrc.value) return
  lightboxOpen.value = true
}

watch(() => props.modelValue, syncPreviewFromModel, { immediate: true })

onBeforeUnmount(revokePreview)
</script>

<template>
  <div
    ref="rootRef"
    class="evidence-photo-picker"
    :class="{
      'evidence-photo-picker--compact': compact,
      'evidence-photo-picker--stacked': stacked,
      'evidence-photo-picker--modal-preview': previewModal,
    }"
  >
    <input
      v-if="!uploadOnly"
      :id="`${inputId}-camera`"
      ref="cameraInput"
      type="file"
      accept="image/*"
      capture="environment"
      class="evidence-photo-picker__file-input"
      :disabled="disabled"
      tabindex="-1"
      aria-hidden="true"
      @change="onFileChange"
    />
    <input
      :id="`${inputId}-gallery`"
      ref="galleryInput"
      type="file"
      accept="image/jpeg,image/png,image/webp,image/*"
      class="evidence-photo-picker__file-input"
      :disabled="disabled"
      tabindex="-1"
      aria-hidden="true"
      @change="onFileChange"
    />

    <template v-if="!hasImage">
      <div
        class="evidence-photo-picker__drop"
        :class="{ 'opacity-60 pointer-events-none': disabled }"
      >
        <template v-if="uploadOnly">
          <button
            type="button"
            class="btn-secondary evidence-photo-picker__pick-btn evidence-photo-picker__pick-btn--solo"
            :disabled="disabled || optimizing"
            @click="openGallery"
          >
            {{ optimizing ? 'Optimizando…' : uploadLabel }}
          </button>
        </template>
        <template v-else>
          <span :class="compact ? 'text-xs text-gray-600' : 'text-sm text-gray-600'">
            Agregue la evidencia fotográfica
          </span>
          <span v-if="!compact" class="text-[11px] text-gray-400 mt-1">Máx. 8 MB · Se guardará optimizada.</span>
          <div class="evidence-photo-picker__pick-actions">
            <button type="button" class="btn-secondary evidence-photo-picker__pick-btn" :disabled="disabled || optimizing" @click="openCamera">
              Tomar foto
            </button>
            <button type="button" class="btn-secondary evidence-photo-picker__pick-btn" :disabled="disabled || optimizing" @click="openGallery">
              {{ optimizing ? 'Optimizando…' : 'Elegir de galería' }}
            </button>
          </div>
        </template>
      </div>
      <p v-if="!compact && !uploadOnly" class="text-[11px] text-gray-400 mt-1">No se seleccionó ninguna imagen</p>
    </template>

    <template v-else-if="previewModal">
      <div class="evidence-photo-picker__compact-row evidence-photo-picker__compact-row--solo-actions">
        <div class="evidence-photo-picker__compact-actions">
          <button type="button" class="evidence-photo-picker__mini-btn" :disabled="disabled" @click="openPreview">
            Visualizar
          </button>
          <button type="button" class="evidence-photo-picker__mini-btn" :disabled="disabled || optimizing" @click="openGallery">
            {{ optimizing ? 'Optimizando…' : 'Cambiar foto' }}
          </button>
        </div>
      </div>
      <span class="sr-only">{{ statusLabel }}</span>
    </template>

    <template v-else>
      <div class="evidence-photo-picker__preview">
        <img :src="previewUrl" alt="Vista previa" class="evidence-photo-picker__thumb" />
        <div class="evidence-photo-picker__meta">
          <p class="evidence-photo-picker__name">{{ modelValue.name || 'Imagen seleccionada' }}</p>
          <p class="evidence-photo-picker__size">{{ formatFileSize(modelValue.size) }}</p>
          <div class="evidence-photo-picker__actions">
            <button type="button" class="btn-secondary !text-xs !py-1 !px-2" :disabled="disabled" @click="openCamera">
              Tomar otra
            </button>
            <button type="button" class="btn-secondary !text-xs !py-1 !px-2" :disabled="disabled" @click="openGallery">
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

    <ImageLightboxModal
      :open="lightboxOpen"
      :src="previewSrc"
      :title="statusLabel || 'Vista previa'"
      @close="lightboxOpen = false"
    />
  </div>
</template>

<style scoped>
.evidence-photo-picker {
  min-width: 0;
  scroll-margin-top: 5rem;
  scroll-margin-bottom: 6rem;
}

.evidence-photo-picker__file-input {
  position: fixed;
  left: -9999px;
  top: 0;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

.evidence-photo-picker__drop {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  padding: 12px;
  border: 1px dashed #d1d5db;
  border-radius: 8px;
  background: #f9fafb;
}

.evidence-photo-picker__pick-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 10px;
}

.evidence-photo-picker__pick-btn {
  flex: 1 1 calc(50% - 4px);
  min-width: 0;
  justify-content: center;
  font-size: 12px !important;
  padding: 8px 10px !important;
}

.evidence-photo-picker__pick-btn--solo {
  flex: 1 1 100%;
  width: 100%;
  margin-top: 0;
}

.evidence-photo-picker__compact-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.375rem;
  padding: 0.5rem 0.625rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  background: #f8fafc;
}

.evidence-photo-picker__compact-row--solo-actions {
  justify-content: center;
}

.evidence-photo-picker__compact-row--solo-actions .evidence-photo-picker__compact-actions {
  width: 100%;
  justify-content: center;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

.evidence-photo-picker__status {
  font-size: 0.6875rem;
  font-weight: 600;
  color: #15803d;
}

.evidence-photo-picker__compact-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
}

.evidence-photo-picker__mini-btn {
  padding: 0.25rem 0.5rem;
  border: 1px solid #c7d2fe;
  border-radius: 9999px;
  background: #fff;
  color: #4338ca;
  font-size: 0.625rem;
  font-weight: 700;
  cursor: pointer;
}

.evidence-photo-picker__mini-btn--muted {
  border-color: #e5e7eb;
  color: #6b7280;
}

.evidence-photo-picker__mini-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.evidence-photo-picker__meta-line {
  margin: 0.25rem 0 0;
  font-size: 0.625rem;
  color: #6b7280;
}

.evidence-photo-picker__preview {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  min-width: 0;
}

.evidence-photo-picker__meta {
  min-width: 0;
  flex: 1;
}

.evidence-photo-picker__name {
  margin: 0;
  font-size: 12px;
  font-weight: 600;
  color: #1f2937;
  line-height: 1.35;
  word-break: break-all;
}

.evidence-photo-picker__size {
  margin: 2px 0 0;
  font-size: 11px;
  color: #6b7280;
  line-height: 1.3;
}

.evidence-photo-picker__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 8px;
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
  padding: 6px;
  border-style: solid;
}

.evidence-photo-picker--compact .evidence-photo-picker__thumb {
  width: 72px;
  height: 56px;
}

.evidence-photo-picker--compact .evidence-photo-picker__preview {
  gap: 8px;
}

.evidence-photo-picker--stacked .evidence-photo-picker__preview {
  flex-direction: column;
  align-items: stretch;
  gap: 10px;
}

.evidence-photo-picker--stacked .evidence-photo-picker__thumb {
  width: 100%;
  max-width: 100%;
  height: auto;
  max-height: 180px;
  aspect-ratio: 4 / 3;
  object-fit: cover;
  align-self: center;
}

.evidence-photo-picker--stacked .evidence-photo-picker__actions {
  margin-top: 6px;
}

.evidence-photo-picker--stacked .evidence-photo-picker__actions .btn-secondary {
  flex: 1 1 calc(50% - 3px);
  min-width: 0;
  justify-content: center;
  text-align: center;
}
</style>
