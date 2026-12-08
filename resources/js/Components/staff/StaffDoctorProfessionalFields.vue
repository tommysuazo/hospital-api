<script setup>
import { computed } from 'vue'
import MedicalAreaAutocomplete from './MedicalAreaAutocomplete.vue'
import '../../../css/staff-doctors.css'

const props = defineProps({
  fields: { type: Object, required: true },
  doctor: { type: Object, default: null },
  medicalAreas: { type: Array, required: true },
  errors: { type: Object, required: true },
  errorPrefix: { type: String, default: '' },
})
const emit = defineEmits(['clear-photo-error'])

const languages = [
  { code: 'es', name: 'Español' },
  { code: 'en', name: 'Inglés' },
]
const areaError = computed(() => error('medical_area_ids') || Object.entries(props.errors)
  .find(([field]) => field.startsWith(props.errorPrefix + 'medical_area_ids.'))?.[1])

function error(field) {
  return props.errors[props.errorPrefix + field]
}

function selectPhoto(event) {
  props.fields.photo = event.target.files[0] || null
  if (props.fields.photo) props.fields.remove_photo = false
  emit('clear-photo-error')
}
</script>

<template>
  <section class="staff-form-section">
    <h2>Perfil profesional</h2>
    <div class="staff-doctor-fields">
      <label class="staff-field">
        <span>Consultorio</span>
        <input v-model.trim="fields.consulting_room" maxlength="255" />
        <small v-if="error('consulting_room')" class="staff-doctor-error">{{ error('consulting_room') }}</small>
      </label>
      <label class="staff-field">
        <span>Extensión</span>
        <input v-model.trim="fields.phone_extension" maxlength="255" />
        <small v-if="error('phone_extension')" class="staff-doctor-error">{{ error('phone_extension') }}</small>
      </label>
      <MedicalAreaAutocomplete
        v-model="fields.medical_area_ids"
        class="staff-field staff-field--wide"
        input-id="staff-doctor-medical-areas"
        :areas="medicalAreas"
        :error="areaError"
      />
      <div class="staff-field--wide staff-doctor-photo">
        <img v-if="doctor?.photo && !fields.remove_photo" class="staff-doctor-avatar" :src="doctor.photo" alt="Foto actual del doctor" width="64" height="64" />
        <div>
          <label class="staff-field">
            <span>{{ doctor?.photo ? 'Reemplazar foto' : 'Foto del doctor' }}</span>
            <input type="file" accept="image/jpeg,image/png,image/webp" @change="selectPhoto" />
            <small>JPG, PNG o WebP, hasta 5 MB.</small>
            <small v-if="error('photo')" class="staff-doctor-error">{{ error('photo') }}</small>
          </label>
          <label v-if="doctor?.photo && !fields.photo" class="staff-doctor-remove-photo">
            <input v-model="fields.remove_photo" type="checkbox" /> Quitar foto actual
          </label>
        </div>
      </div>
    </div>
    <section v-for="language in languages" :key="language.code" class="staff-doctor-language">
      <h3>{{ language.name }}</h3>
      <div class="staff-doctor-fields">
        <label class="staff-field staff-field--wide">
          <span>Título profesional</span>
          <input v-model.trim="fields.titles[language.code]" maxlength="255" />
          <small v-if="error('titles.' + language.code)" class="staff-doctor-error">{{ error('titles.' + language.code) }}</small>
        </label>
        <label class="staff-field staff-field--wide">
          <span>Resumen profesional</span>
          <textarea v-model.trim="fields.summaries[language.code]" rows="4" maxlength="5000" />
          <small v-if="error('summaries.' + language.code)" class="staff-doctor-error">{{ error('summaries.' + language.code) }}</small>
        </label>
      </div>
    </section>
  </section>
</template>
