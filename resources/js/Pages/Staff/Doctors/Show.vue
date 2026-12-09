<script setup>
import { Head, Link } from '@inertiajs/vue3'
import { FileText, Pencil, Shapes, ShieldCheck, UserRound } from '@lucide/vue'
import DoctorScheduleCalendar from '../../../Components/staff/DoctorScheduleCalendar.vue'
import DoctorStatusAction from '../../../Components/staff/DoctorStatusAction.vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-doctors.css'

defineOptions({ layout: StaffLayout })

defineProps({
  doctor: { type: Object, required: true },
  canEdit: Boolean,
  canChangeStatus: Boolean,
  schedule: Object,
  canManageSchedule: Boolean,
  canList: Boolean,
  status: String,
})

const base = '/staff/doctors'
const languages = [{ code: 'es', name: 'Español' }, { code: 'en', name: 'Inglés' }]
</script>

<template>
  <Head :title="doctor.name || 'Perfil de doctor'" />
  <section class="staff-doctors staff-profile-detail">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <StaffDetailBack :fallback="canList ? base : '/staff'" />
        <h1>Detalle del doctor</h1>
      </div>
      <Link v-if="canEdit" :href="base + '/' + doctor.uuid + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <div class="staff-detail-main">
      <div class="staff-profile-detail__columns" :class="{ 'staff-profile-detail__columns--with-actions': canChangeStatus }">
        <div class="staff-detail-main">
          <div class="staff-profile-detail__portrait">
            <img v-if="doctor.photo" class="staff-profile-detail__photo" :src="doctor.photo" alt="" width="240" height="240" />
            <div v-else class="staff-profile-detail__photo" aria-hidden="true"><UserRound :size="48" /></div>
            <span class="staff-status staff-profile-detail__status" :class="doctor.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">
              {{ doctor.isActive ? 'Activo' : 'Suspendido' }}
            </span>
          </div>

          <StaffDetailCard title="Áreas médicas" :icon="Shapes">
            <ul v-if="doctor.medicalAreas.length" class="staff-profile-detail__tags">
              <li v-for="area in doctor.medicalAreas" :key="area.id">{{ area.name }}<small v-if="!area.isActive"> (inactiva)</small></li>
            </ul>
            <p v-else>Sin áreas asignadas.</p>
          </StaffDetailCard>
        </div>

        <StaffDetailCard title="Datos generales" :icon="UserRound">
          <dl class="staff-profile-detail__fields">
            <div><dt>Nombre</dt><dd>{{ doctor.name || 'Perfil sin cuenta vinculada' }}</dd></div>
            <div><dt>Correo</dt><dd>{{ doctor.email || '—' }}</dd></div>
            <div><dt>Teléfono</dt><dd>{{ doctor.phone || '—' }}</dd></div>
            <div v-if="doctor.email && !doctor.hasActiveAccount"><dt>Cuenta de staff</dt><dd>Inactiva</dd></div>
            <div><dt>Consultorio</dt><dd>{{ doctor.room || '—' }}</dd></div>
            <div><dt>Extensión</dt><dd>{{ doctor.extension || '—' }}</dd></div>
            <div><dt>Horarios activos</dt><dd>{{ doctor.activeSchedulesCount }}</dd></div>
          </dl>
        </StaffDetailCard>

        <aside v-if="canChangeStatus" class="staff-detail-sidebar">
          <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
            <div class="staff-detail-actions"><DoctorStatusAction :doctor="doctor" /></div>
          </StaffDetailCard>
        </aside>
      </div>

      <StaffDetailCard title="Descripciones" :icon="FileText">
        <div class="staff-doctor-detail__descriptions">
          <section v-for="{ code, name } in languages" :key="code" class="staff-doctor-language">
            <h3>{{ name }}</h3>
            <strong v-if="doctor.titles[code]" :lang="code">{{ doctor.titles[code] }}</strong>
            <p v-if="doctor.summaries[code]" class="staff-doctor-summary-text" :lang="code">{{ doctor.summaries[code] }}</p>
            <p v-else class="staff-doctor-summary-text">Sin descripción.</p>
          </section>
        </div>
      </StaffDetailCard>

      <DoctorScheduleCalendar v-if="schedule" :key="doctor.uuid" :doctor-uuid="doctor.uuid" :schedule="schedule" :can-manage="canManageSchedule" />
    </div>
  </section>
</template>
