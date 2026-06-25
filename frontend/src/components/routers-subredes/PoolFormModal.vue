<script setup>
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  editing: { type: Object, default: null },
  routerId: { type: [Number, String], default: null },
  saving: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'save'])

const form = reactive({
  nombre: '',
  rango_inicio: '',
  rango_fin: '',
  uso: 'pppoe',
  descripcion: '',
  estado: 'activo',
})

const canEditRange = ref(true)

const rangeLocked = computed(() => Boolean(props.editing) && !canEditRange.value)

watch(
  () => [props.open, props.editing],
  () => {
    if (!props.open) return
    if (props.editing) {
      form.nombre = props.editing.nombre ?? ''
      form.rango_inicio = props.editing.rango_inicio ?? ''
      form.rango_fin = props.editing.rango_fin ?? ''
      form.uso = props.editing.uso ?? 'pppoe'
      form.descripcion = props.editing.descripcion ?? ''
      form.estado = props.editing.estado ?? 'activo'
      canEditRange.value = Boolean(props.editing.can_edit_range)
    } else {
      form.nombre = ''
      form.rango_inicio = ''
      form.rango_fin = ''
      form.uso = 'pppoe'
      form.descripcion = ''
      form.estado = 'activo'
      canEditRange.value = true
    }
  },
  { immediate: true },
)

function submit() {
  const payload = {
    router_id: props.routerId ? Number(props.routerId) : null,
    nombre: form.nombre,
    uso: form.uso,
    descripcion: form.descripcion,
    estado: form.estado,
  }
  if (!props.editing || canEditRange.value) {
    payload.rango_inicio = form.rango_inicio
    payload.rango_fin = form.rango_fin
  }
  emit('save', payload)
}
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="tech-modal__backdrop">
      <div class="tech-modal" role="dialog" aria-modal="true">
        <div class="tech-modal__head">
          <h3 class="tech-modal__title">{{ editing ? 'Editar subred' : 'Registrar subred' }}</h3>
          <button type="button" class="tech-modal__close" aria-label="Cerrar" @click="emit('close')">✕</button>
        </div>
        <form class="tech-modal__body" @submit.prevent="submit">
          <div>
            <label class="tech-modal__label">Nombre *</label>
            <input v-model="form.nombre" type="text" required class="tech-input" placeholder="Pool PPPoE Norte" />
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="tech-modal__label">Rango inicio *</label>
              <input
                v-model="form.rango_inicio"
                type="text"
                required
                class="tech-input font-mono"
                :disabled="rangeLocked"
                placeholder="10.10.1.1"
              />
            </div>
            <div>
              <label class="tech-modal__label">Rango fin *</label>
              <input
                v-model="form.rango_fin"
                type="text"
                required
                class="tech-input font-mono"
                :disabled="rangeLocked"
                placeholder="10.10.1.254"
              />
            </div>
          </div>
          <p v-if="rangeLocked" class="tech-modal__hint">
            El rango no se puede modificar porque hay IPs ocupadas o reservadas.
          </p>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="tech-modal__label">Uso</label>
              <select v-model="form.uso" class="tech-input">
                <option value="pppoe">PPPoE</option>
                <option value="simple_queue">Simple Queue</option>
              </select>
            </div>
            <div>
              <label class="tech-modal__label">Estado</label>
              <select v-model="form.estado" class="tech-input">
                <option value="activo">Activo</option>
                <option value="inactivo">Inactivo</option>
              </select>
            </div>
          </div>
          <div>
            <label class="tech-modal__label">Descripción</label>
            <textarea v-model="form.descripcion" rows="2" class="tech-input resize-none" placeholder="Opcional" />
          </div>
          <div class="tech-modal__footer">
            <button type="submit" class="tech-btn tech-btn--primary" :disabled="saving">
              {{ saving ? 'Guardando...' : 'Guardar' }}
            </button>
            <button type="button" class="tech-btn" @click="emit('close')">Cancelar</button>
          </div>
        </form>
      </div>
    </div>
  </Teleport>
</template>
