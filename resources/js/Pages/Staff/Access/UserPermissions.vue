<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { Save } from '@lucide/vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffPermissionPicker from '../../../Components/staff/StaffPermissionPicker.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-access.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  user: { type: Object, required: true },
  permissions: { type: Array, required: true },
  permissionSources: { type: Object, required: true },
  backUrl: { type: String, required: true },
})

const form = useForm({ permission_ids: props.permissionSources.direct.map(permission => permission.id) })
const inheritedIds = props.permissionSources.inherited.map(permission => permission.id)
</script>

<template>
  <Head title="Editar permisos directos" />
  <section>
    <StaffDetailBack :fallback="backUrl" />
    <header class="staff-page-heading">
      <h1>Editar permisos directos · {{ user.name }}</h1>
    </header>
    <form class="staff-access-form" @submit.prevent="form.put('/staff/users/' + user.uuid + '/permissions', { preserveScroll: true })">
      <section class="staff-form-section">
        <h2>Permisos del usuario</h2>
        <p class="staff-access-note">Los permisos marcados con «Por rol» también se reciben a través del rol de la cuenta.</p>
        <StaffPermissionPicker v-model="form.permission_ids" :permissions="permissions" :inherited-ids="inheritedIds" :errors="form.errors" />
      </section>
      <div class="staff-access-actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing"><Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : 'Guardar permisos' }}</button>
        <Link :href="backUrl" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
