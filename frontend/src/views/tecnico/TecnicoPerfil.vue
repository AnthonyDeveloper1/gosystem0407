<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import InstallationCodeBadge from '@/components/instalaciones/InstallationCodeBadge.vue'
import tecnicoApi from '@/services/tecnico'
import profileApi from '@/services/profile'
import { useAuthStore } from '@/store/auth'
import { formatDateLima } from '@/utils/dateFormat'
import { useGoToast } from '@/composables/useGoToast'

const goToast = useGoToast()
const auth = useAuthStore()

const loading = ref(true)
const error = ref('')
const activeTab = ref('datos')
const profileStats = ref(null)

const profileForm = ref({
  name: '',
  email: '',
  dni: '',
  phone: '',
})
const avatarUploading = ref(false)
const avatarMsg = ref('')
const instalacionesHistorial = ref([])
const ticketStats = ref(null)
const profileSaving = ref(false)
const profileErr = ref('')
const profileFieldErrors = ref({})

const passwordForm = ref({
  current_password: '',
  password: '',
  password_confirmation: '',
})
const passwordSaving = ref(false)
const passwordErr = ref('')
const passwordFieldErrors = ref({})
const showCurrentPassword = ref(false)
const showNewPassword = ref(false)

const tabs = [
  { key: 'datos', label: 'Datos personales', icon: 'user' },
  { key: 'seguridad', label: 'Seguridad', icon: 'lock' },
  { key: 'actividad', label: 'Mi actividad', icon: 'chart' },
]

const initials = computed(() => auth.user?.name?.charAt(0)?.toUpperCase() ?? 'T')
const avatarUrl = computed(() => auth.user?.avatar_url ?? profileStats.value?.user?.avatar_url ?? null)
const memberSince = computed(() => {
  const raw = profileStats.value?.user?.created_at ?? auth.user?.created_at
  return raw ? formatDateLima(raw) : '—'
})

function syncProfileForm(user) {
  profileForm.value = {
    name: user?.name ?? '',
    email: user?.email ?? '',
    dni: user?.dni ?? '',
    phone: user?.phone ?? '',
  }
}

function extractFieldErrors(err, fallbackField = null) {
  const data = err.response?.data
  if (data?.errors) return data.errors
  if (fallbackField && data?.message) {
    return { [fallbackField]: [data.message] }
  }
  return {}
}

async function loadProfile() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await tecnicoApi.perfil()
    profileStats.value = data.data ?? null
    instalacionesHistorial.value = data.data?.instalaciones_historial ?? []
    ticketStats.value = data.data?.stats?.tickets ?? null
    syncProfileForm(data.data?.user ?? auth.user)
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudo cargar tu perfil.'
    syncProfileForm(auth.user)
  } finally {
    loading.value = false
  }
}

async function saveProfile() {
  profileSaving.value = true
  profileErr.value = ''
  profileFieldErrors.value = {}
  try {
    const payload = {
      name: profileForm.value.name.trim(),
      dni: profileForm.value.dni.trim(),
      email: profileForm.value.email.trim() || null,
      phone: profileForm.value.phone.trim() || null,
    }
    const { data } = await profileApi.updateProfile(payload)
    auth.setUser(data.user)
    profileStats.value = {
      ...profileStats.value,
      user: { ...(profileStats.value?.user ?? {}), ...data.user },
    }
    goToast.success(data.message ?? 'Perfil actualizado correctamente.')
  } catch (e) {
    profileFieldErrors.value = extractFieldErrors(e)
    goToast.apiError(e, 'No se pudo guardar el perfil.')
  } finally {
    profileSaving.value = false
  }
}

async function savePassword() {
  passwordSaving.value = true
  passwordErr.value = ''
  passwordFieldErrors.value = {}
  try {
    const { data } = await profileApi.updatePassword({
      current_password: passwordForm.value.current_password,
      password: passwordForm.value.password,
      password_confirmation: passwordForm.value.password_confirmation,
    })
    goToast.success(data.message ?? 'Contraseña actualizada correctamente.')
    passwordForm.value = {
      current_password: '',
      password: '',
      password_confirmation: '',
    }
  } catch (e) {
    passwordFieldErrors.value = extractFieldErrors(e, 'current_password')
    goToast.apiError(e, 'No se pudo cambiar la contraseña.')
  } finally {
    passwordSaving.value = false
  }
}

