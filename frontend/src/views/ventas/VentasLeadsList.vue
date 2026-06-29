<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import leadsApi from '@/services/leads'
import zonesApi from '@/services/zones'
import { useAuthStore } from '@/store/auth'
import { useGoToast } from '@/composables/useGoToast'
import {
  LEAD_ESTADOS,
  LEAD_ORIGENES,
  leadEstadoBadgeClass,
  leadEstadoLabel,
  leadOrigenBadgeClass,
  leadOrigenLabel,
} from '@/utils/leadsDisplay'
import { formatDateLima } from '@/utils/dateFormat'

const router = useRouter()
const auth = useAuthStore()
const goToast = useGoToast()

const isAdminView = computed(() => auth.hasRole(['admin', 'supervisor']))
const isAdmin = computed(() => auth.hasRole(['admin']))

const DELETE_CONFIRM = '¿Eliminar este lead? Esta acción no se puede deshacer.'

const items = ref([])
const zones = ref([])
const loading = ref(true)
const error = ref('')
const search = ref('')
const estadoFilter = ref('')
const origenFilter = ref('')
const zonaFilter = ref('')
const vendedoraFilter = ref('')
const vendedoraOptions = ref([])

const estadoModal = ref(null)
const estadoSaving = ref(false)
const selectedEstado = ref('')
const deleting = ref(false)

const filteredItems = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return items.value
  return items.value.filter((row) =>
    [
      row.nombre,
      row.celular,
      row.dni,
      row.zona,
      row.direccion,
      row.referencia,
      row.comentario,
      row.registered_by_name,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase()
      .includes(q),
  )
})

function shortText(value, max = 36) {
  if (!value) return '—'
  return value.length > max ? `${value.slice(0, max)}…` : value
}

function formatProximoContacto(iso) {
  if (!iso) return '—'
  return formatDateLima(iso)
}

async function loadZones() {
  try {
    const { data } = await zonesApi.select()
    zones.value = data?.data ?? []
  } catch {
    zones.value = []
  }
}

function mergeVendedoraOptions(rows) {
  const map = new Map(vendedoraOptions.value.map((v) => [String(v.id), v]))
  for (const row of rows) {
    const id = row.registered_by_id
    const name = row.registered_by_name || row.assigned_to_name
    if (id && name && !map.has(String(id))) {
      map.set(String(id), { id, name })
    }
  }
  vendedoraOptions.value = [...map.values()].sort((a, b) => a.name.localeCompare(b.name, 'es'))
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = {}
    if (estadoFilter.value) params.estado = estadoFilter.value
    if (origenFilter.value) params.origen = origenFilter.value
    if (zonaFilter.value) params.zona = zonaFilter.value
    if (isAdminView.value && vendedoraFilter.value) {
      params.registered_by_id = vendedoraFilter.value
    }
    const { data } = await leadsApi.list(params)
    items.value = data.data ?? []
    if (isAdminView.value) mergeVendedoraOptions(items.value)
  } catch (e) {
    error.value = e.response?.data?.message ?? 'No se pudieron cargar los leads.'
    items.value = []
  } finally {
    loading.value = false
  }
}

function goCreate() {
  router.push('/ventas/leads/nuevo')
}

function goEdit(row) {
  router.push(`/ventas/leads/${row.id}/editar`)
}

function openEstadoModal(row) {
  estadoModal.value = row
  selectedEstado.value = row.estado
}

function closeEstadoModal() {
  if (estadoSaving.value) return
  estadoModal.value = null
  selectedEstado.value = ''
}

async function confirmEstado() {
  if (!estadoModal.value || estadoSaving.value) return
  estadoSaving.value = true
  try {
    await leadsApi.updateEstado(estadoModal.value.id, selectedEstado.value)
    goToast.success('Estado actualizado.')
    closeEstadoModal()
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo cambiar el estado.')
  } finally {
    estadoSaving.value = false
  }
}

async function convertir(row) {
  if (!row.can_convert) {
    goToast.warn('Este lead ya no puede convertirse.')
    return
  }
  try {
    await leadsApi.convertPrefill(row.id)
    router.push({ path: '/ventas/registrar', query: { lead_id: String(row.id) } })
  } catch (e) {
    goToast.apiError(e, 'No se pudo iniciar la conversión.')
  }
}

function canDeleteRow(row) {
  return isAdmin.value && row.can_delete
}

async function confirmDelete(row) {
  if (!canDeleteRow(row) || deleting.value) {
    if (isAdmin.value && !row.can_delete) {
      const msg = row.estado === 'convertido'
        ? 'No se puede eliminar un lead convertido con prospecto activo.'
        : 'No se puede eliminar este lead.'
      goToast.warn(msg)
    }
    return
  }
  if (!confirm(DELETE_CONFIRM)) return

  deleting.value = true
  try {
    const { data } = await leadsApi.remove(row.id)
    goToast.success(data?.message || 'Lead eliminado correctamente.')
    await load()
  } catch (e) {
    goToast.apiError(e, 'No se pudo eliminar el lead.')
  } finally {
    deleting.value = false
  }
}

