<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import AccessLoginLink from '@/components/pwa/AccessLoginLink.vue'
import PwaInstallSection from '@/components/pwa/PwaInstallSection.vue'
import { resolveStorageUrl } from '@/lib/resolveStorageUrl'
import brandingApi from '@/services/branding'
import { useAuthStore } from '@/store/auth'
import { useBrandingStore } from '@/store/branding'

const TABS = [
  { id: 'general', step: '01', label: 'General', sub: 'Datos de la empresa' },
  { id: 'contacto', step: '02', label: 'Contacto', sub: 'Teléfonos y email' },
  { id: 'logos', step: '03', label: 'Logos', sub: 'Administrador y login' },
  { id: 'pwa', step: '04', label: 'App PWA', sub: 'Nombre e icono' },
  { id: 'mensajeria', step: '05', label: 'Mensajería', sub: 'Tipos de cliente' },
  { id: 'apariencia', step: '06', label: 'Apariencia', sub: 'Login y sidebar' },
]

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const brandingStore = useBrandingStore()

const loading = ref(true)
const saving = ref(false)
const saveMsg = ref('')
const saveError = ref('')

const form = reactive({ ...brandingStore.company })
const loginTitle = ref('')
const loginSubtitle = ref('')

const sidebarCoverUrl = ref(null)
const sidebarPreview = ref(null)
const selectedSidebar = ref(null)

const logoState = reactive({
  adminBg: { current: null, preview: null, file: null },
  loginBrand: { current: null, preview: null, file: null },
  loginForm: { current: null, preview: null, file: null },
  pwa: { current: null, preview: null, file: null },
})

const canEdit = computed(() => auth.isAdmin)
const activeTab = computed({
  get: () => TABS.some((t) => t.id === route.query.tab) ? route.query.tab : 'general',
  set: (value) => router.replace({ query: { ...route.query, tab: value } }),
})

const displaySidebarPreview = computed(() => logoState.adminBg.preview || sidebarCoverUrl.value)
const displayLoginBrandLogo = computed(() => logoState.loginBrand.preview || logoState.loginBrand.current)
const displayLoginFormLogo = computed(() => logoState.loginForm.preview || logoState.loginForm.current)
const displayPwaIcon = computed(() => logoState.pwa.preview || logoState.pwa.current)

function revokeBlob(urlRef) {
  if (urlRef.value?.startsWith('blob:')) URL.revokeObjectURL(urlRef.value)
}

function validateImage(file, errorRef) {
  const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/svg+xml']
  if (!allowed.includes(file.type)) {
    errorRef.value = 'Formato no válido. Use JPG, PNG, WebP o SVG.'
    return false
  }
  if (file.size > 2 * 1024 * 1024) {
    errorRef.value = 'La imagen no puede superar 2 MB.'
    return false
  }
  return true
}

function onImageChange(event, stateKey) {
  saveMsg.value = ''
  saveError.value = ''
  const file = event.target.files?.[0]
  const state = logoState[stateKey]
  if (state.preview?.startsWith('blob:')) URL.revokeObjectURL(state.preview)
  state.file = file ?? null
  state.preview = file ? URL.createObjectURL(file) : null
  if (file && !validateImage(file, saveError)) {
    state.file = null
    state.preview = null
    event.target.value = ''
  }
}

function onSidebarChange(event) {
  onImageChange(event, 'adminBg')
}

async function uploadAsset(kind) {
  if (!canEdit.value) return
  const map = {
    adminBg: { file: logoState.adminBg.file, upload: brandingApi.uploadSidebarCover, clear: () => { logoState.adminBg.file = null } },
    loginBrand: { file: logoState.loginBrand.file, upload: brandingApi.uploadLoginBrandLogo, clear: () => { logoState.loginBrand.file = null } },
    loginForm: { file: logoState.loginForm.file, upload: brandingApi.uploadLoginLogo, clear: () => { logoState.loginForm.file = null } },
    pwa: { file: logoState.pwa.file, upload: brandingApi.uploadPwaIcon, clear: () => { logoState.pwa.file = null } },
  }
  const item = map[kind]
  if (!item?.file) {
    saveError.value = 'Seleccione un archivo.'
    return
  }
  saving.value = true
  saveError.value = ''
  saveMsg.value = ''
  try {
    const { data } = await item.upload(item.file)
    applyPayload(data.data ?? data)
    item.clear()
    if (kind === 'adminBg') {
      logoState.adminBg.preview = null
    }
    saveMsg.value = data.message || 'Archivo actualizado.'
  } catch (e) {
    saveError.value = e.response?.data?.message || 'No se pudo subir el archivo.'
  } finally {
    saving.value = false
  }
}

