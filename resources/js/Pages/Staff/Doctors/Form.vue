<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, Save } from '@lucide/vue'
import { computed } from 'vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-doctors.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  doctor: { type: Object, default: null },
  medicalAreas: { type: Array, default: () => [] },
  canList: Boolean,
})

const base = '/staff/doctors'
const editing = Boolean(props.doctor)
const title = editing ? 'Editar doctor' : 'Nuevo doctor'
const hasAccount = Boolean(props.doctor?.email)
const back = props.canList ? base : '/staff'
const form = useForm({
  ...(!editing || hasAccount ? {
    first_name: props.doctor?.firstName || '',
    last_name: props.doctor?.lastName || '',
    gender: props.doctor?.gender || 'male',
    phone: props.doctor?.phone || '',
  } : {}),
  ...(!editing ? { email: '', password: '', password_confirmation: '' } : {}),
  consulting_room: props.doctor?.room || '',
  phone_extension: props.doctor?.extension || '',
  medical_area_ids: props.doctor?.medicalAreas.map(area => area.id) || [],
  titles: { es: props.doctor?.titles.es || '', en: props.doctor?.titles.en || '' },
  summaries: { es: props.doctor?.summaries.es || '', en: props.doctor?.summaries.en || '' },
  photo: null,
  remove_photo: false,
})
const genders = [
  { value: 'male', label: 'Masculino' },
  { value: 'female', label: 'Femenino' },
  { value: 'other', label: 'Otro' },
]
const languages = [
  { code: 'es', name: 'Español' },
  { code: 'en', name: 'Inglés' },
]
const areaError = computed(() => form.errors.medical_area_ids || Object.entries(form.errors)
  .find(([field]) => field.startsWith('medical_area_ids.'))?.[1])

function selectPhoto(event) {
  form.photo = event.target.files[0] || null
  if (form.photo) form.remove_photo = false
  form.clearErrors('photo')
}

function save() {
  const url = editing ? base + '/' + props.doctor.uuid : base
  form.transform(data => ({
    ...data,
    medical_area_ids: data.medical_area_ids.length ? data.medical_area_ids : null,
    ...(editing && data.photo ? { _method: 'put' } : {}),
  }))

  if (editing && !form.photo) {
    form.put(url, { preserveScroll: true })
  } else {
    form.post(url, { preserveScroll: true })
  }
}
</script>

<template>
  <Head :title="title" />
  <section class="staff-doctors">
    <header class="staff-page-heading">
      <div>
        <Link :href="back" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> {{ canList ? 'Médicos' : 'Dashboard' }}</Link>
        <h1>{{ title }}<template v-if="editing && doctor.name"> · {{ doctor.name }}</template></h1>
      </div>
    </header>

    <p v-if="form.errors.doctor" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.doctor }}</p>
    <form class="staff-doctor-form" @submit.prevent="save">
      <section class="staff-form-section">
        <h2>Datos personales</h2>
        <div v-if="!editing || hasAccount" class="staff-doctor-fields">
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
          <label v-if="editing" class="staff-field staff-field--wide">
            <span>Correo de acceso</span>
            <input :value="doctor.email" type="email" readonly />
          </label>
        </div>
        <p v-else>Este perfil no tiene una cuenta vinculada.</p>
      </section>

      <section v-if="!editing" class="staff-form-section">
        <h2>Cuenta de staff</h2>
        <div class="staff-doctor-fields">
          <label class="staff-field staff-field--wide">
            <span>Correo de acceso</span>
            <input v-model.trim="form.email" type="email" autocomplete="off" maxlength="255" required />
            <small v-if="form.errors.email" class="staff-doctor-error">{{ form.errors.email }}</small>
          </label>
          <label class="staff-field">
            <span>Contraseña</span>
            <input v-model="form.password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required />
            <small v-if="form.errors.password" class="staff-doctor-error">{{ form.errors.password }}</small>
          </label>
          <label class="staff-field">
            <span>Confirmar contraseña</span>
            <input v-model="form.password_confirmation" type="password" autocomplete="new-password" required />
          </label>
        </div>
      </section>

      <section class="staff-form-section">
        <h2>Perfil profesional</h2>
        <div class="staff-doctor-fields">
          <label class="staff-field">
            <span>Consultorio</span>
            <input v-model.trim="form.consulting_room" maxlength="255" />
            <small v-if="form.errors.consulting_room" class="staff-doctor-error">{{ form.errors.consulting_room }}</small>
          </label>
          <label class="staff-field">
            <span>Extensión</span>
            <input v-model.trim="form.phone_extension" maxlength="255" />
            <small v-if="form.errors.phone_extension" class="staff-doctor-error">{{ form.errors.phone_extension }}</small>
          </label>
          <fieldset class="staff-doctor-area-picker staff-field--wide">
            <legend>Áreas médicas</legend>
            <div v-if="medicalAreas.length" class="staff-doctor-area-options">
              <label v-for="area in medicalAreas" :key="area.id">
                <input v-model="form.medical_area_ids" type="checkbox" :value="area.id" />
                <span>{{ area.name }}<small v-if="!area.isActive"> (inactiva)</small></span>
              </label>
            </div>
            <p v-else>No hay áreas médicas registradas.</p>
            <small v-if="areaError" class="staff-doctor-error">{{ areaError }}</small>
          </fieldset>
          <div class="staff-field--wide staff-doctor-photo">
            <img v-if="doctor?.photo && !form.remove_photo" class="staff-doctor-avatar" :src="doctor.photo" alt="Foto actual del doctor" width="64" height="64" />
            <div>
              <label class="staff-field">
                <span>{{ doctor?.photo ? 'Reemplazar foto' : 'Foto del doctor' }}</span>
                <input type="file" accept="image/jpeg,image/png,image/webp" @change="selectPhoto" />
                <small>JPG, PNG o WebP, hasta 5 MB.</small>
                <small v-if="form.errors.photo" class="staff-doctor-error">{{ form.errors.photo }}</small>
              </label>
              <label v-if="doctor?.photo && !form.photo" class="staff-doctor-remove-photo">
                <input v-model="form.remove_photo" type="checkbox" /> Quitar foto actual
              </label>
            </div>
          </div>
        </div>
        <section v-for="language in languages" :key="language.code" class="staff-doctor-language">
          <h3>{{ language.name }}</h3>
          <div class="staff-doctor-fields">
            <label class="staff-field staff-field--wide">
              <span>Título profesional</span>
              <input v-model.trim="form.titles[language.code]" maxlength="255" />
              <small v-if="form.errors['titles.' + language.code]" class="staff-doctor-error">{{ form.errors['titles.' + language.code] }}</small>
            </label>
            <label class="staff-field staff-field--wide">
              <span>Resumen profesional</span>
              <textarea v-model.trim="form.summaries[language.code]" rows="4" maxlength="5000" />
              <small v-if="form.errors['summaries.' + language.code]" class="staff-doctor-error">{{ form.errors['summaries.' + language.code] }}</small>
            </label>
          </div>
        </section>
      </section>

      <div class="staff-doctor-actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing">
          <Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : editing ? 'Guardar cambios' : 'Registrar doctor' }}
        </button>
        <Link :href="back" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
