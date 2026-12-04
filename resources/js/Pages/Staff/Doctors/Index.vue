<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import { CircleCheck, Eye, RotateCcw, Search, Stethoscope, UserRound, UserRoundPlus } from '@lucide/vue'
import { computed, reactive, shallowRef } from 'vue'
import DatePicker from '../../../Components/DatePicker.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffDataTable from '../../../Components/staff/StaffDataTable.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-doctors.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  doctors: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
  actions: { type: Object, default: () => ({}) },
  medicalAreas: { type: Array, default: () => [] },
  minimumDate: { type: String, default: '' },
  canCreate: Boolean,
  status: String,
})

const base = '/staff/doctors'
const columns = [
  { key: 'name', label: 'Doctor', sortable: true },
  { key: 'medicalAreas', label: 'Áreas médicas', sortable: true, class: 'staff-doctor-table__areas' },
  { key: 'room', label: 'Consultorio', sortable: true },
  { key: 'extension', label: 'Extensión', sortable: true },
  { key: 'isActive', label: 'Estado', sortable: true },
  { key: 'actions', label: 'Acciones', class: 'staff-doctor-table__actions' },
]
const filters = reactive({
  search: props.filters.search || '',
  status: props.filters.status || '',
  medical_area: props.filters.medical_area || '',
  available_on: props.filters.available_on || '',
})
const statusOptions = [
  { label: 'Todos', value: '' },
  { label: 'Activos', value: 'active' },
  { label: 'Suspendidos', value: 'suspended' },
]
const areaOptions = computed(() => [
  { value: '', label: 'Todas' },
  ...props.medicalAreas.map(area => ({
    value: area.slug,
    label: area.isActive ? area.name : area.name + ' (inactiva)',
  })),
])
const appliedSort = computed(() => ({
  column: props.filters.sort || '',
  direction: props.filters.direction || 'asc',
}))
const requestedSort = shallowRef(null)
const sort = computed(() => requestedSort.value ?? appliedSort.value)

function visitDoctors(parameters, options = {}) {
  const query = Object.fromEntries(Object.entries(parameters).filter(([, value]) => value != null && value !== ''))
  router.get(base, query, { preserveState: true, preserveScroll: true, replace: true, ...options })
}

function applyFilters() {
  const { column, direction } = sort.value
  visitDoctors({ ...filters, ...(column ? { sort: column, direction } : {}) })
}

function changeSort(selection) {
  requestedSort.value = selection
  visitDoctors({ ...props.filters, sort: selection.column, direction: selection.direction }, {
    onFinish: () => {
      if (requestedSort.value === selection) requestedSort.value = null
    },
  })
}

function clearFilters() {
  Object.keys(filters).forEach(key => { filters[key] = '' })
  applyFilters()
}
</script>

<template>
  <Head title="Médicos" />
  <section class="staff-doctors">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <nav aria-label="Migas de pan"><Link href="/staff">Dashboard</Link><b>/</b><strong>Médicos</strong></nav>
        <h1>Médicos</h1>
        <p>Consulta y administra los perfiles del centro médico.</p>
      </div>
      <Link v-if="canCreate" :href="base + '/create'" class="staff-primary-action">
        <UserRoundPlus :size="17" aria-hidden="true" /> Nuevo doctor
      </Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status"><CircleCheck :size="19" aria-hidden="true" />{{ status }}</p>
    <form class="staff-appointment-filters staff-doctor-filters" @submit.prevent="applyFilters">
      <label class="staff-filter-search">
        <span>Buscar</span>
        <div><Search :size="16" aria-hidden="true" /><input v-model.trim="filters.search" type="search" maxlength="100" placeholder="Nombre, apellido, correo o consultorio" /></div>
      </label>
      <SelectDropdown v-model="filters.status" class="staff-field" trigger-id="doctor-status-filter" label="Estado" :options="statusOptions" />
      <SelectDropdown v-model="filters.medical_area" class="staff-field" trigger-id="doctor-area-filter" label="Área médica" :options="areaOptions" />
      <div class="staff-field staff-date-filter staff-date-filter--end">
        <label for="doctor-availability-filter">Disponibilidad</label>
        <DatePicker
          trigger-id="doctor-availability-filter"
          trigger-class="staff-date-trigger"
          :value="filters.available_on"
          :minimum-date="minimumDate"
          clearable
          @change="filters.available_on = $event"
        />
      </div>
      <div class="staff-appointment-filters__actions">
        <button type="submit"><Search :size="15" aria-hidden="true" /> Aplicar</button>
        <button type="button" @click="clearFilters"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>

    <article class="staff-panel">
      <header class="staff-panel__header">
        <div><h2>Directorio</h2></div>
        <span><strong>{{ doctors.meta.total }}</strong> {{ doctors.meta.total === 1 ? 'doctor' : 'doctores' }}</span>
      </header>
      <StaffDataTable
        v-if="doctors.data.length"
        class="staff-doctor-table"
        label="Directorio de médicos"
        :columns="columns"
        :rows="doctors.data"
        :sort="sort"
        row-key="uuid"
        @sort-change="changeSort"
      >
        <template #cell-name="{ row: doctor }">
          <div class="staff-person">
            <img v-if="doctor.photo" class="staff-doctor-avatar" :src="doctor.photo" alt="" width="34" height="34" />
            <span v-else><UserRound :size="16" aria-hidden="true" /></span>
            <div><strong>{{ doctor.name || 'Sin cuenta vinculada' }}</strong><small v-if="doctor.email">{{ doctor.email }}</small></div>
          </div>
        </template>
        <template #cell-medicalAreas="{ value: areas }">{{ areas.map(area => area.name).join(', ') || '—' }}</template>
        <template #cell-isActive="{ row: doctor }">
          <span class="staff-status" :class="doctor.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ doctor.isActive ? 'Activo' : 'Suspendido' }}</span>
          <small v-if="doctor.email && !doctor.hasActiveAccount">Cuenta inactiva</small>
        </template>
        <template #cell-actions="{ row: doctor }">
          <Link v-if="actions[doctor.uuid]?.canView" :href="base + '/' + doctor.uuid" class="staff-secondary-action staff-doctor-action"><Eye :size="16" aria-hidden="true" /> Ver</Link>
        </template>
      </StaffDataTable>
      <div v-else class="staff-empty"><Stethoscope :size="28" aria-hidden="true" /><strong>No se encontraron doctores</strong></div>
      <nav v-if="doctors.meta.last_page > 1" class="staff-doctor-pagination" aria-label="Páginas de doctores">
        <Link v-if="doctors.links.prev" :href="doctors.links.prev" class="staff-secondary-action" preserve-scroll>Anterior</Link>
        <span>Página {{ doctors.meta.current_page }} de {{ doctors.meta.last_page }}</span>
        <Link v-if="doctors.links.next" :href="doctors.links.next" class="staff-secondary-action" preserve-scroll>Siguiente</Link>
      </nav>
    </article>
  </section>
</template>
