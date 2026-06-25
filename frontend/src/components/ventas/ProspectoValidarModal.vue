<script setup>
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import ventasApi from '@/services/ventas'

const props = defineProps({
  open: { type: Boolean, default: false },
  prospectId: { type: [Number, String], default: null },
  initialAccion: { type: String, default: 'aprobar' },
  showApproveOption: { type: Boolean, default: true },
})

const emit = defineEmits(['close', 'validated'])

const router = useRouter()
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const detail = ref(null)
const accion = ref('aprobar')
const motivo = ref('')

watch(
  () => [props.open, props.prospectId, props.initialAccion],
  async ([isOpen, id, initialAccion]) => {
    if (!isOpen || !id) return
    error.value = ''
    accion.value = ['aprobar', 'observar', 'rechazar'].includes(initialAccion) ? initialAccion : 'aprobar'
    motivo.value = ''
    loading.value = true
    try {
      const { data } = await ventasApi.show(id)
      detail.value = data.data ?? null
    } catch {
      error.value = 'No se pudo cargar el prospecto.'
      detail.value = null
    } finally {
      loading.value = false
    }
  }
)

function close() {
  emit('close')
}

async function submit() {
  if (!props.prospectId) return
  saving.value = true
  error.value = ''
  try {
    const { data } = await ventasApi.validar(props.prospectId, {
      accion: accion.value,
      motivo: ['observar', 'rechazar'].includes(accion.value) ? motivo.value.trim() : null,
    })

    if (accion.value === 'aprobar') {
      const id = data?.data?.id ?? props.prospectId
      close()
      await router.push({
        name: 'ClienteRegistrar',
        query: { prospect_id: String(id) },
      })
      return
    }

    emit('validated')
    close()
  } catch (e) {
    error.value = e.response?.data?.message || 'No se pudo validar el prospecto.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div
    v-if="open"
    class="ventas-op-modal-backdrop"
    @click.self="close"
  >
    <div class="ventas-op-modal" role="dialog" aria-labelledby="ventas-validar-title">
      <div class="ventas-op-modal__head">
        <h3 id="ventas-validar-title" class="ventas-op-modal__title">Validar prospecto</h3>
        <button type="button" class="ventas-op-modal__close" title="Cerrar" aria-label="Cerrar" @click="close">✕</button>
      </div>

      <div class="ventas-op-modal__body">
        <p v-if="error" class="alert-error">{{ error }}</p>
        <p v-if="loading" class="ventas-op-modal__meta">Cargando...</p>

        <template v-else-if="detail">
          <p class="ventas-op-modal__name">{{ detail.nombre_completo }}</p>
          <p class="ventas-op-modal__meta">DNI {{ detail.dni }} · {{ detail.celular }}</p>
          <p
            v-if="detail.celular_adicional_1 || detail.celular_adicional_2"
            class="ventas-op-modal__meta"
          >
            <template v-if="detail.celular_adicional_1">Adicional 1: {{ detail.celular_adicional_1 }}</template>
            <template v-if="detail.celular_adicional_1 && detail.celular_adicional_2"> · </template>
            <template v-if="detail.celular_adicional_2">Adicional 2: {{ detail.celular_adicional_2 }}</template>
          </p>
          <p v-if="detail.fecha_tentativa_instalacion" class="ventas-op-modal__meta ventas-op-modal__meta--fecha">
            <strong>Fecha tentativa (ventas):</strong> {{ detail.fecha_tentativa_instalacion }}
            <span class="block text-[11px] text-gray-500 mt-0.5 font-normal">
              Atención al cliente puede confirmarla o cambiarla al registrar e instalar.
            </span>
          </p>
          <p v-if="detail.turno_tentativo_label" class="ventas-op-modal__meta ventas-op-modal__meta--fecha">
            <strong>Turno tentativo (ventas):</strong> {{ detail.turno_tentativo_label }}
            <span class="block text-[11px] text-gray-500 mt-0.5 font-normal">
              Atención al cliente puede confirmarlo o cambiarlo al programar la instalación.
            </span>
          </p>
          <p class="ventas-op-modal__meta truncate" :title="detail.direccion">{{ detail.direccion }}</p>
          <p class="ventas-op-modal__meta">Vendedora: {{ detail.registered_by_name || '—' }}</p>

          <div class="ventas-op-modal__field">
            <span class="ventas-op-modal__label">Acción</span>
            <div class="ventas-op-modal__radios">
              <label v-if="showApproveOption" class="ventas-op-modal__radio">
                <input v-model="accion" type="radio" value="aprobar" />
                Aprobar y registrar
              </label>
              <label class="ventas-op-modal__radio">
                <input v-model="accion" type="radio" value="observar" />
                Observar
              </label>
              <label class="ventas-op-modal__radio">
                <input v-model="accion" type="radio" value="rechazar" />
                Rechazar
              </label>
            </div>
          </div>

          <div v-if="accion === 'observar' || accion === 'rechazar'" class="ventas-op-modal__field">
            <label class="ventas-op-modal__label">
              {{ accion === 'observar' ? 'Motivo de observación' : 'Motivo de rechazo' }}
            </label>
            <textarea
              v-model="motivo"
              class="input w-full min-h-[80px]"
              rows="3"
              placeholder="Obligatorio"
            />
          </div>
        </template>
      </div>

      <div class="ventas-op-modal__foot">
        <button type="button" class="btn-secondary" @click="close">Cancelar</button>
        <button
          type="button"
          class="btn-primary"
          :disabled="saving || loading || !detail"
          @click="submit"
        >
          {{ saving ? 'Guardando...' : (accion === 'aprobar' ? 'Aprobar y registrar' : 'Confirmar') }}
        </button>
      </div>
    </div>
  </div>
</template>
