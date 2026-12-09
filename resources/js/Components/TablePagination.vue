<script setup>
import { ChevronLeft, ChevronRight } from '@lucide/vue'
import { computed } from 'vue'
import '../../css/table-pagination.css'

const props = defineProps({
  currentPage: { type: Number, required: true },
  lastPage: { type: Number, required: true },
  label: { type: String, default: 'Paginación' },
  english: Boolean,
})

const emit = defineEmits(['change'])
const finalPage = computed(() => Math.max(1, props.lastPage))
const pages = computed(() => {
  const last = finalPage.value
  if (last <= 7) return Array.from({ length: last }, (_, index) => index + 1)

  const start = Math.max(2, Math.min(props.currentPage - 1, last - 3))
  return [
    1,
    ...(start > 2 ? ['before'] : []),
    start, start + 1, start + 2,
    ...(start + 2 < last - 1 ? ['after'] : []),
    last,
  ]
})

function selectPage(page) {
  if (page >= 1 && page <= finalPage.value && page !== props.currentPage) {
    emit('change', page)
  }
}
</script>

<template>
  <nav class="table-pagination" :aria-label="label">
    <button
      type="button"
      :aria-label="english ? 'Previous page' : 'Página anterior'"
      :disabled="currentPage <= 1"
      @click="selectPage(Math.min(currentPage - 1, finalPage))"
    ><ChevronLeft :size="16" aria-hidden="true" /></button>
    <template v-for="page in pages" :key="page">
      <button
        v-if="typeof page === 'number'"
        type="button"
        :aria-label="(english ? 'Page ' : 'Página ') + page"
        :aria-current="page === currentPage ? 'page' : undefined"
        @click="selectPage(page)"
      >{{ page }}</button>
      <span v-else class="table-pagination__gap" aria-hidden="true">…</span>
    </template>
    <button
      type="button"
      :aria-label="english ? 'Next page' : 'Página siguiente'"
      :disabled="currentPage >= finalPage"
      @click="selectPage(currentPage + 1)"
    ><ChevronRight :size="16" aria-hidden="true" /></button>
  </nav>
</template>
