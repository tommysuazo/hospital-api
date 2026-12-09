<script setup>
import { Head, Link } from '@inertiajs/vue3'
import { CalendarClock, CalendarDays, CalendarX, CircleCheck } from '@lucide/vue'
import { computed } from 'vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import ScheduleCalendar from './ScheduleCalendar.vue'
import WeeklySchedule from './WeeklySchedule.vue'
import ScheduleAbsences from './ScheduleAbsences.vue'
import { scheduleCopy } from '../../../Utils/scheduleCopy'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-schedules.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  tab: String, today: String, filters: Object, calendar: Object, selectedDoctor: Object, absences: Object,
  canViewSchedules: Boolean, canViewAbsences: Boolean, canManageWeekly: Boolean, canManageAbsences: Boolean,
  doctorOptions: Array, medicalAreas: Array, status: String,
})
const copy = scheduleCopy.es
const locale = 'es-DO'
const tabs = computed(() => [
  ...(props.canViewSchedules ? [['calendar', CalendarDays], ['weekly', CalendarClock]] : []),
  ...(props.canViewAbsences ? [['absences', CalendarX]] : []),
])
</script>

<template>
  <Head :title="copy.title" />
  <section class="staff-schedules">
    <header class="staff-page-heading staff-page-heading--list"><h1>{{ copy.title }}</h1></header>
    <nav class="staff-schedule-tabs" :aria-label="copy.title">
      <Link v-for="[key, icon] in tabs" :key="key" :href="key === 'calendar' ? '/staff/schedules' : '/staff/schedules?tab=' + key"
        :aria-current="tab === key ? 'page' : undefined">
        <component :is="icon" :size="17" aria-hidden="true" /> {{ copy[key] }}
      </Link>
    </nav>
    <p v-if="status" class="staff-feedback staff-feedback--success" role="status"><CircleCheck :size="18" aria-hidden="true" />{{ status }}</p>
    <ScheduleCalendar v-if="tab === 'calendar' && calendar" :calendar="calendar" :filters="filters" :doctors="doctorOptions"
      :areas="medicalAreas" :copy="copy" :locale="locale" />
    <WeeklySchedule v-else-if="tab === 'weekly'" :selected-doctor="selectedDoctor" :doctors="doctorOptions"
      :can-manage="canManageWeekly" :copy="copy" :locale="locale" />
    <ScheduleAbsences v-else-if="absences" :absences="absences" :today="today" :filters="filters" :doctors="doctorOptions"
      :can-manage="canManageAbsences" :copy="copy" :locale="locale" />
  </section>
</template>
