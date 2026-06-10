<script setup>
import { ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { MENU_ICONS } from './menuIcons'
import SubMenu from './SubMenu.vue'

const props = defineProps({
  section: { type: Object, required: true },
  isActive: { type: Function, required: true },
  isSectionActive: { type: Function, required: true },
  badge: { type: [String, Number], default: null },
})

const emit = defineEmits(['navigate'])

const open = ref(props.isSectionActive(props.section))

watch(
  () => props.isSectionActive(props.section),
  (active) => {
    if (active) open.value = true
  },
)

function toggle() {
  open.value = !open.value
}

function iconPath(name) {
  return MENU_ICONS[name] ?? MENU_ICONS.grid
}
</script>

<template>
  <!-- Enlace directo sin hijos -->
  <RouterLink
    v-if="section.to && !section.children?.length"
    :to="section.to"
    :class="['isp-menu-item', isActive(section.to) && 'isp-menu-item--active']"
    @click="emit('navigate')"
  >
    <svg class="isp-menu-item__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconPath(section.icon)" />
    </svg>
    <span class="isp-menu-item__label">{{ section.label }}</span>
  </RouterLink>

  <!-- Sección con submenú -->
  <div v-else class="isp-menu-group">
    <button
      type="button"
      :class="['isp-menu-item', isSectionActive(section) && 'isp-menu-item--active']"
      @click="toggle"
    >
      <svg class="isp-menu-item__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconPath(section.icon)" />
      </svg>
      <span class="isp-menu-item__label">{{ section.label }}</span>
      <span v-if="badge" class="isp-menu-item__badge">{{ badge }}</span>
      <svg
        class="isp-menu-item__chevron"
        :class="open && 'isp-menu-item__chevron--open'"
        fill="none"
        viewBox="0 0 24 24"
        stroke="currentColor"
      >
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
      </svg>
    </button>
    <SubMenu
      v-show="open"
      :items="section.children"
      :is-active="isActive"
      @navigate="emit('navigate')"
    />
  </div>
</template>

<style scoped>
.isp-menu-item {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  width: 100%;
  padding: 0.45rem 0.55rem;
  border-radius: 0.4375rem;
  font-size: 0.8125rem;
  font-weight: 500;
  color: #d6dde5;
  background: transparent;
  border: 0;
  cursor: pointer;
  transition: color 0.15s, background-color 0.15s;
  position: relative;
}

.isp-menu-item:hover {
  color: #fff;
  background: rgba(255, 255, 255, 0.08);
}

.isp-menu-item--active {
  color: #fff;
  background: rgba(255, 255, 255, 0.1);
}

.isp-menu-item--active::before {
  content: '';
  position: absolute;
  left: 0;
  top: 0.35rem;
  bottom: 0.35rem;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: var(--isp-accent);
}

.isp-menu-item__icon {
  width: 1.125rem;
  height: 1.125rem;
  flex-shrink: 0;
  color: #b8c3cf;
}

.isp-menu-item--active .isp-menu-item__icon {
  color: var(--isp-primary);
}

.isp-menu-item__label {
  flex: 1;
  text-align: left;
  min-width: 0;
}

.isp-menu-item__badge {
  min-width: 1.15rem;
  height: 1.15rem;
  padding: 0 0.25rem;
  border-radius: 0.25rem;
  background: var(--isp-accent);
  color: #fff;
  font-size: 0.625rem;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.isp-menu-item__chevron {
  width: 0.875rem;
  height: 0.875rem;
  color: #aeb8c3;
  transition: transform 0.15s;
}

.isp-menu-item__chevron--open {
  transform: rotate(180deg);
}

.isp-menu-group + .isp-menu-group,
.isp-menu-group + .isp-menu-item,
.isp-menu-item + .isp-menu-group {
  margin-top: 0.1rem;
}
</style>
