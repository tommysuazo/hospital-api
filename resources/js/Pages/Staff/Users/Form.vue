<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { Save } from '@lucide/vue'
import { computed } from 'vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDoctorProfessionalFields from '../../../Components/staff/StaffDoctorProfessionalFields.vue'
import StaffProfilePhotoField from '../../../Components/staff/StaffProfilePhotoField.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-users.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  user: { type: Object, default: null },
  photo: { type: String, default: null },
  roles: { type: Array, default: () => [] },
  doctorProfile: { type: Object, default: null },
  medicalAreas: { type: Array, default: () => [] },
  canEditDoctorProfile: Boolean,
  fixedRoleId: { type: Number, default: null },
  submitUrl: { type: String, required: true },
  backUrl: { type: String, required: true },
})

const editing = Boolean(props.user)
const title = editing ? 'Editar usuario' : 'Nuevo usuario'
const genders = [
  { value: 'male', label: 'Masculino' },
  { value: 'female', label: 'Femenino' },
  { value: 'other', label: 'Otro' },
]
const assignableRoles = computed(() => props.roles
  .filter(role => props.user?.roles.length !== 1 || props.user.roles[0].id !== role.id)
  .map(role => ({ value: role.id, label: role.label })))
const roleOptions = computed(() => [
  ...(editing ? [{ value: '', label: props.user.roles.map(role => role.label).join(', ') || 'Sin rol asignado' }] : []),
  ...assignableRoles.value,
])
const form = useForm({
  first_name: props.user?.firstName ?? '',
  last_name: props.user?.lastName ?? '',
  gender: props.user?.gender ?? 'male',
  phone: props.user?.phone ?? '',
  email: props.user?.email ?? '',
  password: '',
  password_confirmation: '',
  role_id: props.fixedRoleId ?? '',
  photo: null,
  remove_photo: false,
  doctor_profile: {
    consulting_room: props.doctorProfile?.room ?? '',
    phone_extension: props.doctorProfile?.extension ?? '',
    medical_area_ids: props.doctorProfile?.medicalAreas.filter(area => area.isActive).map(area => area.id) ?? [],
    titles: { es: props.doctorProfile?.titles.es ?? '', en: props.doctorProfile?.titles.en ?? '' },
    summaries: { es: props.doctorProfile?.summaries.es ?? '', en: props.doctorProfile?.summaries.en ?? '' },
  },
})
const doctorSelected = computed(() => form.role_id === ''
  ? props.user?.roles.some(role => role.isDoctor)
  : props.roles.find(role => role.id === form.role_id)?.isDoctor)
const showDoctorProfile = computed(() => props.canEditDoctorProfile && doctorSelected.value)

function save() {
  if (form.processing || (!editing && !roleOptions.value.length)) return

  const uploadingPhoto = Boolean(form.photo)
  form.transform(({ doctor_profile, ...data }) => ({
    ...data,
    ...(showDoctorProfile.value ? {
      doctor_profile: {
        ...doctor_profile,
        medical_area_ids: doctor_profile.medical_area_ids.length ? doctor_profile.medical_area_ids : null,
      },
    } : {}),
    ...(editing && uploadingPhoto ? { _method: 'put' } : {}),
  }))

  if (editing && !uploadingPhoto) form.put(props.submitUrl, { preserveScroll: true })
  else form.post(props.submitUrl, { preserveScroll: true })
}
</script>

<template>
  <Head :title="title" />
  <section class="staff-users">
    <StaffDetailBack :href="backUrl" />
    <header class="staff-page-heading">
      <h1>{{ title }}<template v-if="editing"> · {{ user.name }}</template></h1>
    </header>

    <p v-if="form.errors.account" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.account }}</p>
    <form class="staff-user-form" @submit.prevent="save">
      <StaffProfilePhotoField
        v-model:photo="form.photo"
        v-model:remove-photo="form.remove_photo"
        :current-photo="photo"
        :error="form.errors.photo"
        :disabled="form.processing"
        @clear-error="form.clearErrors('photo')"
      />

      <section class="staff-form-section">
        <h2>Datos personales</h2>
        <div class="staff-form-grid">
          <label class="staff-field">
            <span>Nombre</span>
            <input v-model.trim="form.first_name" autocomplete="off" maxlength="255" required />
            <small v-if="form.errors.first_name">{{ form.errors.first_name }}</small>
          </label>
          <label class="staff-field">
            <span>Apellido</span>
            <input v-model.trim="form.last_name" autocomplete="off" maxlength="255" required />
            <small v-if="form.errors.last_name">{{ form.errors.last_name }}</small>
          </label>
          <SelectDropdown v-model="form.gender" class="staff-field" trigger-id="staff-user-gender" label="Género" :options="genders" :error="form.errors.gender" required />
          <label class="staff-field">
            <span>Teléfono</span>
            <input v-model.trim="form.phone" type="tel" maxlength="30" autocomplete="off" />
            <small v-if="form.errors.phone">{{ form.errors.phone }}</small>
          </label>
        </div>
      </section>

      <section class="staff-form-section">
        <h2>Cuenta de staff</h2>
        <p v-if="editing" class="staff-user-form__notice">Deja ambos campos de contraseña vacíos para conservar la actual.</p>
        <div class="staff-form-grid">
          <label class="staff-field staff-field--wide">
            <span>Correo</span>
            <input v-model.trim="form.email" type="email" autocomplete="off" maxlength="255" required />
            <small v-if="form.errors.email">{{ form.errors.email }}</small>
          </label>
          <label class="staff-field">
            <span>{{ editing ? 'Nueva contraseña' : 'Contraseña' }}</span>
            <input v-model="form.password" type="password" minlength="8" maxlength="72" autocomplete="new-password" :required="!editing || Boolean(form.password_confirmation)" />
            <small v-if="form.errors.password">{{ form.errors.password }}</small>
          </label>
          <label class="staff-field">
            <span>Confirmar contraseña</span>
            <input v-model="form.password_confirmation" type="password" autocomplete="new-password" :required="!editing || Boolean(form.password)" />
          </label>
        </div>
      </section>

      <section class="staff-form-section">
        <h2>Asignación de rol</h2>
        <div class="staff-form-grid">
          <SelectDropdown v-model="form.role_id" class="staff-field" trigger-id="staff-user-role" label="Rol de la cuenta" :options="roleOptions" :error="form.errors.role_id" :disabled="fixedRoleId !== null || !assignableRoles.length" :required="!editing" />
        </div>
        <p v-if="!editing && !assignableRoles.length" class="staff-user-form__notice">No hay roles disponibles para asignar.</p>
        <p v-if="editing && user.roles.length > 1 && assignableRoles.length" class="staff-user-form__notice">Al elegir otro rol, se reemplazan las asignaciones actuales de staff.</p>
      </section>

      <StaffDoctorProfessionalFields
        v-if="canEditDoctorProfile"
        v-show="showDoctorProfile"
        :fields="form.doctor_profile"
        :medical-areas="medicalAreas"
        :errors="form.errors"
        error-prefix="doctor_profile."
      />

      <div class="staff-user-form__actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing || (!editing && !roleOptions.length)">
          <Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : editing ? 'Guardar cambios' : 'Registrar usuario' }}
        </button>
        <Link :href="backUrl" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
