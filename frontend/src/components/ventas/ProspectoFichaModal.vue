<script setup>
import { ref, computed, watch } from 'vue'
import { useRouter } from 'vue-router'
import ProspectReadonlyMap from '@/components/ventas/ProspectReadonlyMap.vue'
import ventasApi from '@/services/ventas'
import { openWhatsappMe } from '@/utils/whatsapp'
import {
  sellerMisVentasEstadoBadgeClass,
  sellerMisVentasEstadoLabel,
  ventasEstadoBadgeClass,
  ventasEstadoLabel,
} from '@/utils/ventasDisplay'

const EVIDENCE_FACHADA = 'REGISTRO_FACHADA'
const EVIDENCE_RECIBO = 'RECIBO_AGUA_LUZ'

const props = defineProps({
  open: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  prospect: { type: Object, default: null },
  validationMode: { type: Boolean, default: false },
  isSellerView: { type: Boolean, default: false },
  actionLoading: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'refreshed', 'error'])

const router = useRouter()

const evidencePreview = ref({ open: false, url: '', title: '' })
const approveConfirmOpen = ref(false)
const motivoModal = ref({ open: false, accion: 'observar', motivo: '', saving: false })
const approveChecks = ref({
  fachada: false,
  recibo: false,
  gps: false,
  contacto: false,
})
const copyNotice = ref('')
const localActionLoading = ref(false)

const busy = computed(() => props.actionLoading || localActionLoading.value)

const allApproveChecks = computed(() =>
  approveChecks.value.fachada
  && approveChecks.value.recibo
  && approveChecks.value.gps
  && approveChecks.value.contacto,
)

const fachadaEvidence = computed(() => evidenceItem(props.prospect, EVIDENCE_FACHADA))
const reciboEvidence = computed(() => evidenceItem(props.prospect, EVIDENCE_RECIBO))
const hasGps = computed(() => hasValidCoordinates(props.prospect))
const googleMapsLink = computed(() => {
  if (!hasGps.value) return null
  return `https://www.google.com/maps?q=${props.prospect.latitud},${props.prospect.longitud}`
})

const isEnRegistro = computed(() => props.prospect?.estado === 'en_registro')

const estadoBadgeClass = computed(() => {
  if (!props.prospect) return ''
  return props.isSellerView
    ? sellerMisVentasEstadoBadgeClass(props.prospect.estado)
    : ventasEstadoBadgeClass(props.prospect.estado)
})

const estadoLabel = computed(() => {
  if (!props.prospect) return ''
  return props.isSellerView
    ? sellerMisVentasEstadoLabel(props.prospect)
    : ventasEstadoLabel(props.prospect)
})

watch(() => props.open, (isOpen) => {
  if (!isOpen) {
    resetValidationState()
    closeEvidencePreview()
    copyNotice.value = ''
  }
})

function resetValidationState() {
  approveConfirmOpen.value = false
  motivoModal.value = { open: false, accion: 'observar', motivo: '', saving: false }
  approveChecks.value = { fachada: false, recibo: false, gps: false, contacto: false }
}

function evidenceItem(data, type) {
  if (!data?.evidence?.length) return null
  return data.evidence.find((item) => item.type === type) ?? null
}

function hasValidCoordinates(data) {
  const lat = Number(data?.latitud)
  const lng = Number(data?.longitud)
  return Number.isFinite(lat) && Number.isFinite(lng) && !(lat === 0 && lng === 0)
}

function openEvidencePreview(item) {
  if (!item?.file_url) return
  evidencePreview.value = {
    open: true,
    url: item.file_url,
    title: item.type_label || item.title || 'Evidencia',
  }
}

function closeEvidencePreview() {
  evidencePreview.value = { open: false, url: '', title: '' }
}

function close() {
  emit('close')
}

async function copyPhone() {
  const phone = props.prospect?.celular
  if (!phone) return
  try {
    await navigator.clipboard.writeText(String(phone))
    copyNotice.value = 'Número copiado'
    setTimeout(() => { copyNotice.value = '' }, 2200)
  } catch {
    copyNotice.value = 'No se pudo copiar'
    setTimeout(() => { copyNotice.value = '' }, 2200)
  }
}

