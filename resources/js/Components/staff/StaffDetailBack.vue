<script setup>
import { Link } from '@inertiajs/vue3'
import { ArrowLeft } from '@lucide/vue'
import '../../../css/staff-detail.css'

defineProps({ href: { type: String, required: true } })
</script>

<template>
  <Link :href="href" class="staff-detail-back">
    <ArrowLeft :size="16" aria-hidden="true" /> Volver
  </Link>
</template>
