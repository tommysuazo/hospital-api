<script setup>
import { CalendarX, Pencil, Trash2 } from '@lucide/vue'
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue'
import { useAbsenceCancellation } from '../../../Composables/useAbsenceCancellation'
import AbsenceForm from './AbsenceForm.vue'
import '../../../../css/staff-confirmation.css'

const props = defineProps({ doctor: Object, absenceId: Number, calendarContext: Object, today: String, copy: Object, locale: String })
const emit = defineEmits(['close'])
const dialog = ref(null)
const titleId = useId()
const absence = ref(null)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const request = new AbortController()
const { cancelling, cancelAbsence } = useAbsenceCancellation(props.copy)
const busy = computed(() => loading.value || saving.value || cancelling.value)
const title = computed(() => {
  if (absence.value) return props.copy.editAbsence

  return props.absenceId ? props.copy.manageQuestion : props.copy.registerQuestion
})

onMounted(() => dialog.value.showModal())
onBeforeUnmount(() => {
  request.abort()
  dialog.value?.close()
})

function close() {
  if (!busy.value) emit('close')
}

async function edit() {
  error.value = ''
  loading.value = true
  try {
    const response = await fetch('/staff/schedules/absences/' + props.absenceId + '/edit', {
      headers: { Accept: 'application/json' },
      signal: request.signal,
    })
    if (!response.ok) throw new Error()

    absence.value = (await response.json()).absence
  } catch {
    if (!request.signal.aborted) error.value = props.copy.networkError
  } finally {
    loading.value = false
  }
}

function remove() {
  error.value = ''
  cancelAbsence(props.absenceId, {
    calendar: props.calendarContext,
    onSuccess: () => emit('close'),
    onError: errors => { error.value = errors.schedule || props.copy.networkError },
  })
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
      <template v-if="absenceId && !absence">
        <p>{{ doctor.name }}</p>
        <p v-if="loading" role="status">{{ copy.loading }}</p>
        <div class="staff-calendar-absence-dialog__actions">
          <button type="button" class="staff-secondary-action" autofocus :disabled="busy" @click="close">{{ copy.close }}</button>
          <button type="button" class="staff-secondary-action" :disabled="busy" @click="edit"><Pencil :size="16" aria-hidden="true" /> {{ copy.edit }}</button>
          <button type="button" class="staff-secondary-action staff-detail-action--danger" :disabled="busy" @click="remove"><Trash2 :size="16" aria-hidden="true" /> {{ copy.cancelAbsence }}</button>
        </div>
      </template>
      <AbsenceForm v-else :absence="absence" :doctor="doctor" :today="today"
        :initial-date="calendarContext.date >= today ? calendarContext.date : ''" :calendar-context="calendarContext"
        :copy="copy" :locale="locale" @busy="saving = $event" @saved="emit('close')" @cancel="close" />
    </div>
  </dialog>
</template>
