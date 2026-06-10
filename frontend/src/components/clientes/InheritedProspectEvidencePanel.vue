<script setup>
import { ref, computed } from 'vue'
import InitialEvidenceCard from '@/components/clientes/InitialEvidenceCard.vue'
import ProspectReadonlyMap from '@/components/ventas/ProspectReadonlyMap.vue'

const EVIDENCE_FACHADA = 'REGISTRO_FACHADA'
const EVIDENCE_RECIBO = 'RECIBO_AGUA_LUZ'

const props = defineProps({
  prospect: { type: Object, required: true },
  replaceFacade: { type: Object, default: null },
  replaceReceipt: { type: Object, default: null },
  gdAvailable: { type: Boolean, default: true },
})

const emit = defineEmits(['update:replaceFacade', 'update:replaceReceipt'])

const showReplace = ref(false)
const showMap = ref(false)
const preview = ref({ open: false, url: '', title: '' })

const fachadaEvidence = computed(() => evidenceByType(EVIDENCE_FACHADA))
const reciboEvidence = computed(() => evidenceByType(EVIDENCE_RECIBO))

const hasGps = computed(() => {
  const lat = Number(props.prospect?.latitud)
  const lng = Number(props.prospect?.longitud)
  return Number.isFinite(lat) && Number.isFinite(lng) && !(lat === 0 && lng === 0)
})

const gpsLine = computed(() => {
  if (!hasGps.value) return '—'
  return `${props.prospect.latitud}, ${props.prospect.longitud}`
})

const googleMapsUrl = computed(() => {
  if (!hasGps.value) return null
  return `https://www.google.com/maps?q=${props.prospect.latitud},${props.prospect.longitud}`
})

function evidenceByType(type) {
  return props.prospect?.evidence?.find((item) => item.type === type) ?? null
}

function openPreview(item, fallbackTitle) {
  if (!item?.file_url) return
  preview.value = {
    open: true,
    url: item.file_url,
    title: item.type_label || item.title || fallbackTitle,
  }
}

function closePreview() {
  preview.value = { open: false, url: '', title: '' }
}

function toggleMap() {
  if (!hasGps.value) return
  showMap.value = !showMap.value
}
</script>