async function removeAsset(kind) {
  if (!canEdit.value) return
  const removeMap = {
    adminBg: brandingApi.removeSidebarCover,
    loginBrand: brandingApi.removeLoginBrandLogo,
    loginForm: brandingApi.removeLoginLogo,
    pwa: brandingApi.removePwaIcon,
  }
  if (!removeMap[kind]) return
  saving.value = true
  saveError.value = ''
  saveMsg.value = ''
  try {
    const { data } = await removeMap[kind]()
    applyPayload(data.data ?? data)
    saveMsg.value = data.message || 'Archivo eliminado.'
  } catch (e) {
    saveError.value = e.response?.data?.message || 'No se pudo eliminar.'
  } finally {
    saving.value = false
  }
}

function applyPayload(payload) {
  Object.assign(form, payload)
  loginTitle.value = payload.login_title || 'Iniciar sesión'
  loginSubtitle.value = payload.login_subtitle || 'Accede a tu panel administrativo'
  sidebarCoverUrl.value = resolveStorageUrl(payload.sidebar_cover_url)
  logoState.adminBg.current = resolveStorageUrl(payload.sidebar_cover_url)
  logoState.loginBrand.current = resolveStorageUrl(payload.login_brand_logo_url)
  logoState.loginForm.current = resolveStorageUrl(payload.login_logo_url)
  logoState.pwa.current = resolveStorageUrl(payload.pwa_icon_url)
  brandingStore.applyData(payload)
}

async function loadCurrent() {
  loading.value = true
  saveError.value = ''
  try {
    const { data } = await brandingApi.get()
    applyPayload(data.data ?? data)
  } catch {
    saveError.value = 'No se pudo cargar el perfil de empresa.'
  } finally {
    loading.value = false
  }
}

async function saveCompanyProfile() {
  if (!canEdit.value) return

  const payload = buildSavePayload()
  if (!payload) return

  saving.value = true
  saveMsg.value = ''
  saveError.value = ''
  try {
    const { data } = await brandingApi.updateCompanyProfile(payload)
    await refreshBrandingMerged()
    saveMsg.value = data.message || 'Cambios guardados.'
  } catch (e) {
    saveError.value = e.response?.data?.message
      || Object.values(e.response?.data?.errors || {})?.[0]?.[0]
      || 'No se pudo guardar.'
  } finally {
    saving.value = false
  }
}

function buildSavePayload() {
  saveError.value = ''

  if (activeTab.value === 'general') {
    const tradeName = form.trade_name.trim()
    if (!tradeName) {
      saveError.value = 'El nombre comercial es obligatorio.'
      return null
    }
    const ruc = form.ruc.trim()
    if (ruc && !/^\d{11}$/.test(ruc)) {
      saveError.value = 'El RUC debe tener exactamente 11 dígitos.'
      return null
    }
    return {
      trade_name: tradeName,
      legal_name: form.legal_name.trim() || null,
      ruc: ruc || null,
      address: form.address.trim() || null,
      portal_name: tradeName,
      pwa_app_name: tradeName,
    }
  }

  if (activeTab.value === 'contacto') {
    const email = form.email.trim()
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      saveError.value = 'Ingrese un email válido.'
      return null
    }
    return {
      phone: form.phone.trim() || null,
      email: email || null,
    }
  }

  if (activeTab.value === 'pwa') {
    const color = form.pwa_theme_color.trim()
    if (!/^#[0-9A-Fa-f]{6}$/.test(color)) {
      saveError.value = 'El color debe ser un código hexadecimal válido (#RRGGBB).'
      return null
    }
    return {
      pwa_app_name: form.pwa_app_name.trim() || form.trade_name.trim(),
      pwa_theme_color: color,
    }
  }

  if (activeTab.value === 'mensajeria') {
    return {
      messaging_include_corporate: Boolean(form.messaging_include_corporate),
      messaging_include_personal: Boolean(form.messaging_include_personal),
    }
  }

  return null
}

function onRucInput(event) {
  form.ruc = String(event.target.value ?? '').replace(/\D/g, '').slice(0, 11)
}

