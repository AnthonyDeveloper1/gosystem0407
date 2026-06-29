<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
import SectionCard from '@/components/ui/SectionCard.vue'
import leadsApi from '@/services/leads'
import ventasApi from '@/services/ventas'
import zonesApi from '@/services/zones'
import { LEAD_ESTADOS_ABIERTOS, LEAD_ORIGENES } from '@/utils/leadsDisplay'
import { useGoToast } from '@/composables/useGoToast'

const route = useRoute()
const router = useRouter()
const goToast = useGoToast()

const isEdit = computed(() => Boolean(route.params.id))
const pageTitle = computed(() => (isEdit.value ? 'Editar lead' : 'Nuevo lead'))
const pageSubtitle = computed(() =>
  isEdit.value
    ? 'Actualiza el seguimiento comercial del interesado.'
    : 'Registra un interesado que aún no está listo para ser prospecto.',
)

const saving = ref(false)
const loading = ref(false)
const catalog = reactive({ plans: [], zones: [] })

const form = reactive({
  nombre: '',
  celular: '',
  dni: '',
  zona: '',
  direccion: '',
  referencia: '',
  pppoe_plan_id: '',
  plan_interes_nota: '',
  origen: 'whatsapp',
  estado: 'nuevo',
  fecha_proximo_contacto: '',
  comentario: '',
})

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

async function loadLead() {
  if (!isEdit.value) return
  loading.value = true
  try {
    const { data } = await leadsApi.show(route.params.id)
    const lead = data.data
    Object.assign(form, {
      nombre: lead.nombre ?? '',
      celular: lead.celular ?? '',
      dni: lead.dni ?? '',
      zona: lead.zona ?? '',
      direccion: lead.direccion ?? '',
      referencia: lead.referencia ?? '',
      pppoe_plan_id: lead.pppoe_plan_id ? String(lead.pppoe_plan_id) : '',
      plan_interes_nota: lead.plan_interes_nota ?? '',
      origen: lead.origen ?? 'whatsapp',
      estado: lead.estado ?? 'nuevo',
      fecha_proximo_contacto: lead.fecha_proximo_contacto_iso ?? '',
      comentario: lead.comentario ?? '',
    })
  } catch (e) {
    goToast.apiError(e, 'No se pudo cargar el lead.')
    router.push('/ventas/leads')
  } finally {
    loading.value = false
  }
}

function validate() {
  if (!form.nombre.trim()) return 'Ingrese el nombre del interesado.'
  if (!form.celular.trim()) return 'Ingrese el celular.'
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
      direccion: form.direccion.trim() || null,
      referencia: form.referencia.trim() || null,
      pppoe_plan_id: form.pppoe_plan_id ? Number(form.pppoe_plan_id) : null,
      plan_interes_nota: form.plan_interes_nota.trim() || null,
      origen: form.origen,
      fecha_proximo_contacto: form.fecha_proximo_contacto || null,
      comentario: form.comentario.trim() || null,
    }

    if (isEdit.value) {
      await leadsApi.update(route.params.id, payload)
      goToast.success('Lead actualizado.')
    } else {
      payload.estado = form.estado
      await leadsApi.create(payload)
      goToast.success('Lead registrado.')
    }
    router.push('/ventas/leads')
  } catch (e) {
    goToast.apiError(e, 'No se pudo guardar el lead.')
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await loadCatalog()
  await loadLead()
})
</script>

<template>
  <div class="page-content ventas-module" data-module="ventas">
    <ModuleHeader
      eyebrow="Ventas"
      :title="pageTitle"
      :subtitle="pageSubtitle"
    >
      <template #actions>
        <button type="button" class="btn-secondary !text-xs" @click="router.push('/ventas/leads')">
          Volver
        </button>
      </template>
    </ModuleHeader>

    <SectionCard v-if="loading" title="Cargando…" />

    <SectionCard v-else title="Datos del interesado">
      <form class="grid grid-cols-1 md:grid-cols-2 gap-4" @submit.prevent="submit">
        <div class="md:col-span-2">
          <label class="field__label">Nombre *</label>
          <input v-model="form.nombre" type="text" class="input" maxlength="200" required />
        </div>

        <div>
          <label class="field__label">Celular / WhatsApp *</label>
          <input v-model="form.celular" type="tel" class="input" maxlength="15" required />
        </div>

        <div>
          <label class="field__label">DNI (opcional)</label>
          <input
            v-model="form.dni"
            type="text"
            class="input"
            maxlength="8"
            inputmode="numeric"
            placeholder="8 dígitos"
          />
        </div>

        <div>
          <label class="field__label">Origen *</label>
          <select v-model="form.origen" class="input" required>
            <option v-for="item in LEAD_ORIGENES" :key="item.value" :value="item.value">
              {{ item.label }}
            </option>
          </select>
        </div>

        <div v-if="!isEdit">
          <label class="field__label">Estado inicial</label>
          <select v-model="form.estado" class="input">
            <option v-for="item in LEAD_ESTADOS_ABIERTOS" :key="item.value" :value="item.value">
              {{ item.label }}
            </option>
          </select>
        </div>

        <div>
          <label class="field__label">Zona</label>
          <select v-model="form.zona" class="input">
            <option value="">— Seleccione —</option>
            <option v-for="zone in catalog.zones" :key="zone.id ?? zone.nombre" :value="zone.nombre ?? zone.name">
              {{ zone.nombre ?? zone.name }}
            </option>
          </select>
        </div>

        <div>
          <label class="field__label">Plan de interés</label>
          <select v-model="form.pppoe_plan_id" class="input">
            <option value="">— Sin plan definido —</option>
            <option v-for="plan in catalog.plans" :key="plan.id" :value="String(plan.id)">
              {{ plan.nombre }}
            </option>
          </select>
        </div>

        <div class="md:col-span-2">
          <label class="field__label">Nota de plan (si no está en catálogo)</label>
          <input v-model="form.plan_interes_nota" type="text" class="input" maxlength="120" />
        </div>

        <div class="md:col-span-2">
          <label class="field__label">Dirección o referencia corta</label>
          <input v-model="form.direccion" type="text" class="input" maxlength="255" />
        </div>

        <div class="md:col-span-2">
          <label class="field__label">Referencia adicional</label>
          <input v-model="form.referencia" type="text" class="input" maxlength="255" />
        </div>

        <div>
          <label class="field__label">Próximo contacto</label>
          <input v-model="form.fecha_proximo_contacto" type="date" class="input" />
        </div>

        <div class="md:col-span-2">
          <label class="field__label">Comentario / observación</label>
          <textarea v-model="form.comentario" rows="3" class="input resize-none" maxlength="5000" />
        </div>

        <div class="md:col-span-2 flex flex-wrap gap-2 pt-2">
          <button type="submit" class="btn-primary !text-sm" :disabled="saving">
            {{ saving ? 'Guardando…' : (isEdit ? 'Guardar cambios' : 'Registrar lead') }}
          </button>
          <button type="button" class="btn-secondary !text-sm" @click="router.push('/ventas/leads')">
            Cancelar
          </button>
        </div>
      </form>
    </SectionCard>
  </div>
</template>

<style scoped>
.field__label {
  @apply block text-xs font-medium text-gray-600 mb-1;
}
</style>
