import { createApp } from 'vue'
import { createPinia } from 'pinia'
import PrimeVue from 'primevue/config'
import Aura from '@primevue/themes/aura'
import ToastService from 'primevue/toastservice'

import App from './App.vue'
import router from './router'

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

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(PrimeVue, {
  theme: {
    preset: Aura,
    options: { darkModeSelector: '.dark' },
  },
})
app.use(ToastService)

app.mount('#app')