function onPhoneInput(event) {
  form.phone = String(event.target.value ?? '').replace(/\D/g, '').slice(0, 9)
}

async function refreshBrandingMerged() {
  const { data } = await brandingApi.get()
  const payload = data.data ?? data
  applyPayload(payload)
  return payload
}

async function saveLoginTexts() {
  if (!canEdit.value) return
  saving.value = true
  saveError.value = ''
  try {
    const { data } = await brandingApi.updateLoginBranding({
      login_title: loginTitle.value.trim(),
      login_subtitle: loginSubtitle.value.trim(),
    })
    applyPayload(data.data ?? data)
    saveMsg.value = data.message || 'Pantalla de login actualizada.'
  } catch (e) {
    saveError.value = e.response?.data?.message || 'No se pudo guardar el login.'
  } finally {
    saving.value = false
  }
}

function setTab(id) {
  activeTab.value = id
}

onMounted(loadCurrent)
watch(() => route.query.tab, () => {
  saveMsg.value = ''
  saveError.value = ''
})
</script>

<template>
  <div class="page-content company-profile-page" data-module="settings">
    <ModuleHeader
      eyebrow="Ajustes"
      title="Mi Empresa"
      :subtitle="`Configuración de ${form.trade_name || 'GO Systems'}`"
    />

    <div v-if="loading" class="card-compact text-sm text-gray-500 py-10 text-center">
      Cargando perfil de empresa...
    </div>

    <template v-else>
      <div class="company-profile-hero">
        <div>
          <p class="company-profile-hero__eyebrow">Configuración empresa</p>
          <h2 class="company-profile-hero__title">{{ form.trade_name || 'GO Systems' }}</h2>
          <p v-if="form.legal_name" class="company-profile-hero__meta">{{ form.legal_name }}</p>
          <p v-else-if="form.ruc" class="company-profile-hero__meta">RUC {{ form.ruc }}</p>
        </div>
      </div>

      <div class="company-profile-tabs" role="tablist">
        <button
          v-for="tab in TABS"
          :key="tab.id"
          type="button"
          class="company-profile-tab"
          :class="{ 'company-profile-tab--active': activeTab === tab.id }"
          @click="setTab(tab.id)"
        >
          <span class="company-profile-tab__step">{{ tab.step }}</span>
          <span class="company-profile-tab__label">{{ tab.label }}</span>
          <span class="company-profile-tab__sub">{{ tab.sub }}</span>
        </button>
      </div>

      <div class="section-card card-compact--stacked">
        <div v-if="!canEdit" class="card-compact__body">
          <p class="text-sm text-amber-700 bg-amber-50 border border-amber-100 rounded-xl px-3 py-2">
            Solo el administrador puede modificar el perfil de empresa.
          </p>
        </div>

        <!-- General -->
        <div v-show="activeTab === 'general'" class="card-compact__body space-y-4">
          <p class="company-fixed-badge">Perú · PEN (S/) · Zona horaria America/Lima</p>

          <div class="grid gap-4 md:grid-cols-2">
            <div class="form-field md:col-span-2">
              <label class="form-label">Nombre comercial <span class="text-red-500">*</span></label>
              <input
                v-model="form.trade_name"
                class="input"
                maxlength="120"
                placeholder="Ej. Go! Fibra"
                :disabled="!canEdit || saving"
              />
              <p class="text-xs text-gray-500 mt-1">Se muestra en sidebar, facturas y mensajes automáticos.</p>
            </div>
            <div class="form-field md:col-span-2">
              <label class="form-label">Razón social legal</label>
              <input
                v-model="form.legal_name"
                class="input"
                maxlength="160"
                placeholder="Razón social registrada en SUNAT"
                :disabled="!canEdit || saving"
              />
            </div>
            <div class="form-field">
              <label class="form-label">RUC</label>
              <input
                :value="form.ruc"
                class="input"
                maxlength="11"
                inputmode="numeric"
                placeholder="20614163853"
                :disabled="!canEdit || saving"
                @input="onRucInput"
              />
              <p class="text-xs text-gray-500 mt-1">11 dígitos. Opcional.</p>
            </div>
            <div class="form-field md:col-span-2">
              <label class="form-label">Dirección fiscal</label>
              <textarea
                v-model="form.address"
                class="input min-h-[88px] resize-y"
                maxlength="255"
                placeholder="Av. Principal 123, distrito, ciudad"
                :disabled="!canEdit || saving"
              />
            </div>
          </div>
        </div>

        <!-- Contacto -->
        <div v-show="activeTab === 'contacto'" class="card-compact__body space-y-4">
          <div class="form-field">
            <label class="form-label">Teléfono principal</label>
            <div class="flex gap-2">
              <span class="input w-20 flex items-center justify-center bg-gray-50 text-gray-600 text-sm">+51</span>
              <input
                :value="form.phone"
                class="input flex-1"
                inputmode="numeric"
                maxlength="9"
                placeholder="963958116"
                :disabled="!canEdit || saving"
                @input="onPhoneInput"
              />
            </div>
            <p class="text-xs text-gray-500 mt-1">Se usa en WhatsApp automático como {SOPORTE_WA}.</p>
          </div>
          <div class="form-field">
            <label class="form-label">Email corporativo</label>
            <input
              v-model="form.email"
              type="email"
              class="input"
              placeholder="contacto@empresa.com"
              :disabled="!canEdit || saving"
            />
          </div>
        </div>

        <!-- Logos -->
        <div v-show="activeTab === 'logos'" class="card-compact__body space-y-6">
          <p class="text-sm text-gray-600">
            Tres imágenes independientes: fondo del panel administrador y dos logos distintos en la pantalla de login.
          </p>

          <div class="logo-slot">
            <div class="logo-slot__head">
              <h3 class="company-section-title">1. Fondo administrador GO Systems</h3>
              <p class="text-xs text-gray-500">Imagen de fondo del bloque de usuario en el menú lateral.</p>
            </div>
            <div class="logo-slot__preview logo-slot__preview--sidebar" :style="displaySidebarPreview ? { backgroundImage: `url(${displaySidebarPreview})` } : undefined">
              <div class="logo-slot__preview-overlay" />
              <div class="logo-slot__preview-user">
                <span class="logo-slot__avatar">A</span>
                <div>
                  <p class="logo-slot__name">Administrador</p>
                  <p class="logo-slot__role">{{ form.trade_name || 'GO Systems' }}</p>
                </div>
              </div>
            </div>
            <input type="file" accept="image/jpeg,image/jpg,image/png,image/webp" class="input" :disabled="!canEdit || saving" @change="onSidebarChange" />
            <p class="text-xs text-gray-500">JPG, PNG o WebP · máx 2 MB · recomendado 800×300px</p>
            <div class="flex flex-wrap gap-2">
              <button type="button" class="btn-primary" :disabled="!canEdit || saving || !logoState.adminBg.file" @click="uploadAsset('adminBg')">Guardar fondo</button>
              <button v-if="logoState.adminBg.current" type="button" class="btn-secondary" :disabled="!canEdit || saving" @click="removeAsset('adminBg')">Quitar</button>
            </div>
          </div>

          <div class="logo-slot">
            <div class="logo-slot__head">
              <h3 class="company-section-title">2. Logo login — panel izquierdo</h3>
              <p class="text-xs text-gray-500">Ícono junto al nombre en el panel oscuro de la pantalla de acceso.</p>
            </div>
            <div class="logo-slot__preview logo-slot__preview--brand">
              <img v-if="displayLoginBrandLogo" :src="displayLoginBrandLogo" alt="Logo panel login" class="logo-slot__brand-img" />
              <span v-else class="logo-slot__brand-fallback">⚡</span>
              <div>
                <p class="logo-slot__brand-title">{{ form.trade_name || 'GO Systems' }}</p>
                <p class="logo-slot__brand-sub">Portal administrativo</p>
              </div>
            </div>
            <input type="file" accept="image/*" class="input" :disabled="!canEdit || saving" @change="onImageChange($event, 'loginBrand')" />
            <div class="flex flex-wrap gap-2">
              <button type="button" class="btn-primary" :disabled="!canEdit || saving || !logoState.loginBrand.file" @click="uploadAsset('loginBrand')">Guardar logo panel</button>
              <button v-if="logoState.loginBrand.current" type="button" class="btn-secondary" :disabled="!canEdit || saving" @click="removeAsset('loginBrand')">Quitar</button>
            </div>
          </div>

          <div class="logo-slot">
            <div class="logo-slot__head">
              <h3 class="company-section-title">3. Logo login — formulario</h3>
              <p class="text-xs text-gray-500">Ícono centrado sobre «Iniciar sesión» en el formulario de acceso.</p>
            </div>
            <div class="logo-slot__preview logo-slot__preview--form">
              <img v-if="displayLoginFormLogo" :src="displayLoginFormLogo" alt="Logo formulario login" class="logo-slot__form-img" />
              <div v-else class="logo-slot__form-fallback">GO</div>
              <p class="logo-slot__form-title">{{ loginTitle || 'Iniciar sesión' }}</p>
              <p class="logo-slot__form-sub">{{ loginSubtitle || 'Accede a tu panel administrativo' }}</p>
            </div>
            <input type="file" accept="image/*" class="input" :disabled="!canEdit || saving" @change="onImageChange($event, 'loginForm')" />
            <div class="flex flex-wrap gap-2">
              <button type="button" class="btn-primary" :disabled="!canEdit || saving || !logoState.loginForm.file" @click="uploadAsset('loginForm')">Guardar logo formulario</button>
              <button v-if="logoState.loginForm.current" type="button" class="btn-secondary" :disabled="!canEdit || saving" @click="removeAsset('loginForm')">Quitar</button>
            </div>
          </div>
        </div>

        <!-- PWA -->
        <div v-show="activeTab === 'pwa'" class="card-compact__body space-y-4">
          <AccessLoginLink />

          <div v-if="displayPwaIcon" class="pwa-install-preview">
            <div class="pwa-install-preview__icon">
              <img :src="displayPwaIcon" :alt="form.pwa_app_name" />
            </div>
            <div>
              <p class="pwa-install-preview__title">{{ form.pwa_app_name }}</p>
              <p class="pwa-install-preview__sub">Sistema ERP — ISP</p>
              <p class="pwa-install-preview__link">→ Instalar aplicación</p>
            </div>
          </div>

          <div class="pwa-preview">
            <div class="pwa-preview__icon">
              <img v-if="displayPwaIcon" :src="displayPwaIcon" alt="Ícono PWA" />
              <span v-else>{{ (form.pwa_app_name || 'GO').slice(0, 2) }}</span>
            </div>
            <div>
              <p class="font-semibold">{{ form.pwa_app_name }}</p>
              <p class="text-sm text-gray-500">Sistema ERP — ISP</p>
            </div>
          </div>
          <div class="grid gap-4 md:grid-cols-2">
            <div class="form-field">
              <label class="form-label">Nombre de la app</label>
              <input v-model="form.pwa_app_name" class="input" :disabled="!canEdit || saving" />
            </div>
            <div class="form-field">
              <label class="form-label">Color tema</label>
              <div class="flex gap-2 items-center">
                <input v-model="form.pwa_theme_color" type="color" class="h-10 w-14 rounded border border-gray-200" :disabled="!canEdit || saving" />
                <input v-model="form.pwa_theme_color" class="input flex-1" maxlength="7" :disabled="!canEdit || saving" />
              </div>
            </div>
          </div>
          <div class="logo-block__grid">
            <div>
              <input type="file" accept="image/png,image/jpeg,image/webp" class="input" :disabled="!canEdit || saving" @change="onImageChange($event, 'pwa')" />
              <p class="text-xs text-gray-500 mt-1">PNG cuadrado · 512×512px · máx 2 MB</p>
              <p v-if="logoState.pwa.file" class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2 py-1.5 mt-2">
                Archivo seleccionado. Pulse <strong>Subir ícono PWA</strong> para que aparezca al instalar la app en el celular.
              </p>
              <div class="flex gap-2 mt-2">
                <button type="button" class="btn-primary" :disabled="!canEdit || saving || !logoState.pwa.file" @click="uploadAsset('pwa')">Subir ícono PWA</button>
                <button v-if="logoState.pwa.current" type="button" class="btn-secondary" :disabled="!canEdit || saving" @click="removeAsset('pwa')">Quitar</button>
              </div>
            </div>
            <div v-if="displayPwaIcon" class="logo-block__preview logo-block__preview--square">
              <img :src="displayPwaIcon" alt="Ícono PWA" />
            </div>
          </div>
          <p class="text-xs text-blue-700 bg-blue-50 border border-blue-100 rounded-xl px-3 py-2">
            El manifiesto PWA se genera automáticamente. Al instalar la app en el celular, el acceso directo abrirá el login del sistema con tu nombre e ícono.
          </p>
          <PwaInstallSection variant="settings" />
        </div>

        <!-- Mensajería -->
        <div v-show="activeTab === 'mensajeria'" class="card-compact__body space-y-4">
          <p class="text-sm text-blue-700 bg-blue-50 border border-blue-100 rounded-xl px-3 py-2">
            Define qué datos incluir en mensajes automáticos según el tipo de cliente.
          </p>
          <label class="company-toggle">
            <input v-model="form.messaging_include_corporate" type="checkbox" :disabled="!canEdit || saving" />
            <span>Datos bancarios / Empresa (clientes corporativos)</span>
          </label>
          <label class="company-toggle">
            <input v-model="form.messaging_include_personal" type="checkbox" :disabled="!canEdit || saving" />
            <span>Datos de persona natural</span>
          </label>
        </div>

        <!-- Apariencia -->
        <div v-show="activeTab === 'apariencia'" class="card-compact__body space-y-4">
          <p class="text-sm text-gray-600">Textos de la pantalla de acceso. Los logos se configuran en la pestaña <strong>Logos</strong>.</p>
          <div class="grid gap-4 md:grid-cols-2">
            <div class="form-field">
              <label class="form-label">Título del login</label>
              <input v-model="loginTitle" class="input" maxlength="80" :disabled="!canEdit || saving" />
            </div>
            <div class="form-field">
              <label class="form-label">Subtítulo del login</label>
              <input v-model="loginSubtitle" class="input" maxlength="160" :disabled="!canEdit || saving" />
            </div>
          </div>
          <button type="button" class="btn-primary" :disabled="!canEdit || saving" @click="saveLoginTexts">
            {{ saving ? 'Guardando...' : 'Guardar textos de login' }}
          </button>
        </div>

        <div class="card-compact__footer company-profile-footer">
          <p v-if="saveError" class="alert-error flex-1">{{ saveError }}</p>
          <p v-if="saveMsg" class="text-sm text-green-700 flex-1">{{ saveMsg }}</p>
          <button
            v-if="activeTab !== 'apariencia' && activeTab !== 'logos'"
            type="button"
            class="btn-primary"
            :disabled="!canEdit || saving"
            @click="saveCompanyProfile"
          >
            {{ saving ? 'Guardando...' : 'Guardar cambios' }}
          </button>
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.company-profile-hero {
  margin-bottom: 1rem;
  padding: 1.25rem 1.5rem;
  border-radius: var(--go-radius);
  background: linear-gradient(135deg, #0f2744, #163a63);
  color: #fff;
}

.company-profile-hero__eyebrow {
  margin: 0;
  font-size: 0.6875rem;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #93c5fd;
}

.company-profile-hero__title {
  margin: 0.25rem 0 0;
  font-size: 1.5rem;
  font-weight: 700;
}

.company-profile-hero__meta {
  margin: 0.35rem 0 0;
  font-size: 0.8125rem;
  color: #bfdbfe;
}

.company-profile-tabs {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 0.5rem;
  margin-bottom: 1rem;
}

.company-profile-tab {
  text-align: left;
  padding: 0.75rem;
  border-radius: 0.75rem;
  border: 1px solid var(--go-border);
  background: #fff;
  transition: border-color 0.15s, box-shadow 0.15s;
}

.company-profile-tab--active {
  border-color: var(--go-primary);
  box-shadow: 0 0 0 1px var(--go-primary);
}

.company-profile-tab__step {
  display: block;
  font-size: 0.6875rem;
  font-weight: 700;
  color: var(--go-primary);
}

.company-profile-tab__label {
  display: block;
  font-size: 0.875rem;
  font-weight: 600;
  color: #111827;
}

.company-profile-tab__sub {
  display: block;
  font-size: 0.6875rem;
  color: #6b7280;
  margin-top: 0.15rem;
}

.company-section-title {
  margin: 0;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--go-primary-deep);
}

