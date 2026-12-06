<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, CalendarDays, CirclePause, CirclePlay, Pencil, Shapes, ShieldCheck } from '@lucide/vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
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
const confirmAction = useStaffConfirmation()

async function changeStatus() {
  const active = !props.area.isActive
  if (form.processing || !await confirmAction({
    title: active ? 'Reactivar área médica' : 'Desactivar área médica',
    message: active
      ? `«${props.area.name}» volverá a estar disponible para nuevas citas.`
      : `«${props.area.name}» se ocultará al registrar nuevas citas.`,
    confirmLabel: active ? 'Reactivar' : 'Desactivar',
    variant: active ? 'positive' : 'danger',
    icon: active ? CirclePlay : CirclePause,
  })) return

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
        <h1>Detalle del área médica</h1>
      </div>
      <Link v-if="canEdit" :href="url + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>
    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <div class="staff-detail-layout" :class="{ 'staff-detail-layout--with-sidebar': canEdit }">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="area.name">
          <template #icon><Shapes :size="25" aria-hidden="true" /></template>
          <template #status>
            <span class="staff-status" :class="area.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ area.isActive ? 'Activa' : 'Inactiva' }}</span>
          </template>
        </StaffDetailSummary>
        <div class="staff-detail-grid">
          <StaffDetailCard title="Datos del área" :icon="Shapes">
            <dl>
              <div><dt>Nombre en español</dt><dd>{{ area.spanishName || '—' }}</dd></div>
              <div><dt>Nombre en inglés</dt><dd>{{ area.englishName || '—' }}</dd></div>
              <div><dt>Identificador</dt><dd>{{ area.slug }}</dd></div>
            </dl>
          </StaffDetailCard>
          <StaffDetailCard title="Actividad" :icon="CalendarDays">
            <dl>
              <div><dt>Doctores vinculados</dt><dd>{{ area.doctorCount }}</dd></div>
              <div><dt>Citas registradas</dt><dd>{{ area.appointmentCount }}</dd></div>
            </dl>
          </StaffDetailCard>
        </div>
      </div>

      <aside v-if="canEdit" class="staff-detail-sidebar">
        <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
          <div class="staff-detail-actions">
            <button type="button" class="staff-secondary-action" :class="area.isActive ? 'staff-detail-action--danger' : 'staff-detail-action--positive'" :disabled="form.processing" @click="changeStatus">
              <CirclePause v-if="area.isActive" :size="16" aria-hidden="true" />
              <CirclePlay v-else :size="16" aria-hidden="true" />
              {{ area.isActive ? 'Desactivar' : 'Reactivar' }}
            </button>
          </div>
        </StaffDetailCard>
      </aside>
    </div>
  </section>
</template>
