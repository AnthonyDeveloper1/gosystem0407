<script setup>
import { computed } from 'vue'
import { resolveSectionIcon, sectionIconPath } from './sectionIcons'

const props = defineProps({
  name: { type: String, default: '' },
  title: { type: String, default: '' },
})

const resolved = computed(() => resolveSectionIcon(props.title, props.name))
const path = computed(() => (resolved.value ? sectionIconPath(resolved.value) : null))
</script>

<template>
  <svg
    v-if="path"
    class="section-card-header-icon"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <path :d="path" />
  </svg>
</template>
