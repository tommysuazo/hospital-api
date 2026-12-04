<script setup>
import { Head, Link } from '@inertiajs/vue3'
import { ArrowLeft, Pencil, UserRound } from '@lucide/vue'
import DoctorStatusAction from '../../../Components/staff/DoctorStatusAction.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-doctors.css'

defineOptions({ layout: StaffLayout })

defineProps({
  doctor: { type: Object, required: true },
  canEdit: Boolean,
  canChangeStatus: Boolean,
  canList: Boolean,
  status: String,
})

const base = '/staff/doctors'
</script>

<template>
  <Head :title="doctor.name || 'Perfil de doctor'" />
  <section class="staff-doctors">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <Link :href="canList ? base : '/staff'" class="staff-doctor-back"><ArrowLeft :size="16" aria-hidden="true" /> {{ canList ? 'Médicos' : 'Dashboard' }}</Link>
        <h1>{{ doctor.name || 'Perfil sin cuenta vinculada' }}</h1>
        <p v-if="doctor.titles.es || doctor.titles.en">{{ doctor.titles.es || doctor.titles.en }}</p>
      </div>
      <div class="staff-doctor-actions">
        <Link v-if="canEdit" :href="base + '/' + doctor.uuid + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
        <DoctorStatusAction v-if="canChangeStatus" :doctor="doctor" />
      </div>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <div class="staff-doctor-details">
      <section class="staff-form-section">
        <header class="staff-doctor-summary-header">
          <img v-if="doctor.photo" class="staff-doctor-avatar" :src="doctor.photo" alt="" width="54" height="54" />
          <UserRound v-else :size="26" aria-hidden="true" />
          <h2>Datos del perfil</h2>
        </header>
        <dl class="staff-doctor-data">
          <div><dt>Estado del perfil</dt><dd><span class="staff-status" :class="doctor.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ doctor.isActive ? 'Activo' : 'Suspendido' }}</span></dd></div>
          <div><dt>Correo</dt><dd>{{ doctor.email || '—' }}</dd></div>
          <div v-if="doctor.email && !doctor.hasActiveAccount"><dt>Cuenta de staff</dt><dd>Inactiva</dd></div>
          <div><dt>Teléfono</dt><dd>{{ doctor.phone || '—' }}</dd></div>
          <div><dt>Consultorio</dt><dd>{{ doctor.room || '—' }}</dd></div>
          <div><dt>Extensión</dt><dd>{{ doctor.extension || '—' }}</dd></div>
          <div><dt>Horarios activos</dt><dd>{{ doctor.activeSchedulesCount }}</dd></div>
        </dl>
      </section>
      <section class="staff-form-section">
        <h2>Áreas médicas</h2>
        <ul v-if="doctor.medicalAreas.length" class="staff-doctor-areas">
          <li v-for="area in doctor.medicalAreas" :key="area.id">{{ area.name }}<small v-if="!area.isActive"> (inactiva)</small></li>
        </ul>
        <p v-else>Sin áreas asignadas.</p>
        <div v-for="language in [{ code: 'es', name: 'Español' }, { code: 'en', name: 'Inglés' }]" :key="language.code">
          <section v-if="doctor.titles[language.code] || doctor.summaries[language.code]" class="staff-doctor-language">
            <h3>{{ language.name }}</h3>
            <strong v-if="doctor.titles[language.code]">{{ doctor.titles[language.code] }}</strong>
            <p v-if="doctor.summaries[language.code]" class="staff-doctor-summary-text">{{ doctor.summaries[language.code] }}</p>
          </section>
        </div>
      </section>
    </div>
  </section>
</template>
