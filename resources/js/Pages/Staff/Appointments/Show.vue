<script setup>
import { ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import {
  ArrowLeft, Ban, CalendarCheck, CalendarDays, CircleAlert, CircleCheck, Clock3, FileText,
  Mail, MapPin, Pencil, Phone, Stethoscope, UserRound, UserX,
} from '@lucide/vue'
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
    <header class="staff-page-heading staff-page-heading--actions"><div><nav><Link href="/staff">Administración</Link><b>/</b><Link href="/staff/appointments">Citas</Link><b>/</b><strong>Detalle</strong></nav><h1>Detalle de la cita</h1><p>Consulta la información y el historial operativo de esta visita.</p></div><Link v-if="appointment.canManage" :href="`/staff/appointments/${appointment.uuid}/edit`" class="staff-secondary-action"><Pencil :size="17" /> Reprogramar</Link></header>

    <div v-if="status" class="staff-feedback staff-feedback--success"><CircleCheck :size="19" /><span>{{ status }}</span></div>
    <div v-if="$page.props.errors?.appointment" class="staff-feedback staff-feedback--error"><CircleAlert :size="19" /><span>{{ $page.props.errors.appointment }}</span></div>

    <div class="staff-appointment-detail">
      <div class="staff-appointment-detail__main">
        <article class="staff-panel staff-appointment-hero"><div><span class="staff-appointment-hero__icon"><CalendarDays :size="25" /></span><div><small>Fecha programada</small><h2>{{ appointment.dateLabel }}</h2><p>Turno #{{ appointment.turnNumber }} · {{ appointment.medicalArea.name }}</p></div></div><span class="staff-status" :class="`staff-status--${appointment.status}`">{{ statusLabels[appointment.status] }}</span></article>

        <div class="staff-detail-grid">
          <article class="staff-panel staff-info-card"><header><UserRound :size="19" /><h2>Paciente</h2></header><dl><div><dt>Nombre</dt><dd>{{ appointment.client.name }}</dd></div><div><dt>Documento</dt><dd>{{ appointment.client.document || 'No registrado' }}</dd></div><div><dt>Correo</dt><dd><Mail :size="13" /> {{ appointment.client.email }}</dd></div><div><dt>Teléfono</dt><dd><Phone :size="13" /> {{ appointment.client.phone }}</dd></div></dl></article>
          <article class="staff-panel staff-info-card"><header><Stethoscope :size="19" /><h2>Atención médica</h2></header><dl><div><dt>Doctor</dt><dd>{{ appointment.doctor.name }}</dd></div><div><dt>Área</dt><dd>{{ appointment.medicalArea.name }}</dd></div><div><dt>Consultorio</dt><dd><MapPin :size="13" /> {{ appointment.doctor.room || 'Por asignar' }}</dd></div><div><dt>Para</dt><dd>{{ appointment.appointmentFor === 'self' ? 'Paciente' : 'Dependiente' }}</dd></div></dl></article>
        </div>

        <article class="staff-panel staff-reason-card"><header><FileText :size="18" /><h2>Motivo de consulta</h2></header><p>{{ appointment.reason || 'No se proporcionó un motivo para esta cita.' }}</p></article>

        <article class="staff-panel staff-timeline"><header class="staff-panel__header"><div><h2>Historial de la cita</h2><p>Registro inmutable de acciones y cambios.</p></div></header><ol><li v-for="history in appointment.histories" :key="`${history.createdAt}-${history.event}`"><span><Clock3 :size="15" /></span><div><strong>{{ historyLabels[history.event] || history.event }}</strong><p v-if="history.note">{{ history.note }}</p><small>{{ history.actor }} · {{ history.createdAtLabel }}</small></div></li></ol></article>
      </div>

      <aside class="staff-appointment-actions">
        <article class="staff-panel"><header><h2>Acciones administrativas</h2><p v-if="appointment.canManage">Actualiza el resultado de la visita.</p><p v-else>Esta cita ya fue cerrada.</p></header><div v-if="appointment.canManage"><button v-if="appointment.canClose" type="button" class="complete" @click="transition('complete', '¿Confirmas que esta cita fue completada?')"><CalendarCheck :size="17" /> Marcar completada</button><button v-if="appointment.canClose" type="button" @click="transition('no-show', '¿Confirmas que el paciente no asistió?')"><UserX :size="17" /> Marcar no asistió</button><button type="button" class="cancel" @click="cancelOpen = true"><Ban :size="17" /> Cancelar cita</button></div><span v-else class="staff-closed-notice"><CircleCheck :size="17" /> Estado final: {{ statusLabels[appointment.status] }}</span></article>
        <Link href="/staff/appointments" class="staff-back-button"><ArrowLeft :size="16" /> Volver a citas</Link>
      </aside>
    </div>

    <div v-if="cancelOpen" class="staff-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-title" @click.self="cancelOpen = false"><form class="staff-modal__card" @submit.prevent="cancelAppointment"><span><Ban :size="23" /></span><h2 id="cancel-title">Cancelar cita</h2><p>Esta acción cerrará la cita. El motivo quedará registrado en su historial.</p><label class="staff-field"><span>Motivo de cancelación</span><textarea v-model.trim="cancelForm.note" rows="4" maxlength="500" required></textarea><small v-if="cancelForm.errors.note">{{ cancelForm.errors.note }}</small></label><div><button type="button" @click="cancelOpen = false">Volver</button><button type="submit" class="danger" :disabled="cancelForm.processing">{{ cancelForm.processing ? 'Cancelando…' : 'Confirmar cancelación' }}</button></div></form></div>
  </section>
</template>
