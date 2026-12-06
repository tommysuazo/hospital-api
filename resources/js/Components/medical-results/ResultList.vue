<script setup>
import { reactive } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ChevronRight, Eye, FilePlusCorner, FlaskConical, RotateCcw, Search } from '@lucide/vue'
import DataTable from '../DataTable.vue'
import DatePicker from '../DatePicker.vue'
import SelectDropdown from '../SelectDropdown.vue'
import TablePagination from '../TablePagination.vue'
import { useTableSort } from '../../Composables/useTableSort'
import { formatResultDate, medicalResultStatuses } from '../../Utils/medicalResults'
import '../../../css/medical-results.css'

const props = defineProps({
  results: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
  staff: { type: Boolean, default: false },
  canCreate: { type: Boolean, default: false },
  viewableResults: { type: Array, default: () => [] },
  status: { type: String, default: '' },
})

const base = props.staff ? '/staff/medical-results' : '/portal/medical-results'
const emptyFilters = { search: '', date: '', ...(props.staff && { status: '' }) }
const form = reactive(Object.fromEntries(Object.keys(emptyFilters).map(key => [key, props.filters[key] ?? ''])))
const columns = [
  { key: 'title', label: 'Nombre del estudio', sortable: true, class: 'medical-results__study-column' },
  { key: 'client', label: 'Paciente', sortable: true },
  { key: 'uploadedBy', label: 'Subido por', sortable: true },
  { key: 'registeredAt', label: 'Fecha de registro', sortable: true, class: 'medical-results__date-column' },
  { key: 'status', label: 'Estado', sortable: true, class: 'medical-results__status-column' },
  { key: 'actions', label: 'Acciones', class: 'medical-results__actions-column' },
]
const statusOptions = [
  { value: '', label: 'Todos los estados' },
  ...Object.entries(medicalResultStatuses).map(([value, label]) => ({ value, label })),
]
const { sort, changeSort } = useTableSort(() => props.filters, visitResults)

function visitResults(parameters, options = {}) {
  const query = Object.fromEntries(Object.entries(parameters).filter(([, value]) => value != null && value !== ''))
  router.get(base, query, { preserveState: true, preserveScroll: true, replace: true, ...options })
}

function applyFilters() {
  const { column, direction } = sort.value
  visitResults({ ...form, ...(column ? { sort: column, direction } : {}) })
}

function goToPage(page) {
  visitResults({ ...props.filters, ...(page > 1 ? { page } : {}) })
}

function clearFilters() {
  Object.assign(form, emptyFilters)
  applyFilters()
}
</script>

