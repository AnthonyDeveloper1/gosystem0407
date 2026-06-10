<script setup>
import { computed } from 'vue'
import { resolveSectionIcon, sectionIconPath } from './sectionIcons'

/**
 * Panel de sección GO Systems — header claro con ícono + título 14px/600.
 * Uso: <SectionCard title="Datos del cliente" icon="user">...</SectionCard>
 */
const props = defineProps({
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  /** Nombre de ícono (user, bell, settings, network, …) o se infiere del título */
  icon: { type: String, default: '' },
  bodyClass: { type: String, default: '' },
  noHeader: { type: Boolean, default: false },
})

const resolvedIcon = computed(() => resolveSectionIcon(props.title, props.icon))
const iconPath = computed(() => (resolvedIcon.value ? sectionIconPath(resolvedIcon.value) : null))
</script>

<template>
  <section class="section-card">
    <header
      v-if="!noHeader && (title || $slots.header || $slots.actions || $slots.icon || iconPath)"
      class="section-card-header"
    >
      <slot name="header">
        <div class="section-card-header__main">
          <slot v-if="$slots.icon" name="icon" />
          <svg
            v-else-if="iconPath"
            class="section-card-header-icon"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
          >
            <path :d="iconPath" />
          </svg>
          <div class="section-card-header__text">
            <h3 v-if="title" class="section-card-title">{{ title }}</h3>
            <p v-if="subtitle" class="section-card-subtitle">{{ subtitle }}</p>
          </div>
        </div>
      </slot>
      <div v-if="$slots.actions" class="section-card-header__actions">
        <slot name="actions" />
      </div>
    </header>
    <div class="section-card-body" :class="bodyClass">
      <slot />
    </div>
  </section>
</template>
