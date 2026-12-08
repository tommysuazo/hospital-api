<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import { Eye, RotateCcw, Search, UserRound, UserRoundPlus, Users } from '@lucide/vue'
import { computed, reactive } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import { useTableSort } from '../../../Composables/useTableSort'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { formatResultDate } from '../../../Utils/medicalResults'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-users.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  users: { type: Object, required: true },
  roles: { type: Array, required: true },
  viewableUsers: { type: Array, required: true },
  filters: { type: Object, required: true },
  canCreate: Boolean,
  status: String,
})

const base = '/staff/users'
const columns = [
  { key: 'name', label: 'Nombre', sortable: true, class: 'staff-user-table__name' },
  { key: 'email', label: 'Correo', sortable: true },
  { key: 'phone', label: 'Teléfono', sortable: true },
  { key: 'roles', label: 'Rol' },
  { key: 'registeredAt', label: 'Fecha de registro', sortable: true },
  { key: 'isActive', label: 'Estado', sortable: true },
  { key: 'actions', label: 'Acciones', class: 'staff-user-table__actions' },
]
const statusOptions = [
  { value: '', label: 'Todos' },
  { value: 'active', label: 'Activos' },
  { value: 'suspended', label: 'Suspendidos' },
]
const roleOptions = computed(() => [
  { value: '', label: 'Todos los roles' },
  ...props.roles.map(role => ({ value: String(role.id), label: role.label })),
])
const form = reactive({ search: props.filters.search ?? '', role: String(props.filters.role ?? ''), status: props.filters.status ?? '' })
const { sort, changeSort } = useTableSort(() => props.filters, visitUsers)

function visitUsers(parameters, options = {}) {
  const query = Object.fromEntries(Object.entries(parameters).filter(([, value]) => value != null && value !== ''))
  router.get(base, query, { preserveState: true, preserveScroll: true, replace: true, ...options })
}

function applyFilters() {
  const { column, direction } = sort.value
  visitUsers({ ...form, ...(column ? { sort: column, direction } : {}) })
}

function clearFilters() {
  Object.assign(form, { search: '', role: '', status: '' })
  applyFilters()
}

function goToPage(page) {
  visitUsers({ ...props.filters, page })
}
</script>

<template>
  <Head title="Listado de personal" />
  <section class="staff-users">
    <header class="staff-page-heading staff-page-heading--list">
      <h1>Listado de personal</h1>
      <Link v-if="canCreate" :href="base + '/create'" class="staff-primary-action">
        <UserRoundPlus :size="17" aria-hidden="true" /> Nuevo usuario
      </Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <form class="staff-appointment-filters staff-user-filters" @submit.prevent="applyFilters">
      <label class="staff-filter-search">
        <span>Buscar</span>
        <div><Search :size="16" aria-hidden="true" /><input v-model.trim="form.search" type="search" maxlength="100" placeholder="Nombre, correo o teléfono" /></div>
      </label>
      <SelectDropdown v-model="form.role" class="staff-field" trigger-id="staff-users-role" label="Rol" :options="roleOptions" />
      <SelectDropdown v-model="form.status" class="staff-field" trigger-id="staff-users-status" label="Estado" :options="statusOptions" />
      <div class="staff-appointment-filters__actions">
        <button type="submit"><Search :size="15" aria-hidden="true" /> Filtrar</button>
        <button type="button" @click="clearFilters"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>

    <article class="staff-panel">
      <header class="staff-panel__header">
        <h2>Personal registrado</h2>
        <span><strong>{{ users.meta.total }}</strong> {{ users.meta.total === 1 ? 'cuenta' : 'cuentas' }}</span>
      </header>
      <DataTable v-if="users.data.length" class="staff-user-table" label="Listado de personal" :columns="columns" :rows="users.data" :sort="sort" row-key="uuid" @sort-change="changeSort">
        <template #cell-name="{ value }">
          <div class="staff-person"><span><UserRound :size="16" aria-hidden="true" /></span><div><strong>{{ value }}</strong></div></div>
        </template>
        <template #cell-roles="{ value }">{{ value.map(role => role.label).join(', ') || 'Sin rol asignado' }}</template>
        <template #cell-registeredAt="{ value }">{{ formatResultDate(value) }}</template>
        <template #cell-isActive="{ value }">
          <span class="staff-status" :class="value ? 'staff-status--completed' : 'staff-status--cancelled'">{{ value ? 'Activo' : 'Suspendido' }}</span>
        </template>
        <template #cell-actions="{ row: user }">
          <Link v-if="viewableUsers.includes(user.uuid)" :href="base + '/' + user.uuid" class="staff-secondary-action staff-secondary-action--compact">
            <Eye :size="16" aria-hidden="true" /> Ver
          </Link>
        </template>
      </DataTable>
      <div v-else class="staff-empty"><Users :size="28" aria-hidden="true" /><strong>No se encontraron cuentas de personal</strong></div>
      <TablePagination :current-page="users.meta.current_page" :last-page="users.meta.last_page" label="Paginación de personal" @change="goToPage" />
    </article>
  </section>
</template>
