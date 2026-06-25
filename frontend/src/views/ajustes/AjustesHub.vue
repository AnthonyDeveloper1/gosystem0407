<script setup>
import { computed } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SettingsModuleCard from '@/components/ajustes/SettingsModuleCard.vue'
import { useAuthStore } from '@/store/auth'
import { GENERAL_HUB_SECTIONS, filterGeneralHub } from '@/lib/menu'

const auth = useAuthStore()

const sections = computed(() => filterGeneralHub(GENERAL_HUB_SECTIONS, auth))
const hasModules = computed(() => sections.value.some((s) => s.items.length > 0))
</script>

<template>
  <div class="page-content go-settings-hub" data-module="settings">
    <ModuleHeader
      title="General"
      subtitle="Configuración general del sistema GO Systems"
    />

    <div v-if="!hasModules" class="general-hub-empty">
      No tiene permisos para acceder a los módulos de configuración.
    </div>

    <div v-else class="general-hub">
      <section
        v-for="section in sections"
        :key="section.id"
        class="general-hub__section"
      >
        <h2 class="general-hub__section-title">{{ section.label }}</h2>
        <div class="settings-modules-grid">
          <SettingsModuleCard
            v-for="item in section.items"
            :key="item.to + item.title"
            :title="item.title"
            :description="item.description"
            :to="item.to"
            :icon="item.icon"
          />
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.general-hub {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
  padding: 1rem;
  background: var(--go-surface);
  border: 1px solid var(--go-border);
  border-top: 0;
  border-radius: 0 0 var(--go-radius) var(--go-radius);
}

.general-hub__section-title {
  margin: 0 0 0.75rem;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--go-primary-deep);
}

.general-hub__section + .general-hub__section {
  padding-top: 0.25rem;
  border-top: 1px solid var(--go-border);
}

.settings-modules-grid {
  @apply grid gap-4;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
}

.general-hub-empty {
  padding: 2.5rem 1rem;
  text-align: center;
  font-size: 0.8125rem;
  color: var(--go-text-muted);
  background: var(--go-surface);
  border: 1px solid var(--go-border);
  border-top: 0;
}
</style>
