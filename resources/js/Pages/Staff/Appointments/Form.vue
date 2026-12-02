<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { CalendarDays, CircleAlert, Clock3, MapPin, Save, Stethoscope, UserRound } from '@lucide/vue'
import DatePicker from '../../../Components/DatePicker.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { consultationDateStatus } from '../../../Utils/appointmentDates'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  appointment: { type: Object, default: null },
  clients: { type: Array, default: () => [] },
  doctors: { type: Array, default: () => [] },
  reschedulingDoctor: { type: Object, default: null },
  appointmentForOptions: { type: Array, default: () => [] },
  minimumDate: { type: String, required: true },
})

const editing = computed(() => Boolean(props.appointment))
const form = useForm(editing.value ? { appointment_date: props.appointment.date } : {
  client_uuid: '',
  doctor_uuid: '',
  medical_area_slug: '',
  appointment_for: 'self',
  appointment_date: '',
  reason: '',
})
const areaFilter = ref('')

const dayLabels = { monday: 'lunes', tuesday: 'martes', wednesday: 'miércoles', thursday: 'jueves', friday: 'viernes', saturday: 'sábado', sunday: 'domingo' }
const dateMessages = {
  past: 'La fecha no puede estar en el pasado.',
  'no-schedule': 'El doctor no consulta ese día.',
  absence: 'El doctor tiene una ausencia registrada en esa fecha.',
  available: 'La fecha está dentro de la disponibilidad habitual.',
}
const medicalAreas = computed(() => {
  const areas = new Map()
  props.doctors.forEach((doctor) => doctor.medicalAreas.forEach((area) => areas.set(area.slug, area)))
  return [...areas.values()].sort((a, b) => areaName(a).localeCompare(areaName(b), 'es'))
})
const availableDoctors = computed(() => props.doctors.filter((doctor) => !areaFilter.value || doctor.medicalAreas.some((area) => area.slug === areaFilter.value)))
const clientOptions = computed(() => props.clients.map((client) => ({
  value: client.uuid,
  label: `${client.name} · ${client.document || client.email}`,
})))
const areaFilterOptions = computed(() => [
  { value: '', label: 'Todas las áreas médicas' },
  ...medicalAreas.value.map((area) => ({ value: area.slug, label: areaName(area) })),
])
const doctorOptions = computed(() => availableDoctors.value.map((doctor) => ({ value: doctor.uuid, label: doctor.name })))
const selectedDoctor = computed(() => editing.value
  ? props.reschedulingDoctor
  : availableDoctors.value.find((doctor) => doctor.uuid === form.doctor_uuid))
const selectedDoctorAreas = computed(() => selectedDoctor.value?.medicalAreas || [])
const appointmentAreaOptions = computed(() => selectedDoctorAreas.value.map((area) => ({ value: area.slug, label: areaName(area) })))
const selectedArea = computed(() => selectedDoctorAreas.value.find((area) => area.slug === form.medical_area_slug))
const onlyAreaSlug = computed(() => selectedDoctorAreas.value.length === 1 ? selectedDoctorAreas.value[0].slug : '')
const dateAvailability = computed(() => consultationDateStatus(selectedDoctor.value, form.appointment_date, props.minimumDate))
const canSubmit = computed(() => (editing.value || (form.client_uuid && selectedArea.value)) && dateAvailability.value === 'available' && !form.processing)

function isConsultationDate(date) {
  return consultationDateStatus(selectedDoctor.value, date, props.minimumDate) === 'available'
}

if (!editing.value) {
  watch(areaFilter, (slug) => {
    if (!selectedDoctor.value) form.doctor_uuid = ''
    form.medical_area_slug = slug || selectedArea.value?.slug || onlyAreaSlug.value
  })

  watch(() => form.doctor_uuid, (value, oldValue) => {
    if (oldValue && value !== oldValue) form.appointment_date = ''
    form.medical_area_slug = areaFilter.value || onlyAreaSlug.value
  })
}

function areaName(area) { return area.names?.es || Object.values(area.names || {})[0] || area.slug }
function formatTime(time) {
  const [hour, minute] = time.split(':').map(Number)
  return new Intl.DateTimeFormat('es-DO', { hour: 'numeric', minute: '2-digit' }).format(new Date(2026, 0, 1, hour, minute))
}
function submit() {
  if (!canSubmit.value) return

  if (editing.value) form.put(`/staff/appointments/${props.appointment.uuid}`, { preserveScroll: true })
  else form.post('/staff/appointments', { preserveScroll: true })
}
</script>

