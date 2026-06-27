<script setup>
import { RouterLink } from 'vue-router'

defineProps({
  clientId: { type: [String, Number], required: true },
  current: { type: Number, required: true },
})

const phases = [
  { n: 1, label: 'Evidencias', path: 'evidencias' },
  { n: 2, label: 'ONU', path: 'atender' },
  { n: 3, label: 'Instalar', path: 'instalar' },
]

function phasePath(id, segment) {
  return `/tecnico/instalaciones/${id}/${segment}`
}
</script>

<template>
  <nav class="inst-fase-nav" aria-label="Fases de instalación">
    <RouterLink
      v-for="phase in phases"
      :key="phase.n"
      :to="phasePath(clientId, phase.path)"
      class="inst-fase-nav__item"
      :class="{ 'inst-fase-nav__item--active': current === phase.n }"
    >
      <span class="inst-fase-nav__num">{{ phase.n }}</span>
      <span class="inst-fase-nav__label">{{ phase.label }}</span>
    </RouterLink>
  </nav>
</template>