.company-fixed-badge {
  margin: 0;
  display: inline-flex;
  align-items: center;
  padding: 0.35rem 0.75rem;
  border-radius: 9999px;
  background: #f1f5f9;
  border: 1px solid #e2e8f0;
  font-size: 0.75rem;
  color: #64748b;
}

.company-toggle {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.875rem;
  color: #374151;
}

.logo-block__grid {
  display: grid;
  gap: 1rem;
  grid-template-columns: 1fr auto;
  align-items: start;
}

.logo-block__preview {
  width: 7rem;
  height: 4rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.75rem;
  background: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 0.35rem;
}

.logo-block__preview img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}

.logo-block__preview--square {
  width: 5rem;
  height: 5rem;
}

.logo-slot {
  padding: 1rem;
  border: 1px solid var(--go-border);
  border-radius: 0.75rem;
  background: #fafbfc;
}

.logo-slot__head {
  margin-bottom: 0.75rem;
}

.logo-slot__preview {
  margin-bottom: 0.75rem;
  border-radius: 0.625rem;
  overflow: hidden;
}

.logo-slot__preview--sidebar {
  position: relative;
  min-height: 6rem;
  background: #26313a;
  background-size: cover;
  background-position: center;
}

.logo-slot__preview-overlay {
  position: absolute;
  inset: 0;
  background: rgba(15, 23, 42, 0.5);
}

