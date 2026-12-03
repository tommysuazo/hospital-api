<script setup>
import { Head } from '@inertiajs/vue3'
import ResultList from '../../../Components/medical-results/ResultList.vue'
import ClientPortalLayout from '../../../Layouts/ClientPortalLayout.vue'

defineOptions({ layout: ClientPortalLayout })
defineProps({ results: Object, filters: Object })
</script>

<template>
  <Head title="Resultados médicos" />
  <ResultList :results="results" :filters="filters" />
</template>
