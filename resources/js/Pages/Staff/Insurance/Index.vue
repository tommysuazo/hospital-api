<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import { Eye, Plus, RotateCcw, Search, ShieldCheck } from '@lucide/vue'
import { reactive } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import { useTableSort } from '../../../Composables/useTableSort'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-insurance.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  insurances: { type: Object, required: true },
  filters: { type: Object, required: true },
  viewableInsurances: { type: Array, required: true },
  canCreate: Boolean,
  status: String,
})

const base = '/staff/insurance'
const columns = [
  { key: 'name', label: 'Aseguradora', sortable: true },
  { key: 'sortOrder', label: 'Orden', sortable: true },
  { key: 'isActive', label: 'Estado', sortable: true },
  { key: 'actions', label: 'Acciones' },
]
const statusOptions = [
  { value: '', label: 'Todos' },
  { value: 'active', label: 'Activos' },
  { value: 'inactive', label: 'Inactivos' },
]
const form = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '' })
const { sort, changeSort } = useTableSort(() => props.filters, visit)

function visit(parameters, options = {}) {
  const query = Object.fromEntries(Object.entries(parameters).filter(([, value]) => value != null && value !== ''))
  router.get(base, query, { preserveState: true, preserveScroll: true, replace: true, ...options })
}

function applyFilters() {
  const { column, direction } = sort.value
  visit({ ...form, ...(column ? { sort: column, direction } : {}) })
}

function clearFilters() {
  Object.assign(form, { search: '', status: '' })
  applyFilters()
}
</script>

<template>
  <Head title="Listado de seguros" />
  <section>
    <header class="staff-page-heading staff-page-heading--list">
      <h1>Listado de seguros</h1>
      <Link v-if="canCreate" :href="base + '/create'" class="staff-primary-action"><Plus :size="17" aria-hidden="true" /> Nuevo seguro</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <form class="staff-appointment-filters staff-insurance-filters" @submit.prevent="applyFilters">
      <label class="staff-filter-search">
        <span>Buscar</span>
        <div><Search :size="16" aria-hidden="true" /><input v-model.trim="form.search" type="search" maxlength="100" placeholder="Nombre de la aseguradora" /></div>
      </label>
      <SelectDropdown v-model="form.status" class="staff-field" trigger-id="insurance-status-filter" label="Estado" :options="statusOptions" />
      <div class="staff-appointment-filters__actions">
        <button type="submit"><Search :size="15" aria-hidden="true" /> Filtrar</button>
        <button type="button" @click="clearFilters"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>

    <article class="staff-panel">
      <header class="staff-panel__header">
        <h2>Seguros registrados</h2>
        <span><strong>{{ insurances.meta.total }}</strong> {{ insurances.meta.total === 1 ? 'seguro' : 'seguros' }}</span>
      </header>
      <DataTable v-if="insurances.data.length" label="Seguros registrados" :columns="columns" :rows="insurances.data" :sort="sort" @sort-change="changeSort">
        <template #cell-name="{ row }">
          <div class="staff-insurance-name"><img :src="row.logo" alt="" class="staff-insurance-logo staff-insurance-logo--table" /><strong>{{ row.name }}</strong></div>
        </template>
        <template #cell-isActive="{ value }">
          <span class="staff-status" :class="value ? 'staff-status--completed' : 'staff-status--cancelled'">{{ value ? 'Activo' : 'Inactivo' }}</span>
        </template>
        <template #cell-actions="{ row }">
          <Link v-if="viewableInsurances.includes(row.id)" :href="base + '/' + row.id" class="staff-secondary-action staff-secondary-action--compact"><Eye :size="16" aria-hidden="true" /> Ver</Link>
        </template>
      </DataTable>
      <div v-else class="staff-empty"><ShieldCheck :size="28" aria-hidden="true" /><strong>No se encontraron seguros.</strong></div>
      <TablePagination :current-page="insurances.meta.current_page" :last-page="insurances.meta.last_page" label="Paginación de seguros" @change="page => visit({ ...filters, page })" />
    </article>
  </section>
</template>
