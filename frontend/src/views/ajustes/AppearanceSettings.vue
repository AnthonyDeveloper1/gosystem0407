<script setup>
import { computed, onMounted, ref } from 'vue'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import brandingApi from '@/services/branding'
import { useAuthStore } from '@/store/auth'
import { useBrandingStore } from '@/store/branding'

const auth = useAuthStore()
const brandingStore = useBrandingStore()

const loading = ref(true)
const saving = ref(false)
const removing = ref(false)
const saveMsg = ref('')
const saveError = ref('')
const selectedFile = ref(null)
const previewUrl = ref(null)
const currentCoverUrl = ref(null)

const loginTitle = ref('Iniciar sesión')
const loginSubtitle = ref('Accede a tu panel administrativo')
const loginLogoUrl = ref(null)
const loginLogoPreviewUrl = ref(null)
const selectedLoginLogo = ref(null)
const savingLogin = ref(false)
const removingLoginLogo = ref(false)
const loginSaveMsg = ref('')
const loginSaveError = ref('')

const canEdit = computed(() => auth.isAdmin)

const displayPreviewUrl = computed(() => previewUrl.value || currentCoverUrl.value)

const selectedFileLabel = computed(() => {
  if (!selectedFile.value) return 'Ningún archivo seleccionado'
  const sizeMb = (selectedFile.value.size / (1024 * 1024)).toFixed(2)
  return `${selectedFile.value.name} (${sizeMb} MB)`
})

const selectedLoginLogoLabel = computed(() => {
  if (!selectedLoginLogo.value) return 'Ningún archivo seleccionado'
  const sizeMb = (selectedLoginLogo.value.size / (1024 * 1024)).toFixed(2)
  return `${selectedLoginLogo.value.name} (${sizeMb} MB)`
})

const displayLoginLogoUrl = computed(() => loginLogoPreviewUrl.value || loginLogoUrl.value)

function revokePreview() {
  if (previewUrl.value?.startsWith('blob:')) {
    URL.revokeObjectURL(previewUrl.value)
  }
}

function onFileChange(event) {
  saveMsg.value = ''
  saveError.value = ''
  revokePreview()

  const file = event.target.files?.[0]
  selectedFile.value = file ?? null

  if (!file) {
    previewUrl.value = null
    return
  }

  const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp']
  if (!allowed.includes(file.type)) {
    saveError.value = 'Formato no válido. Use JPG, PNG o WebP.'
    selectedFile.value = null
    event.target.value = ''
    return
  }

  if (file.size > 2 * 1024 * 1024) {
    saveError.value = 'La imagen no puede superar 2 MB.'
    selectedFile.value = null
    event.target.value = ''
    return
  }

  previewUrl.value = URL.createObjectURL(file)
}

function revokeLoginLogoPreview() {
  if (loginLogoPreviewUrl.value?.startsWith('blob:')) {
    URL.revokeObjectURL(loginLogoPreviewUrl.value)
  }
}

function onLoginLogoChange(event) {
  loginSaveMsg.value = ''
  loginSaveError.value = ''
  revokeLoginLogoPreview()

  const file = event.target.files?.[0]
  selectedLoginLogo.value = file ?? null

  if (!file) {
    loginLogoPreviewUrl.value = null
    return
  }

  const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/svg+xml']
  if (!allowed.includes(file.type)) {
    loginSaveError.value = 'Formato no válido. Use JPG, PNG, WebP o SVG.'
    selectedLoginLogo.value = null
    event.target.value = ''
    return
  }

  if (file.size > 2 * 1024 * 1024) {
    loginSaveError.value = 'El logo no puede superar 2 MB.'
    selectedLoginLogo.value = null
    event.target.value = ''
    return
  }

  loginLogoPreviewUrl.value = URL.createObjectURL(file)
}

