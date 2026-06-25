<script setup>
import { ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import SubMenu from './SubMenu.vue'

const props = defineProps({
  items: { type: Array, required: true },
  isActive: { type: Function, required: true },
  nested: { type: Boolean, default: false },
})

defineEmits(['navigate'])

const route = useRoute()
const openGroups = ref({})

function hasChildren(item) {
  return Array.isArray(item.children) && item.children.length > 0
}

function groupKey(item, index) {
  return item.id || item.to || `${item.label}-${index}`
}

function isGroupActive(item) {
  if (item.to && props.isActive(item.to)) return true
  if (!item.children?.length) return false
  return item.children.some((child) => isGroupActive(child))
}

function isGroupOpen(item, index) {
  const key = groupKey(item, index)
  if (openGroups.value[key] === undefined) {
    openGroups.value[key] = isGroupActive(item)
  }
  return openGroups.value[key]
}

function toggleGroup(item, index) {
  const key = groupKey(item, index)
  openGroups.value[key] = !isGroupOpen(item, index)
}

function syncOpenGroups() {
  props.items.forEach((item, index) => {
    if (hasChildren(item) && isGroupActive(item)) {
      openGroups.value[groupKey(item, index)] = true
    }
  })
}

watch(() => route.path, syncOpenGroups, { immediate: true })
watch(() => props.items, syncOpenGroups, { deep: true })
</script>

<template>
  <div :class="['isp-submenu', nested && 'isp-submenu--nested']">
    <template v-for="(item, index) in items" :key="groupKey(item, index)">
      <div v-if="hasChildren(item)" class="isp-submenu__group">
        <button
          type="button"
          :class="['isp-submenu__group-toggle', isGroupActive(item) && 'isp-submenu__group-toggle--active']"
          @click="toggleGroup(item, index)"
        >
          <span class="isp-submenu__dot" aria-hidden="true" />
          <span class="isp-submenu__label">{{ item.label }}</span>
          <svg
            class="isp-submenu__chevron"
            :class="isGroupOpen(item, index) && 'isp-submenu__chevron--open'"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
          </svg>
        </button>
        <SubMenu
          v-show="isGroupOpen(item, index)"
          :items="item.children"
          :is-active="isActive"
          nested
          @navigate="$emit('navigate')"
        />
      </div>

      <RouterLink
        v-else-if="item.to"
        :to="item.to"
        :class="['isp-submenu__item', isActive(item.to) && 'isp-submenu__item--active']"
        @click="$emit('navigate')"
      >
        <span class="isp-submenu__dot" aria-hidden="true" />
        <span class="isp-submenu__label">{{ item.label }}</span>
        <span v-if="item.badge" class="isp-submenu__badge">{{ item.badge }}</span>
      </RouterLink>
    </template>
  </div>
</template>

<style scoped>
.isp-submenu {
  margin-left: 0.5rem;
  margin-top: 0.15rem;
  padding-left: 0.625rem;
  border-left: 1px solid rgba(255, 255, 255, 0.08);
}

.isp-submenu--nested {
  margin-left: 0.35rem;
  margin-top: 0.1rem;
  padding-left: 0.5rem;
}

.isp-submenu__item,
.isp-submenu__group-toggle {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  width: 100%;
  padding: 0.35rem 0.5rem;
  border-radius: 0.375rem;
  font-size: 0.75rem;
  font-weight: 500;
  color: color-mix(in srgb, var(--go-cyan) 70%, white);
  transition: color 0.15s, background-color 0.15s;
}

.isp-submenu__group-toggle {
  background: transparent;
  border: 0;
  cursor: pointer;
  text-align: left;
}

.isp-submenu__item:hover,
.isp-submenu__group-toggle:hover {
  color: rgba(255, 255, 255, 0.88);
  background: rgba(255, 255, 255, 0.06);
}

.isp-submenu__item--active,
.isp-submenu__group-toggle--active {
  color: #fff;
  background: color-mix(in srgb, var(--isp-primary) 18%, transparent);
}

.isp-submenu__dot {
  width: 0.375rem;
  height: 0.375rem;
  border-radius: 9999px;
  background: var(--go-cyan);
  flex-shrink: 0;
}

.isp-submenu__item--active .isp-submenu__dot,
.isp-submenu__group-toggle--active .isp-submenu__dot {
  background: var(--isp-primary);
}

.isp-submenu__label {
  flex: 1;
  min-width: 0;
}

.isp-submenu__badge {
  font-size: 0.625rem;
  font-weight: 700;
  padding: 0.1rem 0.35rem;
  border-radius: 0.25rem;
  background: var(--isp-primary);
  color: #fff;
}

.isp-submenu__chevron {
  width: 0.75rem;
  height: 0.75rem;
  color: color-mix(in srgb, var(--go-cyan) 70%, white);
  flex-shrink: 0;
  transition: transform 0.15s;
}

.isp-submenu__chevron--open {
  transform: rotate(180deg);
}

.isp-submenu__group + .isp-submenu__group,
.isp-submenu__group + .isp-submenu__item,
.isp-submenu__item + .isp-submenu__group,
.isp-submenu__item + .isp-submenu__item {
  margin-top: 0.05rem;
}
</style>