function openWhatsapp() {
  if (!props.prospect?.celular) return
  openWhatsappMe(props.prospect.celular)
}

function openApproveConfirm() {
  approveChecks.value = { fachada: false, recibo: false, gps: false, contacto: false }
  approveConfirmOpen.value = true
}

function openMotivoModal(accion) {
  motivoModal.value = { open: true, accion, motivo: '', saving: false }
}

async function confirmApprove() {
  if (!props.prospect?.id || !allApproveChecks.value) return
  localActionLoading.value = true
  emit('error', '')
  try {
    await ventasApi.iniciarRegistro(props.prospect.id, {
      confirmo_fachada: approveChecks.value.fachada,
      confirmo_recibo: approveChecks.value.recibo,
      confirmo_gps: approveChecks.value.gps,
      confirmo_contacto_cliente: approveChecks.value.contacto,
      medio_contacto: 'whatsapp_llamada',
    })
    approveConfirmOpen.value = false
    emit('close')
    emit('refreshed')
    await router.push({
      name: 'ClienteRegistrar',
      query: { prospect_id: String(props.prospect.id) },
    })
  } catch (e) {
    emit('error', e.response?.data?.message || 'No se pudo aprobar el prospecto.')
  } finally {
    localActionLoading.value = false
  }
}

async function submitMotivo() {
  const { accion, motivo } = motivoModal.value
  if (!props.prospect?.id || !motivo.trim()) return
  motivoModal.value.saving = true
  emit('error', '')
  try {
    await ventasApi.validar(props.prospect.id, {
      accion,
      motivo: motivo.trim(),
    })
    motivoModal.value.open = false
    emit('close')
    emit('refreshed')
  } catch (e) {
    emit('error', e.response?.data?.message || 'No se pudo registrar la acción.')
  } finally {
    motivoModal.value.saving = false
  }
}

async function continuarRegistro() {
  if (!props.prospect?.id) return
  localActionLoading.value = true
  emit('error', '')
  try {
    await ventasApi.iniciarRegistro(props.prospect.id)
    emit('close')
    await router.push({
      name: 'ClienteRegistrar',
      query: { prospect_id: String(props.prospect.id) },
    })
  } catch (e) {
    emit('error', e.response?.data?.message || 'No se pudo continuar el registro.')
  } finally {
    localActionLoading.value = false
  }
}

