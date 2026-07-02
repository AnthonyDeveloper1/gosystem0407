import { createApp } from 'vue'
import { createPinia } from 'pinia'
import PrimeVue from 'primevue/config'
import Aura from '@primevue/themes/aura'
import ToastService from 'primevue/toastservice'
import { registerSW } from 'virtual:pwa-register'

import App from './App.vue'
import router from './router'
import { usePwaInstallStore } from '@/store/pwaInstall'

/* GO Systems — design system (orden de cascada) */
import './assets/tokens.css'
import './assets/main.css'
import './assets/base.css'
import './assets/legacy-shim.css'
import './assets/components/headers.css'
import './assets/components/shell.css'
import './assets/modules/ventas.css'
import './assets/modules/clients.css'
import './assets/modules/tech.css'
import './assets/modules/tech-scroll.css'
import './assets/modules/settings.css'
import './assets/modules/smartolt.css'
import './assets/modules/tecnico-portal.css'
import './assets/modules/tecnico-instalacion-fase.css'
import './assets/pages/auth.css'
import './assets/components/toast.css'
import './assets/components/pwa-install.css'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)

usePwaInstallStore().bindWindowEvents()

app.use(router)
app.use(PrimeVue, {
  theme: {
    preset: Aura,
    options: { darkModeSelector: '.dark' },
  },
})
app.use(ToastService)

registerSW({ immediate: true })

app.mount('#app')
