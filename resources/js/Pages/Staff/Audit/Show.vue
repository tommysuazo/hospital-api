<script setup>
import { Head } from '@inertiajs/vue3'
import { List, ScrollText } from '@lucide/vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })
defineProps({ event: { type: Object, required: true } })

const labels = {
  doctor: 'Doctor',
  previous_date: 'Fecha anterior de la cita',
  appointment_date: 'Fecha de la cita',
  turn: 'Turno',
  attachments: 'Cantidad de adjuntos',
  role: 'Rol seleccionado',
  permissions: 'Permisos asignados',
  weekday: 'Día de la semana',
  schedule: 'Horario guardado',
  starts_on: 'Fecha de inicio',
  ends_on: 'Fecha de finalización',
  start_time: 'Hora de inicio',
  end_time: 'Hora de finalización',
  purpose: 'Motivo del correo',
}
const purposes = { registration: 'Registro de cuenta', password_reset: 'Restablecer contraseña', login: 'Inicio de sesión' }
const dateFields = ['previous_date', 'appointment_date', 'starts_on', 'ends_on']
const days = {
  monday: 'Lunes', tuesday: 'Martes', wednesday: 'Miércoles', thursday: 'Jueves',
  friday: 'Viernes', saturday: 'Sábado', sunday: 'Domingo',
}

function formatDetail(key, value) {
  if (dateFields.includes(key)) return value.split('-').reverse().join('/')
  if (key === 'purpose') return purposes[value] ?? value
  if (key === 'weekday') return days[value] ?? value
  if (key === 'schedule') return value.map((range) => range.replace(/^\w+/, (day) => days[day] ?? day)).join(', ') || 'Sin franjas'
  if (Array.isArray(value)) return value.join(', ') || 'Ninguno'
  return value
}
</script>

<template>
  <Head title="Detalle de actividad" />
  <section>
    <header class="staff-page-heading staff-page-heading--actions">
      <div><StaffDetailBack href="/staff/audit" /><h1>Detalle de actividad</h1></div>
    </header>
    <div class="staff-detail-layout">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="event.subject">
          <template #icon><ScrollText :size="25" aria-hidden="true" /></template>
          <template #status><span class="staff-status staff-status--completed">{{ event.action }}</span></template>
        </StaffDetailSummary>
        <StaffDetailCard title="Datos de la actividad" :icon="ScrollText">
          <dl>
            <div><dt>Fecha y hora</dt><dd>{{ event.date }} {{ event.time }}</dd></div>
            <div><dt>Usuario</dt><dd>{{ event.actor }}{{ event.actorType ? ' · ' + event.actorType : '' }}</dd></div>
            <div><dt>Módulo</dt><dd>{{ event.module }}</dd></div>
            <div><dt>ID del registro</dt><dd>{{ event.subjectId }}</dd></div>
          </dl>
        </StaffDetailCard>
        <StaffDetailCard v-if="Object.keys(event.details).length" title="Detalle del registro" :icon="List">
          <dl>
            <template v-for="(value, key) in event.details" :key="key">
              <div v-if="value != null && labels[key]"><dt>{{ labels[key] }}</dt><dd>{{ formatDetail(key, value) }}</dd></div>
            </template>
          </dl>
        </StaffDetailCard>
      </div>
    </div>
  </section>
</template>