onMounted(async () => {
  await Promise.all([loadZones(), load()])
})
</script>

<template>
  <div class="page-content ventas-module" data-module="ventas">
    <ModuleHeader
      eyebrow="Ventas"
      :title="isAdminView ? 'Leads / Interesados' : 'Mis leads'"
      :subtitle="isAdminView
        ? 'Seguimiento comercial de interesados antes de convertirlos a prospecto.'
        : 'Interesados registrados por ti. Conviértelos a prospecto cuando quieran instalarse.'"
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" :disabled="loading" @click="load">
          Actualizar
        </button>
        <button type="button" class="btn-primary !text-xs" @click="goCreate">
          Nuevo lead
        </button>
      </template>
    </ModuleHeader>

    <p v-if="error" class="alert-error">{{ error }}</p>

    <div class="section-card">
      <div class="card-compact__body ventas-op-panel__body">
        <div class="ventas-op-toolbar ventas-op-toolbar--seller">
          <label class="ventas-op-toolbar__search">
            <svg class="ventas-op-toolbar__search-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input
              v-model="search"
              type="search"
              class="ventas-op-toolbar__input"
              placeholder="Buscar por nombre, DNI o celular…"
              autocomplete="off"
            />
          </label>
          <span v-if="!loading" class="ventas-op-toolbar__count">
            {{ filteredItems.length }} lead(s)
          </span>
        </div>

        <div class="ventas-leads-filters">
          <select v-model="estadoFilter" class="input !py-1.5 !text-xs" @change="load">
            <option value="">Todos los estados</option>
            <option v-for="item in LEAD_ESTADOS" :key="item.value" :value="item.value">
              {{ item.label }}
            </option>
          </select>
          <select v-model="origenFilter" class="input !py-1.5 !text-xs" @change="load">
            <option value="">Todos los orígenes</option>
            <option v-for="item in LEAD_ORIGENES" :key="item.value" :value="item.value">
              {{ item.label }}
            </option>
          </select>
          <select v-model="zonaFilter" class="input !py-1.5 !text-xs" @change="load">
            <option value="">Todas las zonas</option>
            <option
              v-for="zone in zones"
              :key="zone.id ?? zone.nombre"
              :value="zone.nombre ?? zone.name"
            >
              {{ zone.nombre ?? zone.name }}
            </option>
          </select>
          <select
            v-if="isAdminView"
            v-model="vendedoraFilter"
            class="input !py-1.5 !text-xs"
            @change="load"
          >
            <option value="">Todas las vendedoras</option>
            <option v-for="seller in vendedoraOptions" :key="seller.id" :value="String(seller.id)">
              {{ seller.name }}
            </option>
          </select>
        </div>

        <div v-if="loading" class="ventas-op-loading">Cargando…</div>

        <div v-else-if="!filteredItems.length" class="ventas-op-empty">
          No hay leads registrados con los filtros actuales.
        </div>

        <div v-else class="ventas-seller-cards">
          <article
            v-for="row in filteredItems"
            :key="row.id"
            class="ventas-seller-card ventas-lead-card"
            :class="{ 'ventas-lead-card--closed': !row.can_edit }"
          >
            <div class="ventas-seller-card__head">
              <h3 class="ventas-seller-card__name">{{ row.nombre }}</h3>
              <span :class="leadEstadoBadgeClass(row.estado)">
                {{ leadEstadoLabel(row.estado) }}
              </span>
            </div>

            <div class="ventas-lead-card__tags">
              <span :class="leadOrigenBadgeClass(row.origen)">
                {{ leadOrigenLabel(row.origen) }}
              </span>
            </div>

            <dl class="ventas-seller-card__meta">
              <div>
                <dt>Celular</dt>
                <dd>{{ row.celular || '—' }}</dd>
              </div>
              <div>
                <dt>Zona</dt>
                <dd class="ventas-seller-card__truncate" :title="row.zona">{{ row.zona || '—' }}</dd>
              </div>
              <div class="ventas-seller-card__meta-wide">
                <dt>Dirección</dt>
                <dd class="ventas-seller-card__truncate" :title="row.direccion">
                  {{ shortText(row.direccion) }}
                </dd>
              </div>
              <div class="ventas-seller-card__meta-row">
                <div>
                  <dt>Plan</dt>
                  <dd class="ventas-seller-card__truncate" :title="row.plan_nombre">
                    {{ row.plan_nombre || '—' }}
                  </dd>
                </div>
                <div>
                  <dt>Próximo contacto</dt>
                  <dd class="ventas-seller-card__date">
                    {{ formatProximoContacto(row.fecha_proximo_contacto_iso) }}
                  </dd>
                </div>
              </div>
              <div v-if="isAdminView" class="ventas-seller-card__meta-wide">
                <dt>Vendedora</dt>
                <dd>{{ row.assigned_to_name || row.registered_by_name || '—' }}</dd>
              </div>
              <div v-if="row.comentario" class="ventas-seller-card__meta-wide">
                <dt>Comentario</dt>
                <dd class="ventas-seller-card__truncate" :title="row.comentario">
                  {{ shortText(row.comentario, 48) }}
                </dd>
              </div>
            </dl>

            <div class="ventas-lead-card__actions">
              <button
                v-if="row.can_edit"
                type="button"
                class="btn-secondary !text-xs !py-1 !px-2.5"
                @click="goEdit(row)"
              >
                Editar
              </button>
              <button
                v-if="row.can_edit"
                type="button"
                class="btn-secondary !text-xs !py-1 !px-2.5"
                @click="openEstadoModal(row)"
              >
                Cambiar estado
              </button>
              <button
                v-if="row.can_convert"
                type="button"
                class="btn-primary !text-xs !py-1 !px-2.5"
                @click="convertir(row)"
              >
                Convertir a prospecto
              </button>
              <button
                v-if="canDeleteRow(row)"
                type="button"
                class="btn-danger !text-xs !py-1 !px-2.5"
                :disabled="deleting"
                title="Eliminar lead"
                @click="confirmDelete(row)"
              >
                Eliminar
              </button>
            </div>
          </article>
        </div>
      </div>
    </div>

    <Teleport to="body">
      <div
        v-if="estadoModal"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40"
        @click.self="closeEstadoModal"
      >
        <div class="bg-white rounded-xl shadow-xl border border-gray-100 w-full max-w-sm p-4">
          <h3 class="text-sm font-bold text-gray-900 mb-1">Cambiar estado</h3>
          <p class="text-xs text-gray-600 mb-3">{{ estadoModal.nombre }}</p>
          <select v-model="selectedEstado" class="input !text-sm w-full">
            <option v-for="item in LEAD_ESTADOS" :key="item.value" :value="item.value">
              {{ item.label }}
            </option>
          </select>
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" class="btn-secondary !text-xs" :disabled="estadoSaving" @click="closeEstadoModal">
              Cancelar
            </button>
            <button type="button" class="btn-primary !text-xs" :disabled="estadoSaving" @click="confirmEstado">
              {{ estadoSaving ? 'Guardando…' : 'Guardar' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.ventas-leads-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-bottom: 0.75rem;
}

.ventas-leads-filters .input {
  min-width: 9rem;
  max-width: 100%;
}

.ventas-lead-card {
  cursor: default;
}

.ventas-lead-card--closed {
  opacity: 0.88;
}

.ventas-lead-card__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
  margin: 0 0 0.5rem;
}

