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
  role: Object,
  permissionIds: { type: Array, required: true },
  permissions: { type: Array, required: true },
  canAssign: Boolean,
  backUrl: { type: String, required: true },
})

const title = props.role ? 'Editar rol' : 'Nuevo rol'
const form = useForm({ label: props.role?.label ?? '', ...(props.canAssign ? { permission_ids: [...props.permissionIds] } : {}) })

function save() {
  if (form.processing) return

  if (props.role) form.put('/staff/roles/' + props.role.id, { preserveScroll: true })
  else form.post('/staff/roles', { preserveScroll: true })
}
</script>

<template>
  <Head :title="title" />
  <section>
    <StaffDetailBack :fallback="backUrl" />
    <header class="staff-page-heading">
      <h1>{{ title }}</h1>
    </header>
    <form class="staff-access-form" @submit.prevent="save">
      <section class="staff-form-section">
        <h2>Datos del rol</h2>
        <p v-if="form.errors.role" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.role }}</p>
        <label class="staff-field">
          <span>Nombre</span>
          <input v-model.trim="form.label" maxlength="100" required />
          <small v-if="form.errors.label">{{ form.errors.label }}</small>
        </label>
      </section>
      <section v-if="canAssign" class="staff-form-section">
        <h2>Permisos del rol</h2>
        <StaffPermissionPicker v-model="form.permission_ids" :permissions="permissions" :errors="form.errors" />
      </section>
      <div class="staff-access-actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing"><Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : 'Guardar rol' }}</button>
        <Link :href="backUrl" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
