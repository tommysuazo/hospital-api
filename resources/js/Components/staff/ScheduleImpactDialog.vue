<script setup>
import { Link } from '@inertiajs/vue3'
import StaffConfirmationDialog from './StaffConfirmationDialog.vue'
import { dateLabel } from '../../Utils/scheduleCopy'
import { formatScheduleTime } from '../../Utils/doctorSchedule'

defineProps({
  appointments: Array,
  copy: { type: Object, required: true },
  locale: { type: String, required: true },
})
const open = defineModel({ type: Boolean, required: true })
const emit = defineEmits(['confirm'])
</script>

<template>
  <StaffConfirmationDialog
    v-if="appointments?.length"
    v-model:open="open"
    :title="copy.affectedTitle + ' (' + appointments.length + ')'"
    :message="copy.affectedMessage"
    :confirm-label="copy.confirm"
    :cancel-label="copy.cancel"
    @confirm="emit('confirm')"
  >
    <ul class="staff-schedule-impact">
      <li v-for="appointment in appointments" :key="appointment.uuid">
        <span>{{ dateLabel(appointment.date, locale, { dateStyle: 'medium' }) }} · {{ appointment.time ? formatScheduleTime(appointment.time, locale) : copy.noTime }}</span>
        <Link v-if="appointment.url" :href="appointment.url">{{ copy.turn }} #{{ appointment.turn }}</Link>
        <strong v-else>{{ copy.turn }} #{{ appointment.turn }}</strong>
      </li>
    </ul>
  </StaffConfirmationDialog>
</template>
