<script setup>
import { reactive, ref, watch } from 'vue'
import IconBtn from '@/components/ui/IconBtn.vue'
import leadsApi from '@/services/leads'
import ventasApi from '@/services/ventas'
import zonesApi from '@/services/zones'
import clientsApi from '@/services/clients'
import settingsApi from '@/services/settings'
import { useSettingsStore } from '@/store/settings'
import { LEAD_ORIGENES } from '@/utils/leadsDisplay'
import { useGoToast } from '@/composables/useGoToast'

const props = defineProps({
  open: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'created'])

const goToast = useGoToast()
const settingsStore = useSettingsStore()
const saving = ref(false)
const loadingReniec = ref(false)
const loadingAbonadoLookup = ref(false)
const reniecError = ref('')
const abonadoLookup = ref(null)
const catalog = reactive({ plans: [], zones: [] })

const form = reactive({
  nombre: '',
  celular: '',
  dni: '',
  zona: '',
  direccion: '',
  referencia: '',
  origen: 'whatsapp',
  pppoe_plan_id: '',
  plan_interes_nota: '',
  comentario: '',
})

function resetForm() {
  Object.assign(form, {
    nombre: '',
    celular: '',
    dni: '',
    zona: '',
    direccion: '',
    referencia: '',
    origen: 'whatsapp',
    pppoe_plan_id: '',
    plan_interes_nota: '',
    comentario: '',
  })
  reniecError.value = ''
  abonadoLookup.value = null
}

function close() {
  if (saving.value) return
  emit('close')
}

async function loadCatalog() {
  try {
    const [ventasRes, zonesRes] = await Promise.all([
      ventasApi.catalog(),
      zonesApi.select(),
    ])
    catalog.plans = ventasRes.data?.data?.plans ?? []
    catalog.zones = zonesRes.data?.data ?? []
  } catch {
    catalog.plans = []
    catalog.zones = []
  }
}

function applyAbonadoPersonalData(abonado) {
  if (!abonado) return
  const full = String(abonado.nombre_razon_social ?? '').trim()
  if (full && !form.nombre.trim()) form.nombre = full
  if (abonado.telefono_1 && !form.celular.trim()) form.celular = abonado.telefono_1
}

async function checkDocumentoInterno() {
  const doc = String(form.dni || '').replace(/\D/g, '')
  if (doc.length !== 8) {
    abonadoLookup.value = null
    return
  }
  if (form.dni !== doc) form.dni = doc

  loadingAbonadoLookup.value = true
  try {
    const { data } = await clientsApi.lookupByDocumento('dni', doc)
    const result = data.data
    if (result?.found) {
      abonadoLookup.value = result
      applyAbonadoPersonalData(result.abonado)
    } else {
      abonadoLookup.value = null
    }
  } catch {
    abonadoLookup.value = null
  } finally {
    loadingAbonadoLookup.value = false
  }
}

async function onDniBlur() {
  await checkDocumentoInterno()
  if (!abonadoLookup.value?.found) {
    await lookupDni(false)
  }
}

async function lookupDni(manual = false) {
  reniecError.value = ''
  const dni = String(form.dni || '').replace(/\D/g, '').slice(0, 8)
  if (dni !== form.dni) form.dni = dni

  if (dni.length !== 8) {
    if (manual) reniecError.value = 'Ingrese un DNI de 8 dígitos.'
    return
  }

  if (abonadoLookup.value?.found) {
    if (manual) {
      reniecError.value = 'Este DNI ya pertenece a un abonado registrado en el sistema.'
    }
    return
  }

  if (!manual && !settingsStore.reniecEnabled) return

  loadingReniec.value = true
  try {
    const { data } = await settingsApi.lookupDni(dni)
    const nombre = [data.nombres, data.apellidos].filter(Boolean).join(' ').trim()
    if (nombre) {
      form.nombre = nombre
    } else {
      reniecError.value = 'DNI no encontrado. Complete el nombre manualmente.'
    }
  } catch (e) {
    reniecError.value = e.response?.data?.message ?? 'Consulta DNI no disponible. Complete manualmente.'
  } finally {
    loadingReniec.value = false
  }
}

