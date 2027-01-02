<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { CalendarDays, CirclePause, CirclePlay, FlaskConical, Pencil, Phone, ShieldCheck, UserRound } from '@lucide/vue'
import { ref } from 'vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { formatResultDate, medicalResultStatuses } from '../../../Utils/medicalResults'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-patients.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  patient: { type: Object, required: true },
  photoUrl: { type: String, default: null },
  appointments: { type: Array, default: null },
  results: { type: Array, default: null },
  canEdit: Boolean,
  canChangeStatus: Boolean,
  canList: Boolean,
  status: String,
})

const base = '/staff/clients'
const form = useForm({ is_active: props.patient.isActive })
const failedPhotoUrl = ref(null)
const confirmAction = useStaffConfirmation()
const genders = { male: 'Masculino', female: 'Femenino', other: 'Otro' }
const appointmentStatuses = { confirmed: 'Confirmada', completed: 'Completada', cancelled: 'Cancelada', no_show: 'No asistió' }

async function changeStatus() {
  const activating = !props.patient.isActive
  if (form.processing || !await confirmAction({
    title: activating ? 'Reactivar cuenta' : 'Suspender cuenta',
    message: activating
      ? `La cuenta de ${props.patient.name} volverá a estar activa.`
      : `${props.patient.name} perderá el acceso a su portal mientras la cuenta esté suspendida.`,
    confirmLabel: activating ? 'Reactivar' : 'Suspender',
    variant: activating ? 'positive' : 'danger',
    icon: activating ? CirclePlay : CirclePause,
  })) return

  form.is_active = activating
  form.patch(base + '/' + props.patient.uuid + '/status', { preserveScroll: true })
}
</script>

<template>
  <Head :title="patient.name" />
  <section class="staff-patients">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <StaffDetailBack :href="canList ? base : '/staff'" />
        <h1>Detalle del cliente</h1>
      </div>
      <Link v-if="canEdit" :href="base + '/' + patient.uuid + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <div class="staff-detail-layout" :class="{ 'staff-detail-layout--with-sidebar': canChangeStatus }">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="patient.name" class="staff-patient-summary">
          <template #icon>
            <img v-if="photoUrl && photoUrl !== failedPhotoUrl" :key="photoUrl" :src="photoUrl" alt="" @error="failedPhotoUrl = photoUrl" />
            <UserRound v-else :size="25" aria-hidden="true" />
          </template>
          <template #status>
            <span class="staff-status" :class="patient.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ patient.isActive ? 'Cuenta activa' : 'Cuenta suspendida' }}</span>
          </template>
        </StaffDetailSummary>

        <div class="staff-detail-grid">
          <StaffDetailCard title="Datos del cliente" :icon="UserRound">
            <dl>
              <div><dt>{{ patient.documentType === 'passport' ? 'Pasaporte' : 'Cédula' }}</dt><dd>{{ patient.documentNumber }}</dd></div>
              <div><dt>Fecha de nacimiento</dt><dd>{{ formatResultDate(patient.birthDate) }}</dd></div>
              <div><dt>Género</dt><dd>{{ genders[patient.gender] || '—' }}</dd></div>
              <div><dt>Fecha de registro</dt><dd>{{ formatResultDate(patient.registeredAt) }}</dd></div>
            </dl>
          </StaffDetailCard>
          <StaffDetailCard title="Datos de contacto" :icon="Phone">
            <dl>
              <div><dt>Teléfono</dt><dd>{{ patient.phone }}</dd></div>
              <div>
                <dt>Correo de acceso</dt>
                <dd class="staff-patient-email"><span>{{ patient.email }}<small>{{ patient.emailVerified ? 'Verificado' : 'Pendiente de verificación' }}</small></span></dd>
              </div>
            </dl>
          </StaffDetailCard>
        </div>

        <div v-if="appointments || results" class="staff-patient-activity" :class="appointments && results ? 'staff-detail-grid' : 'staff-detail-main'">
          <StaffDetailCard v-if="appointments" title="Citas recientes" :icon="CalendarDays">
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
          </StaffDetailCard>
          <StaffDetailCard v-if="results" title="Resultados recientes" :icon="FlaskConical">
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
          </StaffDetailCard>
        </div>
      </div>

      <aside v-if="canChangeStatus" class="staff-detail-sidebar">
        <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
          <div class="staff-detail-actions">
            <button
              class="staff-secondary-action"
              :class="patient.isActive ? 'staff-detail-action--danger' : 'staff-detail-action--positive'"
              type="button"
              :disabled="form.processing"
              @click="changeStatus"
            >
              <CirclePause v-if="patient.isActive" :size="16" aria-hidden="true" />
              <CirclePlay v-else :size="16" aria-hidden="true" />
              {{ patient.isActive ? 'Suspender' : 'Reactivar' }}
            </button>
          </div>
        </StaffDetailCard>
      </aside>
    </div>
  </section>
</template>
