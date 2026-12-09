<script setup>
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { CircleAlert, Clock3, Pencil, ShieldCheck, Stethoscope } from '@lucide/vue'
import DatePicker from '../../../Components/DatePicker.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import { useLanguage } from '../../../Composables/useLanguage'
import ClientPortalLayout from '../../../Layouts/ClientPortalLayout.vue'
import { useDoctorBookingCalendar } from '../../../Composables/useDoctorBookingCalendar'
import '../../../../css/appointment-create.css'

defineOptions({ layout: ClientPortalLayout })

const props = defineProps({
  appointment: { type: Object, required: true },
  reschedulingDoctor: { type: Object, default: null },
  minimumDate: { type: String, required: true },
})

const { language } = useLanguage()
const form = useForm({
  appointment_date: props.appointment.date,
  appointment_time: props.appointment.time || '',
})
const dayLabels = { monday: 'lunes', tuesday: 'martes', wednesday: 'miércoles', thursday: 'jueves', friday: 'viernes', saturday: 'sábado', sunday: 'domingo' }
const dateMessages = {
  past: 'La fecha no puede estar en el pasado.',
  'no-schedule': 'El doctor no consulta ese día de la semana.',
  absence: 'El doctor no está disponible en esa fecha.',
  'no-slots': 'No hay horas disponibles con al menos cuatro horas de anticipación.',
  available: 'La fecha coincide con el horario habitual del doctor.',
}

const booking = useDoctorBookingCalendar(() => props.reschedulingDoctor ? '/portal/appointments/' + props.appointment.uuid + '/availability' : '', () => (form.appointment_date || props.minimumDate))
const timeOptions = computed(() => booking.options(form.appointment_date, language.value === 'en' ? 'en-US' : 'es-DO'))
const dateAvailability = computed(() => booking.status(form.appointment_date))
const isConsultationDate = booking.available
const canSubmit = computed(() => dateAvailability.value === 'available' && timeOptions.value.some(option => option.value === form.appointment_time) && !form.processing)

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
          <div class="appointment-date-grid">
            <div class="appointment-field appointment-field--date">
              <label for="appointment-date">Fecha</label>
              <DatePicker
                trigger-id="appointment-date"
                trigger-class="appointment-field__date-trigger"
                :value="form.appointment_date"
                :minimum-date="minimumDate"
                :is-date-available="isConsultationDate"
                :disabled="!reschedulingDoctor"
                :english="language === 'en'"
                @month-change="booking.load"
                @change="form.appointment_date = $event; form.appointment_time = ''; form.clearErrors('appointment_date', 'appointment_time', 'appointment')"
              />
              <small v-if="form.errors.appointment_date" class="appointment-field__error">{{ form.errors.appointment_date }}</small>
            </div>
            <div class="appointment-field">
              <SelectDropdown v-model="form.appointment_time" trigger-id="appointment-time" :label="language === 'en' ? 'Time' : 'Hora'"
                :placeholder="language === 'en' ? 'Select a time' : 'Selecciona una hora'" :options="timeOptions" :disabled="booking.loading.value || !timeOptions.length" :error="form.errors.appointment_time" />
              <small v-if="booking.loading.value" role="status">{{ language === 'en' ? 'Loading availability…' : 'Cargando disponibilidad…' }}</small>
              <button v-if="booking.error.value" type="button" class="appointment-availability-retry" @click="booking.load(booking.month.value)">{{ language === 'en' ? 'Unable to load availability. Retry.' : 'No se pudo cargar la disponibilidad. Reintentar.' }}</button>
            </div>
            <div class="appointment-schedule"><span><Clock3 :size="17" /> Horario habitual</span><template v-if="reschedulingDoctor"><small v-for="schedule in reschedulingDoctor.schedules" :key="`${schedule.dayOfWeek}-${schedule.startTime}`">{{ dayLabels[schedule.dayOfWeek] }} · {{ formatTime(schedule.startTime) }}–{{ formatTime(schedule.endTime) }}</small></template><p v-else>El doctor de esta cita no tiene disponibilidad para reprogramarla.</p></div>
          </div>
          <p v-if="dateAvailability" class="appointment-date-status" :class="{ 'appointment-date-status--valid': dateAvailability === 'available' }"><CircleAlert :size="17" />{{ dateMessages[dateAvailability] }}</p>
        </section>
      </div>

      <aside class="appointment-summary"><span class="appointment-summary__icon"><Stethoscope :size="22" /></span><h2>Resumen de la cita</h2><dl><div><dt>Área médica</dt><dd>{{ appointment.medicalArea.name }}</dd></div><div><dt>Doctor</dt><dd>{{ appointment.doctor.name }}</dd></div><div><dt>Fecha</dt><dd>{{ form.appointment_date }}</dd></div><div><dt>Turno actual</dt><dd>#{{ appointment.turnNumber }}</dd></div></dl><p><ShieldCheck :size="16" /> Al cambiar la fecha, el sistema asignará un nuevo número de turno.</p><button type="submit" :disabled="!canSubmit"><Pencil :size="17" />{{ form.processing ? 'Guardando…' : 'Guardar fecha' }}</button><Link href="/portal/appointments" style="display:block;margin-top:.8rem;color:#657186;font-size:.7rem;text-align:center;text-decoration:none">Cancelar</Link></aside>
    </form>
  </section>
</template>