function validate() {
  if (!form.nombre.trim()) return 'Ingrese el nombre completo del contacto.'
  if (!form.celular.trim()) return 'Ingrese el celular / WhatsApp.'
  if (!form.origen) return 'Seleccione el origen.'
  if (form.dni && String(form.dni).replace(/\D/g, '').length !== 8) {
    return 'El DNI debe tener 8 dígitos.'
  }
  return null
}

async function submit() {
  const err = validate()
  if (err) {
    goToast.error(err)
    return
  }

  saving.value = true
  try {
    const payload = {
      nombre: form.nombre.trim(),
      celular: form.celular.trim(),
      dni: form.dni ? String(form.dni).replace(/\D/g, '').slice(0, 8) : null,
      zona: form.zona.trim() || null,
      direccion: form.direccion.trim() || form.referencia.trim() || null,
      referencia: form.referencia.trim() || null,
      origen: form.origen,
      pppoe_plan_id: form.pppoe_plan_id ? Number(form.pppoe_plan_id) : null,
      plan_interes_nota: form.plan_interes_nota.trim() || null,
      comentario: form.comentario.trim() || null,
    }
    const { data } = await leadsApi.create(payload)
    goToast.success('Lead creado y seleccionado.')
    emit('created', data.data)
    resetForm()
    emit('close')
  } catch (e) {
    goToast.apiError(e, 'No se pudo crear el lead.')
  } finally {
    saving.value = false
  }
}

watch(() => props.open, async (isOpen) => {
  if (!isOpen) return
  resetForm()
  await settingsStore.loadConfig()
  await loadCatalog()
})
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="ventas-lead-create-modal__backdrop"
      @click.self="close"
    >
      <div class="ventas-lead-create-modal" role="dialog" aria-labelledby="ventas-lead-create-title">
        <header class="ventas-lead-create-modal__header">
          <div>
            <h3 id="ventas-lead-create-title" class="ventas-lead-create-modal__title">
              Crear Lead / Contacto
            </h3>
            <p class="ventas-lead-create-modal__subtitle">
              Registre el contacto y continúe con el prospecto sin salir de esta pantalla.
            </p>
          </div>
          <button type="button" class="ventas-lead-create-modal__close" aria-label="Cerrar" @click="close">
            ✕
          </button>
        </header>

        <form class="ventas-lead-create-modal__body" @submit.prevent="submit">
          <div class="ventas-lead-create-modal__grid">
            <div class="ventas-lead-create-modal__field">
              <label class="field__label">DNI</label>
              <div class="flex gap-1">
                <input
                  v-model="form.dni"
                  type="text"
                  class="input !text-sm flex-1"
                  maxlength="8"
                  inputmode="numeric"
                  placeholder="12345678"
                  @blur="onDniBlur"
                />
                <IconBtn
                  title="Consultar DNI"
                  variant="primary"
                  :disabled="loadingReniec || String(form.dni).length !== 8"
                  @click="lookupDni(true)"
                >
                  <svg v-if="loadingReniec" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                  </svg>
                  <svg v-else class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                  </svg>
                </IconBtn>
              </div>
              <p v-if="loadingAbonadoLookup" class="field__hint">Buscando en el sistema…</p>
              <p v-if="reniecError" class="field__hint field__hint--warn">{{ reniecError }}</p>
              <p v-else-if="abonadoLookup?.found" class="field__hint field__hint--info">
                Abonado encontrado en el sistema; se completaron datos disponibles.
              </p>
            </div>

            <div class="ventas-lead-create-modal__field">
              <label class="field__label">Celular / WhatsApp *</label>
              <input
                v-model="form.celular"
                type="tel"
                class="input !text-sm"
                maxlength="15"
                placeholder="9XXXXXXXX"
                required
              />
            </div>

            <div class="ventas-lead-create-modal__field ventas-lead-create-modal__field--full">
              <label class="field__label">Nombre completo *</label>
              <input
                v-model="form.nombre"
                type="text"
                class="input !text-sm"
                maxlength="200"
                placeholder="Nombres y apellidos"
                required
              />
            </div>

            <div class="ventas-lead-create-modal__field">
              <label class="field__label">Origen *</label>
              <select v-model="form.origen" class="input !text-sm">
                <option v-for="item in LEAD_ORIGENES" :key="item.value" :value="item.value">
                  {{ item.label }}
                </option>
              </select>
            </div>

            <div class="ventas-lead-create-modal__field">
              <label class="field__label">Zona</label>
              <select v-model="form.zona" class="input !text-sm">
                <option value="">— Seleccione —</option>
                <option v-for="z in catalog.zones" :key="z.id" :value="z.name ?? z.nombre">
                  {{ z.name ?? z.nombre }}
                </option>
              </select>
            </div>

            <div class="ventas-lead-create-modal__field ventas-lead-create-modal__field--full">
              <label class="field__label">Dirección / referencia</label>
              <input
                v-model="form.direccion"
                type="text"
                class="input !text-sm"
                maxlength="255"
                placeholder="Calle, mz, lote o punto de referencia"
              />
            </div>

            <div class="ventas-lead-create-modal__field ventas-lead-create-modal__field--full">
              <label class="field__label">Referencia adicional</label>
              <input
                v-model="form.referencia"
                type="text"
                class="input !text-sm"
                maxlength="255"
                placeholder="Opcional"
              />
            </div>

            <div class="ventas-lead-create-modal__field">
              <label class="field__label">Plan de interés</label>
              <select v-model="form.pppoe_plan_id" class="input !text-sm">
                <option value="">— Sin plan definido —</option>
                <option v-for="p in catalog.plans" :key="p.id" :value="String(p.id)">
                  {{ p.nombre }} — S/ {{ Number(p.precio_total).toFixed(2) }}
                </option>
              </select>
            </div>

            <div class="ventas-lead-create-modal__field">
              <label class="field__label">Nota de plan</label>
              <input
                v-model="form.plan_interes_nota"
                type="text"
                class="input !text-sm"
                maxlength="120"
                placeholder="Si no está en catálogo"
              />
            </div>

            <div class="ventas-lead-create-modal__field ventas-lead-create-modal__field--full">
              <label class="field__label">Comentario</label>
              <textarea
                v-model="form.comentario"
                rows="3"
                class="input !text-sm resize-none"
                maxlength="5000"
                placeholder="Observaciones del contacto…"
              />
            </div>
          </div>

          <footer class="ventas-lead-create-modal__footer">
            <button type="button" class="btn-secondary !text-xs" :disabled="saving" @click="close">
              Cancelar
            </button>
            <button type="submit" class="btn-primary !text-xs" :disabled="saving">
              {{ saving ? 'Guardando…' : 'Crear y seleccionar' }}
            </button>
          </footer>
        </form>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.ventas-lead-create-modal__backdrop {
  position: fixed;
  inset: 0;
  z-index: 50;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgb(0 0 0 / 0.4);
}