<template>
  <section class="medical-results" :class="{ 'medical-results--staff': staff }">
    <header :class="staff ? 'staff-page-heading staff-page-heading--list' : 'medical-results__heading'">
      <div>
        <nav v-if="!staff" aria-label="Migas de pan"><Link href="/portal">Mi portal</Link><ChevronRight :size="14" /><span>Resultados médicos</span></nav>
        <h1>{{ staff ? 'Listado de resultados médicos' : 'Resultados médicos' }}</h1>
        <p v-if="!staff">Consulta los informes que el centro ha publicado para ti.</p>
      </div>
      <Link v-if="staff && canCreate" :href="`${base}/create`" class="staff-primary-action"><FilePlusCorner :size="17" aria-hidden="true" /> Nuevo resultado</Link>
    </header>

    <p v-if="status" class="medical-results__notice" role="status">{{ status }}</p>

    <form :class="staff ? 'staff-appointment-filters medical-results__staff-filters' : 'medical-results__filters'" @submit.prevent="applyFilters()">
      <label :class="staff ? 'staff-filter-search' : 'medical-results__field'">
        <span>Buscar</span>
        <div>
          <Search v-if="staff" :size="16" aria-hidden="true" />
          <input v-model.trim="form.search" type="search" maxlength="100" :placeholder="staff ? 'Estudio, paciente o documento' : 'Nombre del estudio'" />
        </div>
      </label>
      <div :class="staff ? 'staff-field staff-date-filter' : 'medical-results__field medical-results__date'">
        <label for="results-date">Fecha de registro</label>
        <DatePicker trigger-id="results-date" :trigger-class="staff ? 'staff-date-trigger' : 'medical-results__date-trigger'" :value="form.date || ''" allow-past clearable @change="form.date = $event" />
      </div>
      <SelectDropdown v-if="staff" v-model="form.status" class="staff-field" trigger-id="results-status" label="Estado" :options="statusOptions" />
      <div :class="staff ? 'staff-appointment-filters__actions' : 'medical-results__actions'">
        <button :class="staff ? null : 'medical-results__button medical-results__button--primary'" type="submit"><Search :size="15" aria-hidden="true" /> Filtrar</button>
        <button :class="staff ? null : 'medical-results__button'" type="button" @click="clearFilters"><RotateCcw :size="15" aria-hidden="true" /> Limpiar</button>
      </div>
    </form>

    <component :is="staff ? 'article' : 'div'" :class="{ 'staff-panel medical-results__staff-list': staff }">
      <header v-if="staff" class="staff-panel__header">
        <h2>Resultados registrados</h2>
        <span><strong>{{ results.meta.total }}</strong> {{ results.meta.total === 1 ? 'resultado' : 'resultados' }}</span>
      </header>
      <DataTable v-if="staff && results.data.length" class="medical-results__list--table" label="Resultados médicos" :columns="columns" :rows="results.data" :sort="sort" row-key="uuid" @sort-change="changeSort">
        <template #cell-title="{ value: title }"><strong>{{ title }}</strong></template>
        <template #cell-client="{ value: client }">{{ client?.name || '—' }}</template>
        <template #cell-registeredAt="{ value: date }">{{ formatResultDate(date) }}</template>
        <template #cell-status="{ value: state }">
          <span class="medical-results__badge" :class="'medical-results__badge--' + state">{{ medicalResultStatuses[state] }}</span>
        </template>
        <template #cell-actions="{ row: result }">
          <Link
            v-if="viewableResults.includes(result.uuid)"
            :href="base + '/' + result.uuid"
            :aria-label="'Ver resultado de ' + result.title"
            class="staff-secondary-action staff-secondary-action--compact"
          ><Eye :size="16" aria-hidden="true" /> Ver</Link>
        </template>
      </DataTable>
      <div v-else-if="results.data.length" class="medical-results__list">
        <article v-for="result in results.data" :key="result.uuid" class="medical-results__row">
          <span class="medical-results__icon"><FlaskConical :size="20" /></span>
          <div>
            <h2><Link :href="`${base}/${result.uuid}`">{{ result.title }}</Link></h2>
            <p>Publicado el {{ formatResultDate(result.publishedAt) }}</p>
          </div>
          <span class="medical-results__muted">{{ result.documentCount }} {{ result.documentCount === 1 ? 'archivo' : 'archivos' }}</span>
          <Link :href="`${base}/${result.uuid}`" class="medical-results__button">Ver resultado <ChevronRight :size="16" /></Link>
        </article>
      </div>
      <div v-else-if="staff" class="staff-empty">
        <FlaskConical :size="28" aria-hidden="true" /><strong>No se encontraron resultados</strong>
      </div>
      <div v-else class="medical-results__empty">
        <FlaskConical :size="28" /><h2>No hay resultados para mostrar</h2>
        <p>Los informes publicados aparecerán aquí.</p>
      </div>

      <TablePagination
        v-if="staff"
        :current-page="results.meta.current_page"
        :last-page="results.meta.last_page"
        label="Paginación de resultados"
        @change="goToPage"
      />
      <nav v-else-if="results.meta.last_page > 1" class="medical-results__pagination" aria-label="Paginación de resultados">
        <button type="button" class="medical-results__button" :disabled="results.meta.current_page === 1" @click="goToPage(results.meta.current_page - 1)">Anterior</button>
        <span>{{ results.meta.current_page }} de {{ results.meta.last_page }}</span>
        <button type="button" class="medical-results__button" :disabled="results.meta.current_page === results.meta.last_page" @click="goToPage(results.meta.current_page + 1)">Siguiente</button>
      </nav>
    </component>
  </section>
</template>
