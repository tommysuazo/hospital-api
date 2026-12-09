<script setup>
import { formatScheduleTime } from '../../../Utils/doctorSchedule'
import { computed, reactive } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import {
  CalendarDays, CalendarPlus, CircleCheck, Eye, RotateCcw, Search, UserRound,
} from '@lucide/vue'
import DataTable from '../../../Components/DataTable.vue'
import DatePicker from '../../../Components/DatePicker.vue'
import DoctorDropdown from '../../../Components/DoctorDropdown.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffDoctorCell from '../../../Components/staff/StaffDoctorCell.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import { useTableSort } from '../../../Composables/useTableSort'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  appointments: { type: Object, required: true },
  doctors: { type: Array, default: () => [] },
  doctorProfileUrls: { type: Object, default: () => ({}) },
  medicalAreas: { type: Array, default: () => [] },
  statusOptions: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
  status: { type: String, default: '' },
})

const columns = [
  { key: 'date', label: 'Fecha y turno', sortable: true, class: 'staff-appointments-table__date' },
  { key: 'client', label: 'Paciente', sortable: true, class: 'staff-appointments-table__client' },
  { key: 'doctor', label: 'Doctor', sortable: true, class: 'staff-appointments-table__doctor' },
  { key: 'medicalArea', label: 'Área', sortable: true },
  { key: 'status', label: 'Estado', sortable: true, class: 'staff-appointments-table__status' },
  { key: 'actions', label: 'Acciones', class: 'staff-appointments-table__actions' },
]

const form = reactive({
  search: props.filters.search || '',
  doctor: props.filters.doctor || '',
  medical_area: props.filters.medical_area || '',
  status: props.filters.status || '',
  date_from: props.filters.date_from || '',
  date_to: props.filters.date_to || '',
})

const statusLabels = Object.fromEntries(props.statusOptions.map((option) => [option.value, option.label]))
const statusFilterOptions = computed(() => [{ value: '', label: 'Todos' }, ...props.statusOptions])
const areaOptions = computed(() => [
  { value: '', label: 'Todas' },
  ...props.medicalAreas.map((area) => ({ value: area.slug, label: area.name })),
])

const { sort, changeSort } = useTableSort(() => props.filters, visitAppointments)

function visitAppointments(parameters, options = {}) {
  const query = Object.fromEntries(Object.entries(parameters).filter(([, value]) => value != null && value !== ''))
  router.get('/staff/appointments', query, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
    ...options,
  })
}

function applyFilters() {
  const { column, direction } = sort.value
  visitAppointments({ ...form, page: 1, ...(column ? { sort: column, direction } : {}) })
}

function goToPage(page) {
  visitAppointments({ ...props.filters, page })
}

function clearFilters() {
  Object.keys(form).forEach((key) => { form[key] = '' })
  applyFilters()
}

function formatDate(date) {
  return date.split('-').reverse().join('/')
}
</script>

<template>
  <Head title="Listado de citas" />
  <section class="staff-appointments">
    <header class="staff-page-heading staff-page-heading--list">
      <h1>Listado de citas</h1>
      <Link href="/staff/appointments/create" class="staff-primary-action"><CalendarPlus :size="18" /> Nueva cita</Link>
    </header>

    <div v-if="status" class="staff-feedback staff-feedback--success"><CircleCheck :size="19" /><span>{{ status }}</span></div>

    <form class="staff-appointment-filters" @submit.prevent="applyFilters()">
      <label class="staff-filter-search"><span>Buscar</span><div><Search :size="16" /><input v-model="form.search" type="search" placeholder="Paciente, correo, documento o doctor" /></div></label>
      <SelectDropdown
        v-model="form.status"
        class="staff-field"
        trigger-id="staff-appointment-status"
        label="Estado"
        :options="statusFilterOptions"
      />
      <DoctorDropdown
        v-model="form.doctor"
        class="staff-field"
        trigger-id="staff-appointment-filter-doctor"
        :doctors="doctors"
        all-label="Todos"
      />
      <SelectDropdown
        v-model="form.medical_area"
        class="staff-field"
        trigger-id="staff-appointment-filter-area"
        label="Área médica"
        :options="areaOptions"
      />
      <div class="staff-field staff-date-filter">
        <label for="appointment-date-from">Desde</label>
        <DatePicker
          trigger-id="appointment-date-from"
          trigger-class="staff-date-trigger"
          :value="form.date_from"
          :maximum-date="form.date_to"
          allow-past
          clearable
          @change="form.date_from = $event"
        />
      </div>
      <div class="staff-field staff-date-filter staff-date-filter--end">
        <label for="appointment-date-to">Hasta</label>
        <DatePicker
          trigger-id="appointment-date-to"
          trigger-class="staff-date-trigger"
          :value="form.date_to"
          :minimum-date="form.date_from"
          allow-past
          clearable
          @change="form.date_to = $event"
        />
      </div>
      <div class="staff-appointment-filters__actions"><button type="submit"><Search :size="15" /> Filtrar</button><button type="button" @click="clearFilters"><RotateCcw :size="15" /> Limpiar</button></div>
    </form>

    <article class="staff-panel staff-appointment-list">
      <header class="staff-panel__header">
        <div><h2>Agenda registrada</h2></div>
        <span><strong>{{ appointments.total }}</strong> {{ appointments.total === 1 ? 'cita' : 'citas' }}</span>
      </header>

      <DataTable
        v-if="appointments.data.length"
        class="staff-appointments-table"
        label="Agenda registrada"
        :columns="columns"
        :rows="appointments.data"
        :sort="sort"
        row-key="uuid"
        @sort-change="changeSort"
      >
        <template #cell-date="{ row: appointment }">
          <strong><time :datetime="appointment.date">{{ formatDate(appointment.date) }}</time></strong>
          <small>Turno #{{ appointment.turnNumber }}<template v-if="appointment.time"> · {{ formatScheduleTime(appointment.time) }}</template></small>
        </template>
        <template #cell-client="{ value: client }">
          <div class="staff-person">
            <span><UserRound :size="16" aria-hidden="true" /></span>
            <div><strong>{{ client.name }}</strong><small>{{ client.document || client.email }}</small></div>
          </div>
        </template>
        <template #cell-doctor="{ value: doctor }">
          <StaffDoctorCell
            :doctor="doctor"
            :subtitle="doctor.room ? 'Consultorio ' + doctor.room : ''"
            :href="doctorProfileUrls[doctor.uuid]"
          />
        </template>
        <template #cell-medicalArea="{ value: area }">{{ area.name }}</template>
        <template #cell-status="{ value: status }">
          <span class="staff-status" :class="'staff-status--' + status">{{ statusLabels[status] }}</span>
        </template>
        <template #cell-actions="{ row: appointment }">
          <Link :href="'/staff/appointments/' + appointment.uuid" class="staff-secondary-action staff-secondary-action--compact"><Eye :size="16" aria-hidden="true" /> Ver</Link>
        </template>
      </DataTable>

      <div v-else class="staff-empty"><CalendarDays :size="28" /><strong>No encontramos citas</strong><p>Cambia los filtros o registra una nueva cita administrativa.</p></div>

      <TablePagination
        :current-page="appointments.currentPage"
        :last-page="appointments.lastPage"
        label="Paginación de citas"
        @change="goToPage"
      />
    </article>

  </section>
</template>
