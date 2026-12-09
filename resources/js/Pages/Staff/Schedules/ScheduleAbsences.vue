<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3'
import { CalendarX, Eye, Pencil, Plus, RotateCcw, Save, Search, Trash2 } from '@lucide/vue'
import { computed, nextTick, reactive, ref } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import DatePicker from '../../../Components/DatePicker.vue'
import DoctorAutocomplete from '../../../Components/DoctorAutocomplete.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import ScheduleImpactDialog from '../../../Components/staff/ScheduleImpactDialog.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
import { useScheduleSave } from '../../../Composables/useScheduleSave'
import { formatScheduleTime } from '../../../Utils/doctorSchedule'
import { dateLabel } from '../../../Utils/scheduleCopy'

const props = defineProps({ absences: Object, today: String, filters: Object, doctors: Array, canManage: Boolean, copy: Object, locale: String })
const page = usePage()
const blankFilters = { doctor: '', status: '', date_from: '', date_to: '' }
const draft = reactive({ ...blankFilters, ...props.filters })
const editing = ref(null)
const view = ref(null)
const showForm = ref(false)
const absenceForm = ref(null)
const loading = ref(false)
const confirmAction = useStaffConfirmation()
const form = useForm({ doctor_uuid: '', type: 'day', starts_on: '', ends_on: '', start_time: '', end_time: '', reason: '' })
const { checking, open, impact, review, confirm } = useScheduleSave(form, props.copy.networkError)
const busy = computed(() => form.processing || checking.value)
const typeOptions = computed(() => ['day', 'period', 'partial'].map(value => ({ label: props.copy[value], value })))
const stateOptions = computed(() => [{ label: props.copy.allStates, value: '' }, ...['scheduled', 'ongoing', 'finished'].map(value => ({ label: props.copy[value], value }))])
const columns = computed(() => [
  { key: 'doctor', label: props.copy.doctor }, { key: 'room', label: props.copy.room },
  { key: 'type', label: props.copy.type }, { key: 'startsOn', label: props.copy.dateFrom },
  { key: 'endsOn', label: props.copy.dateTo }, { key: 'time', label: props.copy.absenceHours },
  { key: 'reason', label: props.copy.reason }, { key: 'status', label: props.copy.state },
  { key: 'actions', label: props.copy.actions },
])

function dateText(date) {
  return dateLabel(date, props.locale, { day: '2-digit', month: '2-digit', year: 'numeric' })
}

function timeText(row) {
  return row.startTime ? formatScheduleTime(row.startTime, props.locale) + ' – ' + formatScheduleTime(row.endTime, props.locale) : '—'
}

function visit(data) {
  router.get('/staff/schedules', {
    tab: 'absences', ...Object.fromEntries(Object.entries(data).filter(([, value]) => value !== '' && value != null)),
  }, {
    preserveState: true, preserveScroll: true, replace: true, only: ['filters', 'absences'],
    onStart: () => { loading.value = true },
    onFinish: () => { loading.value = false },
  })
}

function filter() {
  const { doctor, status, date_from, date_to } = draft
  visit({ doctor, status, date_from, date_to })
}

function reset() {
  Object.assign(draft, blankFilters)
  filter()
}

function openForm(row = null) {
  view.value = null
  editing.value = row
  form.resetAndClearErrors()
  if (row) {
    Object.assign(form, { type: row.type, starts_on: row.startsOn, ends_on: row.endsOn, start_time: row.startTime ?? '', end_time: row.endTime ?? '', reason: row.reason ?? '' })
  }
  showForm.value = true
  nextTick(() => absenceForm.value?.scrollIntoView({ block: 'start' }))
}

function openDetail(row) {
  showForm.value = false
  view.value = row
  nextTick(() => document.getElementById('schedule-absence-detail')?.scrollIntoView({ block: 'start' }))
}

