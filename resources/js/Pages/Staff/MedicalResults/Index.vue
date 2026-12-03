<script setup>
import { Head } from '@inertiajs/vue3'
import ResultList from '../../../Components/medical-results/ResultList.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'

defineOptions({ layout: StaffLayout })
const props = defineProps({ results: Object, filters: Object, canCreate: Boolean, status: String })
</script>

<template>
  <Head title="Resultados médicos" />
  <ResultList v-bind="props" staff />
</template>
