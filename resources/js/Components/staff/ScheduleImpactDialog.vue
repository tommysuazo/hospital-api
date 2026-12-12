<script setup>
import { Link } from '@inertiajs/vue3'
import StaffConfirmationDialog from './StaffConfirmationDialog.vue'
import { dateLabel } from '../../Utils/scheduleCopy'

defineProps({
  appointments: Array,
  copy: { type: Object, required: true },
  locale: { type: String, required: true },
  confirmationTitle: String,
  confirmationMessage: String,
})
const open = defineModel({ type: Boolean, required: true })
const emit = defineEmits(['confirm'])
</script>

<template>
  <StaffConfirmationDialog
    v-if="appointments?.length || confirmationTitle"
    v-model:open="open"
    :title="appointments?.length ? copy.affectedTitle + ' (' + appointments.length + ')' : confirmationTitle"
    :message="appointments?.length ? copy.affectedMessage : confirmationMessage"
    :confirm-label="copy.confirm"
    :cancel-label="copy.cancel"
    @confirm="emit('confirm')"
  >
    <ul v-if="appointments?.length" class="staff-schedule-impact">
      <li v-for="appointment in appointments" :key="appointment.uuid">
        <span>{{ dateLabel(appointment.date, locale, { dateStyle: 'medium' }) }}</span>
        <Link v-if="appointment.url" :href="appointment.url">{{ copy.turn }} #{{ appointment.turn }}</Link>
        <strong v-else>{{ copy.turn }} #{{ appointment.turn }}</strong>
      </li>
    </ul>
  </StaffConfirmationDialog>
</template>
