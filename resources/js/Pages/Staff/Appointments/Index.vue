<script setup>
import { computed, reactive } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import {
  CalendarDays, CalendarPlus, ChevronRight, CircleCheck, Eye, Pencil, RotateCcw, Search, UserRound,
} from '@lucide/vue'
import DatePicker from '../../../Components/DatePicker.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  appointments: { type: Object, required: true },
  doctors: { type: Array, default: () => [] },
  medicalAreas: { type: Array, default: () => [] },
  statusOptions: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
  status: { type: String, default: '' },
})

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
const doctorOptions = computed(() => [
  { value: '', label: 'Todos' },
  ...props.doctors.map((doctor) => ({ value: doctor.uuid, label: doctor.name })),
])
const areaOptions = computed(() => [
  { value: '', label: 'Todas' },
  ...props.medicalAreas.map((area) => ({ value: area.slug, label: area.name })),
])

function applyFilters(page = 1) {
  router.get('/staff/appointments', { ...form, page }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function clearFilters() {
  Object.keys(form).forEach((key) => { form[key] = '' })
  applyFilters()
}

function formatDate(date) {
  return new Intl.DateTimeFormat('es-DO', {
    weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
  }).format(new Date(`${date}T12:00:00Z`))
}
</script>

<template>
  <Head title="Gestión de citas" />
  <section class="staff-appointments">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <nav><Link href="/staff">Administración</Link><b>/</b><strong>Citas</strong></nav>
        <h1>Gestión de citas</h1>
        <p>Consulta la agenda, reprograma turnos y actualiza el estado de cada visita.</p>
      </div>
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
      <SelectDropdown
        v-model="form.doctor"
        class="staff-field"
        trigger-id="staff-appointment-filter-doctor"
        label="Doctor"
        :options="doctorOptions"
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
      <div class="staff-appointment-filters__actions"><button type="submit"><Search :size="15" /> Aplicar</button><button type="button" @click="clearFilters"><RotateCcw :size="15" /> Limpiar</button></div>
    </form>

    <article class="staff-panel staff-appointment-list">
      <header class="staff-panel__header">
        <div><h2>Agenda registrada</h2><p>Resultados ordenados desde la fecha más reciente.</p></div>
        <span><strong>{{ appointments.total }}</strong> {{ appointments.total === 1 ? 'cita' : 'citas' }}</span>
      </header>

      <div v-if="appointments.data.length" class="staff-table-wrap">
        <table class="staff-table staff-appointments-table">
          <thead><tr><th>Fecha y turno</th><th>Paciente</th><th>Doctor</th><th>Área</th><th>Estado</th><th aria-label="Acciones"></th></tr></thead>
          <tbody>
            <tr v-for="appointment in appointments.data" :key="appointment.uuid">
              <td><strong>{{ formatDate(appointment.date) }}</strong><small>Turno #{{ appointment.turnNumber }}</small></td>
              <td><div class="staff-person"><span><UserRound :size="16" /></span><div><strong>{{ appointment.client.name }}</strong><small>{{ appointment.client.document || appointment.client.email }}</small></div></div></td>
              <td><strong>{{ appointment.doctor.name }}</strong><small v-if="appointment.doctor.room">Consultorio {{ appointment.doctor.room }}</small></td>
              <td>{{ appointment.medicalArea.name }}</td>
              <td><span class="staff-status" :class="`staff-status--${appointment.status}`">{{ statusLabels[appointment.status] }}</span></td>
              <td><div class="staff-row-actions"><Link :href="`/staff/appointments/${appointment.uuid}`" title="Ver detalle"><Eye :size="16" /></Link><Link v-if="appointment.canManage" :href="`/staff/appointments/${appointment.uuid}/edit`" title="Reprogramar"><Pencil :size="15" /></Link></div></td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-else class="staff-empty"><CalendarDays :size="28" /><strong>No encontramos citas</strong><p>Cambia los filtros o registra una nueva cita administrativa.</p></div>

      <footer v-if="appointments.lastPage > 1" class="staff-pagination">
        <button v-for="page in appointments.lastPage" :key="page" type="button" :class="{ active: page === appointments.currentPage }" @click="applyFilters(page)">{{ page }}</button>
      </footer>
    </article>

    <Link href="/staff" class="staff-back-link">Volver al dashboard <ChevronRight :size="15" /></Link>
  </section>
</template>
