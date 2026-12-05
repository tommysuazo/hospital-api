<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, CirclePause, CirclePlay, Pencil } from '@lucide/vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { formatResultDate, medicalResultStatuses } from '../../../Utils/medicalResults'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-patients.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  patient: { type: Object, required: true },
  appointments: { type: Array, default: null },
  results: { type: Array, default: null },
  canEdit: Boolean,
  canChangeStatus: Boolean,
  canList: Boolean,
  status: String,
})

const base = '/staff/clients'
const form = useForm({ is_active: props.patient.isActive })
const genders = { male: 'Masculino', female: 'Femenino', other: 'Otro' }
const appointmentStatuses = { confirmed: 'Confirmada', completed: 'Completada', cancelled: 'Cancelada', no_show: 'No asistió' }

function changeStatus() {
  const activating = !props.patient.isActive
  const message = activating
    ? '¿Reactivar la cuenta de ' + props.patient.name + '?'
    : '¿Suspender la cuenta de ' + props.patient.name + '? El cliente perderá el acceso a su portal mientras la cuenta esté suspendida.'

  if (form.processing || !window.confirm(message)) return

  form.is_active = activating
  form.patch(base + '/' + props.patient.uuid + '/status', { preserveScroll: true })
}
</script>

<template>
  <Head :title="patient.name" />
  <section class="staff-patients">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <Link :href="canList ? base : '/staff'" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> {{ canList ? 'Clientes' : 'Dashboard' }}</Link>
        <h1>{{ patient.name }}</h1>
      </div>
      <div v-if="canEdit || canChangeStatus" class="staff-patient-actions">
        <Link v-if="canEdit" :href="base + '/' + patient.uuid + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
        <button
          v-if="canChangeStatus"
          class="staff-secondary-action"
          :class="{ 'staff-patient-suspend': patient.isActive }"
          type="button"
          :disabled="form.processing"
          @click="changeStatus"
        >
          <CirclePause v-if="patient.isActive" :size="16" aria-hidden="true" />
          <CirclePlay v-else :size="16" aria-hidden="true" />
          {{ patient.isActive ? 'Suspender' : 'Reactivar' }}
        </button>
      </div>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <div class="staff-patient-profile">
      <section class="staff-form-section">
        <h2>Datos del cliente</h2>
        <dl class="staff-patient-data">
          <div><dt>Estado de la cuenta</dt><dd><span class="staff-status" :class="patient.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ patient.isActive ? 'Activa' : 'Suspendida' }}</span></dd></div>
          <div><dt>{{ patient.documentType === 'passport' ? 'Pasaporte' : 'Cédula' }}</dt><dd>{{ patient.documentNumber }}</dd></div>
          <div><dt>Fecha de nacimiento</dt><dd>{{ formatResultDate(patient.birthDate) }}</dd></div>
          <div><dt>Género</dt><dd>{{ genders[patient.gender] || '—' }}</dd></div>
          <div><dt>Teléfono</dt><dd>{{ patient.phone }}</dd></div>
          <div><dt>Correo de acceso</dt><dd>{{ patient.email }}<small>{{ patient.emailVerified ? 'Verificado' : 'Pendiente de verificación' }}</small></dd></div>
          <div><dt>Fecha de registro</dt><dd>{{ formatResultDate(patient.registeredAt) }}</dd></div>
        </dl>
      </section>
      <div v-if="appointments || results" class="staff-patient-activity">
        <section v-if="appointments" class="staff-form-section">
          <h2>Citas recientes</h2>
          <ul v-if="appointments.length">
            <li v-for="appointment in appointments" :key="appointment.uuid">
              <div>
                <Link :href="'/staff/appointments/' + appointment.uuid">{{ formatResultDate(appointment.date) }} · Turno #{{ appointment.turnNumber }}</Link>
                <small v-if="appointment.doctor">{{ appointment.doctor }}</small>
              </div>
              <span class="staff-status" :class="'staff-status--' + appointment.status">{{ appointmentStatuses[appointment.status] }}</span>
            </li>
          </ul>
          <p v-else>Sin citas registradas.</p>
        </section>
        <section v-if="results" class="staff-form-section">
          <h2>Resultados recientes</h2>
          <ul v-if="results.length">
            <li v-for="result in results" :key="result.uuid">
              <div>
                <Link :href="'/staff/medical-results/' + result.uuid">{{ result.title }}</Link>
                <small>{{ formatResultDate(result.registeredAt) }}</small>
              </div>
              <span>{{ medicalResultStatuses[result.status] }}</span>
            </li>
          </ul>
          <p v-else>Sin resultados registrados.</p>
        </section>
      </div>
    </div>
  </section>
</template>