async function loadCurrent() {
  loading.value = true
  saveError.value = ''
  loginSaveError.value = ''
  try {
    const { data } = await brandingApi.get()
    const payload = data.data ?? data
    currentCoverUrl.value = payload.sidebar_cover_url ?? null
    loginTitle.value = payload.login_title || 'Iniciar sesión'
    loginSubtitle.value = payload.login_subtitle || 'Accede a tu panel administrativo'
    loginLogoUrl.value = payload.login_logo_url ?? null
    brandingStore.applyData(payload)
  } catch {
    saveError.value = 'No se pudo cargar la configuración visual.'
  } finally {
    loading.value = false
  }
}

async function saveChanges() {
  if (!canEdit.value) return
  if (!selectedFile.value) {
    saveError.value = 'Seleccione una imagen para guardar.'
    return
  }

  saving.value = true
  saveMsg.value = ''
  saveError.value = ''

  try {
    const { data } = await brandingApi.uploadSidebarCover(selectedFile.value)
    const payload = data.data ?? data
    currentCoverUrl.value = payload.sidebar_cover_url ?? null
    brandingStore.setSidebarCoverUrl(currentCoverUrl.value)
    revokePreview()
    previewUrl.value = null
    selectedFile.value = null
    saveMsg.value = data.message || 'Cambios guardados correctamente.'
  } catch (e) {
    saveError.value = e.response?.data?.message
      || e.response?.data?.errors?.cover?.[0]
      || 'No se pudo guardar la mini portada.'
  } finally {
    saving.value = false
  }
}

async function removeCover() {
  if (!canEdit.value || !currentCoverUrl.value) return

  removing.value = true
  saveMsg.value = ''
  saveError.value = ''

  try {
    const { data } = await brandingApi.removeSidebarCover()
    currentCoverUrl.value = null
    brandingStore.setSidebarCoverUrl(null)
    revokePreview()
    previewUrl.value = null
    selectedFile.value = null
    saveMsg.value = data.message || 'Mini portada eliminada.'
  } catch (e) {
    saveError.value = e.response?.data?.message || 'No se pudo eliminar la mini portada.'
  } finally {
    removing.value = false
  }
}

async function saveLoginBranding() {
  if (!canEdit.value) return

  savingLogin.value = true
  loginSaveMsg.value = ''
  loginSaveError.value = ''

  try {
    const { data } = await brandingApi.updateLoginBranding({
      login_title: loginTitle.value.trim(),
      login_subtitle: loginSubtitle.value.trim(),
    })
    const payload = data.data ?? data
    brandingStore.setLoginBranding({
      title: payload.login_title,
      subtitle: payload.login_subtitle,
    })

    if (selectedLoginLogo.value) {
      const logoResponse = await brandingApi.uploadLoginLogo(selectedLoginLogo.value)
      const logoPayload = logoResponse.data.data ?? logoResponse.data
      loginLogoUrl.value = logoPayload.login_logo_url ?? null
      brandingStore.setLoginBranding({ logoUrl: loginLogoUrl.value })
      revokeLoginLogoPreview()
      loginLogoPreviewUrl.value = null
      selectedLoginLogo.value = null
    }

    loginSaveMsg.value = data.message || 'Pantalla de inicio de sesión actualizada.'
  } catch (e) {
    loginSaveError.value = e.response?.data?.message
      || e.response?.data?.errors?.login_title?.[0]
      || e.response?.data?.errors?.login_subtitle?.[0]
      || e.response?.data?.errors?.logo?.[0]
      || 'No se pudo guardar la pantalla de inicio de sesión.'
  } finally {
    savingLogin.value = false
  }
}

async function removeLoginLogo() {
  if (!canEdit.value || !loginLogoUrl.value) return

  removingLoginLogo.value = true
  loginSaveMsg.value = ''
  loginSaveError.value = ''

  try {
    const { data } = await brandingApi.removeLoginLogo()
    loginLogoUrl.value = null
    brandingStore.setLoginBranding({ logoUrl: null })
    revokeLoginLogoPreview()
    loginLogoPreviewUrl.value = null
    selectedLoginLogo.value = null
    loginSaveMsg.value = data.message || 'Logo eliminado.'
  } catch (e) {
    loginSaveError.value = e.response?.data?.message || 'No se pudo eliminar el logo.'
  } finally {
    removingLoginLogo.value = false
  }
}

