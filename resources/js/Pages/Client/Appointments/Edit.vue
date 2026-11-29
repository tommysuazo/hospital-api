<script setup>
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { CalendarDays, CircleAlert, Clock3, Pencil, ShieldCheck, Stethoscope } from '@lucide/vue'
import ClientPortalLayout from '../../../Layouts/ClientPortalLayout.vue'
import '../../../../css/appointment-create.css'

defineOptions({ layout: ClientPortalLayout })

const props = defineProps({
  appointment: { type: Object, required: true },
  reschedulingDoctor: { type: Object, default: null },
  minimumDate: { type: String, required: true },
})

const form = useForm({
  appointment_date: props.appointment.date,
})
const jsDays = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday']
const dayLabels = { monday: 'lunes', tuesday: 'martes', wednesday: 'miércoles', thursday: 'jueves', friday: 'viernes', saturday: 'sábado', sunday: 'domingo' }

const dateAvailability = computed(() => {
  const doctor = props.reschedulingDoctor
  if (!form.appointment_date || !doctor) return null
  if (form.appointment_date < props.minimumDate) return { valid: false, message: 'La fecha no puede estar en el pasado.' }
  const [year, month, day] = form.appointment_date.split('-').map(Number)
  const dayName = jsDays[new Date(year, month - 1, day, 12).getDay()]
  if (!doctor.schedules.some((schedule) => schedule.dayOfWeek === dayName)) return { valid: false, message: 'El doctor no consulta ese día de la semana.' }
  if (doctor.unavailabilities.some((period) => form.appointment_date >= period.startsOn && form.appointment_date <= period.endsOn)) return { valid: false, message: 'El doctor no está disponible en esa fecha.' }
  return { valid: true, message: 'La fecha coincide con el horario habitual del doctor.' }
})
const canSubmit = computed(() => dateAvailability.value?.valid && !form.processing)

function formatTime(time) { const [hour, minute] = time.split(':').map(Number); return new Intl.DateTimeFormat('es-DO', { hour: 'numeric', minute: '2-digit' }).format(new Date(2026, 0, 1, hour, minute)) }
function submit() {
  if (!canSubmit.value) return

  form.put(`/portal/appointments/${props.appointment.uuid}`, { preserveScroll: true })
}
</script>

<template>
  <Head title="Reprogramar cita" />
  <section class="appointment-create">
    <header class="appointment-create__heading">
      <div><nav aria-label="Migas de pan"><Link href="/portal">Mi portal</Link><span>/</span><Link href="/portal/appointments">Historial</Link><span>/</span><strong>Reprogramar cita</strong></nav><span class="appointment-create__eyebrow"><Pencil :size="16" /> Cita pendiente</span><h1>Reprograma tu cita</h1><p>Elige una nueva fecha con el doctor de esta cita. Para consultar con otro doctor, <Link href="/portal/appointments/create">solicita una nueva cita</Link>.</p></div>
      <div class="appointment-create__security"><ShieldCheck :size="20" /><span><strong>Cambio protegido</strong><small>Validaremos nuevamente la disponibilidad</small></span></div>
    </header>

    <div v-if="form.errors.appointment" class="appointment-feedback appointment-feedback--error" role="alert"><CircleAlert :size="20" /><div><strong>No pudimos reprogramar la cita</strong><p>{{ form.errors.appointment }}</p></div></div>

    <form class="appointment-create__layout" @submit.prevent="submit">
      <div class="appointment-form">
        <section class="appointment-step">
          <header class="appointment-step__header"><div><h2>Fecha de consulta</h2><p>Elige una fecha compatible con el horario del doctor.</p></div></header>
          <div class="appointment-date-grid"><label class="appointment-field"><span>Fecha</span><span class="appointment-field__control"><CalendarDays :size="18" /><input v-model="form.appointment_date" type="date" :min="minimumDate" :disabled="!reschedulingDoctor" required /></span><small v-if="form.errors.appointment_date" class="appointment-field__error">{{ form.errors.appointment_date }}</small></label><div class="appointment-schedule"><span><Clock3 :size="17" /> Horario habitual</span><template v-if="reschedulingDoctor"><small v-for="schedule in reschedulingDoctor.schedules" :key="`${schedule.dayOfWeek}-${schedule.startTime}`">{{ dayLabels[schedule.dayOfWeek] }} · {{ formatTime(schedule.startTime) }}–{{ formatTime(schedule.endTime) }}</small></template><p v-else>El doctor de esta cita no tiene disponibilidad para reprogramarla.</p></div></div>
          <p v-if="dateAvailability" class="appointment-date-status" :class="{ 'appointment-date-status--valid': dateAvailability.valid }"><CircleAlert :size="17" />{{ dateAvailability.message }}</p>
        </section>
      </div>

      <aside class="appointment-summary"><span class="appointment-summary__icon"><Stethoscope :size="22" /></span><h2>Resumen de la cita</h2><dl><div><dt>Área médica</dt><dd>{{ appointment.medicalArea.name }}</dd></div><div><dt>Doctor</dt><dd>{{ appointment.doctor.name }}</dd></div><div><dt>Fecha</dt><dd>{{ form.appointment_date }}</dd></div><div><dt>Turno actual</dt><dd>#{{ appointment.turnNumber }}</dd></div></dl><p><ShieldCheck :size="16" /> Al cambiar la fecha, el sistema asignará un nuevo número de turno.</p><button type="submit" :disabled="!canSubmit"><Pencil :size="17" />{{ form.processing ? 'Guardando…' : 'Guardar fecha' }}</button><Link href="/portal/appointments" style="display:block;margin-top:.8rem;color:#657186;font-size:.7rem;text-align:center;text-decoration:none">Cancelar</Link></aside>
    </form>
  </section>
</template>
