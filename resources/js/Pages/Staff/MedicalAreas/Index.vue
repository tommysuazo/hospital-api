<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import { Eye, Plus, RotateCcw, Search, Shapes } from '@lucide/vue'
import { reactive } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import { useTableSort } from '../../../Composables/useTableSort'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-medical-areas.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  areas: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
  viewableAreas: { type: Array, default: () => [] },
  canCreate: Boolean,
  status: String,
})

const base = '/staff/medical-areas'
const columns = [
  { key: 'name', label: 'Área médica', sortable: true },
  { key: 'englishName', label: 'Nombre en inglés', sortable: true },
  { key: 'doctorCount', label: 'Doctores', sortable: true, class: 'staff-medical-area-table__doctors' },
  { key: 'isActive', label: 'Estado', sortable: true, class: 'staff-medical-area-table__status' },
  { key: 'actions', label: 'Acciones', class: 'staff-medical-area-table__actions' },
]
const statusOptions = [
  { value: '', label: 'Todas' },
  { value: 'active', label: 'Activas' },
  { value: 'inactive', label: 'Inactivas' },
]
const form = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '' })
const { sort, changeSort } = useTableSort(() => props.filters, visitAreas)

function visitAreas(parameters, options = {}) {
  const query = Object.fromEntries(Object.entries(parameters).filter(([, value]) => value != null && value !== ''))
  router.get(base, query, { preserveState: true, preserveScroll: true, replace: true, ...options })
}

function applyFilters() {
  const { column, direction } = sort.value
  visitAreas({ ...form, ...(column ? { sort: column, direction } : {}) })
}

function clearFilters() {
  Object.assign(form, { search: '', status: '' })
  applyFilters()
}

function goToPage(page) {
  visitAreas({ ...props.filters, page })
}
</script>

<template>
  <Head title="Listado de áreas médicas" />
  <section class="staff-medical-areas">
    <header class="staff-page-heading staff-page-heading--list">
      <h1>Listado de áreas médicas</h1>
      <Link v-if="canCreate" :href="base + '/create'" class="staff-primary-action"><Plus :size="17" aria-hidden="true" /> Nueva área médica</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <form class="staff-appointment-filters staff-medical-area-filters" @submit.prevent="applyFilters">
      <label class="staff-filter-search">
        <span>Buscar</span>
        <div><Search :size="16" aria-hidden="true" /><input v-model.trim="form.search" type="search" maxlength="100" placeholder="Nombre en español o inglés" /></div>
      </label>
      <SelectDropdown v-model="form.status" class="staff-field" trigger-id="medical-area-status" label="Estado" :options="statusOptions" />
      <div class="staff-appointment-filters__actions">
        <button type="submit"><Search :size="15" aria-hidden="true" /> Filtrar</button>
        <button type="button" @click="clearFilters"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>

    <article class="staff-panel">
      <header class="staff-panel__header">
        <h2>Catálogo registrado</h2>
        <span><strong>{{ areas.meta.total }}</strong> {{ areas.meta.total === 1 ? 'área médica' : 'áreas médicas' }}</span>
      </header>
      <DataTable
        v-if="areas.data.length"
        class="staff-medical-area-table"
        label="Catálogo de áreas médicas"
        :columns="columns"
        :rows="areas.data"
        :sort="sort"
        @sort-change="changeSort"
      >
        <template #cell-name="{ value }"><strong>{{ value }}</strong></template>
        <template #cell-isActive="{ value }">
          <span class="staff-status" :class="value ? 'staff-status--completed' : 'staff-status--cancelled'">{{ value ? 'Activa' : 'Inactiva' }}</span>
        </template>
        <template #cell-actions="{ row: area }">
          <Link
            v-if="viewableAreas.includes(area.id)"
            :href="base + '/' + area.id"
            class="staff-secondary-action staff-secondary-action--compact"
          ><Eye :size="16" aria-hidden="true" /> Ver</Link>
        </template>
      </DataTable>
      <div v-else class="staff-empty"><Shapes :size="28" aria-hidden="true" /><strong>No se encontraron áreas médicas</strong></div>
      <TablePagination :current-page="areas.meta.current_page" :last-page="areas.meta.last_page" label="Paginación de áreas médicas" @change="goToPage" />
    </article>
  </section>
</template>