.logo-slot__preview-user {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.85rem;
}

.logo-slot__avatar {
  width: 2rem;
  height: 2rem;
  border-radius: 9999px;
  background: rgba(255, 255, 255, 0.15);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  font-size: 0.875rem;
}

.logo-slot__name {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #fff;
}

.logo-slot__role {
  margin: 0.15rem 0 0;
  font-size: 0.6875rem;
  color: #cbd5e1;
}

.logo-slot__preview--brand {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 1rem;
  background: #0f172a;
}

.logo-slot__brand-img {
  width: 3rem;
  height: 3rem;
  border-radius: 0.75rem;
  object-fit: contain;
  background: rgba(255, 255, 255, 0.95);
  padding: 0.25rem;
}

.logo-slot__brand-fallback {
  width: 3rem;
  height: 3rem;
  border-radius: 0.75rem;
  background: rgba(255, 255, 255, 0.08);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.25rem;
}

.logo-slot__brand-title {
  margin: 0;
  color: #fff;
  font-weight: 700;
}

.logo-slot__brand-sub {
  margin: 0.2rem 0 0;
  font-size: 0.6875rem;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: #22d3ee;
}

.logo-slot__preview--form {
  text-align: center;
  padding: 1.25rem 1rem;
  background: #f4f6f9;
  border: 1px solid #e5e7eb;
}

