<script setup>
import { useForm } from '@inertiajs/vue3'
import { Save } from '@lucide/vue'
import { computed, watch } from 'vue'
import DatePicker from '../../../Components/DatePicker.vue'
import DoctorAutocomplete from '../../../Components/DoctorAutocomplete.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import ScheduleImpactDialog from '../../../Components/staff/ScheduleImpactDialog.vue'
import { useScheduleSave } from '../../../Composables/useScheduleSave'

const props = defineProps({
  absence: Object, doctor: Object, initialDate: String, calendarContext: Object,
  today: String, doctors: Array, copy: Object, locale: String,
})
const emit = defineEmits(['cancel', 'saved', 'busy'])
const form = useForm({
  doctor_uuid: props.doctor?.uuid ?? '',
  type: props.absence?.type ?? 'day',
  starts_on: props.absence?.startsOn ?? props.initialDate ?? '',
  ends_on: props.absence?.endsOn ?? '',
  start_time: props.absence?.startTime ?? '',
  end_time: props.absence?.endTime ?? '',
  reason: props.absence?.reason ?? '',
})
const { checking, open, impact, review, confirm } = useScheduleSave(form, props.copy.networkError, { requireConfirmation: true })
const busy = computed(() => form.processing || checking.value)
const typeOptions = computed(() => ['day', 'period', 'partial'].map(value => ({ label: props.copy[value], value })))

watch(busy, value => emit('busy', value))

function save() {
  const { doctor_uuid, type, starts_on, ends_on, start_time, end_time, reason } = form
  const payload = {
    type, starts_on, reason,
    ...(props.absence ? {} : { doctor_uuid }),
    ...(type === 'period' ? { ends_on } : {}),
    ...(type === 'partial' ? { start_time, end_time } : {}),
    ...(props.calendarContext ? { calendar: props.calendarContext } : {}),
  }
  const url = '/staff/schedules/absences' + (props.absence ? '/' + props.absence.id : '')
  review(url, props.absence ? 'put' : 'post', payload, () => emit('saved'))
}
</script>

<template>
  <form class="staff-form-section staff-absence-form" :aria-busy="busy" @submit.prevent="save">
    <p v-for="(error, field) in form.errors" :key="field" class="staff-feedback staff-feedback--error" role="alert">{{ error }}</p>
    <div class="staff-form-grid">
      <DoctorAutocomplete v-if="!absence && !doctor" v-model="form.doctor_uuid" class="staff-field" input-id="absence-doctor" :doctors="doctors" :disabled="busy" required />
      <label v-else class="staff-field"><span>{{ copy.doctor }}</span><input :value="(absence?.doctor ?? doctor).name || copy.noLinkedAccount" readonly /></label>
      <SelectDropdown v-model="form.type" class="staff-field" trigger-id="absence-type" :label="copy.type" :options="typeOptions" :disabled="busy" />
      <div class="staff-field">
        <label for="absence-start-date">{{ form.type === 'period' ? copy.dateFrom : copy.date }}</label>
        <DatePicker trigger-id="absence-start-date" trigger-class="staff-date-trigger" :value="form.starts_on"
          :minimum-date="absence ? '' : today" :allow-past="Boolean(absence)" :disabled="busy" @change="form.starts_on = $event" />
      </div>
      <div v-if="form.type === 'period'" class="staff-field">
        <label for="absence-end-date">{{ copy.dateTo }}</label>
        <DatePicker trigger-id="absence-end-date" trigger-class="staff-date-trigger" :value="form.ends_on"
          :minimum-date="form.starts_on || (absence ? '' : today)" :allow-past="Boolean(absence)" :disabled="busy" @change="form.ends_on = $event" />
      </div>
      <label v-if="form.type === 'partial'" class="staff-field"><span>{{ copy.start }}</span><input v-model="form.start_time" type="time" :disabled="busy" required /></label>
      <label v-if="form.type === 'partial'" class="staff-field"><span>{{ copy.end }}</span><input v-model="form.end_time" type="time" :disabled="busy" required /></label>
      <label class="staff-field staff-field--wide"><span>{{ copy.reason }}</span><textarea v-model.trim="form.reason" maxlength="1000" :disabled="busy" required /></label>
    </div>
    <div class="staff-schedule-form__actions">
      <button type="submit" class="staff-primary-action" :disabled="busy"><Save :size="16" aria-hidden="true" /> {{ busy ? copy.saving : copy.save }}</button>
      <button type="button" class="staff-secondary-action" :disabled="busy" @click="emit('cancel')">{{ copy.cancel }}</button>
    </div>
  </form>
  <ScheduleImpactDialog v-model="open" :appointments="impact" :copy="copy" :locale="locale"
    :confirmation-title="absence ? copy.confirmEditTitle : copy.confirmRegisterTitle"
    :confirmation-message="absence ? copy.confirmEditMessage : copy.confirmRegisterMessage" @confirm="confirm" />
</template>
