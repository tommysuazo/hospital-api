<script setup>
import { Head } from '@inertiajs/vue3'
import ResultList from '../../../Components/medical-results/ResultList.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })
const props = defineProps({ results: Object, filters: Object, viewableResults: Array, canCreate: Boolean, status: String })
</script>

<template>
  <Head title="Listado de resultados médicos" />
  <ResultList v-bind="props" staff />
</template>
