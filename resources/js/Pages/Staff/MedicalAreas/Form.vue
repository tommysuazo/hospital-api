<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, Save } from '@lucide/vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-medical-areas.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  area: { type: Object, default: null },
  backUrl: { type: String, required: true },
})

const base = '/staff/medical-areas'
const title = props.area ? 'Editar área médica' : 'Nueva área médica'
const form = useForm({
  name_es: props.area?.spanishName ?? '',
  name_en: props.area?.englishName ?? '',
})

function save() {
  if (form.processing) return
  if (props.area) form.put(base + '/' + props.area.id, { preserveScroll: true })
  else form.post(base, { preserveScroll: true })
}
</script>

<template>
  <Head :title="title" />
  <section class="staff-medical-areas">
    <header class="staff-page-heading">
      <div>
        <Link :href="backUrl" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> Volver</Link>
        <h1>{{ title }}<template v-if="area"> · {{ area.name }}</template></h1>
      </div>
    </header>
    <form class="staff-medical-area-form" @submit.prevent="save">
      <section class="staff-form-section">
        <h2>Nombres del área</h2>
        <div class="staff-form-grid">
          <label class="staff-field">
            <span>Nombre en español</span>
            <input v-model.trim="form.name_es" maxlength="255" required />
            <small v-if="form.errors.name_es">{{ form.errors.name_es }}</small>
          </label>
          <label class="staff-field">
            <span>Nombre en inglés <em>Opcional</em></span>
            <input v-model.trim="form.name_en" maxlength="255" />
            <small v-if="form.errors.name_en">{{ form.errors.name_en }}</small>
          </label>
        </div>
      </section>
      <div class="staff-medical-area-actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing"><Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : 'Guardar' }}</button>
        <Link :href="backUrl" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