.ventas-lead-create-modal {
  width: 100%;
  max-width: 42rem;
  max-height: 90vh;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  background: #fff;
  border: 1px solid #f3f4f6;
  border-radius: 0.75rem;
  box-shadow: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
}

.ventas-lead-create-modal__header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 1rem 1.25rem;
  border-bottom: 1px solid #f3f4f6;
  background: #fff;
}

.ventas-lead-create-modal__title {
  font-size: 0.9375rem;
  font-weight: 700;
  color: #111827;
}

.ventas-lead-create-modal__subtitle {
  margin-top: 0.125rem;
  font-size: 0.6875rem;
  color: #6b7280;
}

.ventas-lead-create-modal__close {
  font-size: 1.125rem;
  line-height: 1;
  color: #9ca3af;
  background: none;
  border: none;
  cursor: pointer;
}

.ventas-lead-create-modal__close:hover {
  color: #4b5563;
}

.ventas-lead-create-modal__body {
  overflow-y: auto;
  padding: 1rem 1.25rem 1.25rem;
}

.ventas-lead-create-modal__grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.875rem;
}

@media (min-width: 640px) {
  .ventas-lead-create-modal__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.ventas-lead-create-modal__field--full {
  grid-column: 1 / -1;
}

.ventas-lead-create-modal__footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
  margin-top: 1rem;
  padding-top: 0.75rem;
  border-top: 1px solid #f3f4f6;
}

.field__label {
  display: block;
  margin-bottom: 0.25rem;
  font-size: 0.75rem;
  font-weight: 600;
  color: #4b5563;
}

.field__hint {
  margin-top: 0.25rem;
  font-size: 0.6875rem;
  color: #6b7280;
}

.field__hint--warn {
  color: #d97706;
}

.field__hint--info {
  color: #2563eb;
}
</style>
