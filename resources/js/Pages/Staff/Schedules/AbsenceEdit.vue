<script setup>
import { Head, router } from '@inertiajs/vue3'
import { computed } from 'vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { scheduleCopy } from '../../../Utils/scheduleCopy'
import AbsenceForm from './AbsenceForm.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-schedules.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({ absence: Object, today: String, doctorOptions: Array, backUrl: String })
const copy = scheduleCopy.es
const title = computed(() => props.absence ? copy.editAbsence : copy.newAbsence)
</script>

<template>
  <Head :title="title" />
  <StaffDetailBack :href="backUrl" />
  <header class="staff-page-heading staff-page-heading--actions"><h1>{{ title }}</h1></header>
  <AbsenceForm :absence="absence" :today="today" :doctors="doctorOptions" :copy="copy" locale="es-DO" @cancel="router.visit(backUrl)" />
</template>