async function onAvatarSelected(event) {
  const file = event.target.files?.[0]
  if (!file) return
  avatarUploading.value = true
  avatarMsg.value = ''
  try {
    const { data } = await profileApi.uploadAvatar(file)
    auth.setUser(data.user)
    avatarMsg.value = data.message ?? 'Foto actualizada.'
  } catch (e) {
    avatarMsg.value = e.response?.data?.message ?? 'No se pudo subir la foto.'
  } finally {
    avatarUploading.value = false
    event.target.value = ''
  }
}

async function removeAvatar() {
  avatarUploading.value = true
  avatarMsg.value = ''
  try {
    const { data } = await profileApi.deleteAvatar()
    auth.setUser(data.user)
    avatarMsg.value = data.message ?? 'Foto eliminada.'
  } catch (e) {
    avatarMsg.value = e.response?.data?.message ?? 'No se pudo eliminar la foto.'
  } finally {
    avatarUploading.value = false
  }
}

onMounted(loadProfile)
</script>

<template>
  <div class="page-content tecnico-module" data-module="app">
    <ModuleHeader
      eyebrow="Portal técnico"
      title="Mi perfil"
      subtitle="Administra tu cuenta, credenciales y revisa tu actividad"
    >
      <template #actions>
        <RouterLink to="/tecnico/inicio" class="btn-secondary !text-xs">
          Volver al dashboard
        </RouterLink>
      </template>
    </ModuleHeader>

    <div v-if="loading" class="tecnico-loading">Cargando perfil...</div>

    <p v-else-if="error" class="alert-error">{{ error }}</p>

    <div v-else class="tecnico-perfil">
      <aside class="tecnico-perfil__card tecnico-perfil__sidebar">
        <div class="tecnico-perfil__avatar-wrap">
          <img v-if="avatarUrl" :src="avatarUrl" alt="Foto de perfil" class="tecnico-perfil__avatar-img" />
          <div v-else class="tecnico-perfil__avatar">{{ initials }}</div>
          <label class="tecnico-perfil__avatar-btn">
            {{ avatarUploading ? '...' : 'Cambiar foto' }}
            <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" :disabled="avatarUploading" @change="onAvatarSelected" />
          </label>
          <button v-if="avatarUrl" type="button" class="tecnico-perfil__avatar-remove" :disabled="avatarUploading" @click="removeAvatar">
            Quitar foto
          </button>
          <p v-if="avatarMsg" class="text-[11px] text-gray-500 mt-2">{{ avatarMsg }}</p>
        </div>
        <h2 class="tecnico-perfil__name">{{ auth.user?.name }}</h2>
        <p class="tecnico-perfil__role">Técnico de campo</p>

        <div class="tecnico-perfil__meta">
          <div class="tecnico-perfil__meta-row">
            <span class="tecnico-perfil__meta-label">DNI</span>
            <span class="tecnico-perfil__meta-value font-mono">{{ auth.user?.dni ?? '—' }}</span>
          </div>
          <div class="tecnico-perfil__meta-row">
            <span class="tecnico-perfil__meta-label">Teléfono</span>
            <span class="tecnico-perfil__meta-value">{{ auth.user?.phone || 'Sin teléfono' }}</span>
          </div>
          <div class="tecnico-perfil__meta-row">
            <span class="tecnico-perfil__meta-label">Correo</span>
            <span class="tecnico-perfil__meta-value">{{ auth.user?.email || 'Sin correo' }}</span>
          </div>
          <div class="tecnico-perfil__meta-row">
            <span class="tecnico-perfil__meta-label">Estado</span>
            <span class="tecnico-perfil__badge tecnico-perfil__badge--active">Activo</span>
          </div>
          <div class="tecnico-perfil__meta-row">
            <span class="tecnico-perfil__meta-label">Miembro desde</span>
            <span class="tecnico-perfil__meta-value">{{ memberSince }}</span>
          </div>
        </div>

        <div v-if="profileStats?.stats" class="tecnico-perfil__mini-stats">
          <div class="tecnico-perfil__mini-stat">
            <span class="tecnico-perfil__mini-value">{{ profileStats.stats.total_asignadas ?? 0 }}</span>
            <span class="tecnico-perfil__mini-label">Total asignadas</span>
          </div>
          <div class="tecnico-perfil__mini-stat">
            <span class="tecnico-perfil__mini-value text-green-600">{{ profileStats.stats.instaladas_mes ?? 0 }}</span>
            <span class="tecnico-perfil__mini-label">Instaladas este mes</span>
          </div>
          <div class="tecnico-perfil__mini-stat">
            <span class="tecnico-perfil__mini-value text-primary">{{ profileStats.stats.activas ?? 0 }}</span>
            <span class="tecnico-perfil__mini-label">Activas ahora</span>
          </div>
        </div>
      </aside>

      <section class="tecnico-perfil__main">
        <nav class="tecnico-perfil__tabs" aria-label="Secciones del perfil">
          <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            class="tecnico-perfil__tab"
            :class="{ 'tecnico-perfil__tab--active': activeTab === tab.key }"
            @click="activeTab = tab.key"
          >
            {{ tab.label }}
          </button>
        </nav>

        <!-- Datos personales -->
        <div v-if="activeTab === 'datos'" class="tecnico-perfil__panel card-compact">
          <h3 class="tecnico-perfil__panel-title">Información personal</h3>
          <p class="tecnico-perfil__panel-desc">
            Actualiza tu nombre y correo. El DNI es tu usuario de acceso al portal.
          </p>
          <p v-if="profileErr" class="alert-error mb-4">{{ profileErr }}</p>

          <form class="tecnico-perfil__form" @submit.prevent="saveProfile">
            <div class="tecnico-perfil__field">
              <label class="field__label">Nombre completo *</label>
              <input v-model="profileForm.name" type="text" class="input" required maxlength="100" />
              <p v-if="profileFieldErrors.name" class="field-error">{{ profileFieldErrors.name[0] }}</p>
            </div>

            <div class="tecnico-perfil__field">
              <label class="field__label">DNI (usuario de acceso) *</label>
              <input
                v-model="profileForm.dni"
                type="text"
                class="input font-mono"
                required
                maxlength="8"
                pattern="\d{8}"
                inputmode="numeric"
              />
              <p class="field-hint">8 dígitos. Lo usas para iniciar sesión.</p>
              <p v-if="profileFieldErrors.dni" class="field-error">{{ profileFieldErrors.dni[0] }}</p>
            </div>

            <div class="tecnico-perfil__field">
              <label class="field__label">Teléfono / WhatsApp</label>
              <input v-model="profileForm.phone" type="tel" class="input" maxlength="20" placeholder="519XXXXXXXX" />
              <p v-if="profileFieldErrors.phone" class="field-error">{{ profileFieldErrors.phone[0] }}</p>
            </div>

            <div class="tecnico-perfil__field">
              <label class="field__label">Correo electrónico</label>
              <input v-model="profileForm.email" type="email" class="input" maxlength="255" placeholder="opcional@ejemplo.com" />
              <p v-if="profileFieldErrors.email" class="field-error">{{ profileFieldErrors.email[0] }}</p>
            </div>

            <div class="tecnico-perfil__actions">
              <button type="submit" class="btn-primary" :disabled="profileSaving">
                {{ profileSaving ? 'Guardando...' : 'Guardar cambios' }}
              </button>
            </div>
          </form>
        </div>

        <!-- Seguridad -->
        <div v-else-if="activeTab === 'seguridad'" class="tecnico-perfil__panel card-compact">
          <h3 class="tecnico-perfil__panel-title">Cambiar contraseña</h3>
          <p class="tecnico-perfil__panel-desc">
            Usa una contraseña segura de al menos 8 caracteres. No la compartas con nadie.
          </p>
          <p v-if="passwordErr" class="alert-error mb-4">{{ passwordErr }}</p>

          <form class="tecnico-perfil__form" @submit.prevent="savePassword">
            <div class="tecnico-perfil__field">
              <label class="field__label">Contraseña actual *</label>
              <div class="tecnico-perfil__password-wrap">
                <input
                  v-model="passwordForm.current_password"
                  :type="showCurrentPassword ? 'text' : 'password'"
                  class="input"
                  required
                  autocomplete="current-password"
                />
                <button
                  type="button"
                  class="tecnico-perfil__toggle-pw"
                  @click="showCurrentPassword = !showCurrentPassword"
                >
                  {{ showCurrentPassword ? 'Ocultar' : 'Ver' }}
                </button>
              </div>
              <p v-if="passwordFieldErrors.current_password" class="field-error">
                {{ passwordFieldErrors.current_password[0] }}
              </p>
            </div>

            <div class="tecnico-perfil__field">
              <label class="field__label">Nueva contraseña *</label>
              <div class="tecnico-perfil__password-wrap">
                <input
                  v-model="passwordForm.password"
                  :type="showNewPassword ? 'text' : 'password'"
                  class="input"
                  required
                  minlength="8"
                  autocomplete="new-password"
                />
                <button
                  type="button"
                  class="tecnico-perfil__toggle-pw"
                  @click="showNewPassword = !showNewPassword"
                >
                  {{ showNewPassword ? 'Ocultar' : 'Ver' }}
                </button>
              </div>
              <p v-if="passwordFieldErrors.password" class="field-error">{{ passwordFieldErrors.password[0] }}</p>
            </div>

            <div class="tecnico-perfil__field">
              <label class="field__label">Confirmar nueva contraseña *</label>
              <input
                v-model="passwordForm.password_confirmation"
                type="password"
                class="input"
                required
                minlength="8"
                autocomplete="new-password"
              />
            </div>

            <div class="tecnico-perfil__actions">
              <button type="submit" class="btn-primary" :disabled="passwordSaving">
                {{ passwordSaving ? 'Actualizando...' : 'Actualizar contraseña' }}
              </button>
            </div>
          </form>

          <div class="tecnico-perfil__tips">
            <p class="tecnico-perfil__tips-title">Recomendaciones de seguridad</p>
            <ul>
              <li>Combina letras, números y símbolos.</li>
              <li>No reutilices la contraseña de otros servicios.</li>
              <li>Cierra sesión al terminar en dispositivos compartidos.</li>
            </ul>
          </div>
        </div>

        <!-- Actividad -->
        <div v-else class="tecnico-perfil__panel card-compact">
          <h3 class="tecnico-perfil__panel-title">Resumen de actividad</h3>
          <p class="tecnico-perfil__panel-desc">Estadísticas de tu trabajo como técnico en GO Fibra.</p>

          <div v-if="ticketStats" class="tecnico-perfil__activity-grid mb-4">
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value text-primary">{{ ticketStats.activos ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">Tickets activos</span>
            </div>
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value text-orange-600">{{ ticketStats.disponibles ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">Tickets disponibles</span>
            </div>
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value text-green-600">{{ ticketStats.resueltos_mes ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">Resueltos mes</span>
            </div>
          </div>

          <div class="tecnico-perfil__activity-grid">
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value">{{ profileStats?.stats?.resumen_dia?.asignadas_hoy ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">Asignadas hoy</span>
            </div>
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value text-amber-600">{{ profileStats?.stats?.resumen_dia?.pendientes ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">Pendientes</span>
            </div>
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value text-blue-600">{{ profileStats?.stats?.resumen_dia?.en_camino ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">En camino</span>
            </div>
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value text-indigo-600">{{ profileStats?.stats?.resumen_dia?.en_proceso ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">En proceso</span>
            </div>
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value text-orange-600">{{ profileStats?.stats?.resumen_dia?.observadas ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">Observadas</span>
            </div>
            <div class="tecnico-perfil__activity-card">
              <span class="tecnico-perfil__activity-value text-green-600">{{ profileStats?.stats?.resumen_dia?.finalizadas_dia ?? 0 }}</span>
              <span class="tecnico-perfil__activity-label">Finalizadas hoy</span>
            </div>
          </div>

          <div class="tecnico-perfil__quick-links">
            <RouterLink to="/tecnico/tickets" class="tecnico-perfil__quick-link">Tickets →</RouterLink>
            <RouterLink to="/tecnico/solicitar-altas" class="tecnico-perfil__quick-link">
              Solicitar altas →
            </RouterLink>
            <RouterLink to="/tecnico/instalaciones" class="tecnico-perfil__quick-link">
              Mis instalaciones →
            </RouterLink>
          </div>

          <div v-if="instalacionesHistorial.length" class="mt-6 pt-4 border-t border-gray-100">
            <h3 class="text-sm font-bold text-gray-900 mb-3">Instalaciones completadas recientes</h3>
            <ul class="space-y-2">
              <li v-for="item in instalacionesHistorial" :key="item.id" class="text-sm rounded-xl bg-gray-50 px-3 py-2">
                <p class="font-medium text-gray-900">{{ item.cliente }}</p>
                <p class="text-[11px] text-gray-500 flex flex-wrap items-center gap-1">
                  <InstallationCodeBadge :codigo="item.codigo ?? `#${item.client_id}`" :ot-code="item.ot_code" />
                  <span>· {{ item.plan ?? '—' }}</span>
                </p>
              </li>
            </ul>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.tecnico-loading {
  @apply text-center py-12 text-sm text-gray-400;
}