async function cancelarRegistro() {
  if (!props.prospect?.id) return
  localActionLoading.value = true
  emit('error', '')
  try {
    await ventasApi.cancelarRegistro(props.prospect.id)
    emit('close')
    emit('refreshed')
  } catch (e) {
    emit('error', e.response?.data?.message || 'No se pudo cancelar el registro.')
  } finally {
    localActionLoading.value = false
  }
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="ventas-op-modal-backdrop ventas-op-modal-backdrop--ficha"
      @click.self="close"
    >
      <div class="ventas-op-modal ventas-op-modal--ficha" role="dialog" aria-labelledby="ventas-ficha-title">
        <header v-if="!loading && prospect" class="ventas-ficha-hero">
          <div class="ventas-ficha-hero__top">
            <p id="ventas-ficha-title" class="ventas-ficha-hero__kicker">Ficha del prospecto</p>
            <button type="button" class="ventas-op-modal__close" title="Cerrar" aria-label="Cerrar" @click="close">✕</button>
          </div>

          <h2 class="ventas-ficha-hero__name">{{ prospect.nombre_completo }}</h2>

          <div class="ventas-ficha-hero__identity">
            <p class="ventas-ficha-hero__meta">
              <span>DNI <strong class="ventas-ficha-hero__mono">{{ prospect.dni }}</strong></span>
              <span class="ventas-ficha-hero__sep" aria-hidden="true">·</span>
              <span>Celular <strong>{{ prospect.celular || '—' }}</strong></span>
            </p>
            <span :class="estadoBadgeClass">{{ estadoLabel }}</span>
          </div>

          <div class="ventas-ficha-hero__actions">
            <button
              v-if="prospect.celular"
              type="button"
              class="ventas-ficha-hero__btn ventas-ficha-hero__btn--whatsapp"
              @click="openWhatsapp"
            >
              WhatsApp
            </button>
            <button
              v-if="prospect.celular"
              type="button"
              class="ventas-ficha-hero__btn ventas-ficha-hero__btn--copy"
              @click="copyPhone"
            >
              Copiar
            </button>
            <span v-if="copyNotice" class="ventas-ficha-hero__notice">{{ copyNotice }}</span>
          </div>
        </header>

        <div v-else class="ventas-op-modal__head ventas-op-modal__head--ficha-loading">
          <h3 id="ventas-ficha-title" class="ventas-op-modal__title">Ficha del prospecto</h3>
          <button type="button" class="ventas-op-modal__close" title="Cerrar" aria-label="Cerrar" @click="close">✕</button>
        </div>

        <div class="ventas-op-modal__body ventas-op-modal__body--ficha">
          <p v-if="loading" class="ventas-op-modal__meta">Cargando...</p>

          <template v-else-if="prospect">
            <div class="ventas-op-ficha-layout">
              <div class="ventas-op-ficha-layout__left">
                <section class="ventas-ficha-panel">
                  <h4 class="ventas-ficha-panel__title">Datos principales</h4>
                  <dl class="ventas-op-detail-grid">
                    <div class="ventas-op-detail-grid__item ventas-op-detail-grid__item--full">
                      <dt>Nombre completo</dt>
                      <dd>{{ prospect.nombre_completo }}</dd>
                    </div>
                    <div class="ventas-op-detail-grid__item">
                      <dt>DNI</dt>
                      <dd class="ventas-op-detail-grid__mono">{{ prospect.dni }}</dd>
                    </div>
                    <div class="ventas-op-detail-grid__item">
                      <dt>Celular</dt>
                      <dd>{{ prospect.celular || '—' }}</dd>
                    </div>
                    <div v-if="prospect.celular_adicional_1" class="ventas-op-detail-grid__item">
                      <dt>Celular adicional 1</dt>
                      <dd class="ventas-op-detail-grid__mono">{{ prospect.celular_adicional_1 }}</dd>
                    </div>
                    <div v-if="prospect.celular_adicional_2" class="ventas-op-detail-grid__item">
                      <dt>Celular adicional 2</dt>
                      <dd class="ventas-op-detail-grid__mono">{{ prospect.celular_adicional_2 }}</dd>
                    </div>
                    <div class="ventas-op-detail-grid__item">
                      <dt>Vendedora</dt>
                      <dd>{{ prospect.registered_by_name || '—' }}</dd>
                    </div>
                    <div class="ventas-op-detail-grid__item">
                      <dt>Estado</dt>
                      <dd>
                        <span :class="estadoBadgeClass">{{ estadoLabel }}</span>
                      </dd>
                    </div>
                    <div class="ventas-op-detail-grid__item ventas-op-detail-grid__item--full">
                      <dt>Fecha de registro</dt>
                      <dd>{{ prospect.created_at || '—' }}</dd>
                    </div>
                  </dl>
                </section>

                <section class="ventas-ficha-panel">
                  <h4 class="ventas-ficha-panel__title">Instalación solicitada</h4>

                  <div class="ventas-ficha-install-highlights">
                    <article class="ventas-ficha-install-highlight ventas-ficha-install-highlight--fecha">
                      <p class="ventas-ficha-install-highlight__label">Fecha tentativa de instalación</p>
                      <p
                        class="ventas-ficha-install-highlight__value"
                        :class="{ 'ventas-ficha-install-highlight__value--empty': !prospect.fecha_tentativa_instalacion }"
                      >
                        {{ prospect.fecha_tentativa_instalacion || 'Sin definir' }}
                      </p>
                    </article>

                    <article class="ventas-ficha-install-highlight ventas-ficha-install-highlight--turno">
                      <p class="ventas-ficha-install-highlight__label">Turno tentativo</p>
                      <p
                        class="ventas-ficha-install-highlight__value"
                        :class="{ 'ventas-ficha-install-highlight__value--empty': !prospect.turno_tentativo_label }"
                      >
                        {{ prospect.turno_tentativo_label || 'Sin definir' }}
                      </p>
                    </article>
                  </div>

                  <div class="ventas-ficha-install-notes">
                    <p>La fecha tentativa es referencial de ventas; atención confirma la definitiva al programar la instalación.</p>
                    <p>El turno tentativo puede confirmarse o cambiarse en atención.</p>
                  </div>

                  <dl class="ventas-op-detail-grid ventas-op-detail-grid--install-details">
                    <div class="ventas-op-detail-grid__item ventas-op-detail-grid__item--full">
                      <dt>Plan interesado</dt>
                      <dd>{{ prospect.plan_nombre || '—' }}</dd>
                    </div>
                    <div class="ventas-op-detail-grid__item ventas-op-detail-grid__item--full">
                      <dt>Dirección</dt>
                      <dd>{{ prospect.direccion || '—' }}</dd>
                    </div>
                    <div class="ventas-op-detail-grid__item ventas-op-detail-grid__item--full">
                      <dt>Referencia</dt>
                      <dd>{{ prospect.referencia || '—' }}</dd>
                    </div>
                    <div class="ventas-op-detail-grid__item">
                      <dt>Zona / sector</dt>
                      <dd>{{ prospect.zona || '—' }}</dd>
                    </div>
                  </dl>
                </section>

                <section class="ventas-ficha-panel">
                  <h4 class="ventas-ficha-panel__title">Ubicación</h4>
                  <div v-if="hasGps" class="ventas-op-detail-location">
                    <dl class="ventas-op-detail-grid ventas-op-detail-grid--compact">
                      <div class="ventas-op-detail-grid__item">
                        <dt>Latitud</dt>
                        <dd class="ventas-op-detail-grid__mono">{{ prospect.latitud }}</dd>
                      </div>
                      <div class="ventas-op-detail-grid__item">
                        <dt>Longitud</dt>
                        <dd class="ventas-op-detail-grid__mono">{{ prospect.longitud }}</dd>
                      </div>
                    </dl>
                    <ProspectReadonlyMap
                      :lat="prospect.latitud"
                      :lng="prospect.longitud"
                      :active="open"
                    />
                    <a
                      v-if="googleMapsLink"
                      :href="googleMapsLink"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="ventas-ficha-panel__link-btn"
                    >
                      Abrir en Google Maps
                    </a>
                  </div>
                  <p v-else class="ventas-ficha-panel__empty">Sin ubicación GPS registrada</p>
                </section>
              </div>

              <div class="ventas-op-ficha-layout__right">
                <section class="ventas-ficha-panel">
                  <h4 class="ventas-ficha-panel__title">Evidencias</h4>
                  <div class="ventas-op-detail-evidence-stack">
                    <article class="ventas-op-detail-evidence-card">
                      <p class="ventas-op-detail-evidence-card__label">Foto de fachada</p>
                      <template v-if="fachadaEvidence">
                        <button
                          type="button"
                          class="ventas-op-detail-evidence-card__thumb-btn"
                          title="Ampliar imagen"
                          @click="openEvidencePreview(fachadaEvidence)"
                        >
                          <img
                            :src="fachadaEvidence.thumbnail_url || fachadaEvidence.file_url"
                            alt="Foto de fachada"
                            class="ventas-op-detail-evidence-card__thumb ventas-op-detail-evidence-card__thumb--tall"
                            loading="lazy"
                          />
                        </button>
                        <button
                          type="button"
                          class="ventas-op-detail-evidence-card__expand"
                          @click="openEvidencePreview(fachadaEvidence)"
                        >
                          Ampliar imagen
                        </button>
                      </template>
                      <p v-else class="ventas-op-detail-evidence-card__empty">Sin archivo cargado</p>
                    </article>

                    <article class="ventas-op-detail-evidence-card">
                      <p class="ventas-op-detail-evidence-card__label">Recibo agua/luz</p>
                      <template v-if="reciboEvidence">
                        <button
                          type="button"
                          class="ventas-op-detail-evidence-card__thumb-btn"
                          title="Ampliar imagen"
                          @click="openEvidencePreview(reciboEvidence)"
                        >
                          <img
                            :src="reciboEvidence.thumbnail_url || reciboEvidence.file_url"
                            alt="Recibo agua/luz"
                            class="ventas-op-detail-evidence-card__thumb ventas-op-detail-evidence-card__thumb--tall"
                            loading="lazy"
                          />
                        </button>
                        <button
                          type="button"
                          class="ventas-op-detail-evidence-card__expand"
                          @click="openEvidencePreview(reciboEvidence)"
                        >
                          Ampliar imagen
                        </button>
                      </template>
                      <p v-else class="ventas-op-detail-evidence-card__empty">Sin archivo cargado</p>
                    </article>
                  </div>
                </section>

                <section v-if="validationMode" class="ventas-ficha-panel ventas-ficha-panel--validation">
                  <h4 class="ventas-ficha-panel__title">Validación</h4>
                  <p class="ventas-ficha-validation__intro">
                    Revisa los datos y evidencias antes de aprobar el prospecto.
                  </p>
                  <div class="ventas-ficha-validation__actions">
                    <template v-if="isEnRegistro">
                      <button
                        type="button"
                        class="btn-primary ventas-ficha-validation__btn"
                        :disabled="busy"
                        @click="continuarRegistro"
                      >
                        Continuar registro
                      </button>
                      <button
                        type="button"
                        class="btn-secondary ventas-ficha-validation__btn"
                        :disabled="busy"
                        @click="cancelarRegistro"
                      >
                        Cancelar registro
                      </button>
                    </template>
                    <template v-else>
                      <button
                        type="button"
                        class="btn-primary ventas-ficha-validation__btn"
                        :disabled="busy"
                        @click="openApproveConfirm"
                      >
                        Aprobar prospecto
                      </button>
                      <button
                        type="button"
                        class="btn-secondary ventas-ficha-validation__btn"
                        :disabled="busy"
                        @click="openMotivoModal('observar')"
                      >
                        Observar
                      </button>
                      <button
                        type="button"
                        class="ventas-ficha-validation__btn ventas-ficha-validation__btn--danger"
                        :disabled="busy"
                        @click="openMotivoModal('rechazar')"
                      >
                        Rechazar
                      </button>
                    </template>
                  </div>
                </section>
              </div>
            </div>

            <div
              v-if="prospect.estado === 'observado' && prospect.observacion_motivo"
              class="ventas-op-modal__notice ventas-op-modal__notice--observe"
            >
              <span class="ventas-op-modal__notice-title">Motivo de observación</span>
              {{ prospect.observacion_motivo }}
            </div>
            <div
              v-if="prospect.estado === 'rechazado' && prospect.motivo_rechazo"
              class="ventas-op-modal__notice ventas-op-modal__notice--reject"
            >
              <span class="ventas-op-modal__notice-title">Motivo de rechazo</span>
              {{ prospect.motivo_rechazo }}
            </div>
          </template>
        </div>

        <div class="ventas-op-modal__foot ventas-op-modal__foot--ficha">
          <button type="button" class="btn-secondary" @click="close">Cerrar</button>
        </div>
      </div>
    </div>

    <div
      v-if="approveConfirmOpen"
      class="ventas-op-modal-backdrop ventas-op-modal-backdrop--nested"
      @click.self="approveConfirmOpen = false"
    >
      <div class="ventas-op-modal ventas-op-modal--confirm" role="dialog" aria-labelledby="ventas-approve-title">
        <div class="ventas-op-modal__head">
          <h3 id="ventas-approve-title" class="ventas-op-modal__title">Confirmar aprobación</h3>
          <button type="button" class="ventas-op-modal__close" title="Cerrar" aria-label="Cerrar" @click="approveConfirmOpen = false">✕</button>
        </div>
        <div class="ventas-op-modal__body">
          <p class="ventas-op-modal__meta">Antes de aprobar confirma:</p>
          <div class="ventas-op-approve-checks">
            <label class="ventas-op-approve-checks__item">
              <input v-model="approveChecks.fachada" type="checkbox" />
              Revisé la foto de fachada
            </label>
            <label class="ventas-op-approve-checks__item">
              <input v-model="approveChecks.recibo" type="checkbox" />
              Revisé el recibo de agua/luz
            </label>
            <label class="ventas-op-approve-checks__item">
              <input v-model="approveChecks.gps" type="checkbox" />
              Revisé la ubicación GPS
            </label>
            <label class="ventas-op-approve-checks__item">
              <input v-model="approveChecks.contacto" type="checkbox" />
              Confirmé con el cliente por WhatsApp o llamada
            </label>
          </div>
        </div>
        <div class="ventas-op-modal__foot">
          <button type="button" class="btn-secondary" :disabled="busy" @click="approveConfirmOpen = false">Cancelar</button>
          <button
            type="button"
            class="btn-primary"
            :disabled="busy || !allApproveChecks"
            @click="confirmApprove"
          >
            {{ busy ? 'Procesando...' : 'Confirmar aprobación' }}
          </button>
        </div>
      </div>
    </div>

    <div
      v-if="motivoModal.open"
      class="ventas-op-modal-backdrop ventas-op-modal-backdrop--nested"
      @click.self="motivoModal.open = false"
    >
      <div class="ventas-op-modal ventas-op-modal--confirm" role="dialog" aria-labelledby="ventas-motivo-title">
        <div class="ventas-op-modal__head">
          <h3 id="ventas-motivo-title" class="ventas-op-modal__title">
            {{ motivoModal.accion === 'observar' ? 'Observar prospecto' : 'Rechazar prospecto' }}
          </h3>
          <button type="button" class="ventas-op-modal__close" title="Cerrar" aria-label="Cerrar" @click="motivoModal.open = false">✕</button>
        </div>
        <div class="ventas-op-modal__body">
          <label class="ventas-op-modal__field">
            <span class="ventas-op-modal__label">
              {{ motivoModal.accion === 'observar' ? 'Motivo de observación' : 'Motivo de rechazo' }}
            </span>
            <textarea
              v-model="motivoModal.motivo"
              class="input w-full min-h-[100px]"
              rows="4"
              placeholder="Obligatorio"
            />
          </label>
        </div>
        <div class="ventas-op-modal__foot">
          <button type="button" class="btn-secondary" :disabled="motivoModal.saving" @click="motivoModal.open = false">Cancelar</button>
          <button
            type="button"
            class="btn-primary"
            :disabled="motivoModal.saving || !motivoModal.motivo.trim()"
            @click="submitMotivo"
          >
            {{ motivoModal.saving ? 'Guardando...' : 'Confirmar' }}
          </button>
        </div>
      </div>
    </div>

    <div
      v-if="evidencePreview.open"
      class="ventas-op-modal-backdrop ventas-op-modal-backdrop--preview"
      @click.self="closeEvidencePreview"
    >
      <div class="ventas-op-evidence-preview" role="dialog" :aria-label="evidencePreview.title">
        <div class="ventas-op-evidence-preview__head">
          <h4 class="ventas-op-evidence-preview__title">{{ evidencePreview.title }}</h4>
          <button type="button" class="ventas-op-modal__close" title="Cerrar" aria-label="Cerrar" @click="closeEvidencePreview">✕</button>
        </div>
        <img :src="evidencePreview.url" :alt="evidencePreview.title" class="ventas-op-evidence-preview__img" />
        <div class="ventas-op-evidence-preview__foot">
          <a :href="evidencePreview.url" target="_blank" rel="noopener noreferrer" class="btn-secondary">Abrir en pestaña</a>
          <button type="button" class="btn-primary" @click="closeEvidencePreview">Cerrar</button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
