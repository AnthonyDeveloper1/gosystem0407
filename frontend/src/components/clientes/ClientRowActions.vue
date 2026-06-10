<script setup>
import { computed } from 'vue'
import InstallationActionsMenu from '@/components/instalaciones/InstallationActionsMenu.vue'
import { isValidPeruWhatsapp } from '@/utils/whatsapp'

const props = defineProps({
  sections: { type: Array, required: true },
  phone: { type: String, default: '' },
})

const emit = defineEmits(['action'])

const iconBtn =
  'table-icon-btn inline-flex shrink-0 items-center justify-center w-7 h-7 min-w-[28px] max-w-[28px] p-0 rounded-lg border transition-colors'

const whatsappValid = computed(() => isValidPeruWhatsapp(props.phone))

const whatsappBtnClass = computed(() => {
  if (whatsappValid.value) {
    return [
      iconBtn,
      'border-green-200 bg-white text-[#25D366]',
      'hover:text-[#128C7E] hover:border-green-300 hover:bg-green-50',
    ]
  }
  return [
    iconBtn,
    'cursor-not-allowed border-[#CBD5E1] bg-[#F1F5F9] text-[#94A3B8]',
    'hover:text-[#94A3B8] hover:border-[#CBD5E1] hover:bg-[#F1F5F9]',
  ]
})

const whatsappTitle = computed(() =>
  whatsappValid.value ? 'Enviar WhatsApp' : 'Número WhatsApp inválido'
)

function onWhatsappClick() {
  if (whatsappValid.value) {
    emit('action', 'whatsapp')
  }
}
</script>

<template>
  <div class="table-row-actions">
    <button
      type="button"
      :class="[iconBtn, 'border-gray-200 bg-white text-gray-500 hover:text-primary hover:border-primary/30 hover:bg-primary/5']"
      title="Ver ficha del cliente"
      @click="emit('action', 'ficha')"
    >
      <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
      </svg>
    </button>
    <button
      type="button"
      :class="[iconBtn, 'border-gray-200 bg-white text-gray-500 hover:text-primary hover:border-primary/30 hover:bg-primary/5']"
      title="Editar cliente"
      @click="emit('action', 'editar')"
    >
      <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
      </svg>
    </button>
    <button
      type="button"
      :class="whatsappBtnClass"
      :title="whatsappTitle"
      :disabled="!whatsappValid"
      :aria-disabled="!whatsappValid"
      @click="onWhatsappClick"
    >
      <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" />
      </svg>
    </button>
    <button type="button" :class="[iconBtn, 'border-gray-200 bg-white text-gray-500 hover:text-primary hover:border-primary/30 hover:bg-primary/5']" title="Ver en mapa" @click="emit('action', 'mapa')">
      <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
      </svg>
    </button>
    <InstallationActionsMenu
      label="⋯"
      :sections="sections"
      :disabled="false"
      class="table-row-actions__more"
      @action="(key) => emit('action', key)"
    />
  </div>
</template>

<style scoped>
.table-row-actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  flex-wrap: nowrap;
  width: 100%;
  max-width: 100%;
  min-width: 0;
}

.table-row-actions__more {
  flex-shrink: 0;
  display: inline-flex;
}

.table-row-actions__more :deep(.relative) {
  display: inline-flex;
  flex-shrink: 0;
}

.table-row-actions__more :deep(.actions-trigger) {
  width: 28px;
  height: 28px;
  min-width: 28px;
  max-width: 28px;
  padding: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  line-height: 1;
  font-size: 0.875rem;
  font-weight: 700;
}
</style>