<template>
  <Head :title="editing ? 'Reprogramar cita' : 'Nueva cita'" />
  <section class="staff-appointments">
    <header class="staff-page-heading"><div><nav><Link href="/staff">Administración</Link><b>/</b><Link href="/staff/appointments">Citas</Link><b>/</b><strong>{{ editing ? 'Reprogramar' : 'Nueva' }}</strong></nav><h1>{{ editing ? 'Reprogramar cita' : 'Registrar nueva cita' }}</h1><p v-if="editing">Elige una nueva fecha con el doctor de esta cita. Para cambiar de doctor, <Link href="/staff/appointments/create">registra una nueva cita</Link>.</p><p v-else>Selecciona el paciente, el doctor y una fecha disponible.</p></div></header>

    <div v-if="form.errors.appointment" class="staff-feedback staff-feedback--error"><CircleAlert :size="19" /><span>{{ form.errors.appointment }}</span></div>

    <form class="staff-appointment-form" @submit.prevent="submit">
      <div class="staff-appointment-form__fields">
        <section v-if="!editing" class="staff-form-section">
          <header><span>1</span><div><h2>Paciente</h2><p>Selecciona la persona para quien registrarás la cita.</p></div></header>
          <SelectDropdown
            v-model="form.client_uuid"
            class="staff-field"
            trigger-id="staff-appointment-client"
            label="Paciente activo"
            placeholder="Selecciona un paciente"
            :options="clientOptions"
            :error="form.errors.client_uuid"
            required
          />
        </section>

        <section v-if="!editing" class="staff-form-section">
          <header><span>2</span><div><h2>Especialidad y doctor</h2><p>Solo aparecen doctores con agenda activa.</p></div></header>
          <div class="staff-form-grid">
            <SelectDropdown
              v-model="areaFilter"
              class="staff-field"
              trigger-id="staff-appointment-area-filter"
              label="Área médica"
              :options="areaFilterOptions"
              :error="areaFilter || selectedDoctorAreas.length < 2 ? form.errors.medical_area_slug : undefined"
            />
            <SelectDropdown
              v-model="form.doctor_uuid"
              class="staff-field"
              trigger-id="staff-appointment-doctor"
              label="Doctor"
              placeholder="Selecciona un doctor"
              :options="doctorOptions"
              :error="form.errors.doctor_uuid"
              required
            />
            <SelectDropdown
              v-if="!areaFilter && selectedDoctorAreas.length > 1"
              v-model="form.medical_area_slug"
              class="staff-field staff-field--wide"
              trigger-id="staff-appointment-area"
              label="Área de la cita"
              placeholder="Selecciona un área"
              :options="appointmentAreaOptions"
              :error="form.errors.medical_area_slug"
              required
            />
          </div>
          <div v-if="selectedDoctor" class="staff-doctor-summary"><span><Stethoscope :size="19" /></span><div><strong>{{ selectedDoctor.name }}</strong><small><MapPin :size="13" /> Consultorio {{ selectedDoctor.room || 'por asignar' }}</small></div></div>
        </section>

        <section class="staff-form-section">
          <header><span v-if="!editing">3</span><div><h2>Fecha y disponibilidad</h2><p>El turno se asignará automáticamente.</p></div></header>
          <div class="staff-form-grid">
            <div class="staff-field staff-field--date">
              <label for="appointment-date">Fecha de la cita</label>
              <DatePicker
                trigger-id="appointment-date"
                trigger-class="staff-date-trigger"
                :value="form.appointment_date"
                :minimum-date="minimumDate"
                :is-date-available="isConsultationDate"
                :disabled="!selectedDoctor"
                @change="form.appointment_date = $event; form.clearErrors('appointment_date', 'appointment')"
              />
              <small v-if="form.errors.appointment_date">{{ form.errors.appointment_date }}</small>
            </div>
            <div class="staff-schedule-summary"><span><Clock3 :size="16" /> Horario habitual</span><template v-if="selectedDoctor"><p>{{ [...new Set(selectedDoctor.schedules.map((item) => dayLabels[item.dayOfWeek]))].join(', ') }}</p><small v-for="schedule in selectedDoctor.schedules" :key="`${schedule.dayOfWeek}-${schedule.startTime}`">{{ dayLabels[schedule.dayOfWeek] }} · {{ formatTime(schedule.startTime) }}–{{ formatTime(schedule.endTime) }}</small></template><p v-else>{{ editing ? 'El doctor de esta cita no tiene disponibilidad para reprogramarla.' : 'Selecciona un doctor.' }}</p></div>
          </div>
          <p v-if="dateAvailability" class="staff-availability" :class="{ 'staff-availability--valid': dateAvailability === 'available' }"><CalendarDays :size="16" /> {{ dateMessages[dateAvailability] }}</p>
        </section>

        <section v-if="!editing" class="staff-form-section">
          <header><span>4</span><div><h2>Detalles</h2><p>Indica para quién es la visita y el motivo clínico.</p></div></header>
          <div class="staff-form-grid">
            <SelectDropdown
              v-model="form.appointment_for"
              class="staff-field"
              trigger-id="staff-appointment-for"
              label="La cita es para"
              :options="appointmentForOptions"
            />
            <label class="staff-field staff-field--wide"><span>Motivo de consulta <em>Opcional</em></span><textarea v-model.trim="form.reason" rows="4" maxlength="1000" placeholder="Información relevante para la consulta"></textarea><small v-if="form.errors.reason">{{ form.errors.reason }}</small></label>
          </div>
        </section>
      </div>

      <aside class="staff-appointment-form__summary"><span><UserRound :size="23" /></span><h2>{{ editing ? appointment.client.name : 'Resumen de cita' }}</h2><dl><div><dt>Doctor</dt><dd>{{ editing ? appointment.doctor.name : selectedDoctor?.name || 'Por seleccionar' }}</dd></div><div><dt>Área</dt><dd>{{ editing ? appointment.medicalArea.name : selectedArea ? areaName(selectedArea) : 'Por seleccionar' }}</dd></div><div><dt>Fecha</dt><dd>{{ form.appointment_date || 'Por seleccionar' }}</dd></div></dl><button type="submit" :disabled="!canSubmit"><Save :size="17" /> {{ form.processing ? 'Guardando…' : editing ? 'Guardar fecha' : 'Crear cita' }}</button><Link href="/staff/appointments">Cancelar</Link></aside>
    </form>
  </section>
</template>
