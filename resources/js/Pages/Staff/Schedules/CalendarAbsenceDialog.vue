<script setup>
import { CalendarX, Pencil, Trash2 } from '@lucide/vue'
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue'
import StaffDoctorCell from '../../../Components/staff/StaffDoctorCell.vue'
import { useAbsenceCancellation } from '../../../Composables/useAbsenceCancellation'
import { absenceStatusClass, formatAbsenceTime, formatScheduleTime } from '../../../Utils/doctorSchedule'
import { dateLabel } from '../../../Utils/scheduleCopy'
import AbsenceForm from './AbsenceForm.vue'
import '../../../../css/staff-confirmation.css'

const props = defineProps({
  doctor: Object,
  periods: { type: Array, default: () => [] },
  canManage: Boolean,
  calendarContext: Object,
  today: String,
  copy: Object,
  locale: String,
})
const emit = defineEmits(['close'])
const dialog = ref(null)
const titleId = useId()
const absences = ref([])
const editingAbsence = ref(null)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const request = new AbortController()
const { cancelling, cancelAbsence } = useAbsenceCancellation(props.copy)
const hasAbsences = computed(() => props.periods.length > 0)
const busy = computed(() => saving.value || cancelling.value)
const title = computed(() => {
  if (editingAbsence.value) return props.copy.editAbsence

  return hasAbsences.value ? props.copy.detail : props.copy.registerQuestion
})

onMounted(() => {
  dialog.value.showModal()
  if (hasAbsences.value) loadDetails()
})
onBeforeUnmount(() => {
  request.abort()
  dialog.value?.close()
})

function close() {
  if (!busy.value) emit('close')
}

async function loadDetails() {
  error.value = ''
  loading.value = true
  try {
    const results = await Promise.all(props.periods.map(async ({ id }) => {
      const response = await fetch('/staff/schedules/absences/' + id, {
        headers: { Accept: 'application/json' },
        signal: request.signal,
      })
      if (!response.ok) throw new Error()

      return (await response.json()).absence
    }))
    if (!request.signal.aborted) absences.value = results
  } catch {
    if (!request.signal.aborted) error.value = props.copy.networkError
  } finally {
    loading.value = false
  }
}

function dateText(date) {
  return dateLabel(date, props.locale, { day: '2-digit', month: '2-digit', year: 'numeric' })
}

function affectedHours(id) {
  const period = props.periods.find(period => period.id === id)
  return period.ranges.map(range => formatScheduleTime(range.start, props.locale) + ' – ' + formatScheduleTime(range.end, props.locale)).join(', ')
}

function edit(absence) {
  error.value = ''
  editingAbsence.value = absence
}

function remove(id) {
  error.value = ''
  cancelAbsence(id, {
    calendar: props.calendarContext,
    onSuccess: () => emit('close'),
    onError: errors => { error.value = errors.schedule || props.copy.networkError },
  })
}

function cancelForm() {
  if (editingAbsence.value) editingAbsence.value = null
  else close()
}
</script>

<template>
  <dialog ref="dialog" class="staff-confirmation staff-calendar-absence-dialog" :aria-labelledby="titleId" @cancel.prevent="close" @click.self="close">
    <div class="staff-confirmation__card">
      <header class="staff-confirmation__heading">
        <span class="staff-confirmation__icon"><CalendarX :size="23" aria-hidden="true" /></span>
        <h2 :id="titleId">{{ title }}</h2>
      </header>
      <p v-if="error" class="staff-feedback staff-feedback--error" role="alert">{{ error }}</p>
      <template v-if="hasAbsences && !editingAbsence">
        <StaffDoctorCell class="staff-absence-doctor staff-calendar-absence-dialog__doctor"
          :doctor="absences[0]?.doctor ?? doctor" :subtitle="absences[0]?.doctor.email ?? ''">
          <p v-if="doctor.medicalAreas.length">{{ doctor.medicalAreas.join(', ') }}</p>
          <p class="staff-absence-doctor__room"><span>{{ copy.room }}</span> <strong>{{ absences[0]?.room || doctor.room || '—' }}</strong></p>
        </StaffDoctorCell>
        <p v-if="loading" role="status">{{ copy.loading }}</p>
        <div v-else class="staff-calendar-absence-dialog__records">
          <section v-for="absence in absences" :key="absence.id" class="staff-calendar-absence-dialog__record">
            <dl class="staff-calendar-absence-dialog__fields">
              <div><dt>{{ copy.type }}</dt><dd>{{ copy[absence.type] }}</dd></div>
              <div><dt>{{ copy.state }}</dt><dd><span class="staff-status" :class="absenceStatusClass[absence.status]">{{ copy[absence.status] }}</span></dd></div>
              <div><dt>{{ absence.type === 'period' ? copy.dateFrom : copy.date }}</dt><dd>{{ dateText(absence.startsOn) }}</dd></div>
              <div v-if="absence.type === 'period'"><dt>{{ copy.dateTo }}</dt><dd>{{ dateText(absence.endsOn) }}</dd></div>
              <div v-if="absence.type === 'partial'"><dt>{{ copy.absenceHours }}</dt><dd>{{ formatAbsenceTime(absence, locale) }}</dd></div>
              <div class="staff-calendar-absence-dialog__field--wide"><dt>{{ copy.affectedHours }}</dt><dd>{{ affectedHours(absence.id) }}</dd></div>
              <div class="staff-calendar-absence-dialog__field--wide"><dt>{{ copy.reason }}</dt><dd class="staff-absence-reason">{{ absence.reason || '—' }}</dd></div>
            </dl>
            <div v-if="canManage" class="staff-calendar-absence-dialog__actions">
              <button type="button" class="staff-secondary-action" :disabled="busy" @click="edit(absence)"><Pencil :size="16" aria-hidden="true" /> {{ copy.edit }}</button>
              <button type="button" class="staff-secondary-action staff-detail-action--danger" :disabled="busy" @click="remove(absence.id)"><Trash2 :size="16" aria-hidden="true" /> {{ copy.cancelAbsence }}</button>
            </div>
          </section>
        </div>
        <div class="staff-calendar-absence-dialog__actions">
          <button v-if="error && !absences.length && !loading" type="button" class="staff-secondary-action" @click="loadDetails">{{ copy.retry }}</button>
          <button type="button" class="staff-secondary-action" autofocus :disabled="busy" @click="close">{{ copy.close }}</button>
        </div>
      </template>
      <AbsenceForm v-else :absence="editingAbsence" :doctor="doctor" :today="today"
        :initial-date="calendarContext.date >= today ? calendarContext.date : ''" :calendar-context="calendarContext"
        :copy="copy" :locale="locale" @busy="saving = $event" @saved="emit('close')" @cancel="cancelForm" />
    </div>
  </dialog>
</template>