onMounted(loadCurrent)
</script>

<template>
  <div class="page-content" data-module="app">
    <ModuleHeader
      eyebrow="Ajustes"
      title="Personalización"
      subtitle="Configure la apariencia visual global del sistema."
    />

    <div v-if="loading" class="card-compact text-sm text-gray-500 py-8 text-center">
      Cargando configuración...
    </div>

    <div v-else class="section-card card-compact--stacked max-w-3xl">
      <div class="card-header-go">
        <h2 class="card-header-go__title">Mini portada del sidebar</h2>
        <p class="card-header-go__subtitle text-sm text-gray-500 mt-0.5">
          Imagen de fondo del bloque de usuario en el menú lateral. Visible para todos los usuarios.
        </p>
      </div>

      <div class="card-compact__body space-y-4">
        <p v-if="!canEdit" class="text-sm text-amber-700 bg-amber-50 border border-amber-100 rounded-xl px-3 py-2">
          Solo el administrador puede modificar esta configuración.
        </p>

        <div class="appearance-preview">
          <div
            class="appearance-preview__frame"
            :class="{ 'appearance-preview__frame--has-image': !!displayPreviewUrl }"
            :style="displayPreviewUrl ? { backgroundImage: `url(${displayPreviewUrl})` } : undefined"
          >
            <div v-if="displayPreviewUrl" class="appearance-preview__overlay" />
            <div class="appearance-preview__user">
              <div class="appearance-preview__avatar">G</div>
              <div>
                <p class="appearance-preview__name">Usuario ejemplo</p>
                <p class="appearance-preview__role">Administrador</p>
              </div>
            </div>
          </div>
          <p class="text-xs text-gray-500 mt-2">
            Vista previa del bloque superior del sidebar (altura aprox. 120px).
          </p>
        </div>

        <div class="form-field">
          <label class="form-label">Imagen de portada</label>
          <input
            type="file"
            accept="image/jpeg,image/jpg,image/png,image/webp"
            class="input"
            :disabled="!canEdit || saving || removing"
            @change="onFileChange"
          />
          <p class="text-xs text-gray-500 mt-1">{{ selectedFileLabel }}</p>
          <p class="text-xs text-gray-500">JPG, PNG o WebP. Máximo 2 MB.</p>
        </div>

        <p v-if="saveError" class="alert-error">{{ saveError }}</p>
        <p v-if="saveMsg" class="text-sm text-green-700 bg-green-50 border border-green-100 rounded-xl px-3 py-2">
          {{ saveMsg }}
        </p>

        <div class="flex flex-wrap gap-2">
          <button
            type="button"
            class="btn-primary"
            :disabled="!canEdit || saving || removing || !selectedFile"
            @click="saveChanges"
          >
            {{ saving ? 'Guardando...' : 'Guardar cambios' }}
          </button>
          <button
            v-if="currentCoverUrl"
            type="button"
            class="btn-secondary"
            :disabled="!canEdit || saving || removing"
            @click="removeCover"
          >
            {{ removing ? 'Eliminando...' : 'Quitar portada' }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="!loading" class="section-card card-compact--stacked max-w-3xl mt-6">
      <div class="card-header-go">
        <h2 class="card-header-go__title">Pantalla de inicio de sesión</h2>
        <p class="card-header-go__subtitle text-sm text-gray-500 mt-0.5">
          Logo, título y subtítulo centrados en la página de login. Visible para todos los usuarios.
        </p>
      </div>

      <div class="card-compact__body space-y-4">
        <div class="login-preview">
          <div class="login-preview__logo-wrap">
            <img
              v-if="displayLoginLogoUrl"
              :src="displayLoginLogoUrl"
              alt="Logo de login"
              class="login-preview__logo-img"
            />
            <div v-else class="login-preview__logo-fallback">GO</div>
          </div>
          <h3 class="login-preview__title">{{ loginTitle || 'Iniciar sesión' }}</h3>
          <p class="login-preview__subtitle">{{ loginSubtitle || 'Accede a tu panel administrativo' }}</p>
        </div>

        <div class="form-field">
          <label class="form-label">Título</label>
          <input v-model="loginTitle" type="text" maxlength="80" class="input" :disabled="!canEdit || savingLogin" />
        </div>

        <div class="form-field">
          <label class="form-label">Subtítulo</label>
          <input v-model="loginSubtitle" type="text" maxlength="160" class="input" :disabled="!canEdit || savingLogin" />
        </div>

        <div class="form-field">
          <label class="form-label">Logo (opcional)</label>
          <input
            type="file"
            accept="image/jpeg,image/jpg,image/png,image/webp,image/svg+xml"
            class="input"
            :disabled="!canEdit || savingLogin || removingLoginLogo"
            @change="onLoginLogoChange"
          />
          <p class="text-xs text-gray-500 mt-1">{{ selectedLoginLogoLabel }}</p>
          <p class="text-xs text-gray-500">JPG, PNG, WebP o SVG. Máximo 2 MB.</p>
        </div>

        <p v-if="loginSaveError" class="alert-error">{{ loginSaveError }}</p>
        <p v-if="loginSaveMsg" class="text-sm text-green-700 bg-green-50 border border-green-100 rounded-xl px-3 py-2">
          {{ loginSaveMsg }}
        </p>

        <div class="flex flex-wrap gap-2">
          <button
            type="button"
            class="btn-primary"
            :disabled="!canEdit || savingLogin || removingLoginLogo || !loginTitle.trim() || !loginSubtitle.trim()"
            @click="saveLoginBranding"
          >
            {{ savingLogin ? 'Guardando...' : 'Guardar pantalla de login' }}
          </button>
          <button
            v-if="loginLogoUrl"
            type="button"
            class="btn-secondary"
            :disabled="!canEdit || savingLogin || removingLoginLogo"
            @click="removeLoginLogo"
          >
            {{ removingLoginLogo ? 'Eliminando...' : 'Quitar logo' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.appearance-preview__frame {
  position: relative;
  min-height: 7.5rem;
  border-radius: 0.625rem;
  overflow: hidden;
  background: rgba(255, 255, 255, 0.04);
  border: 1px solid rgba(255, 255, 255, 0.08);
  background-color: #26313a;
  background-size: cover;
  background-position: center;
  background-repeat: no-repeat;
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
  display: flex;
  align-items: center;
  justify-content: center;
  width: 2.25rem;
  height: 2.25rem;
  border-radius: 9999px;
  background: rgba(255, 0, 128, 0.15);
  box-shadow: 0 0 0 1px rgba(255, 0, 128, 0.22);
  color: #f9a8d4;
  font-size: 0.875rem;
  font-weight: 700;
  flex-shrink: 0;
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

.login-preview {
  text-align: center;
  padding: 1.5rem 1rem;
  border-radius: 0.75rem;
  border: 1px solid #e5e7eb;
  background: #f8fafc;
}

.login-preview__logo-wrap {
  display: flex;
  justify-content: center;
  margin-bottom: 0.75rem;
}

.login-preview__logo-img {
  width: 3.5rem;
  height: 3.5rem;
  border-radius: 1rem;
  object-fit: contain;
  border: 1px solid #e5e7eb;
  background: #fff;
  padding: 0.35rem;
}

.login-preview__logo-fallback {
  width: 3.5rem;
  height: 3.5rem;
  border-radius: 1rem;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #fff;
  border: 1px solid #e5e7eb;
  color: var(--go-primary);
  font-weight: 700;
}

.login-preview__title {
  margin: 0;
  font-size: 1.25rem;
  font-weight: 700;
  color: #111827;
}

.login-preview__subtitle {
  margin: 0.35rem 0 0;
  font-size: 0.875rem;
  color: #6b7280;
}
</style>
