<script setup>
import { ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import {
  ArrowLeft, Ban, CalendarCheck, CalendarDays, CircleAlert, CircleCheck, Clock3, FileText,
  Mail, MapPin, Pencil, Phone, Stethoscope, UserRound, UserX,
} from '@lucide/vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })
const props = defineProps({ appointment: { type: Object, required: true }, status: { type: String, default: '' } })
const cancelOpen = ref(false)
const cancelForm = useForm({ note: '' })
const statusLabels = { confirmed: 'Confirmada', completed: 'Completada', cancelled: 'Cancelada', no_show: 'No asistió' }
const historyLabels = { created: 'Cita creada', rescheduled: 'Cita reprogramada', cancelled: 'Cita cancelada', completed: 'Cita completada', no_show: 'Paciente no asistió' }

function cancelAppointment() {
  cancelForm.patch(`/staff/appointments/${props.appointment.uuid}/cancel`, { preserveScroll: true, onSuccess: () => { cancelOpen.value = false } })
}
function transition(action, message) {
  if (window.confirm(message)) router.patch(`/staff/appointments/${props.appointment.uuid}/${action}`, {}, { preserveScroll: true })
}
</script>

<template>
  <Head :title="`Cita · ${appointment.client.name}`" />
  <section class="staff-appointments">
    <Link href="/staff/appointments" class="staff-secondary-action staff-secondary-action--back">
      <ArrowLeft :size="16" aria-hidden="true" /> Volver a citas
    </Link>
    <header class="staff-page-heading staff-page-heading--actions">
      <h1>Detalle de la cita</h1>
      <Link v-if="appointment.canManage" :href="`/staff/appointments/${appointment.uuid}/edit`" class="staff-secondary-action"><Pencil :size="17" /> Reprogramar</Link>
    </header>

    <div v-if="status" class="staff-feedback staff-feedback--success"><CircleCheck :size="19" /><span>{{ status }}</span></div>
    <div v-if="$page.props.errors?.appointment" class="staff-feedback staff-feedback--error"><CircleAlert :size="19" /><span>{{ $page.props.errors.appointment }}</span></div>

    <div class="staff-detail-layout staff-detail-layout--with-sidebar">
      <div class="staff-detail-main">
        <StaffDetailSummary label="Fecha programada" :title="appointment.dateLabel" :subtitle="`Turno #${appointment.turnNumber} · ${appointment.medicalArea.name}`">
          <template #icon><CalendarDays :size="25" aria-hidden="true" /></template>
          <template #status><span class="staff-status" :class="`staff-status--${appointment.status}`">{{ statusLabels[appointment.status] }}</span></template>
        </StaffDetailSummary>

        <div class="staff-detail-grid">
          <StaffDetailCard title="Paciente" :icon="UserRound">
            <dl>
              <div><dt>Nombre</dt><dd>{{ appointment.client.name }}</dd></div>
              <div><dt>Documento</dt><dd>{{ appointment.client.document || 'No registrado' }}</dd></div>
              <div><dt>Correo</dt><dd><Mail :size="13" aria-hidden="true" /> {{ appointment.client.email }}</dd></div>
              <div><dt>Teléfono</dt><dd><Phone :size="13" aria-hidden="true" /> {{ appointment.client.phone }}</dd></div>
            </dl>
          </StaffDetailCard>
          <StaffDetailCard title="Atención médica" :icon="Stethoscope">
            <dl>
              <div><dt>Doctor</dt><dd>{{ appointment.doctor.name }}</dd></div>
              <div><dt>Área</dt><dd>{{ appointment.medicalArea.name }}</dd></div>
              <div><dt>Consultorio</dt><dd><MapPin :size="13" aria-hidden="true" /> {{ appointment.doctor.room || 'Por asignar' }}</dd></div>
              <div><dt>Para</dt><dd>{{ appointment.appointmentFor === 'self' ? 'Paciente' : 'Dependiente' }}</dd></div>
            </dl>
          </StaffDetailCard>
        </div>

        <StaffDetailCard title="Motivo de consulta" :icon="FileText">
          <p>{{ appointment.reason || 'No se proporcionó un motivo para esta cita.' }}</p>
        </StaffDetailCard>

        <article class="staff-panel staff-timeline"><header class="staff-panel__header"><div><h2>Historial de la cita</h2><p>Registro inmutable de acciones y cambios.</p></div></header><ol><li v-for="history in appointment.histories" :key="`${history.createdAt}-${history.event}`"><span><Clock3 :size="15" /></span><div><strong>{{ historyLabels[history.event] || history.event }}</strong><p v-if="history.note">{{ history.note }}</p><small>{{ history.actor }} · {{ history.createdAtLabel }}</small></div></li></ol></article>
      </div>

      <aside class="staff-detail-sidebar staff-detail-sidebar--first-mobile">
        <StaffDetailCard title="Acciones administrativas" :icon="CalendarCheck">
          <p>{{ appointment.canManage ? 'Actualiza el resultado de la visita.' : 'Esta cita ya fue cerrada.' }}</p>
          <div v-if="appointment.canManage" class="staff-detail-actions">
            <button v-if="appointment.canClose" type="button" class="staff-secondary-action staff-detail-action--positive" @click="transition('complete', '¿Confirmas que esta cita fue completada?')"><CalendarCheck :size="17" /> Marcar completada</button>
            <button v-if="appointment.canClose" type="button" class="staff-secondary-action" @click="transition('no-show', '¿Confirmas que el paciente no asistió?')"><UserX :size="17" /> Marcar no asistió</button>
            <button type="button" class="staff-secondary-action staff-detail-action--danger" @click="cancelOpen = true"><Ban :size="17" /> Cancelar cita</button>
          </div>
          <span v-else class="staff-closed-notice"><CircleCheck :size="17" /> Estado final: {{ statusLabels[appointment.status] }}</span>
        </StaffDetailCard>
      </aside>
    </div>

    <div v-if="cancelOpen" class="staff-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-title" @click.self="cancelOpen = false"><form class="staff-modal__card" @submit.prevent="cancelAppointment"><span><Ban :size="23" /></span><h2 id="cancel-title">Cancelar cita</h2><p>Esta acción cerrará la cita. El motivo quedará registrado en su historial.</p><label class="staff-field"><span>Motivo de cancelación</span><textarea v-model.trim="cancelForm.note" rows="4" maxlength="500" required></textarea><small v-if="cancelForm.errors.note">{{ cancelForm.errors.note }}</small></label><div><button type="button" @click="cancelOpen = false">Volver</button><button type="submit" class="danger" :disabled="cancelForm.processing">{{ cancelForm.processing ? 'Cancelando…' : 'Confirmar cancelación' }}</button></div></form></div>
  </section>
</template>
