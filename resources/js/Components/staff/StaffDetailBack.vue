<script setup>
import { router } from '@inertiajs/vue3'
import { ArrowLeft } from '@lucide/vue'
import { useStaffPreviousPage } from '../../Composables/useStaffNavigation'
import '../../../css/staff-detail.css'

const props = defineProps({ fallback: { type: String, required: true } })
const previousPage = useStaffPreviousPage()

function goBack(event) {
  if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return

  event.preventDefault()
  if (previousPage.value) window.history.back()
  else router.visit(props.fallback)
}
</script>

<template>
  <a :href="previousPage || fallback" class="staff-detail-back" @click="goBack">
    <ArrowLeft :size="16" aria-hidden="true" /> Volver
  </a>
</template>