function save() {
  const { doctor_uuid, type, starts_on, ends_on, start_time, end_time, reason } = form
  const payload = {
    type, starts_on, reason,
    ...(editing.value ? {} : { doctor_uuid }),
    ...(type === 'period' ? { ends_on } : {}),
    ...(type === 'partial' ? { start_time, end_time } : {}),
  }
  const url = '/staff/schedules/absences' + (editing.value ? '/' + editing.value.id : '')
  review(url, editing.value ? 'put' : 'post', payload, () => { showForm.value = false; Object.assign(draft, blankFilters) })
}

async function cancelAbsence(row) {
  if (!await confirmAction({ title: props.copy.cancelAbsence, message: props.copy.confirmCancel,
    cancelLabel: props.copy.close, confirmLabel: props.copy.cancelAbsence, variant: 'danger', icon: Trash2 })) return
  router.delete('/staff/schedules/absences/' + row.id, { preserveScroll: true, onSuccess: () => { view.value = null; Object.assign(draft, blankFilters) } })
}
</script>

<template>
  <div class="staff-schedule-section-heading">
    <h2>{{ copy.absences }}</h2>
    <button v-if="canManage" type="button" class="staff-primary-action" @click="openForm()"><Plus :size="17" aria-hidden="true" /> {{ copy.newAbsence }}</button>
  </div>
  <p v-if="page.props.errors?.schedule && !showForm" class="staff-feedback staff-feedback--error" role="alert">{{ page.props.errors.schedule }}</p>
  <form class="staff-appointment-filters staff-schedule-filters staff-schedule-filters--absences" @submit.prevent="filter">
    <DoctorAutocomplete v-model="draft.doctor" class="staff-field" input-id="absence-filter-doctor" :doctors="doctors" />
    <SelectDropdown v-model="draft.status" class="staff-field" trigger-id="absence-filter-state" :label="copy.state" :options="stateOptions" />
    <div v-for="[key, label] in [['date_from', copy.dateFrom], ['date_to', copy.dateTo]]" :key="key" class="staff-field">
      <label :for="'absence-filter-' + key">{{ label }}</label>
      <DatePicker :trigger-id="'absence-filter-' + key" :value="draft[key]" trigger-class="staff-date-trigger" allow-past clearable @change="draft[key] = $event" />
      <small v-if="page.props.errors?.[key]">{{ page.props.errors[key] }}</small>
    </div>
    <div class="staff-appointment-filters__actions">
      <button type="submit" :disabled="loading"><Search :size="15" aria-hidden="true" /> {{ copy.filter }}</button>
      <button type="button" :disabled="loading" @click="reset"><RotateCcw :size="15" aria-hidden="true" /> {{ copy.clear }}</button>
    </div>
  </form>
  <StaffDetailCard v-if="view" id="schedule-absence-detail" class="staff-absence-detail" :title="copy.detail" :icon="CalendarX">
    <dl>
      <div v-for="[label, value] in [[copy.doctor, view.doctor], [copy.room, view.room], [copy.type, copy[view.type]], [copy.dateFrom, dateText(view.startsOn)],
        [copy.dateTo, dateText(view.endsOn)], [copy.absenceHours, timeText(view)], [copy.reason, view.reason], [copy.state, copy[view.status]]]" :key="label">
        <dt>{{ label }}</dt><dd>{{ value || '—' }}</dd>
      </div>
    </dl>
    <button type="button" class="staff-secondary-action staff-secondary-action--compact" @click="view = null">{{ copy.close }}</button>
  </StaffDetailCard>

  <form v-if="showForm" ref="absenceForm" class="staff-form-section staff-absence-form" @submit.prevent="save">
    <h2>{{ editing ? copy.editAbsence : copy.newAbsence }}</h2>
    <p v-for="(error, field) in form.errors" :key="field" class="staff-feedback staff-feedback--error" role="alert">{{ error }}</p>
    <div class="staff-form-grid">
      <DoctorAutocomplete v-if="!editing" v-model="form.doctor_uuid" class="staff-field" input-id="absence-doctor" :doctors="doctors" :disabled="busy" required />
      <label v-else class="staff-field"><span>{{ copy.doctor }}</span><input :value="editing.doctor" readonly /></label>
      <SelectDropdown v-model="form.type" class="staff-field" trigger-id="absence-type" :label="copy.type" :options="typeOptions" :disabled="busy" />
      <div class="staff-field">
        <label for="absence-start-date">{{ form.type === 'period' ? copy.dateFrom : copy.date }}</label>
        <DatePicker trigger-id="absence-start-date" trigger-class="staff-date-trigger" :value="form.starts_on"
          :minimum-date="editing ? '' : today" :allow-past="Boolean(editing)" :disabled="busy" @change="form.starts_on = $event" />
      </div>
      <div v-if="form.type === 'period'" class="staff-field">
        <label for="absence-end-date">{{ copy.dateTo }}</label>
        <DatePicker trigger-id="absence-end-date" trigger-class="staff-date-trigger" :value="form.ends_on"
          :minimum-date="form.starts_on || (editing ? '' : today)" :allow-past="Boolean(editing)" :disabled="busy" @change="form.ends_on = $event" />
      </div>
      <label v-if="form.type === 'partial'" class="staff-field"><span>{{ copy.start }}</span><input v-model="form.start_time" type="time" :disabled="busy" required /></label>
      <label v-if="form.type === 'partial'" class="staff-field"><span>{{ copy.end }}</span><input v-model="form.end_time" type="time" :disabled="busy" required /></label>
      <label class="staff-field staff-field--wide"><span>{{ copy.reason }}</span><textarea v-model.trim="form.reason" maxlength="1000" :disabled="busy" required /></label>
    </div>
    <div class="staff-schedule-form__actions">
      <button type="submit" class="staff-primary-action" :disabled="busy"><Save :size="16" aria-hidden="true" /> {{ busy ? copy.saving : copy.save }}</button>
      <button type="button" class="staff-secondary-action" :disabled="busy" @click="showForm = false">{{ copy.cancel }}</button>
    </div>
  </form>

  <article class="staff-panel" :aria-busy="loading">
    <p v-if="loading" class="staff-schedule-loading" role="status">{{ copy.loading }}</p>
    <DataTable v-if="absences.data.length" class="staff-absences-table" :label="copy.absences" :rows="absences.data" :columns="columns">
      <template #cell-type="{ value }">{{ copy[value] }}</template>
      <template #cell-startsOn="{ value }">{{ dateText(value) }}</template>
      <template #cell-endsOn="{ value }">{{ dateText(value) }}</template>
      <template #cell-time="{ row }">{{ timeText(row) }}</template>
      <template #cell-status="{ value }"><span class="staff-schedule-tag" :class="{ 'staff-schedule-tag--consulting': value === 'ongoing', 'staff-schedule-tag--selected': value === 'scheduled' }">{{ copy[value] }}</span></template>
      <template #cell-actions="{ row }">
        <div class="staff-schedule-table-actions">
          <button type="button" class="staff-secondary-action staff-secondary-action--compact" @click="openDetail(row)"><Eye :size="16" aria-hidden="true" /> {{ copy.view }}</button>
          <button v-if="canManage" type="button" class="staff-secondary-action staff-schedule-icon-button" :aria-label="copy.edit" @click="openForm(row)"><Pencil :size="16" aria-hidden="true" /></button>
          <button v-if="canManage" type="button" class="staff-secondary-action staff-schedule-icon-button" :aria-label="copy.cancelAbsence" @click="cancelAbsence(row)"><Trash2 :size="16" aria-hidden="true" /></button>
        </div>
      </template>
    </DataTable>
    <div v-else class="staff-empty"><CalendarX :size="28" aria-hidden="true" /><strong>{{ copy.emptyList }}</strong></div>
    <TablePagination :current-page="absences.meta.current_page" :last-page="absences.meta.last_page" :label="copy.pagination" @change="visit({ ...filters, page: $event })" />
  </article>
  <ScheduleImpactDialog v-model="open" :appointments="impact" :copy="copy" :locale="locale" @confirm="confirm" />
</template>
