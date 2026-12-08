<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { Eye, KeyRound, Plus, RotateCcw, Search } from '@lucide/vue'
import { computed, ref } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-access.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  section: { type: String, required: true },
  rows: { type: Object, required: true },
  search: { type: String, default: '' },
  canCreate: Boolean,
  status: String,
})

const page = usePage()
const query = ref(props.search)
const isRoles = computed(() => props.section === 'roles')
const base = computed(() => '/staff/' + props.section)
const title = computed(() => isRoles.value ? 'Listado de roles' : 'Listado de permisos')
const columns = computed(() => isRoles.value ? [
  { key: 'label', label: 'Rol' },
  { key: 'permissionCount', label: 'Permisos' },
  { key: 'userCount', label: 'Usuarios' },
  { key: 'actions', label: 'Acciones' },
] : [
  { key: 'label', label: 'Permiso' },
  { key: 'key', label: 'Clave' },
  { key: 'module', label: 'Módulo' },
  { key: 'description', label: 'Descripción' },
])

function visit(search, currentPage = 1) {
  router.get(base.value, {
    ...(search ? { search } : {}),
    ...(currentPage > 1 ? { page: currentPage } : {}),
  }, { preserveState: true, preserveScroll: true, replace: true })
}

function clear() {
  query.value = ''
  visit('')
}
</script>

<template>
  <Head :title="title" />
  <section class="staff-access">
    <header class="staff-page-heading staff-page-heading--list">
      <h1>{{ title }}</h1>
      <Link v-if="canCreate" :href="base + '/create'" class="staff-primary-action">
        <Plus :size="17" aria-hidden="true" /> {{ isRoles ? 'Nuevo rol' : 'Nuevo permiso' }}
      </Link>
    </header>

    <nav class="staff-access-tabs" aria-label="Roles y permisos">
      <Link v-if="page.props.auth?.can_view_roles" href="/staff/roles" :aria-current="isRoles ? 'page' : undefined">Roles</Link>
      <Link v-if="page.props.auth?.can_view_permissions" href="/staff/permissions" :aria-current="isRoles ? undefined : 'page'">Permisos</Link>
    </nav>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <form class="staff-appointment-filters staff-access-filters" @submit.prevent="visit(query)">
      <label class="staff-filter-search">
        <span>Buscar</span>
        <div><Search :size="16" aria-hidden="true" /><input v-model.trim="query" type="search" maxlength="100" :placeholder="isRoles ? 'Nombre del rol' : 'Nombre, clave o módulo'" /></div>
      </label>
      <div class="staff-appointment-filters__actions">
        <button type="submit"><Search :size="15" aria-hidden="true" /> Filtrar</button>
        <button type="button" @click="clear"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>

    <article class="staff-panel">
      <header class="staff-panel__header">
        <h2>{{ isRoles ? 'Roles registrados' : 'Catálogo de permisos' }}</h2>
        <span><strong>{{ rows.meta.total }}</strong> {{ isRoles ? (rows.meta.total === 1 ? 'rol' : 'roles') : (rows.meta.total === 1 ? 'permiso' : 'permisos') }}</span>
      </header>
      <DataTable v-if="rows.data.length" class="staff-access-table" :label="title" :columns="columns" :rows="rows.data">
        <template #cell-label="{ value }"><strong>{{ value }}</strong></template>
        <template #cell-key="{ value }"><code>{{ value }}</code></template>
        <template #cell-actions="{ row }">
          <Link :href="base + '/' + row.id" class="staff-secondary-action staff-secondary-action--compact">
            <Eye :size="16" aria-hidden="true" /> Ver
          </Link>
        </template>
      </DataTable>
      <div v-else class="staff-empty">
        <KeyRound :size="28" aria-hidden="true" />
        <strong>{{ isRoles ? 'No se encontraron roles' : 'No se encontraron permisos' }}</strong>
      </div>
      <TablePagination :current-page="rows.meta.current_page" :last-page="rows.meta.last_page" :label="'Paginación de ' + (isRoles ? 'roles' : 'permisos')" @change="visit(search, $event)" />
    </article>
  </section>
</template>
