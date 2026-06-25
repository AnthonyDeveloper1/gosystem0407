<script setup>
import ModuleHeader from '@/components/ui/ModuleHeader.vue'

defineProps({
  module: {
    type: String,
    default: 'app',
    validator: (v) => ['app', 'ventas', 'clients', 'tech', 'smartolt', 'settings'].includes(v),
  },
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  eyebrow: { type: String, default: '' },
  headerVariant: {
    type: String,
    default: '',
    validator: (v) => ['', 'default', 'brand', 'noc'].includes(v),
  },
})

const variantByModule = {
  settings: 'brand',
  tech: 'noc',
  app: 'default',
  ventas: 'default',
  clients: 'default',
  smartolt: 'default',
}
</script>

<template>
  <div
    class="page-content"
    :class="{
      'ventas-module': module === 'ventas',
      'clients-module-go': module === 'clients',
      'tech-module': module === 'tech',
      'smartolt-page': module === 'smartolt',
      'go-settings-hub': module === 'settings',
    }"
    :data-module="module"
  >
    <ModuleHeader
      v-if="title"
      :eyebrow="eyebrow"
      :title="title"
      :subtitle="subtitle"
      :variant="headerVariant || variantByModule[module] || 'default'"
    >
      <template v-if="$slots.actions" #actions>
        <slot name="actions" />
      </template>
      <template v-if="$slots.meta" #meta>
        <slot name="meta" />
      </template>
    </ModuleHeader>
    <slot />
  </div>
</template>
