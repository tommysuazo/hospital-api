<script setup>
import { Head, Link } from '@inertiajs/vue3'
import { ArrowLeft } from '@lucide/vue'
import ResultDetails from '../../../Components/medical-results/ResultDetails.vue'
import ClientPortalLayout from '../../../Layouts/ClientPortalLayout.vue'

defineOptions({ layout: ClientPortalLayout })
defineProps({ result: { type: Object, required: true } })
</script>

<template>
  <Head title="Resultado médico" />
  <section class="medical-results">
    <header class="medical-results__heading">
      <div><Link href="/portal/medical-results" class="medical-results__back"><ArrowLeft :size="16" /> Resultados médicos</Link><h1>{{ result.title }}</h1></div>
    </header>
    <ResultDetails :result="result" />
  </section>
</template>
