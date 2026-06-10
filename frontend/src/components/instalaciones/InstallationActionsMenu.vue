<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue'

const props = defineProps({
  sections: {
    type: Array,
    default: () => [],
  },
  disabled: { type: Boolean, default: false },
  label: { type: String, default: 'Acciones ▾' },
})

const emit = defineEmits(['action'])

const open = ref(false)
const btnRef = ref(null)
const menuRef = ref(null)
const menuStyle = ref({})

const hasItems = computed(() =>
  props.sections.some((s) => s.items?.some((i) => !i.disabled)),
)

function updatePosition() {
  const el = btnRef.value
  const menu = menuRef.value
  if (!el) return

  const rect = el.getBoundingClientRect()
  const menuWidth = 210
  const gap = 4
  const pad = 8
  const maxMenuHeight = Math.max(160, window.innerHeight - 180)

  let left = rect.right - menuWidth
  left = Math.max(pad, Math.min(left, window.innerWidth - menuWidth - pad))

  const contentHeight = menu?.scrollHeight ?? 320
  const visibleHeight = Math.min(contentHeight, maxMenuHeight)

  const spaceBelow = window.innerHeight - pad - (rect.bottom + gap)
  const spaceAbove = rect.top - gap - pad

  let top
  if (visibleHeight <= spaceBelow) {
    top = rect.bottom + gap
  } else if (visibleHeight <= spaceAbove) {
    top = rect.top - gap - visibleHeight
  } else if (spaceBelow >= spaceAbove) {
    top = rect.bottom + gap
  } else {
    top = pad
  }

  top = Math.max(pad, Math.min(top, window.innerHeight - pad - visibleHeight))

  menuStyle.value = {
    top: `${top}px`,
    left: `${left}px`,
    width: `${menuWidth}px`,
    maxHeight: `${maxMenuHeight}px`,
  }
}

function openMenu() {
  open.value = true
  nextTick(() => {
    updatePosition()
    nextTick(updatePosition)
  })
}

function toggle(e) {
  e.stopPropagation()
  if (props.disabled || !hasItems.value) return
  if (open.value) {
    close()
    return
  }
  openMenu()
}

function close() {
  open.value = false
}

function pick(item) {
  if (item.disabled) return
  close()
  emit('action', item.key)
}

function onDocumentClick(e) {
  if (!open.value) return
  if (btnRef.value?.contains(e.target)) return
  if (menuRef.value?.contains(e.target)) return
  close()
}

function onScroll() {
  if (open.value) updatePosition()
}

onMounted(() => {
  document.addEventListener('click', onDocumentClick)
  window.addEventListener('scroll', onScroll, true)
  window.addEventListener('resize', onScroll)
})

onUnmounted(() => {
  document.removeEventListener('click', onDocumentClick)
  window.removeEventListener('scroll', onScroll, true)
  window.removeEventListener('resize', onScroll)
})

defineExpose({ close })
</script>

<template>
  <div class="relative inline-block">
    <button
      ref="btnRef"
      type="button"
      class="actions-trigger"
      :disabled="disabled || !hasItems"
      @click="toggle"
    >
      {{ label }}
    </button>

    <Teleport to="body">
      <div
        v-if="open"
        ref="menuRef"
        class="actions-dropdown"
        :style="menuStyle"
        @click.stop
      >
        <template v-for="(section, si) in sections" :key="section.title || si">
          <template v-if="section.items?.length">
            <p v-if="section.title" class="actions-dropdown__heading">{{ section.title }}</p>
            <button
              v-for="item in section.items"
              :key="item.key"
              type="button"
              :class="['actions-dropdown__item', item.tone ? `actions-dropdown__item--${item.tone}` : '', item.disabled ? 'actions-dropdown__item--disabled' : '']"
              :disabled="item.disabled"
              @click="pick(item)"
            >
              <span class="actions-dropdown__icon" v-html="item.icon" />
              <span>{{ item.label }}</span>
            </button>
            <div v-if="si < sections.length - 1 && sections.slice(si + 1).some((s) => s.items?.length)" class="actions-dropdown__divider" />
          </template>
        </template>
      </div>
    </Teleport>
  </div>
</template>
