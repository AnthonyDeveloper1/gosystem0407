<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import peruFlag from '@/assets/peru-flag.svg'

const router = useRouter()
const auth = useAuthStore()

const form = reactive({ login: '', password: '' })
const loading = ref(false)
const errorMsg = ref('')
const showPassword = ref(false)
const rememberMe = ref(false)

onMounted(() => {
  auth.syncFromStorage()
  if (!auth.token) {
    auth.clearSession()
  }
})

function normalizeLoginInput(raw) {
  const value = String(raw ?? '').replace(/\s+/g, '')

  if (/^\d*$/.test(value)) {
    return value.slice(0, 8)
  }

  return value.toLowerCase()
}

async function handleLogin() {
  loading.value  = true
  errorMsg.value = ''
  try {
    await auth.login(form.login, form.password, rememberMe.value)
    router.push(auth.homePath)
  } catch (err) {
    errorMsg.value =
      err.response?.data?.errors?.login?.[0] ??
      err.response?.data?.message ??
      'Error al iniciar sesión. Verifica tus credenciales.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="login-page min-h-screen flex flex-col lg:flex-row">
    <!-- Panel visual comercial (~58%) — solo presentación -->
    <aside class="login-brand relative lg:w-[58%] xl:w-[60%] shrink-0 overflow-hidden hidden sm:flex">
      <div class="login-brand__bg" aria-hidden="true" />
      <div class="login-brand__grid" aria-hidden="true" />
      <div class="login-brand__fiber" aria-hidden="true">
        <svg class="login-brand__fiber-svg" viewBox="0 0 800 600" preserveAspectRatio="xMidYMid slice">
          <path class="login-brand__fiber-line" d="M0 420 Q200 380 400 400 T800 360" />
          <path class="login-brand__fiber-line login-brand__fiber-line--cyan" d="M0 480 Q280 440 520 460 T800 420" />
          <path class="login-brand__fiber-line login-brand__fiber-line--magenta" d="M80 520 Q320 500 560 480 T800 500" />
          <circle class="login-brand__fiber-dot" cx="120" cy="390" r="3" />
          <circle class="login-brand__fiber-dot login-brand__fiber-dot--cyan" cx="340" cy="430" r="2.5" />
          <circle class="login-brand__fiber-dot login-brand__fiber-dot--magenta" cx="520" cy="470" r="2" />
          <circle class="login-brand__fiber-dot" cx="680" cy="400" r="3" />
          <circle class="login-brand__fiber-dot login-brand__fiber-dot--cyan" cx="240" cy="500" r="2" />
        </svg>
      </div>
      <div class="login-brand__glow login-brand__glow--cyan" aria-hidden="true" />

      <div class="login-brand__inner relative z-10 flex flex-col justify-center flex-1 px-10 xl:px-14 2xl:px-16 py-12 max-w-2xl">
        <div class="flex items-center gap-4 mb-10">
          <div class="login-logo">
            <svg class="w-7 h-7 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
            </svg>
          </div>
          <div>
            <p class="text-white font-bold text-xl leading-tight tracking-tight">GO Systems</p>
            <p class="login-brand__eyebrow">Portal administrativo</p>
          </div>
        </div>

        <h1 class="login-brand__headline">
          Tu sistema,<br />
          <span class="login-brand__headline-accent">a tu control.</span>
        </h1>

        <p class="login-brand__subtitle">
          Gestiona clientes, pagos, instalaciones y soporte desde un solo lugar.
        </p>
      </div>
    </aside>

    <!-- Formulario (40–42%) -->
    <main class="login-form-panel flex-1 lg:w-[42%] xl:w-[40%] flex flex-col justify-center min-h-screen px-5 sm:px-8 py-8">
      <div class="w-full max-w-[440px] mx-auto">
        <!-- Header móvil compacto -->
        <div class="flex items-center gap-3 mb-8 sm:hidden">
          <div class="login-logo login-logo--sm">
            <svg class="w-5 h-5 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
            </svg>
          </div>
          <div>
            <p class="text-gray-900 font-bold text-base">GO Systems</p>
            <p class="text-gray-400 text-[10px]">Sistema ERP · ISP · WISP · FTTH</p>
          </div>
        </div>

        <div class="mb-6">
          <h2 class="text-[1.625rem] font-bold text-gray-900 tracking-tight leading-tight">Iniciar sesión</h2>
          <p class="text-sm text-gray-500 mt-1">Accede a tu panel administrativo</p>
          <div class="login-accent-line" aria-hidden="true" />
        </div>

        <!-- País / moneda -->
        <div class="country-card">
          <img :src="peruFlag" alt="Bandera de Perú" class="country-card__flag" width="32" height="32" />
          <div class="country-card__text min-w-0 flex-1">
            <p class="text-[13px] font-semibold text-gray-800 leading-tight">Perú · PEN (S/)</p>
            <p class="text-[11px] text-gray-400 leading-tight mt-0.5">Moneda fija del sistema</p>
          </div>
          <span class="country-card__badge">FIJO</span>
        </div>

        <Transition name="fade">
          <div v-if="errorMsg" class="login-error">
            <svg class="w-4 h-4 mt-0.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span>{{ errorMsg }}</span>
          </div>
        </Transition>

        <form @submit.prevent="handleLogin" class="login-form" novalidate>
          <div class="field">
            <label class="field__label">Perfil de acceso</label>
            <select disabled class="login-input login-input--disabled" tabindex="-1">
              <option>Perfil automático según usuario</option>
            </select>
            <p class="field__hint">Se asignará según tu cuenta al ingresar.</p>
          </div>

          <div class="field">
            <label class="field__label">DNI o correo</label>
            <input
              :value="form.login"
              @input="form.login = normalizeLoginInput($event.target.value)"
              type="text"
              autocomplete="username"
              inputmode="text"
              autocapitalize="off"
              autocorrect="off"
              spellcheck="false"
              placeholder="DNI de 8 dígitos"
              required
              class="login-input"
            />
          </div>

          <div class="field">
            <label class="field__label">Contraseña</label>
            <div class="relative">
              <input
                v-model="form.password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                placeholder="••••••••"
                required
                class="login-input pr-11"
              />
              <button
                type="button"
                @click="showPassword = !showPassword"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 transition-colors p-0.5"
                :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
              >
                <svg v-if="!showPassword" class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
                <svg v-else class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                </svg>
              </button>
            </div>
          </div>

          <div class="flex items-center justify-between gap-2">
            <label class="flex items-center gap-2 cursor-pointer select-none">
              <input
                v-model="rememberMe"
                type="checkbox"
                class="w-3.5 h-3.5 rounded border-gray-300 text-primary accent-primary cursor-pointer"
              />
              <span class="text-[13px] text-gray-600">Mantener sesión</span>
            </label>
            <a href="#" class="text-[13px] text-primary hover:text-primary-700 font-medium transition-colors whitespace-nowrap" @click.prevent>
              ¿Olvidaste tu contraseña?
            </a>
          </div>

          <button
            type="submit"
            :disabled="loading || !form.login || !form.password"
            class="login-submit btn-primary w-full"
          >
            <svg v-if="loading" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
            </svg>
            <span>{{ loading ? 'Ingresando...' : 'Ingresar al sistema' }}</span>
          </button>
        </form>

        <footer class="login-footer">
          <p class="login-footer__ssl">
            <svg class="w-3 h-3 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
            </svg>
            Conexión segura · SSL
          </p>
          <p class="login-footer__copy">&copy; 2026 GO Systems</p>
          <p class="login-footer__tagline">Sistema ERP para ISP / WISP / Fibra Óptica</p>
          <p class="login-footer__legal">
            <a href="#" @click.prevent>Términos y Condiciones</a>
            <span aria-hidden="true">·</span>
            <a href="#" @click.prevent>Política de Privacidad</a>
          </p>
        </footer>
      </div>
    </main>
  </div>
</template>

<style scoped>
.login-page {
  background: #eef0f4;
}

/* ── Panel izquierdo (solo presentación) ── */
.login-brand {
  min-height: 100vh;
  background: #071426;
}

.login-brand__bg {
  position: absolute;
  inset: 0;
  background: linear-gradient(135deg, #071426 0%, #0b1628 50%, #101827 100%);
}

.login-brand__grid {
  position: absolute;
  inset: 0;
  opacity: 0.35;
  background-image:
    linear-gradient(rgba(34, 211, 238, 0.06) 1px, transparent 1px),
    linear-gradient(90deg, rgba(34, 211, 238, 0.06) 1px, transparent 1px);
  background-size: 48px 48px;
  mask-image: linear-gradient(180deg, transparent 0%, #000 25%, #000 75%, transparent 100%);
}

.login-brand__fiber {
  position: absolute;
  inset: 0;
  opacity: 0.9;
  pointer-events: none;
}

.login-brand__fiber-svg {
  width: 100%;
  height: 100%;
}

.login-brand__fiber-line {
  fill: none;
  stroke: rgba(148, 163, 184, 0.2);
  stroke-width: 1.5;
}

.login-brand__fiber-line--cyan {
  stroke: rgba(34, 211, 238, 0.35);
}

.login-brand__fiber-line--magenta {
  stroke: rgba(255, 0, 127, 0.4);
}

.login-brand__fiber-dot {
  fill: rgba(148, 163, 184, 0.5);
}

.login-brand__fiber-dot--cyan {
  fill: rgba(34, 211, 238, 0.7);
}

.login-brand__fiber-dot--magenta {
  fill: rgba(255, 0, 127, 0.65);
}

.login-brand__glow {
  position: absolute;
  border-radius: 50%;
  pointer-events: none;
  filter: blur(60px);
}

.login-brand__glow--cyan {
  width: 280px;
  height: 280px;
  bottom: 5%;
  left: -8%;
  background: rgba(34, 211, 238, 0.12);
}

.login-logo {
  width: 3.25rem;
  height: 3.25rem;
  border-radius: 1rem;
  background: rgba(255, 255, 255, 0.06);
  border: 1px solid rgba(255, 255, 255, 0.1);
  box-shadow: 0 0 24px rgba(255, 0, 127, 0.15);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.login-logo--sm {
  width: 2.5rem;
  height: 2.5rem;
  border-radius: 0.75rem;
  background: #fff;
  border: 1px solid #e5e7eb;
  box-shadow: none;
}

.login-brand__eyebrow {
  margin: 0.25rem 0 0;
  font-size: 0.625rem;
  font-weight: 700;
  letter-spacing: 0.2em;
  text-transform: uppercase;
  color: #22d3ee;
}

.login-brand__headline {
  margin: 0 0 1rem;
  font-size: clamp(1.75rem, 3.5vw, 2.75rem);
  font-weight: 700;
  line-height: 1.12;
  color: #e5e7eb;
  letter-spacing: -0.02em;
}

.login-brand__headline-accent {
  background: linear-gradient(90deg, var(--go-accent), var(--go-accent-hover));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.login-brand__subtitle {
  margin: 0;
  max-width: 28rem;
  font-size: 0.9375rem;
  line-height: 1.55;
  color: #94a3b8;
}

/* ── Panel derecho ── */
.login-form-panel {
  background: var(--go-bg);
}

.login-accent-line {
  width: 2.5rem;
  height: 3px;
  border-radius: 9999px;
  background: linear-gradient(90deg, var(--go-primary), var(--go-primary-hover));
  margin-top: 0.875rem;
}

.country-card {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  background: #fff;
  border: 1px solid #e8eaed;
  border-radius: 0.75rem;
  padding: 0.625rem 0.875rem;
  margin-bottom: 1.25rem;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}

.country-card__flag {
  width: 2rem;
  height: 2rem;
  border-radius: 0.375rem;
  border: 1px solid #e5e7eb;
  object-fit: cover;
  flex-shrink: 0;
  display: block;
}

.country-card__badge {
  font-size: 0.5625rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  color: #9ca3af;
  background: #f3f4f6;
  padding: 0.2rem 0.5rem;
  border-radius: 0.375rem;
  flex-shrink: 0;
}

.login-error {
  display: flex;
  align-items: flex-start;
  gap: 0.625rem;
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #dc2626;
  font-size: 0.8125rem;
  border-radius: 0.75rem;
  padding: 0.625rem 0.875rem;
  margin-bottom: 1rem;
}

.login-form {
  display: flex;
  flex-direction: column;
  gap: 0.875rem;
}

.field__label {
  display: block;
  font-size: 0.8125rem;
  font-weight: 500;
  color: #374151;
  margin-bottom: 0.375rem;
}

.field__hint {
  font-size: 0.6875rem;
  color: #9ca3af;
  margin-top: 0.25rem;
}

.login-input {
  width: 100%;
  background: #fff;
  border: 1px solid #dfe2e7;
  border-radius: 0.625rem;
  padding: 0.625rem 0.875rem;
  font-size: 0.875rem;
  color: #111827;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.login-input::placeholder {
  color: #adb5bd;
}

.login-input:focus {
  outline: none;
  border-color: var(--go-primary);
  box-shadow: 0 0 0 3px var(--go-primary-glow);
}

.login-input--disabled {
  background: #f8f9fb;
  color: #6b7280;
  cursor: not-allowed;
}

.login-submit {
  padding-top: 0.6875rem;
  padding-bottom: 0.6875rem;
  margin-top: 0.25rem;
  font-size: 0.9375rem;
  border-radius: 0.625rem;
  box-shadow: 0 2px 8px rgba(22, 119, 255, 0.22);
}

.login-submit:disabled {
  box-shadow: none;
}

.login-footer {
  margin-top: 1.75rem;
  padding-top: 1.25rem;
  border-top: 1px solid #dfe2e7;
  text-align: center;
}

.login-footer__ssl {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.375rem;
  font-size: 0.6875rem;
  color: #9ca3af;
  margin-bottom: 0.625rem;
}

.login-footer__copy {
  font-size: 0.75rem;
  color: #6b7280;
  font-weight: 500;
}

.login-footer__tagline {
  font-size: 0.6875rem;
  color: #9ca3af;
  margin-top: 0.125rem;
}

.login-footer__legal {
  font-size: 0.6875rem;
  color: #adb5bd;
  margin-top: 0.5rem;
}

.login-footer__legal a {
  color: #9ca3af;
  text-decoration: none;
  transition: color 0.15s;
}

.login-footer__legal a:hover {
  color: var(--go-primary);
}

.login-footer__legal span {
  margin: 0 0.35rem;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.2s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
