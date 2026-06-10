<script setup>
import { RouterLink } from 'vue-router'

defineProps({
  items: { type: Array, required: true },
  isActive: { type: Function, required: true },
})

defineEmits(['navigate'])
</script>

<template>
  <div class="isp-submenu">
    <RouterLink
      v-for="item in items"
      :key="item.to"
      :to="item.to"
      :class="['isp-submenu__item', isActive(item.to) && 'isp-submenu__item--active']"
      @click="$emit('navigate')"
    >
      <span class="isp-submenu__dot" aria-hidden="true" />
      <span class="isp-submenu__label">{{ item.label }}</span>
      <span v-if="item.badge" class="isp-submenu__badge">{{ item.badge }}</span>
    </RouterLink>
  </div>
</template>

<style scoped>
.isp-submenu {
  margin-left: 0.5rem;
  margin-top: 0.15rem;
  padding-left: 0.625rem;
  border-left: 1px solid rgba(255, 255, 255, 0.08);
}

.isp-submenu__item {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.35rem 0.5rem;
  border-radius: 0.375rem;
  font-size: 0.75rem;
  font-weight: 500;
  color: #aeb8c3;
  transition: color 0.15s, background-color 0.15s;
}

.isp-submenu__item:hover {
  color: #d6dde5;
  background: rgba(255, 255, 255, 0.06);
}

.isp-submenu__item--active {
  color: #fff;
  background: rgba(255, 255, 255, 0.1);
}

.isp-submenu__dot {
  width: 0.375rem;
  height: 0.375rem;
  border-radius: 9999px;
  background: #aeb8c3;
  flex-shrink: 0;
}

.isp-submenu__item--active .isp-submenu__dot {
  background: var(--isp-accent);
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
</style>
