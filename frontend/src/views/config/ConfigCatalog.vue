<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { CONFIG_CATALOG } from '@/lib/menu'
import Panel from '@/components/ui/Panel.vue'

const router = useRouter()
const auth = useAuthStore()

const items = computed(() =>
  CONFIG_CATALOG.filter((item) => !item.roles || auth.hasRole(item.roles)),
)

function openItem(item) {
  if (item.placeholder) {
    router.push(item.to)
    return
  }
  router.push(item.to)
}
</script>

<template>
  <div class="page-content">
    <Panel
      title="Configuración"
      subtitle="Catálogo de opciones del sistema GO Systems ISP"
    />

    <div class="config-catalog-grid">
      <button
        v-for="item in items"
        :key="item.label"
        type="button"
        class="config-catalog-card"
        @click="openItem(item)"
      >
        <span class="config-catalog-card__circle" aria-hidden="true">
          <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
          </svg>
        </span>
        <span class="config-catalog-card__label">{{ item.label }}</span>
        <span v-if="item.placeholder" class="config-catalog-card__tag">Próximamente</span>
      </button>
    </div>
  </div>
</template>

<style scoped>
.config-catalog-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr));
  gap: 0.75rem;
}

.config-catalog-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  padding: 1.25rem 0.75rem;
  border-radius: 0.75rem;
  border: 1px solid var(--border-card);
  background: var(--surface-card);
  box-shadow: var(--shadow-card);
  transition: border-color 0.15s, transform 0.15s;
  cursor: pointer;
}

.config-catalog-card:hover {
  border-color: var(--isp-primary);
  transform: translateY(-2px);
}

.config-catalog-card__circle {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 3.5rem;
  height: 3.5rem;
  border-radius: 9999px;
  background: linear-gradient(135deg, var(--isp-primary) 0%, var(--isp-accent) 100%);
  color: #fff;
}

.config-catalog-card__label {
  font-size: 0.75rem;
  font-weight: 600;
  text-align: center;
  color: var(--isp-text);
}

.config-catalog-card__tag {
  font-size: 0.625rem;
  color: var(--isp-text-muted);
}
</style>
