<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { CalendarX, CircleCheck, Eye, Plus, RotateCcw, Search } from '@lucide/vue'
import { reactive, ref } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import DatePicker from '../../../Components/DatePicker.vue'
import DoctorAutocomplete from '../../../Components/DoctorAutocomplete.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import StaffDoctorCell from '../../../Components/staff/StaffDoctorCell.vue'
import { useTableSort } from '../../../Composables/useTableSort'
import { absenceStatusClass, formatAbsenceTime } from '../../../Utils/doctorSchedule'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { dateLabel, scheduleCopy } from '../../../Utils/scheduleCopy'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-doctors.css'
import '../../../../css/staff-schedules.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({ absences: Object, filters: Object, doctorOptions: Array, canManage: Boolean, status: String })
const copy = scheduleCopy.es
const locale = 'es-DO'
const page = usePage()
const blankFilters = { doctor: '', type: '', status: '', date_from: '', date_to: '' }
const draft = reactive({ ...blankFilters, ...props.filters })
const loading = ref(false)
const { sort, changeSort } = useTableSort(() => props.filters, visit)
const typeOptions = [{ label: copy.allTypes, value: '' }, ...['day', 'period', 'partial'].map(value => ({ label: copy[value], value }))]
const stateOptions = [{ label: copy.allStates, value: '' }, ...['scheduled', 'ongoing', 'finished'].map(value => ({ label: copy[value], value }))]
const columns = [
  { key: 'doctor', label: copy.doctor, sortable: true },
  { key: 'type', label: copy.typeColumn, sortable: true },
  { key: 'startsOn', label: copy.dateFrom, sortable: true },
  { key: 'endsOn', label: copy.dateTo, sortable: true },
  { key: 'time', label: copy.scheduleColumn, sortable: true },
  { key: 'status', label: copy.state, sortable: true },
  { key: 'actions', label: copy.actions, class: 'staff-doctor-table__actions' },
]

function dateText(date) {
  return dateLabel(date, locale, { day: '2-digit', month: '2-digit', year: 'numeric' })
}

function visit(data, options = {}) {
  router.get('/staff/schedules/absences', Object.fromEntries(Object.entries(data).filter(([, value]) => value !== '' && value != null)), {
    preserveState: true, preserveScroll: true, replace: true, only: ['filters', 'absences', 'status'],
    onStart: () => { loading.value = true },
    onFinish: () => {
      loading.value = false
      options.onFinish?.()
    },
  })
}

function filter() {
  const { doctor, type, status, date_from, date_to } = draft
  const { column, direction } = sort.value
  visit({ doctor, type, status, date_from, date_to, ...(column ? { sort: column, direction } : {}) })
}

function reset() {
  Object.assign(draft, blankFilters)
  filter()
}
</script>

<template>
  <Head :title="copy.listTitle" />
  <header class="staff-page-heading staff-page-heading--list">
    <h1>{{ copy.listTitle }}</h1>
    <Link v-if="canManage" href="/staff/schedules/absences/create" class="staff-primary-action"><Plus :size="17" aria-hidden="true" /> {{ copy.newAbsence }}</Link>
  </header>
  <p v-if="status" class="staff-feedback staff-feedback--success" role="status"><CircleCheck :size="18" aria-hidden="true" /> {{ status }}</p>
  <form class="staff-appointment-filters staff-schedule-filters staff-schedule-filters--absences" @submit.prevent="filter">
    <DoctorAutocomplete v-model="draft.doctor" class="staff-field" input-id="absence-filter-doctor" :doctors="doctorOptions" />
    <SelectDropdown v-model="draft.type" class="staff-field" trigger-id="absence-filter-type" :label="copy.type" :options="typeOptions" />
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

  <article class="staff-panel" :aria-busy="loading">
    <header class="staff-panel__header">
      <h2>{{ copy.absenceList }}</h2>
      <span><strong>{{ absences.meta.total }}</strong> {{ absences.meta.total === 1 ? copy.absenceSingular : copy.absences.toLocaleLowerCase(locale) }}</span>
    </header>
    <DataTable class="staff-doctor-table" :label="copy.absences" :rows="absences.data" :columns="columns"
      :sort="sort" :loading="loading" :loading-label="copy.loading" @sort-change="changeSort">
      <template #cell-doctor="{ value: doctor }"><StaffDoctorCell :doctor="doctor" :subtitle="doctor.email ?? ''" /></template>
      <template #cell-type="{ value }">{{ copy[value] }}</template>
      <template #cell-startsOn="{ value }">{{ dateText(value) }}</template>
      <template #cell-endsOn="{ value }">{{ dateText(value) }}</template>
      <template #cell-time="{ row }">{{ formatAbsenceTime(row, locale) }}</template>
      <template #cell-status="{ value }"><span class="staff-status" :class="absenceStatusClass[value]">{{ copy[value] }}</span></template>
      <template #cell-actions="{ row }">
        <Link :href="'/staff/schedules/absences/' + row.id" class="staff-secondary-action staff-secondary-action--compact"><Eye :size="16" aria-hidden="true" /> {{ copy.view }}</Link>
      </template>
      <template #empty><div class="staff-empty"><CalendarX :size="28" aria-hidden="true" /><strong>{{ copy.emptyList }}</strong></div></template>
    </DataTable>
    <TablePagination :current-page="absences.meta.current_page" :last-page="absences.meta.last_page" :label="copy.pagination" @change="visit({ ...filters, page: $event })" />
  </article>
</template>