.ventas-lead-card__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.375rem;
  margin-top: 0.625rem;
  padding-top: 0.5rem;
  border-top: 1px solid var(--go-border, #e5e7eb);
}

.ventas-lead-badge,
.ventas-lead-origen {
  display: inline-flex;
  align-items: center;
  border-radius: 9999px;
  padding: 0.125rem 0.5rem;
  font-size: 0.625rem;
  font-weight: 700;
  line-height: 1.2;
}

.ventas-lead-badge {
  background: #eef2ff;
  color: #3730a3;
}

.ventas-lead-badge--nuevo { background: #dbeafe; color: #1d4ed8; }
.ventas-lead-badge--contactado { background: #e0e7ff; color: #4338ca; }
.ventas-lead-badge--interesado { background: #dcfce7; color: #15803d; }
.ventas-lead-badge--promo { background: #fef3c7; color: #b45309; }
.ventas-lead-badge--muted { background: #f3f4f6; color: #4b5563; }
.ventas-lead-badge--warning { background: #ffedd5; color: #c2410c; }
.ventas-lead-badge--recontactar { background: #fce7f3; color: #be185d; }
.ventas-lead-badge--convertido { background: #d1fae5; color: #047857; }
.ventas-lead-badge--perdido { background: #fee2e2; color: #b91c1c; }

.ventas-lead-origen {
  background: #f8fafc;
  color: #475569;
  border: 1px solid #e2e8f0;
}

.btn-danger {
  background: #fee2e2;
  color: #b91c1c;
  border: 1px solid #fecaca;
  border-radius: 0.375rem;
  font-weight: 600;
}

.btn-danger:hover:not(:disabled) {
  background: #fecaca;
}

.btn-danger:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
</style>
