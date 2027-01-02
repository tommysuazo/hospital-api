<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import { Eye, RotateCcw, Search, UserRound, Users } from '@lucide/vue'
import { reactive } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import { useTableSort } from '../../../Composables/useTableSort'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-patients.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  patients: { type: Object, required: true },
  viewablePatients: { type: Array, default: () => [] },
  patientPhotoUrls: { type: Object, default: () => ({}) },
  filters: { type: Object, default: () => ({}) },
  status: String,
})

const base = '/staff/clients'
const columns = [
  { key: 'name', label: 'Cliente', sortable: true, class: 'staff-patient-table__name' },
  { key: 'documentNumber', label: 'Documento', sortable: true },
  { key: 'email', label: 'Correo', sortable: true, class: 'staff-patient-table__email' },
  { key: 'phone', label: 'Teléfono', sortable: true },
  { key: 'isActive', label: 'Estado', sortable: true },
  { key: 'actions', label: 'Acciones', class: 'staff-patient-table__actions' },
]
const statusOptions = [
  { value: '', label: 'Todos' },
  { value: 'active', label: 'Activos' },
  { value: 'suspended', label: 'Suspendidos' },
]
const form = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '' })
const unavailablePhotos = reactive(new Set())
const { sort, changeSort } = useTableSort(() => props.filters, visitPatients)

function visitPatients(parameters, options = {}) {
  const query = Object.fromEntries(Object.entries(parameters).filter(([, value]) => value != null && value !== ''))
  router.get(base, query, { preserveState: true, preserveScroll: true, replace: true, ...options })
}

function applyFilters() {
  const { column, direction } = sort.value
  visitPatients({ ...form, ...(column ? { sort: column, direction } : {}) })
}

function goToPage(page) {
  visitPatients({ ...props.filters, page })
}

function clearFilters() {
  Object.assign(form, { search: '', status: '' })
  applyFilters()
}
</script>

<template>
  <Head title="Listado de clientes" />
  <section class="staff-patients">
    <header class="staff-page-heading staff-page-heading--list"><h1>Listado de clientes</h1></header>
    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>

    <form class="staff-appointment-filters staff-patient-filters" @submit.prevent="applyFilters">
      <label class="staff-filter-search">
        <span>Buscar</span>
        <div><Search :size="16" aria-hidden="true" /><input v-model.trim="form.search" type="search" maxlength="100" placeholder="Nombre, documento, correo o teléfono" /></div>
      </label>
      <SelectDropdown v-model="form.status" class="staff-field" trigger-id="patient-status-filter" label="Estado" :options="statusOptions" />
      <div class="staff-appointment-filters__actions">
        <span class="staff-appointment-filters__count" role="status"><strong>{{ patients.meta.total }}</strong> {{ patients.meta.total === 1 ? 'cliente' : 'clientes' }}</span>
        <button type="submit"><Search :size="15" aria-hidden="true" /> Filtrar</button>
        <button type="button" @click="clearFilters"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>

    <article class="staff-panel">
      <DataTable
        v-if="patients.data.length"
        class="staff-patient-table"
        label="Directorio de clientes"
        :columns="columns"
        :rows="patients.data"
        :sort="sort"
        row-key="uuid"
        @sort-change="changeSort"
      >
        <template #cell-name="{ row: patient }">
          <div class="staff-person">
            <img v-if="patientPhotoUrls[patient.uuid] && !unavailablePhotos.has(patientPhotoUrls[patient.uuid])"
              class="staff-patient-table__photo" :src="patientPhotoUrls[patient.uuid]" alt="" width="34" height="34"
              loading="lazy" @error="unavailablePhotos.add(patientPhotoUrls[patient.uuid])" />
            <span v-else aria-hidden="true"><UserRound :size="16" /></span>
            <strong>{{ patient.name }}</strong>
          </div>
        </template>
        <template #cell-documentNumber="{ row: patient }">
          {{ patient.documentNumber }}
          <small>{{ patient.documentType === 'passport' ? 'Pasaporte' : 'Cédula' }}</small>
        </template>
        <template #cell-isActive="{ value }">
          <span class="staff-status" :class="value ? 'staff-status--completed' : 'staff-status--cancelled'">{{ value ? 'Activo' : 'Suspendido' }}</span>
        </template>
        <template #cell-actions="{ row: patient }">
          <Link
            v-if="viewablePatients.includes(patient.uuid)"
            :href="base + '/' + patient.uuid"
            class="staff-secondary-action staff-secondary-action--compact"
          ><Eye :size="16" aria-hidden="true" /> Ver</Link>
        </template>
      </DataTable>
      <div v-else class="staff-empty"><Users :size="28" aria-hidden="true" /><strong>No se encontraron clientes</strong></div>
      <TablePagination
        :current-page="patients.meta.current_page"
        :last-page="patients.meta.last_page"
        label="Paginación de clientes"
        @change="goToPage"
      />
    </article>
  </section>
</template>
