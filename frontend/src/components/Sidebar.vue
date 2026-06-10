<!-- Re-export del sidebar ISP para compatibilidad con imports existentes -->
<script setup>
import IspSidebar from '@/components/layout/Sidebar.vue'

defineProps({ open: Boolean })
defineEmits(['close'])
</script>

<template>
  <IspSidebar :open="open" @close="$emit('close')" />
</template>
