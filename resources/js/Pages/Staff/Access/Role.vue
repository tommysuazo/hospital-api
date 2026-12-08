<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { KeyRound, Pencil, ShieldCheck, Trash2 } from '@lucide/vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import StaffPermissionList from '../../../Components/staff/StaffPermissionList.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  role: { type: Object, required: true },
  permissions: { type: Array, required: true },
  canEdit: Boolean,
  canDelete: Boolean,
  status: String,
})

const url = '/staff/roles/' + props.role.id
const form = useForm({})
const confirmAction = useStaffConfirmation()

async function removeRole() {
  if (form.processing || !await confirmAction({
    title: 'Eliminar rol',
    message: `Se eliminará el rol ${props.role.label} y su configuración de permisos.`,
    confirmLabel: 'Eliminar',
    icon: Trash2,
    variant: 'danger',
  })) return

  form.delete(url, { preserveScroll: true })
}
</script>

<template>
  <Head :title="role.label" />
  <section>
    <StaffDetailBack fallback="/staff/roles" />
    <header class="staff-page-heading staff-page-heading--actions">
      <h1>Detalle del rol</h1>
      <Link v-if="canEdit" :href="url + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <p v-if="form.errors.role" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.role }}</p>

    <div class="staff-detail-layout" :class="{ 'staff-detail-layout--with-sidebar': canDelete }">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="role.label">
          <template #icon><ShieldCheck :size="25" aria-hidden="true" /></template>
        </StaffDetailSummary>
        <StaffDetailCard title="Datos del rol" :icon="ShieldCheck">
          <dl>
            <div><dt>Clave</dt><dd>{{ role.key }}</dd></div>
            <div><dt>Usuarios asignados</dt><dd>{{ role.userCount }}</dd></div>
          </dl>
        </StaffDetailCard>
        <StaffDetailCard title="Permisos del rol" :icon="KeyRound">
          <StaffPermissionList :permissions="permissions" />
        </StaffDetailCard>
      </div>

      <aside v-if="canDelete" class="staff-detail-sidebar">
        <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
          <div v-if="role.userCount === 0" class="staff-detail-actions">
            <button type="button" class="staff-secondary-action staff-detail-action--danger" :disabled="form.processing" @click="removeRole"><Trash2 :size="16" aria-hidden="true" /> Eliminar</button>
          </div>
          <p v-else class="staff-access-note">Reasigna a las cuentas que usan este rol desde Personal para poder eliminarlo.</p>
        </StaffDetailCard>
      </aside>
    </div>
  </section>
</template>
