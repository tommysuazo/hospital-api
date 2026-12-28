<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import { Eye, RotateCcw, ScrollText, Search } from '@lucide/vue'
import { reactive, ref } from 'vue'
import DataTable from '../../../Components/DataTable.vue'
import DatePicker from '../../../Components/DatePicker.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import TablePagination from '../../../Components/TablePagination.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-audit.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  events: { type: Object, required: true },
  filters: { type: Object, required: true },
  modules: { type: Array, required: true },
  actions: { type: Array, required: true },
})

const base = '/staff/audit'
const columns = [
  { key: 'date', label: 'Fecha y hora' },
  { key: 'actor', label: 'Usuario' },
  { key: 'module', label: 'Módulo' },
  { key: 'action', label: 'Actividad' },
  { key: 'subject', label: 'Registro' },
  { key: 'link', label: 'Acciones' },
]
const form = reactive({
  search: props.filters.search ?? '',
  module: props.filters.module ?? '',
  action: props.filters.action ?? '',
  from: props.filters.from ?? '',
  until: props.filters.until ?? '',
})
const loading = ref(false)
const errors = ref({})

function visit(parameters) {
  const query = Object.fromEntries(Object.entries(parameters).filter(([, value]) => value != null && value !== ''))
  router.get(base, query, {
    preserveScroll: true,
    preserveState: true,
    replace: true,
    onStart: () => { loading.value = true; errors.value = {} },
    onError: (validation) => { errors.value = validation },
    onFinish: () => { loading.value = false },
  })
}

function clearFilters() {
  Object.keys(form).forEach((key) => { form[key] = '' })
  visit({})
}
</script>

<template>
  <Head title="Auditoría" />
  <section>
    <header class="staff-page-heading staff-page-heading--list"><h1>Auditoría</h1></header>

    <form class="staff-appointment-filters staff-audit-filters" @submit.prevent="visit(form)">
      <label class="staff-filter-search">
        <span>Buscar</span>
        <div><Search :size="16" aria-hidden="true" /><input v-model.trim="form.search" type="search" maxlength="100" placeholder="Usuario o registro" /></div>
      </label>
      <SelectDropdown v-model="form.module" class="staff-field" trigger-id="audit-module" label="Módulo"
        :options="[{ value: '', label: 'Todos' }, ...modules]" />
      <SelectDropdown v-model="form.action" class="staff-field" trigger-id="audit-action" label="Actividad"
        :options="[{ value: '', label: 'Todas' }, ...actions]" />
      <div class="staff-field staff-date-filter">
        <label for="audit-from">Desde</label>
        <DatePicker trigger-id="audit-from" trigger-class="staff-date-trigger" :value="form.from"
          :maximum-date="form.until" allow-past clearable @change="form.from = $event" />
      </div>
      <div class="staff-field staff-date-filter">
        <label for="audit-until">Hasta</label>
        <DatePicker trigger-id="audit-until" trigger-class="staff-date-trigger" :value="form.until"
          :minimum-date="form.from" allow-past clearable @change="form.until = $event" />
      </div>
      <div class="staff-appointment-filters__actions">
        <span class="staff-appointment-filters__count" role="status"><strong>{{ events.meta.total }}</strong> {{ events.meta.total === 1 ? 'registro' : 'registros' }}</span>
        <button type="submit" :disabled="loading"><Search :size="15" aria-hidden="true" /> Filtrar</button>
        <button type="button" :disabled="loading" @click="clearFilters"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>
    <p v-for="(error, field) in errors" :key="field" class="staff-feedback staff-feedback--error" role="alert">{{ error }}</p>

    <article class="staff-panel">
      <DataTable label="Actividades registradas" :columns="columns" :rows="events.data" :loading="loading">
        <template #cell-date="{ row }">
          <div class="staff-audit-cell"><strong>{{ row.date }}</strong><small>{{ row.time }}</small></div>
        </template>
        <template #cell-actor="{ row }">
          <div class="staff-audit-cell"><strong>{{ row.actor }}</strong><small v-if="row.actorType">{{ row.actorType }}</small></div>
        </template>
        <template #cell-link="{ row }">
          <Link :href="base + '/' + row.id" class="staff-secondary-action staff-secondary-action--compact">
            <Eye :size="16" aria-hidden="true" /> Ver
          </Link>
        </template>
        <template #empty>
          <div class="staff-empty"><ScrollText :size="28" aria-hidden="true" /><strong>No se encontraron actividades.</strong></div>
        </template>
      </DataTable>
      <TablePagination :current-page="events.meta.current_page" :last-page="events.meta.last_page"
        label="Paginación de auditoría" @change="page => visit({ ...filters, page })" />
    </article>
  </section>
</template>