<template>
  <div class="inherited-prospect-evidence">
    <dl class="inherited-prospect-evidence__meta">
      <div>
        <dt>Vendedora</dt>
        <dd>{{ prospect.registered_by_name || '—' }}</dd>
      </div>
      <div>
        <dt>Fecha de registro</dt>
        <dd>{{ prospect.created_at || '—' }}</dd>
      </div>
      <div v-if="prospect.direccion">
        <dt>Dirección de venta</dt>
        <dd>{{ prospect.direccion }}</dd>
      </div>
      <div v-if="prospect.referencia">
        <dt>Referencia</dt>
        <dd>{{ prospect.referencia }}</dd>
      </div>
      <div v-if="prospect.zona">
        <dt>Zona / sector</dt>
        <dd>{{ prospect.zona }}</dd>
      </div>
      <div>
        <dt>GPS de venta</dt>
        <dd class="inherited-prospect-evidence__mono">{{ hasGps ? gpsLine : 'No registrado' }}</dd>
      </div>
    </dl>

    <div class="inherited-prospect-evidence__list">
      <div class="inherited-prospect-evidence__row">
        <span class="inherited-prospect-evidence__label">Foto de fachada</span>
        <div class="inherited-prospect-evidence__thumb-wrap">
          <img
            v-if="fachadaEvidence"
            :src="fachadaEvidence.thumbnail_url || fachadaEvidence.file_url"
            alt="Foto de fachada"
            class="inherited-prospect-evidence__thumb"
          />
          <div v-else class="inherited-prospect-evidence__thumb-placeholder">—</div>
        </div>
        <span
          class="inherited-prospect-evidence__status"
          :class="fachadaEvidence ? 'inherited-prospect-evidence__status--ok' : 'inherited-prospect-evidence__status--missing'"
        >
          {{ fachadaEvidence ? 'Disponible' : 'No subida' }}
        </span>
        <button
          v-if="fachadaEvidence"
          type="button"
          class="btn-secondary !text-xs !py-1 !px-2 inherited-prospect-evidence__view-btn"
          @click="openPreview(fachadaEvidence, 'Foto de fachada')"
        >
          Ver
        </button>
        <span v-else class="inherited-prospect-evidence__view-spacer" />
      </div>

      <div class="inherited-prospect-evidence__row">
        <span class="inherited-prospect-evidence__label">Recibo agua/luz</span>
        <div class="inherited-prospect-evidence__thumb-wrap">
          <img
            v-if="reciboEvidence"
            :src="reciboEvidence.thumbnail_url || reciboEvidence.file_url"
            alt="Recibo agua/luz"
            class="inherited-prospect-evidence__thumb"
          />
          <div v-else class="inherited-prospect-evidence__thumb-placeholder">—</div>
        </div>
        <span
          class="inherited-prospect-evidence__status"
          :class="reciboEvidence ? 'inherited-prospect-evidence__status--ok' : 'inherited-prospect-evidence__status--missing'"
        >
          {{ reciboEvidence ? 'Disponible' : 'No subida' }}
        </span>
        <button
          v-if="reciboEvidence"
          type="button"
          class="btn-secondary !text-xs !py-1 !px-2 inherited-prospect-evidence__view-btn"
          @click="openPreview(reciboEvidence, 'Recibo agua/luz')"
        >
          Ver
        </button>
        <span v-else class="inherited-prospect-evidence__view-spacer" />
      </div>

      <div class="inherited-prospect-evidence__row inherited-prospect-evidence__row--gps">
        <span class="inherited-prospect-evidence__label">GPS</span>
        <span class="inherited-prospect-evidence__gps-line inherited-prospect-evidence__mono">{{ gpsLine }}</span>
        <span
          class="inherited-prospect-evidence__status"
          :class="hasGps ? 'inherited-prospect-evidence__status--ok' : 'inherited-prospect-evidence__status--missing'"
        >
          {{ hasGps ? 'Disponible' : 'No registrado' }}
        </span>
        <button
          v-if="hasGps"
          type="button"
          class="btn-secondary !text-xs !py-1 !px-2 inherited-prospect-evidence__view-btn"
          @click="toggleMap"
        >
          {{ showMap ? 'Ocultar mapa' : 'Ver mapa' }}
        </button>
        <span v-else class="inherited-prospect-evidence__view-spacer" />
      </div>
    </div>

    <div v-if="showMap && hasGps" class="inherited-prospect-evidence__map-panel">
      <ProspectReadonlyMap :lat="prospect.latitud" :lng="prospect.longitud" :active="showMap" />
      <a
        v-if="googleMapsUrl"
        :href="googleMapsUrl"
        target="_blank"
        rel="noopener noreferrer"
        class="btn-secondary !text-xs inherited-prospect-evidence__map-link"
      >
        Abrir en Google Maps
      </a>
    </div>

    <div class="inherited-prospect-evidence__replace">
      <button type="button" class="inherited-prospect-evidence__replace-toggle" @click="showReplace = !showReplace">
        {{ showReplace ? 'Ocultar reemplazo de evidencias' : 'Reemplazar evidencia (opcional)' }}
      </button>
      <div v-if="showReplace" class="inherited-prospect-evidence__replace-body">
        <p class="text-[11px] text-gray-500 mb-2">
          Solo use esto si administración necesita subir una foto distinta. Si no reemplaza, se heredan las del prospecto.
        </p>
        <InitialEvidenceCard
          :model-value="replaceFacade"
          title="Reemplazar fachada"
          help-text="Opcional. Reemplaza la fachada heredada del prospecto."
          input-id="replace-facade-input"
          :gd-available="gdAvailable"
          compact
          @update:model-value="emit('update:replaceFacade', $event)"
        />
        <InitialEvidenceCard
          :model-value="replaceReceipt"
          title="Reemplazar recibo"
          help-text="Opcional. Reemplaza el recibo heredado del prospecto."
          input-id="replace-receipt-input"
          :gd-available="gdAvailable"
          compact
          @update:model-value="emit('update:replaceReceipt', $event)"
        />
      </div>
    </div>

    <div v-if="preview.open" class="inherited-prospect-evidence__preview-backdrop" @click.self="closePreview">
      <div class="inherited-prospect-evidence__preview" role="dialog" :aria-label="preview.title">
        <div class="inherited-prospect-evidence__preview-head">
          <h4>{{ preview.title }}</h4>
          <button type="button" class="inherited-prospect-evidence__preview-close" aria-label="Cerrar" @click="closePreview">✕</button>
        </div>
        <img :src="preview.url" :alt="preview.title" class="inherited-prospect-evidence__preview-img" />
      </div>
    </div>
  </div>
