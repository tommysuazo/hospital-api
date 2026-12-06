<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, CirclePause, CirclePlay, Pencil } from '@lucide/vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-medical-areas.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  area: { type: Object, required: true },
  backUrl: { type: String, required: true },
  canEdit: Boolean,
  status: String,
})

const url = '/staff/medical-areas/' + props.area.id
const form = useForm({ is_active: props.area.isActive })

function changeStatus() {
  const active = !props.area.isActive
  const action = active ? 'Reactivar' : 'Desactivar'
  if (form.processing || !window.confirm('¿' + action + ' el área médica ' + props.area.name + '?')) return

  form.is_active = active
  form.patch(url + '/status', { preserveScroll: true })
}
</script>

<template>
  <Head :title="area.name" />
  <section class="staff-medical-areas">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <Link :href="backUrl" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> Volver</Link>
        <h1>{{ area.name }}</h1>
      </div>
      <div v-if="canEdit" class="staff-medical-area-actions">
        <Link :href="url + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
        <button type="button" class="staff-secondary-action" :class="{ 'staff-medical-area-deactivate': area.isActive }" :disabled="form.processing" @click="changeStatus">
          <CirclePause v-if="area.isActive" :size="16" aria-hidden="true" />
          <CirclePlay v-else :size="16" aria-hidden="true" />
          {{ area.isActive ? 'Desactivar' : 'Reactivar' }}
        </button>
      </div>
    </header>
    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <section class="staff-form-section staff-medical-area-details">
      <h2>Datos del área</h2>
      <dl>
        <div><dt>Estado</dt><dd><span class="staff-status" :class="area.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ area.isActive ? 'Activa' : 'Inactiva' }}</span></dd></div>
        <div><dt>Nombre en español</dt><dd>{{ area.spanishName || '—' }}</dd></div>
        <div><dt>Nombre en inglés</dt><dd>{{ area.englishName || '—' }}</dd></div>
        <div><dt>Identificador</dt><dd>{{ area.slug }}</dd></div>
        <div><dt>Doctores vinculados</dt><dd>{{ area.doctorCount }}</dd></div>
        <div><dt>Citas registradas</dt><dd>{{ area.appointmentCount }}</dd></div>
      </dl>
    </section>
  </section>
</template>
