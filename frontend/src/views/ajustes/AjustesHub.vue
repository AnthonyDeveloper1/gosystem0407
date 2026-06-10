<script setup>
import { computed } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SettingsModuleCard from '@/components/ajustes/SettingsModuleCard.vue'
import { useAuthStore } from '@/store/auth'

const auth = useAuthStore()

const modules = computed(() => {
  const items = []
  if (auth.hasRole(['admin', 'supervisor'])) {
    items.push({
      title: 'Facturación maestro',
      description: 'Configuración central de ciclos, reglas y parámetros de facturación.',
      to: '/ajustes/facturacion-maestro',
      icon: 'billing',
    })
  }
  if (auth.hasRole(['admin', 'supervisor'])) {
    items.push({
      title: 'Metas de ventas',
      description: 'Metas comerciales, pagos estimados y periodo de evaluación de vendedoras.',
      to: '/ajustes/metas-ventas',
      icon: 'target',
    })
  }
  if (auth.hasRole(['admin', 'supervisor'])) {
    items.push({
      title: 'Plantillas WhatsApp',
      description: 'Mensajes automáticos para instalaciones, tickets, facturación y más.',
      to: '/ajustes/plantillas-whatsapp',
      icon: 'whatsapp',
    })
  }
  if (auth.isAdmin) {
    items.push({
      title: 'Personalización',
      description: 'Mini portada del sidebar y apariencia visual global del sistema.',
      to: '/ajustes/personalizacion',
      icon: 'appearance',
    })
    items.push({
      title: 'Backup DB',
      description: 'Respaldo, descarga y administración de copias de base de datos.',
      to: '/ajustes/backup',
      icon: 'database',
    })
    items.push({
      title: 'Tokens / APIs externas',
      description: 'Credenciales, tokens y conexiones con servicios externos.',
      to: '/ajustes/tokens-apis',
      icon: 'key',
    })
  }
  return items
})
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Administración"
      title="Ajustes"
      subtitle="Centro de configuración avanzada del sistema."
    />

    <div v-if="!modules.length" class="card-compact text-center py-10 text-sm text-gray-500">
      No tiene permisos para acceder a los módulos de ajustes.
    </div>

    <div v-else class="settings-modules-grid">
      <SettingsModuleCard
        v-for="mod in modules"
        :key="mod.to"
        :title="mod.title"
        :description="mod.description"
        :to="mod.to"
        :icon="mod.icon"
      />
    </div>
  </div>
</template>

<style scoped>
.settings-modules-grid {
  @apply grid gap-4;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
}

@media (min-width: 1024px) {
  .settings-modules-grid {
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  }
}
</style>
