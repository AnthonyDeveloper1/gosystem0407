<script setup>
import ModuleHeader from '@/components/ui/ModuleHeader.vue'
</script>

<template>
  <div class="page-content">
    <ModuleHeader
      eyebrow="Atención al cliente"
      title="Tickets"
      subtitle="Módulo en preparación. Los permisos y la ruta ya están habilitados para el rol atención al cliente."
    />

    <div class="section-card">
      <div class="card-compact__body space-y-3 text-sm text-gray-600">
        <p>
          Aún no existe un backend de tickets (crear, asignar técnicos, cambiar estados).
          Cuando se implemente, este menú conectará con la API correspondiente.
        </p>
        <ul class="list-disc pl-5 space-y-1">
          <li>Crear tickets por cliente</li>
          <li>Listar y dar seguimiento</li>
          <li>Asignar a técnicos (si el catálogo de técnicos está disponible)</li>
        </ul>
      </div>
    </div>
  </div>
</template>
