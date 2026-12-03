<script setup>
import { reactive } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ChevronRight, FlaskConical, Plus, RotateCcw, Search } from '@lucide/vue'
import DatePicker from '../DatePicker.vue'
import SelectDropdown from '../SelectDropdown.vue'
import { formatResultDate, medicalResultStatuses } from '../../Utils/medicalResults'
import '../../../css/medical-results.css'

const props = defineProps({
  results: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
  staff: { type: Boolean, default: false },
  canCreate: { type: Boolean, default: false },
  status: { type: String, default: '' },
})

const base = props.staff ? '/staff/medical-results' : '/portal/medical-results'
const emptyFilters = { search: '', date: '', ...(props.staff && { status: '' }) }
const form = reactive({ ...emptyFilters, ...props.filters })
const statusOptions = [
  { value: '', label: 'Todos los estados' },
  ...Object.entries(medicalResultStatuses).map(([value, label]) => ({ value, label })),
]

function applyFilters(page = 1) {
  const filters = Object.fromEntries(Object.entries(form).filter(([, value]) => value))
  router.get(base, { ...filters, ...(page > 1 && { page }) }, { preserveState: true, preserveScroll: true, replace: true })
}

function clearFilters() {
  Object.assign(form, emptyFilters)
  applyFilters()
}
</script>

<template>
  <section class="medical-results">
    <header class="medical-results__heading">
      <div>
        <nav aria-label="Migas de pan"><Link :href="staff ? '/staff' : '/portal'">{{ staff ? 'Administración' : 'Mi portal' }}</Link><ChevronRight :size="14" /><span>Resultados médicos</span></nav>
        <h1>Resultados médicos</h1>
        <p>{{ staff ? 'Registra y publica informes para tus pacientes.' : 'Consulta los informes que el centro ha publicado para ti.' }}</p>
      </div>
      <Link v-if="canCreate" :href="`${base}/create`" class="medical-results__button medical-results__button--primary"><Plus :size="17" /> Nuevo resultado</Link>
    </header>

    <p v-if="status" class="medical-results__notice" role="status">{{ status }}</p>

    <form class="medical-results__filters" @submit.prevent="applyFilters()">
      <label class="medical-results__field"><span>Buscar</span><input v-model.trim="form.search" type="search" maxlength="100" :placeholder="staff ? 'Estudio, paciente o documento' : 'Nombre del estudio'" /></label>
      <div class="medical-results__field medical-results__date">
        <label for="results-date">Fecha de registro</label>
        <DatePicker trigger-id="results-date" trigger-class="medical-results__date-trigger" :value="form.date || ''" allow-past clearable @change="form.date = $event" />
      </div>
      <SelectDropdown v-if="staff" v-model="form.status" class="medical-results__field" trigger-id="results-status" label="Estado" :options="statusOptions" />
      <div class="medical-results__actions">
        <button class="medical-results__button medical-results__button--primary" type="submit"><Search :size="16" /> Filtrar</button>
        <button class="medical-results__button" type="button" @click="clearFilters"><RotateCcw :size="15" /> Limpiar</button>
      </div>
    </form>

    <div v-if="results.data.length" class="medical-results__list">
      <article v-for="result in results.data" :key="result.uuid" class="medical-results__row">
        <span class="medical-results__icon"><FlaskConical :size="20" /></span>
        <div>
          <h2><Link :href="`${base}/${result.uuid}`">{{ result.title }}</Link></h2>
          <p v-if="staff">{{ result.client?.name }} · {{ formatResultDate(result.registeredAt) }}</p>
          <p v-else>Publicado el {{ formatResultDate(result.publishedAt) }}</p>
        </div>
        <span class="medical-results__muted">{{ result.documentCount }} {{ result.documentCount === 1 ? 'archivo' : 'archivos' }}</span>
        <span v-if="staff" class="medical-results__badge" :class="`medical-results__badge--${result.status}`">{{ medicalResultStatuses[result.status] }}</span>
        <Link :href="`${base}/${result.uuid}`" class="medical-results__button">Ver resultado <ChevronRight :size="16" /></Link>
      </article>
    </div>
    <div v-else class="medical-results__empty">
      <FlaskConical :size="28" /><h2>No hay resultados para mostrar</h2>
      <p>{{ staff ? 'Registra un resultado o ajusta los filtros.' : 'Los informes publicados aparecerán aquí.' }}</p>
    </div>

    <nav v-if="results.meta.last_page > 1" class="medical-results__pagination" aria-label="Paginación de resultados">
      <button type="button" class="medical-results__button" :disabled="results.meta.current_page === 1" @click="applyFilters(results.meta.current_page - 1)">Anterior</button>
      <span>{{ results.meta.current_page }} de {{ results.meta.last_page }}</span>
      <button type="button" class="medical-results__button" :disabled="results.meta.current_page === results.meta.last_page" @click="applyFilters(results.meta.current_page + 1)">Siguiente</button>
    </nav>
  </section>
</template>
