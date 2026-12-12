<script setup>
import { Head } from '@inertiajs/vue3'
import { CircleCheck } from '@lucide/vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import ScheduleCalendar from './ScheduleCalendar.vue'
import { scheduleCopy } from '../../../Utils/scheduleCopy'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-schedules.css'

defineOptions({ layout: StaffLayout })

defineProps({
  filters: Object, calendar: Object, canManageAbsences: Boolean,
  doctorOptions: Array, medicalAreas: Array, status: String,
})
const copy = scheduleCopy.es
const locale = 'es-DO'
</script>

<template>
  <Head :title="copy.calendar" />
  <section class="staff-schedules">
    <header class="staff-page-heading staff-page-heading--list"><h1>{{ copy.calendar }}</h1></header>
    <p v-if="status" class="staff-feedback staff-feedback--success" role="status"><CircleCheck :size="18" aria-hidden="true" />{{ status }}</p>
    <ScheduleCalendar :calendar="calendar" :filters="filters" :doctors="doctorOptions" :can-manage-absences="canManageAbsences"
      :areas="medicalAreas" :copy="copy" :locale="locale" />
  </section>
</template>
