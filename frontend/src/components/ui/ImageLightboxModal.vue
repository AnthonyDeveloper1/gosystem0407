<script setup>
defineProps({
  open: { type: Boolean, default: false },
  src: { type: String, default: '' },
  title: { type: String, default: 'Vista previa' },
})

defineEmits(['close'])
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open && src"
      class="image-lightbox"
      role="dialog"
      aria-modal="true"
      @click.self="$emit('close')"
    >
      <div class="image-lightbox__panel">
        <header class="image-lightbox__head">
          <h3 class="image-lightbox__title">{{ title }}</h3>
          <button type="button" class="image-lightbox__close" aria-label="Cerrar" @click="$emit('close')">
            ✕
          </button>
        </header>
        <div class="image-lightbox__body">
          <img :src="src" :alt="title" class="image-lightbox__img" />
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.image-lightbox {
  position: fixed;
  inset: 0;
  z-index: 80;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(15, 23, 42, 0.72);
}

.image-lightbox__panel {
  width: min(100%, 24rem);
  max-height: 90vh;
  display: flex;
  flex-direction: column;
  border-radius: 0.75rem;
  overflow: hidden;
  background: #fff;
  box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35);
}

.image-lightbox__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.5rem 0.75rem;
  border-bottom: 1px solid #e5e7eb;
}

.image-lightbox__title {
  margin: 0;
  font-size: 0.75rem;
  font-weight: 700;
  color: #111827;
}

.image-lightbox__close {
  width: 1.75rem;
  height: 1.75rem;
  border: none;
  border-radius: 9999px;
  background: #f3f4f6;
  color: #374151;
  font-size: 0.75rem;
  cursor: pointer;
}

.image-lightbox__body {
  padding: 0.5rem;
  overflow: auto;
  background: #111827;
}

.image-lightbox__img {
  display: block;
  width: 100%;
  height: auto;
  max-height: 70vh;
  object-fit: contain;
  margin: 0 auto;
}
</style>
