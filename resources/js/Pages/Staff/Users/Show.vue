<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ChevronRight, CirclePause, CirclePlay, KeyRound, Pencil, ShieldCheck, UserRound } from '@lucide/vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffPermissionList from '../../../Components/staff/StaffPermissionList.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { formatResultDate } from '../../../Utils/medicalResults'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  user: { type: Object, required: true },
  photo: String,
  backUrl: { type: String, required: true },
  canEdit: Boolean,
  canChangeStatus: Boolean,
  canAssignPermissions: Boolean,
  permissionSources: Object,
  status: String,
})

const url = '/staff/users/' + props.user.uuid
const genders = { male: 'Masculino', female: 'Femenino', other: 'Otro' }
const form = useForm({ is_active: props.user.isActive })
const confirmAction = useStaffConfirmation()
const permissionLabels = {
  direct: 'Asignados directamente',
  effective: 'Permisos efectivos',
}

async function changeStatus() {
  const active = !props.user.isActive
  if (form.processing || !await confirmAction({
    title: active ? 'Reactivar cuenta' : 'Suspender cuenta',
    message: active
      ? `${props.user.name} podrá volver a ingresar al portal de staff.`
      : `${props.user.name} perderá el acceso al portal de staff mientras la cuenta esté suspendida.`,
    confirmLabel: active ? 'Reactivar' : 'Suspender',
    icon: active ? CirclePlay : CirclePause,
    variant: active ? 'positive' : 'danger',
  })) return

  form.is_active = active
  form.patch(url + '/status', { preserveScroll: true })
}
</script>

<template>
  <Head :title="user.name" />
  <section class="staff-profile-detail">
    <StaffDetailBack :fallback="backUrl" />
    <header class="staff-page-heading staff-page-heading--actions">
      <h1>Detalle del usuario</h1>
      <Link v-if="canEdit" :href="url + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <p v-if="form.errors.is_active" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.is_active }}</p>

    <div class="staff-detail-main">
      <div class="staff-profile-detail__columns" :class="{ 'staff-profile-detail__columns--with-actions': canChangeStatus }">
        <div class="staff-detail-main">
          <div class="staff-profile-detail__portrait">
            <img v-if="photo" class="staff-profile-detail__photo" :src="photo" alt="" width="240" height="240" />
            <div v-else class="staff-profile-detail__photo" aria-hidden="true"><UserRound :size="48" /></div>
            <span class="staff-status staff-profile-detail__status" :class="user.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">
              {{ user.isActive ? 'Cuenta activa' : 'Cuenta suspendida' }}
            </span>
          </div>
          <StaffDetailCard title="Roles" :icon="KeyRound">
            <ul v-if="user.roles.length" class="staff-profile-detail__tags">
              <li v-for="role in user.roles" :key="role.id">{{ role.label }}</li>
            </ul>
            <p v-else>Sin rol asignado.</p>
          </StaffDetailCard>
        </div>

        <StaffDetailCard title="Datos generales" :icon="UserRound">
          <dl class="staff-profile-detail__fields">
            <div><dt>Nombre</dt><dd>{{ user.name }}</dd></div>
            <div><dt>Correo</dt><dd>{{ user.email }}</dd></div>
            <div><dt>Teléfono</dt><dd>{{ user.phone || '—' }}</dd></div>
            <div><dt>Género</dt><dd>{{ genders[user.gender] || '—' }}</dd></div>
            <div><dt>Fecha de registro</dt><dd>{{ formatResultDate(user.registeredAt) }}</dd></div>
            <div><dt>Último acceso</dt><dd>{{ formatResultDate(user.lastLoginAt) }}</dd></div>
          </dl>
        </StaffDetailCard>

        <aside v-if="canChangeStatus" class="staff-detail-sidebar">
          <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
            <div class="staff-detail-actions">
              <button type="button" class="staff-secondary-action" :class="user.isActive ? 'staff-detail-action--danger' : 'staff-detail-action--positive'" :disabled="form.processing" @click="changeStatus">
                <CirclePause v-if="user.isActive" :size="16" aria-hidden="true" />
                <CirclePlay v-else :size="16" aria-hidden="true" />
                {{ user.isActive ? 'Suspender' : 'Reactivar' }}
              </button>
            </div>
          </StaffDetailCard>
        </aside>
      </div>

      <StaffDetailCard v-if="permissionSources" title="Permisos del usuario" :icon="KeyRound">
        <div class="staff-permission-sources">
          <details v-for="(label, source) in permissionLabels" :key="source">
            <summary>
              <ChevronRight :size="16" aria-hidden="true" />
              {{ label }} ({{ permissionSources[source].length }})
            </summary>
            <StaffPermissionList :permissions="permissionSources[source]" />
          </details>
          <div v-if="canAssignPermissions">
            <Link :href="url + '/permissions'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar permisos directos</Link>
          </div>
        </div>
      </StaffDetailCard>
    </div>
  </section>
</template>