.tecnico-perfil {
  @apply grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-4 items-start;
}

.tecnico-perfil__sidebar {
  @apply p-5 text-center;
}

.tecnico-perfil__avatar-wrap {
  @apply text-center;
}

.tecnico-perfil__avatar-img {
  @apply w-20 h-20 mx-auto rounded-full object-cover;
  box-shadow: 0 8px 24px rgba(37, 99, 235, 0.25);
}

.tecnico-perfil__avatar-btn {
  @apply inline-block mt-3 text-xs font-medium text-primary cursor-pointer hover:underline;
}

.tecnico-perfil__avatar-remove {
  @apply block mx-auto mt-1 text-[11px] text-red-600 hover:underline;
}

.tecnico-perfil__avatar {
  @apply w-20 h-20 mx-auto rounded-full flex items-center justify-center text-2xl font-bold text-white;
  background: linear-gradient(135deg, #2563eb, #1d4ed8);
  box-shadow: 0 8px 24px rgba(37, 99, 235, 0.35);
}

.tecnico-perfil__name {
  @apply mt-4 text-lg font-bold text-gray-900;
}

.tecnico-perfil__role {
  @apply text-xs text-gray-500 mt-0.5;
}

.tecnico-perfil__meta {
  @apply mt-5 text-left space-y-2.5 border-t border-gray-100 pt-4;
}

.tecnico-perfil__meta-row {
  @apply flex items-center justify-between gap-2 text-xs;
}

.tecnico-perfil__meta-label {
  @apply text-gray-500 shrink-0;
}

.tecnico-perfil__meta-value {
  @apply text-gray-800 font-medium text-right truncate;
}

.tecnico-perfil__badge {
  @apply inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase tracking-wide;
}

.tecnico-perfil__badge--active {
  @apply bg-green-100 text-green-700;
}

.tecnico-perfil__mini-stats {
  @apply mt-5 grid grid-cols-1 gap-2 border-t border-gray-100 pt-4;
}

.tecnico-perfil__mini-stat {
  @apply rounded-xl bg-gray-50 px-3 py-2 text-left;
}

.tecnico-perfil__mini-value {
  @apply block text-xl font-bold text-gray-900;
}

.tecnico-perfil__mini-label {
  @apply block text-[10px] text-gray-500 uppercase tracking-wide mt-0.5;
}

.tecnico-perfil__tabs {
  @apply flex flex-wrap gap-2 mb-4;
}

.tecnico-perfil__tab {
  @apply px-4 py-2 rounded-xl text-sm font-medium border border-gray-200 bg-white text-gray-600 transition-colors;
}

.tecnico-perfil__tab--active {
  @apply bg-primary text-white border-primary shadow-sm;
}

.tecnico-perfil__panel-title {
  @apply text-base font-bold text-gray-900;
}

.tecnico-perfil__panel-desc {
  @apply text-sm text-gray-500 mt-1 mb-5;
}

.tecnico-perfil__form {
  @apply space-y-4 max-w-lg;
}

.tecnico-perfil__field {
  @apply space-y-1;
}

.field__label {
  @apply block text-xs font-medium text-gray-600;
}

.field-hint {
  @apply text-[11px] text-gray-400;
}

.field-error {
  @apply text-[11px] text-red-600;
}

.tecnico-perfil__password-wrap {
  @apply relative;
}

.tecnico-perfil__toggle-pw {
  @apply absolute right-2 top-1/2 -translate-y-1/2 text-[11px] font-medium text-primary px-2 py-1;
}

.tecnico-perfil__actions {
  @apply pt-2;
}

.tecnico-perfil__tips {
  @apply mt-6 rounded-xl bg-blue-50 border border-blue-100 px-4 py-3 text-sm text-blue-900;
}

.tecnico-perfil__tips-title {
  @apply font-semibold mb-2;
}

.tecnico-perfil__tips ul {
  @apply space-y-1 text-[13px] list-disc pl-4 marker:text-blue-400;
}

.tecnico-perfil__activity-grid {
  @apply grid grid-cols-2 sm:grid-cols-3 gap-3;
}

.tecnico-perfil__activity-card {
  @apply rounded-xl border border-gray-100 bg-gray-50 px-4 py-3 text-center;
}

.tecnico-perfil__activity-value {
  @apply block text-2xl font-bold text-gray-900;
}

.tecnico-perfil__activity-label {
  @apply block text-[11px] text-gray-500 mt-1;
}

.tecnico-perfil__quick-links {
  @apply flex flex-wrap gap-3 mt-6 pt-4 border-t border-gray-100;
}

.tecnico-perfil__quick-link {
  @apply text-sm font-medium text-primary hover:underline;
}
</style>
