<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, Save } from '@lucide/vue'
import DatePicker from '../../../Components/DatePicker.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-patients.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  patient: { type: Object, required: true },
  maximumBirthDate: { type: String, required: true },
  backUrl: { type: String, required: true },
})

const form = useForm({
  first_name: props.patient.firstName,
  last_name: props.patient.lastName,
  document_type: props.patient.documentType,
  document_number: props.patient.documentNumber,
  birth_date: props.patient.birthDate ?? '',
  gender: props.patient.gender,
  phone: props.patient.phone,
})
const documentTypes = [{ value: 'id_card', label: 'Cédula' }, { value: 'passport', label: 'Pasaporte' }]
const genders = [
  { value: 'male', label: 'Masculino' },
  { value: 'female', label: 'Femenino' },
  { value: 'other', label: 'Otro' },
]

function save() {
  if (!form.processing && form.birth_date) form.put('/staff/clients/' + props.patient.uuid, { preserveScroll: true })
}
</script>

<template>
  <Head title="Editar cliente" />
  <section class="staff-patients">
    <header class="staff-page-heading">
      <div>
        <Link :href="backUrl" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> Volver</Link>
        <h1>Editar cliente · {{ patient.name }}</h1>
      </div>
    </header>

    <form class="staff-patient-form" @submit.prevent="save">
      <section class="staff-form-section">
        <h2>Datos personales</h2>
        <div class="staff-form-grid">
          <label class="staff-field">
            <span>Nombre</span>
            <input v-model.trim="form.first_name" maxlength="255" required />
            <small v-if="form.errors.first_name">{{ form.errors.first_name }}</small>
          </label>
          <label class="staff-field">
            <span>Apellido</span>
            <input v-model.trim="form.last_name" maxlength="255" required />
            <small v-if="form.errors.last_name">{{ form.errors.last_name }}</small>
          </label>
          <SelectDropdown v-model="form.document_type" class="staff-field" trigger-id="patient-document-type" label="Tipo de documento" :options="documentTypes" :error="form.errors.document_type" required />
          <label class="staff-field">
            <span>Número de documento</span>
            <input v-model.trim="form.document_number" maxlength="50" required />
            <small v-if="form.errors.document_number">{{ form.errors.document_number }}</small>
          </label>
          <div class="staff-field staff-field--date">
            <label for="patient-birth-date">Fecha de nacimiento</label>
            <DatePicker
              trigger-id="patient-birth-date"
              :value="form.birth_date"
              :maximum-date="maximumBirthDate"
              :error-id="form.errors.birth_date ? 'patient-birth-date-error' : ''"
              allow-past
              editable
              required
              @change="form.birth_date = $event; form.clearErrors('birth_date')"
            />
            <small v-if="form.errors.birth_date" id="patient-birth-date-error">{{ form.errors.birth_date }}</small>
          </div>
          <SelectDropdown v-model="form.gender" class="staff-field" trigger-id="patient-gender" label="Género" :options="genders" :error="form.errors.gender" required />
          <label class="staff-field">
            <span>Teléfono</span>
            <input v-model.trim="form.phone" type="tel" maxlength="30" required />
            <small v-if="form.errors.phone">{{ form.errors.phone }}</small>
          </label>
          <label class="staff-field">
            <span>Correo de acceso</span>
            <input :value="patient.email" type="email" readonly />
          </label>
        </div>
      </section>
      <div class="staff-patient-actions">
        <button type="submit" class="staff-primary-action" :disabled="form.processing || !form.birth_date">
          <Save :size="16" aria-hidden="true" /> {{ form.processing ? 'Guardando…' : 'Guardar cambios' }}
        </button>
        <Link :href="backUrl" class="staff-secondary-action">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
