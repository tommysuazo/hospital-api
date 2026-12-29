<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { Save } from '@lucide/vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDoctorProfessionalFields from '../../../Components/staff/StaffDoctorProfessionalFields.vue'
import StaffProfilePhotoField from '../../../Components/staff/StaffProfilePhotoField.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-doctors.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  doctor: { type: Object, required: true },
  medicalAreas: { type: Array, default: () => [] },
  canList: Boolean,
})

const base = '/staff/doctors'
const hasAccount = Boolean(props.doctor.email)
const back = props.canList ? base : '/staff'
const form = useForm({
  ...(hasAccount ? {
    first_name: props.doctor.firstName || '',
    last_name: props.doctor.lastName || '',
    gender: props.doctor.gender || 'male',
    phone: props.doctor.phone || '',
  } : {}),
  consulting_room: props.doctor.room || '',
  phone_extension: props.doctor.extension || '',
  medical_area_ids: props.doctor.medicalAreas.filter(area => area.isActive).map(area => area.id),
  titles: { es: props.doctor.titles.es || '', en: props.doctor.titles.en || '' },
  summaries: { es: props.doctor.summaries.es || '', en: props.doctor.summaries.en || '' },
  photo: null,
  remove_photo: false,
})
const genders = [
  { value: 'male', label: 'Masculino' },
  { value: 'female', label: 'Femenino' },
  { value: 'other', label: 'Otro' },
]

function save() {
  const url = base + '/' + props.doctor.uuid
  form.transform(data => ({
    ...data,
    medical_area_ids: data.medical_area_ids.length ? data.medical_area_ids : null,
    ...(data.photo ? { _method: 'put' } : {}),
  }))

  if (!form.photo) {
    form.put(url, { preserveScroll: true })
  } else {
    form.post(url, { preserveScroll: true })
  }
}
</script>

<template>
  <Head title="Editar doctor" />
  <section class="staff-doctors">
    <StaffDetailBack :href="back" />
    <header class="staff-page-heading">
      <h1>Editar doctor<template v-if="doctor.name"> · {{ doctor.name }}</template></h1>
    </header>

    <p v-if="form.errors.doctor" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.doctor }}</p>
    <form class="staff-doctor-form" @submit.prevent="save">
      <section class="staff-form-section">
        <h2>Datos personales</h2>
        <div v-if="hasAccount" class="staff-doctor-fields">
          <label class="staff-field">
            <span>Nombre</span>
            <input v-model.trim="form.first_name" autocomplete="off" maxlength="255" required />
            <small v-if="form.errors.first_name" class="staff-doctor-error">{{ form.errors.first_name }}</small>
          </label>
          <label class="staff-field">
            <span>Apellido</span>
            <input v-model.trim="form.last_name" autocomplete="off" maxlength="255" required />
            <small v-if="form.errors.last_name" class="staff-doctor-error">{{ form.errors.last_name }}</small>
          </label>
          <SelectDropdown v-model="form.gender" class="staff-field" trigger-id="staff-doctor-gender" label="Género" :options="genders" :error="form.errors.gender" required />
          <label class="staff-field">
            <span>Teléfono</span>
            <input v-model.trim="form.phone" type="tel" maxlength="30" autocomplete="off" />
            <small v-if="form.errors.phone" class="staff-doctor-error">{{ form.errors.phone }}</small>
          </label>
          <label class="staff-field staff-field--wide">
            <span>Correo</span>
            <input :value="doctor.email" type="email" readonly />
          </label>
          <StaffProfilePhotoField
            class="staff-field--wide"
            v-model:photo="form.photo"
            v-model:remove-photo="form.remove_photo"
            :current-photo="doctor.photo"
            :error="form.errors.photo"
            :disabled="form.processing"
            @clear-error="form.clearErrors('photo')"
          />
        </div>
        <p v-else>Este perfil no tiene una cuenta vinculada.</p>
      </section>

      <StaffDoctorProfessionalFields
        :fields="form"
        :medical-areas="medicalAreas"
        :errors="form.errors"
      />

      <div class="staff-doctor-actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing">
          <Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : 'Guardar cambios' }}
        </button>
        <Link :href="back" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
