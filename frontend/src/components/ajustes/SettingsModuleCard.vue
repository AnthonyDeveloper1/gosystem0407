<script setup>
import smartoltLogo from '@/assets/smartolt-logo.png'
import mikrotikRouterImg from '@/assets/mikrotik-router.png'

defineProps({
  title: { type: String, required: true },
  description: { type: String, required: true },
  to: { type: String, required: true },
  icon: { type: String, default: 'settings' },
})
</script>

<template>
  <RouterLink :to="to" class="settings-module-card group">
    <div
      class="settings-module-card__icon"
      :class="{
        'settings-module-card__icon--smartolt': icon === 'smartolt',
        'settings-module-card__icon--router': icon === 'router',
      }"
      aria-hidden="true"
    >
      <img
        v-if="icon === 'smartolt'"
        :src="smartoltLogo"
        alt=""
        class="settings-module-card__logo"
      />
      <img
        v-else-if="icon === 'router'"
        :src="mikrotikRouterImg"
        alt=""
        class="settings-module-card__logo settings-module-card__logo--router"
      />
      <svg v-else-if="icon === 'billing'" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z" />
      </svg>
      <svg v-else-if="icon === 'database'" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 7c0-1.657 3.582-3 8-3s8 1.343 8 3M4 7v5c0 1.657 3.582 3 8 3s8-1.343 8-3V7M4 7v5M4 12v5c0 1.657 3.582 3 8 3s8-1.343 8-3v-5" />
      </svg>
      <svg v-else-if="icon === 'key'" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
      </svg>
      <svg v-else-if="icon === 'appearance'" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-6l1.586-1.586a2 2 0 012.828 0L20 14M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
      </svg>
      <svg v-else-if="icon === 'target'" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9 9 0 100-18 9 9 0 000 18z" />
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 13a1 1 0 100-2 1 1 0 000 2z" />
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v3m0 12v3M3 12h3m12 0h3" />
      </svg>
      <svg v-else-if="icon === 'whatsapp'" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5M7 20l1.5-3.5A7.5 7.5 0 1112 4.5 7.5 7.5 0 014.5 12c0 1.2.29 2.34.82 3.35L7 20z" />
      </svg>
      <svg v-else class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
        <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
      </svg>
    </div>
    <div class="settings-module-card__body min-w-0 flex-1">
      <h3 class="settings-module-card__title">{{ title }}</h3>
      <p class="settings-module-card__desc">{{ description }}</p>
    </div>
    <span class="settings-module-card__arrow" aria-hidden="true">
      <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
      </svg>
    </span>
  </RouterLink>
</template>

<style scoped>
.settings-module-card {
  display: flex;
  align-items: flex-start;
  gap: 1rem;
  padding: 1.25rem;
  border-radius: var(--go-radius-lg);
  border: 1px solid var(--go-border);
  background: var(--go-surface);
  box-shadow: var(--tech-shadow-panel);
  color: inherit;
  text-decoration: none;
  transition: border-color 0.2s, box-shadow 0.2s, transform 0.2s;
}

.settings-module-card:hover {
  border-color: color-mix(in srgb, var(--go-primary) 28%, var(--go-border));
  box-shadow: 0 12px 28px rgba(22, 119, 255, 0.1);
  transform: translateY(-1px);
}

.settings-module-card__icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 3.5rem;
  height: 3.5rem;
  flex-shrink: 0;
  border-radius: var(--go-radius);
  color: var(--go-primary-deep);
  background: color-mix(in srgb, var(--go-primary) 10%, white);
  border: 1px solid color-mix(in srgb, var(--go-primary) 22%, var(--go-border));
}

.settings-module-card__icon--smartolt {
  background: #fff;
  border-color: var(--go-border);
}

.settings-module-card__icon--router {
  background: #fff;
  border-color: var(--go-border);
}

.settings-module-card__logo {
  width: 2.5rem;
  height: 2.5rem;
  object-fit: contain;
}

.settings-module-card__logo--router {
  width: 3rem;
  height: 3rem;
  background: #fff;
  border-radius: 0.25rem;
}

.settings-module-card__title {
  margin: 0 0 0.25rem;
  font-size: 1rem;
  font-weight: 700;
  color: var(--go-text);
  transition: color 0.2s;
}

.settings-module-card:hover .settings-module-card__title {
  color: var(--go-primary-deep);
}

.settings-module-card__desc {
  margin: 0;
  font-size: 0.875rem;
  line-height: 1.35;
  color: var(--go-text-muted);
}

.settings-module-card__arrow {
  flex-shrink: 0;
  margin-top: 0.25rem;
  color: var(--go-border-strong);
  transition: color 0.2s;
}

.settings-module-card:hover .settings-module-card__arrow {
  color: var(--go-primary);
}
</style>