.logo-slot__form-img {
  width: 3.5rem;
  height: 3.5rem;
  border-radius: 1rem;
  object-fit: contain;
  background: #fff;
  border: 1px solid #e5e7eb;
  padding: 0.35rem;
  margin: 0 auto 0.75rem;
  display: block;
}

.logo-slot__form-fallback {
  width: 3.5rem;
  height: 3.5rem;
  border-radius: 1rem;
  margin: 0 auto 0.75rem;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #fff;
  border: 1px solid #e5e7eb;
  color: var(--go-primary);
  font-weight: 700;
}

.logo-slot__form-title {
  margin: 0;
  font-weight: 700;
  color: #111827;
}

.logo-slot__form-sub {
  margin: 0.25rem 0 0;
  font-size: 0.875rem;
  color: #6b7280;
}

.pwa-preview {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 1rem;
  border-radius: 0.75rem;
  background: #0f172a;
  color: #fff;
}

.pwa-preview__icon {
  width: 3.5rem;
  height: 3.5rem;
  border-radius: 0.85rem;
  background: var(--go-primary);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  font-weight: 700;
}

.pwa-preview__icon img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.company-profile-footer {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
  justify-content: flex-end;
  padding: 1rem 1.25rem;
  border-top: 1px solid var(--go-border);
}

.appearance-preview__frame {
  position: relative;
  min-height: 7.5rem;
  border-radius: 0.625rem;
  overflow: hidden;
  background: #26313a;
  background-size: cover;
  background-position: center;
}

.appearance-preview__overlay {
  position: absolute;
  inset: 0;
  background: rgba(15, 23, 42, 0.55);
}

.appearance-preview__user {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.85rem;
}

.appearance-preview__avatar {
  width: 2.25rem;
  height: 2.25rem;
  border-radius: 9999px;
  background: rgba(255, 0, 128, 0.15);
  color: #f9a8d4;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
}

.appearance-preview__name {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #e5e7eb;
}

.appearance-preview__role {
  margin: 0.15rem 0 0;
  font-size: 0.6875rem;
  color: #94a3b8;
}
</style>
