<script setup>
import { Link, router, usePage } from '@inertiajs/vue3'
import { CalendarX, Eye, Plus, RotateCcw, Search } from '@lucide/vue'
import { computed, reactive, ref } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import DatePicker from '../../../Components/DatePicker.vue'
import DoctorAutocomplete from '../../../Components/DoctorAutocomplete.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import StaffDoctorCell from '../../../Components/staff/StaffDoctorCell.vue'
import { useTableSort } from '../../../Composables/useTableSort'
import { absenceStatusClass, formatAbsenceTime } from '../../../Utils/doctorSchedule'
import { dateLabel } from '../../../Utils/scheduleCopy'
import AbsenceForm from './AbsenceForm.vue'
import '../../../../css/staff-doctors.css'

const props = defineProps({ absences: Object, today: String, filters: Object, doctors: Array, canManage: Boolean, copy: Object, locale: String })
const page = usePage()
const blankFilters = { doctor: '', status: '', date_from: '', date_to: '' }
const draft = reactive({ ...blankFilters, ...props.filters })
const showForm = ref(false)
const loading = ref(false)
const { sort, changeSort } = useTableSort(() => props.filters, visit)
const stateOptions = computed(() => [{ label: props.copy.allStates, value: '' }, ...['scheduled', 'ongoing', 'finished'].map(value => ({ label: props.copy[value], value }))])
const columns = computed(() => [
  { key: 'doctor', label: props.copy.doctor, sortable: true },
  { key: 'type', label: props.copy.type, sortable: true },
  { key: 'startsOn', label: props.copy.dateFrom, sortable: true },
  { key: 'endsOn', label: props.copy.dateTo, sortable: true },
  { key: 'time', label: props.copy.absenceHours, sortable: true },
  { key: 'status', label: props.copy.state, sortable: true },
  { key: 'actions', label: props.copy.actions, class: 'staff-doctor-table__actions' },
])

function dateText(date) {
  return dateLabel(date, props.locale, { day: '2-digit', month: '2-digit', year: 'numeric' })
}

function visit(data, options = {}) {
  router.get('/staff/schedules', {
    tab: 'absences', ...Object.fromEntries(Object.entries(data).filter(([, value]) => value !== '' && value != null)),
  }, {
    preserveState: true, preserveScroll: true, replace: true, only: ['filters', 'absences'],
    onStart: () => { loading.value = true },
    onFinish: () => {
      loading.value = false
      options.onFinish?.()
    },
  })
}

function filter() {
  const { doctor, status, date_from, date_to } = draft
  const { column, direction } = sort.value
  visit({ doctor, status, date_from, date_to, ...(column ? { sort: column, direction } : {}) })
}

function reset() {
  Object.assign(draft, blankFilters)
  filter()
}

function afterSave() {
  showForm.value = false
  Object.assign(draft, blankFilters)
}
</script>

<template>
  <div v-if="canManage" class="staff-schedule-section-heading">
    <button type="button" class="staff-primary-action" @click="showForm = true"><Plus :size="17" aria-hidden="true" /> {{ copy.newAbsence }}</button>
  </div>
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

  <AbsenceForm v-if="showForm && canManage" :today="today" :doctors="doctors" :copy="copy" :locale="locale" @cancel="showForm = false" @saved="afterSave" />

  <article class="staff-panel" :aria-busy="loading">
    <header class="staff-panel__header">
      <h2>{{ copy.absenceList }}</h2>
      <span><strong>{{ absences.meta.total }}</strong> {{ absences.meta.total === 1 ? copy.absenceSingular : copy.absences.toLocaleLowerCase(locale) }}</span>
    </header>
    <p v-if="loading" class="staff-schedule-loading" role="status">{{ copy.loading }}</p>
    <DataTable v-if="absences.data.length" class="staff-doctor-table" :label="copy.absences" :rows="absences.data" :columns="columns"
      :sort="sort" @sort-change="changeSort">
      <template #cell-doctor="{ value: doctor }"><StaffDoctorCell :doctor="doctor" :subtitle="doctor.email ?? ''" /></template>
      <template #cell-type="{ value }">{{ copy[value] }}</template>
      <template #cell-startsOn="{ value }">{{ dateText(value) }}</template>
      <template #cell-endsOn="{ value }">{{ dateText(value) }}</template>
      <template #cell-time="{ row }">{{ formatAbsenceTime(row, locale) }}</template>
      <template #cell-status="{ value }"><span class="staff-status" :class="absenceStatusClass[value]">{{ copy[value] }}</span></template>
      <template #cell-actions="{ row }">
        <Link :href="'/staff/schedules/absences/' + row.id" class="staff-secondary-action staff-secondary-action--compact"><Eye :size="16" aria-hidden="true" /> {{ copy.view }}</Link>
      </template>
    </DataTable>
    <div v-else class="staff-empty"><CalendarX :size="28" aria-hidden="true" /><strong>{{ copy.emptyList }}</strong></div>
    <TablePagination :current-page="absences.meta.current_page" :last-page="absences.meta.last_page" :label="copy.pagination" @change="visit({ ...filters, page: $event })" />
  </article>
</template>
