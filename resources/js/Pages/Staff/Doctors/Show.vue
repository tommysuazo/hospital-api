<script setup>
import { Head, Link } from '@inertiajs/vue3'
import { ArrowLeft, FileText, Pencil, Shapes, ShieldCheck, Stethoscope, UserRound } from '@lucide/vue'
import DoctorStatusAction from '../../../Components/staff/DoctorStatusAction.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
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
const languages = [{ code: 'es', name: 'Español' }, { code: 'en', name: 'Inglés' }]
</script>

<template>
  <Head :title="doctor.name || 'Perfil de doctor'" />
  <section class="staff-doctors">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <Link :href="canList ? base : '/staff'" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> {{ canList ? 'Médicos' : 'Dashboard' }}</Link>
        <h1>Detalle del doctor</h1>
      </div>
      <Link v-if="canEdit" :href="base + '/' + doctor.uuid + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <div class="staff-detail-layout" :class="{ 'staff-detail-layout--with-sidebar': canChangeStatus }">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="doctor.name || 'Perfil sin cuenta vinculada'">
          <template #icon>
            <img v-if="doctor.photo" :src="doctor.photo" alt="" width="52" height="52" />
            <UserRound v-else :size="25" aria-hidden="true" />
          </template>
          <template #status>
            <span class="staff-status" :class="doctor.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ doctor.isActive ? 'Activo' : 'Suspendido' }}</span>
          </template>
        </StaffDetailSummary>

        <div class="staff-detail-grid">
          <StaffDetailCard title="Datos del perfil" :icon="UserRound">
            <dl>
              <div><dt>Correo</dt><dd>{{ doctor.email || '—' }}</dd></div>
              <div v-if="doctor.email && !doctor.hasActiveAccount"><dt>Cuenta de staff</dt><dd>Inactiva</dd></div>
              <div><dt>Teléfono</dt><dd>{{ doctor.phone || '—' }}</dd></div>
            </dl>
          </StaffDetailCard>
          <StaffDetailCard title="Atención médica" :icon="Stethoscope">
            <dl>
              <div><dt>Consultorio</dt><dd>{{ doctor.room || '—' }}</dd></div>
              <div><dt>Extensión</dt><dd>{{ doctor.extension || '—' }}</dd></div>
              <div><dt>Horarios activos</dt><dd>{{ doctor.activeSchedulesCount }}</dd></div>
            </dl>
          </StaffDetailCard>
        </div>

        <StaffDetailCard title="Áreas médicas" :icon="Shapes">
          <ul v-if="doctor.medicalAreas.length" class="staff-doctor-areas">
            <li v-for="area in doctor.medicalAreas" :key="area.id">{{ area.name }}<small v-if="!area.isActive"> (inactiva)</small></li>
          </ul>
          <p v-else>Sin áreas asignadas.</p>
        </StaffDetailCard>
        <StaffDetailCard v-if="languages.some(({ code }) => doctor.titles[code] || doctor.summaries[code])" title="Perfil profesional" :icon="FileText">
          <template v-for="language in languages" :key="language.code">
            <section v-if="doctor.titles[language.code] || doctor.summaries[language.code]" class="staff-doctor-language">
              <h3>{{ language.name }}</h3>
              <strong v-if="doctor.titles[language.code]">{{ doctor.titles[language.code] }}</strong>
              <p v-if="doctor.summaries[language.code]" class="staff-doctor-summary-text">{{ doctor.summaries[language.code] }}</p>
            </section>
          </template>
        </StaffDetailCard>
      </div>

      <aside v-if="canChangeStatus" class="staff-detail-sidebar">
        <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
          <div class="staff-detail-actions"><DoctorStatusAction :doctor="doctor" /></div>
        </StaffDetailCard>
      </aside>
    </div>
  </section>
</template>