</template>

<style scoped>
.inherited-prospect-evidence {
  display: flex;
  flex-direction: column;
  gap: 0.625rem;
}

.inherited-prospect-evidence__meta {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.35rem 0.75rem;
  margin: 0;
  font-size: 11px;
}

@media (min-width: 480px) {
  .inherited-prospect-evidence__meta {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.inherited-prospect-evidence__meta > div {
  min-width: 0;
}

.inherited-prospect-evidence__meta dt {
  margin: 0;
  color: #94a3b8;
  font-weight: 600;
  font-size: 10px;
  text-transform: uppercase;
  letter-spacing: 0.02em;
}

.inherited-prospect-evidence__meta dd {
  margin: 0.1rem 0 0;
  color: #334155;
  line-height: 1.35;
  word-break: break-word;
}

.inherited-prospect-evidence__mono {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 10px;
}

.inherited-prospect-evidence__list {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  padding: 0.4rem;
  background: #f8fafc;
}

.inherited-prospect-evidence__row {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) 72px minmax(0, 0.9fr) auto;
  gap: 0.35rem 0.5rem;
  align-items: center;
  padding: 0.25rem 0.15rem;
}

.inherited-prospect-evidence__row--gps {
  grid-template-columns: minmax(0, 0.75fr) minmax(0, 1.35fr) minmax(0, 0.85fr) auto;
}

.inherited-prospect-evidence__label {
  font-size: 11px;
  font-weight: 600;
  color: #475569;
  line-height: 1.3;
}

.inherited-prospect-evidence__thumb-wrap {
  width: 72px;
  height: 56px;
  flex-shrink: 0;
}

.inherited-prospect-evidence__thumb {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 0.375rem;
  border: 1px solid #e2e8f0;
  display: block;
}

.inherited-prospect-evidence__thumb-placeholder {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 0.375rem;
  border: 1px dashed #cbd5e1;
  background: #fff;
  color: #94a3b8;
  font-size: 12px;
}

.inherited-prospect-evidence__status {
  font-size: 10px;
  font-weight: 600;
  line-height: 1.2;
}

.inherited-prospect-evidence__status--ok {
  color: #15803d;
}

.inherited-prospect-evidence__status--missing {
  color: #b45309;
}

.inherited-prospect-evidence__view-btn {
  min-width: 2.75rem;
  justify-self: end;
}

.inherited-prospect-evidence__view-spacer {
  width: 2.75rem;
}

.inherited-prospect-evidence__gps-line {
  font-size: 10px;
  color: #475569;
  line-height: 1.3;
  word-break: break-all;
}

.inherited-prospect-evidence__map-panel {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}

.inherited-prospect-evidence__map-panel :deep(.prospect-readonly-map) {
  height: 140px !important;
  min-height: 140px;
}

.inherited-prospect-evidence__map-link {
  display: inline-flex;
  align-self: flex-start;
  text-decoration: none;
}

.inherited-prospect-evidence__replace-toggle {
  border: 0;
  background: transparent;
  color: #475569;
  font-size: 11px;
  font-weight: 600;
  text-decoration: underline;
  cursor: pointer;
  padding: 0;
  align-self: flex-start;
}

.inherited-prospect-evidence__replace-body {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  margin-top: 0.35rem;
}

.inherited-prospect-evidence__preview-backdrop {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(0, 0, 0, 0.45);
}

.inherited-prospect-evidence__preview {
  width: 100%;
  max-width: 42rem;
  max-height: 90vh;
  overflow: auto;
  background: #fff;
  border-radius: 0.75rem;
}

.inherited-prospect-evidence__preview-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.75rem 1rem;
  border-bottom: 1px solid #f1f5f9;
}

.inherited-prospect-evidence__preview-head h4 {
  margin: 0;
  font-size: 14px;
  font-weight: 600;
}

.inherited-prospect-evidence__preview-close {
  border: 0;
  background: transparent;
  cursor: pointer;
  color: #94a3b8;
  font-size: 1rem;
  line-height: 1;
  padding: 0.25rem;
}

.inherited-prospect-evidence__preview-img {
  display: block;
  width: 100%;
  max-height: 70vh;
  object-fit: contain;
  background: #0f172a;
}
</style>
