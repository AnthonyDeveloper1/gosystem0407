<script setup>
defineProps({
  compact: { type: Boolean, default: true },
  emptyText: { type: String, default: 'Sin registros' },
  empty: { type: Boolean, default: false },
})
</script>

<template>
  <div class="go-table-wrap">
    <div class="overflow-x-auto">
      <table :class="['go-table', compact && 'compact-table']">
        <slot name="head" />
        <tbody v-if="!empty">
          <slot />
        </tbody>
        <tbody v-else>
          <tr>
            <td class="go-table__empty" colspan="99">{{ emptyText }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.go-table-wrap {
  border-radius: 0.5rem;
  overflow: hidden;
}

.go-table__empty {
  text-align: center;
  padding: 1.5rem 0.75rem !important;
  font-size: 0.8125rem;
  color: var(--isp-text-muted);
}
</style>
