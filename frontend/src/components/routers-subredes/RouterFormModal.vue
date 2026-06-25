<script setup>
import { reactive, ref, watch } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  editing: { type: Object, default: null },
  saving: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'save', 'test'])

const showPassword = ref(false)

const form = reactive({
  name: '',
  host: '',
  port: 8728,
  username: '',
  password: '',
  use_tls: false,
  is_active: true,
})

watch(
  () => [props.open, props.editing],
  () => {
    if (!props.open) return
    showPassword.value = false
    if (props.editing) {
      form.name = props.editing.name ?? ''
      form.host = props.editing.host ?? ''
      form.port = props.editing.port ?? 8728
      form.username = props.editing.username ?? ''
      form.password = ''
      form.use_tls = Boolean(props.editing.use_tls)
      form.is_active = props.editing.is_active ?? true
    } else {
      form.name = ''
      form.host = ''
      form.port = 8728
      form.username = ''
      form.password = ''
      form.use_tls = false
      form.is_active = true
    }
  },
  { immediate: true },
)

function submit() {
  emit('save', { ...form })
}
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="tech-modal__backdrop">
      <div class="tech-modal" role="dialog" aria-modal="true">
        <div class="tech-modal__head">
          <h3 class="tech-modal__title">{{ editing ? 'Editar router' : 'Registrar router' }}</h3>
          <button type="button" class="tech-modal__close" aria-label="Cerrar" @click="emit('close')">✕</button>
        </div>
        <form class="tech-modal__body" @submit.prevent="submit">
          <div>
            <label class="tech-modal__label">Nombre *</label>
            <input v-model="form.name" type="text" required class="tech-input" placeholder="Router Principal" />
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="tech-modal__label">IP / Host *</label>
              <input v-model="form.host" type="text" required class="tech-input font-mono" placeholder="192.168.1.1" />
            </div>
            <div>
              <label class="tech-modal__label">Puerto API *</label>
              <input v-model.number="form.port" type="number" required min="1" max="65535" class="tech-input" />
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="tech-modal__label">Usuario API *</label>
              <input v-model="form.username" type="text" required class="tech-input" placeholder="admin" />
            </div>
            <div>
              <label class="tech-modal__label">Contraseña {{ editing ? '' : '*' }}</label>
              <div class="relative">
                <input
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  :required="!editing"
                  :placeholder="editing ? 'Vacío = no cambiar' : 'Contraseña API'"
                  class="tech-input pr-9"
                />
                <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 text-xs opacity-60 hover:opacity-100" @click="showPassword = !showPassword">👁</button>
              </div>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-4">
            <label class="tech-modal__check">
              <input v-model="form.use_tls" type="checkbox" />
              <span>TLS</span>
            </label>
            <label class="tech-modal__check">
              <input v-model="form.is_active" type="checkbox" />
              <span>Activo</span>
            </label>
          </div>
          <div class="tech-modal__footer">
            <button type="submit" class="tech-btn tech-btn--primary" :disabled="saving">
              {{ saving ? 'Guardando...' : 'Guardar' }}
            </button>
            <button
              v-if="editing"
              type="button"
              class="tech-btn"
              :disabled="saving"
              @click="emit('test')"
            >
              Probar conexión
            </button>
            <button type="button" class="tech-btn" @click="emit('close')">Cancelar</button>
          </div>
        </form>
      </div>
    </div>
  </Teleport>
</template>
