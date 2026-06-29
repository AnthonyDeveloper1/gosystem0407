<script setup>
import EvidencePhotoPicker from '@/components/clientes/EvidencePhotoPicker.vue'

defineProps({
  title: { type: String, required: true },
  helpText: { type: String, default: '' },
  modelValue: { type: Object, default: null },
  inputId: { type: String, required: true },
  disabled: { type: Boolean, default: false },
  gdAvailable: { type: Boolean, default: true },
  compact: { type: Boolean, default: false },
  uploadOnly: { type: Boolean, default: false },
  hideTitle: { type: Boolean, default: false },
  previewModal: { type: Boolean, default: false },
  existingImageUrl: { type: String, default: '' },
  existingImageLabel: { type: String, default: 'Foto guardada' },
  uploadLabel: { type: String, default: 'Subir foto' },
})

defineEmits(['update:modelValue'])
</script>

<template>
  <div
    class="initial-evidence-card"
    :class="{
      'initial-evidence-card--compact': compact,
      'initial-evidence-card--minimal': hideTitle,
    }"
  >
    <h4 v-if="!hideTitle" class="initial-evidence-card__title">{{ title }}</h4>
    <p v-if="helpText && !hideTitle" class="initial-evidence-card__help">{{ helpText }}</p>
    <EvidencePhotoPicker
      :model-value="modelValue"
      :input-id="inputId"
      :disabled="disabled"
      :show-gd-hint="!compact && !hideTitle"
      :gd-available="gdAvailable"
      :compact="compact"
      :upload-only="uploadOnly"
      :preview-modal="previewModal"
      :existing-image-url="existingImageUrl"
      :existing-image-label="existingImageLabel"
      :upload-label="uploadLabel"
      :stacked="!previewModal"
      @update:model-value="$emit('update:modelValue', $event)"
    />
  </div>
</template>

<style scoped>
.initial-evidence-card {
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  background: #fafafa;
  padding: 12px 14px;
  min-width: 0;
  overflow: hidden;
}

.initial-evidence-card--minimal {
  border: none;
  background: transparent;
  padding: 0;
}

.initial-evidence-card__title {
  font-size: 13px;
  font-weight: 600;
  color: #111827;
  margin: 0 0 4px;
  line-height: 1.35;
  word-break: break-word;
}

.initial-evidence-card__help {
  font-size: 11px;
  color: #6b7280;
  margin: 0 0 10px;
  line-height: 1.45;
  word-break: break-word;
}

.initial-evidence-card--compact {
  padding: 8px 10px;
}

.initial-evidence-card--compact.initial-evidence-card--minimal {
  padding: 0;
}

.initial-evidence-card--compact .initial-evidence-card__title {
  font-size: 12px;
  margin-bottom: 2px;
}

.initial-evidence-card--compact .initial-evidence-card__help {
  margin-bottom: 6px;
  font-size: 10px;
  line-height: 1.35;
}
</style>
