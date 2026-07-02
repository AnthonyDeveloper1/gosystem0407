<script setup>
import { ref } from 'vue'
import { useAccessUrl } from '@/composables/useAccessUrl'

defineProps({
  compact: {
    type: Boolean,
    default: false,
  },
})

const { loginUrl, productionLoginUrl, shareLabel, copyLoginUrl } = useAccessUrl()
const copied = ref(false)

async function handleCopy() {
  const ok = await copyLoginUrl()
  if (!ok) return
  copied.value = true
  window.setTimeout(() => {
    copied.value = false
  }, 2000)
}

function openLogin() {
  window.open(loginUrl.value, '_blank', 'noopener')
}
</script>

<template>
  <section :class="compact ? 'access-link access-link--compact' : 'access-link'">
    <div class="access-link__head">
      <p class="access-link__title">Enlace de acceso al login</p>
      <p class="access-link__subtitle">{{ shareLabel }}</p>
    </div>

    <div class="access-link__row">
      <input class="access-link__input" :value="loginUrl" readonly />
      <button type="button" class="access-link__btn" @click="handleCopy">
        {{ copied ? 'Copiado' : 'Copiar' }}
      </button>
      <button type="button" class="access-link__btn access-link__btn--ghost" @click="openLogin">
        Abrir
      </button>
    </div>

    <p v-if="productionLoginUrl" class="access-link__prod">
      Producción: <a :href="productionLoginUrl" target="_blank" rel="noopener">{{ productionLoginUrl }}</a>
    </p>

    <p class="access-link__note">
      Use este enlace en el celular u otro dispositivo conectado a la misma red WiFi. No use <code>localhost</code>.
    </p>
  </section>
</template>

<style scoped>
.access-link {
  border: 1px solid #cbd5e1;
  border-radius: 1rem;
  background: #fff;
  padding: 1rem;
}

.access-link--compact {
  padding: 0.85rem;
}

.access-link__title {
  font-size: 0.92rem;
  font-weight: 700;
  color: #0f172a;
}

.access-link__subtitle {
  margin-top: 0.2rem;
  font-size: 0.78rem;
  color: #64748b;
}

.access-link__row {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 0.75rem;
}

.access-link__input {
  flex: 1 1 14rem;
  min-width: 0;
  border: 1px solid #cbd5e1;
  border-radius: 0.65rem;
  padding: 0.55rem 0.7rem;
  font-size: 0.8rem;
  color: #1e293b;
  background: #f8fafc;
}

.access-link__btn {
  border: 1px solid #2563eb;
  border-radius: 0.65rem;
  padding: 0.55rem 0.85rem;
  background: #2563eb;
  color: #fff;
  font-size: 0.78rem;
  font-weight: 600;
  white-space: nowrap;
}

.access-link__btn--ghost {
  background: #fff;
  color: #1d4ed8;
}

.access-link__prod {
  margin-top: 0.65rem;
  font-size: 0.78rem;
  color: #475569;
}

.access-link__prod a {
  color: #1d4ed8;
  word-break: break-all;
}

.access-link__note {
  margin-top: 0.55rem;
  font-size: 0.74rem;
  color: #64748b;
}

.access-link__note code {
  font-size: 0.72rem;
  background: #f1f5f9;
  padding: 0.05rem 0.3rem;
  border-radius: 0.25rem;
}
</style>
