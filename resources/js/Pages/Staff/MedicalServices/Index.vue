<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import { Activity, Eye, Plus, RotateCcw, Search } from '@lucide/vue'
import { computed, reactive } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import { useTableSort } from '../../../Composables/useTableSort'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-medical-services.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  services: { type: Object, required: true },
  categories: { type: Array, required: true },
  filters: { type: Object, required: true },
  viewableServices: { type: Array, required: true },
  canCreate: Boolean,
  status: String,
})

const base = '/staff/medical-services'
const columns = [
  { key: 'name', label: 'Servicio médico', sortable: true },
  { key: 'category', label: 'Categoría' },
  { key: 'sortOrder', label: 'Orden', sortable: true },
  { key: 'isActive', label: 'Estado', sortable: true },
  { key: 'actions', label: 'Acciones', class: 'staff-medical-services__actions-column' },
]
const statusOptions = [
  { value: '', label: 'Todos' },
  { value: 'active', label: 'Activos' },
  { value: 'inactive', label: 'Inactivos' },
]
const categoryOptions = computed(() => [
  { value: '', label: 'Todas las categorías' },
  ...props.categories.map(category => ({ value: String(category.id), label: category.name })),
])
const form = reactive({
  search: props.filters.search ?? '',
  category: String(props.filters.category ?? ''),
  status: props.filters.status ?? '',
})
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
  Object.assign(form, { search: '', category: '', status: '' })
  applyFilters()
}

function goToPage(page) {
  visit({ ...props.filters, page })
}
</script>

<template>
  <Head title="Listado de servicios médicos" />
  <section class="staff-medical-services">
    <header class="staff-page-heading staff-page-heading--list">
      <h1>Listado de servicios médicos</h1>
      <Link v-if="canCreate" :href="base + '/create'" class="staff-primary-action">
        <Plus :size="17" aria-hidden="true" /> Nuevo servicio
      </Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <form class="staff-appointment-filters staff-medical-services__filters" @submit.prevent="applyFilters">
      <label class="staff-filter-search">
        <span>Buscar</span>
        <div>
          <Search :size="16" aria-hidden="true" />
          <input v-model.trim="form.search" type="search" maxlength="100" placeholder="Nombre en español o inglés" />
        </div>
      </label>
      <SelectDropdown v-model="form.category" class="staff-field" trigger-id="medical-services-filter-category" label="Categoría" :options="categoryOptions" />
      <SelectDropdown v-model="form.status" class="staff-field" trigger-id="medical-services-filter-status" label="Estado" :options="statusOptions" />
      <div class="staff-appointment-filters__actions">
        <button type="submit"><Search :size="15" aria-hidden="true" /> Filtrar</button>
        <button type="button" @click="clearFilters"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>

    <article class="staff-panel">
      <header class="staff-panel__header">
        <h2>Catálogo registrado</h2>
        <span><strong>{{ services.meta.total }}</strong> {{ services.meta.total === 1 ? 'servicio médico' : 'servicios médicos' }}</span>
      </header>
      <DataTable
        v-if="services.data.length"
        class="staff-medical-services__table"
        label="Catálogo de servicios médicos"
        :columns="columns"
        :rows="services.data"
        :sort="sort"
        @sort-change="changeSort"
      >
        <template #cell-name="{ value }"><strong>{{ value }}</strong></template>
        <template #cell-category="{ value }">{{ value?.name ?? 'Categoría no disponible' }}</template>
        <template #cell-isActive="{ value }">
          <span class="staff-status" :class="value ? 'staff-status--completed' : 'staff-status--cancelled'">{{ value ? 'Activo' : 'Inactivo' }}</span>
        </template>
        <template #cell-actions="{ row: service }">
          <Link v-if="viewableServices.includes(service.id)" :href="base + '/' + service.id" class="staff-secondary-action staff-secondary-action--compact">
            <Eye :size="16" aria-hidden="true" /> Ver
          </Link>
        </template>
      </DataTable>
      <div v-else class="staff-empty">
        <Activity :size="28" aria-hidden="true" /><strong>No se encontraron servicios médicos</strong>
      </div>
      <TablePagination :current-page="services.meta.current_page" :last-page="services.meta.last_page" label="Paginación de servicios médicos" @change="goToPage" />
    </article>
  </section>
</template>
