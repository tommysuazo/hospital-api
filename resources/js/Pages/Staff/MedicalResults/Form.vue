<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { ArrowLeft, Save, Trash2, Upload } from '@lucide/vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/medical-results.css'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })
const props = defineProps({
  result: { type: Object, default: null },
  clients: { type: Array, default: () => [] },
  appointments: { type: Array, default: () => [] },
  selectedClientUuid: { type: String, default: '' },
  canUploadDocuments: Boolean,
})

const base = '/staff/medical-results'
const editing = Boolean(props.result)
const form = useForm({
  client_uuid: props.result?.client?.uuid || props.selectedClientUuid,
  appointment_uuid: props.result?.appointment?.uuid || '',
  title: props.result?.title || '',
  description: props.result?.description || '',
  review_english: false,
  english_title: props.result?.englishTranslation?.title || '',
  english_description: props.result?.englishTranslation?.description || '',
  files: [],
  remove_documents: [],
})

const loadingAppointments = ref(false)
const uploadError = ref('')
const appointmentOptions = computed(() => [{ value: '', label: 'Sin cita asociada' }, ...props.appointments])
const fileErrors = computed(() => Object.entries(form.errors).filter(([key]) => key === 'files' || key.startsWith('files.')))

function loadAppointments(clientUuid) {
  form.appointment_uuid = ''
  form.clearErrors('client_uuid', 'appointment_uuid', 'medical_result')
  loadingAppointments.value = true
  router.get(`${base}/create`, { client_uuid: clientUuid }, {
    only: ['appointments'],
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onFinish: () => {
      if (form.client_uuid === clientUuid) loadingAppointments.value = false
    },
  })
}

function addFiles(event) {
  const files = [...form.files, ...event.target.files]
  event.target.value = ''
  clearUploadErrors()

  if (files.length > 5) {
    uploadError.value = 'Puedes adjuntar hasta cinco archivos por carga.'
    return
  }

  if (files.some((file) => file.size > 10 * 1024 * 1024)) {
    uploadError.value = 'Cada archivo debe pesar 10 MB o menos.'
    return
  }

  form.files = files
}

function removeFile(index) {
  form.files.splice(index, 1)
  clearUploadErrors()
}

function clearUploadErrors() {
  uploadError.value = ''
  const errorKeys = fileErrors.value.map(([key]) => key)
  if (errorKeys.length) form.clearErrors(...errorKeys)
}

function submit() {
  if (!form.client_uuid || form.processing || loadingAppointments.value) return

  const url = editing ? `${base}/${props.result.uuid}` : base
  form.transform((data) => editing ? { ...data, _method: 'put' } : data)
    .post(url, { forceFormData: true, preserveScroll: true })
}
</script>

<template>
  <Head :title="editing ? 'Editar resultado médico' : 'Nuevo resultado médico'" />
  <section class="medical-results">
    <header class="medical-results__heading">
      <div>
        <Link :href="editing ? `${base}/${result.uuid}` : base" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> {{ editing ? 'Ver resultado' : 'Resultados médicos' }}</Link>
        <h1>{{ editing ? 'Editar resultado médico' : 'Nuevo resultado médico' }}</h1>
      </div>
    </header>

    <p v-if="form.errors.medical_result" class="medical-results__notice medical-results__notice--error" role="alert">{{ form.errors.medical_result }}</p>

    <form class="medical-results__editor" @submit.prevent="submit">
      <section class="medical-results__card">
        <h2>Paciente y estudio</h2>
        <div class="medical-results__form-grid">
          <div v-if="editing" class="medical-results__field"><span>Paciente</span><strong>{{ result.client?.name }}</strong></div>
          <SelectDropdown
            v-else
            v-model="form.client_uuid"
            class="medical-results__field"
            trigger-id="medical-result-patient"
            label="Paciente"
            placeholder="Selecciona un paciente"
            :options="clients"
            :error="form.errors.client_uuid"
            required
            @update:model-value="loadAppointments"
          />
          <SelectDropdown
            v-model="form.appointment_uuid"
            class="medical-results__field"
            trigger-id="medical-result-appointment"
            label="Cita asociada"
            :options="appointmentOptions"
            :disabled="!form.client_uuid || loadingAppointments"
            :error="form.errors.appointment_uuid"
          />
          <label class="medical-results__field medical-results__field--wide">
            <span>Nombre del estudio</span>
            <input v-model.trim="form.title" type="text" maxlength="255" required />
            <small v-if="form.errors.title" class="medical-results__error">{{ form.errors.title }}</small>
          </label>
          <label class="medical-results__field medical-results__field--wide">
            <span>Descripción</span>
            <textarea v-model.trim="form.description" rows="4" maxlength="5000" />
            <small v-if="form.errors.description" class="medical-results__error">{{ form.errors.description }}</small>
          </label>
          <div class="medical-results__field--wide medical-results__translation">
            <label class="medical-results__translation-toggle"><input v-model="form.review_english" type="checkbox" /> Revisar traducción al inglés</label>
            <p v-if="result?.englishTranslation?.requiresReview" class="medical-results__muted">La traducción está pendiente de revisión. Mientras tanto, el paciente verá el texto en español.</p>
            <small v-if="form.errors.review_english" class="medical-results__error">{{ form.errors.review_english }}</small>
            <div v-if="form.review_english" class="medical-results__form-grid">
              <p class="medical-results__field--wide medical-results__muted">Al guardar, confirmas que estos textos corresponden al informe actualizado.</p>
              <label class="medical-results__field medical-results__field--wide">
                <span>Nombre del estudio en inglés</span>
                <input v-model.trim="form.english_title" type="text" maxlength="255" required />
                <small v-if="form.errors.english_title" class="medical-results__error">{{ form.errors.english_title }}</small>
              </label>
              <label class="medical-results__field medical-results__field--wide">
                <span>Descripción en inglés</span>
                <textarea v-model.trim="form.english_description" rows="4" maxlength="5000" />
                <small v-if="form.errors.english_description" class="medical-results__error">{{ form.errors.english_description }}</small>
              </label>
            </div>
          </div>
        </div>
      </section>

      <section v-if="canUploadDocuments || result?.documents?.length" class="medical-results__card">
        <h2>Archivos</h2>
        <ul v-if="result?.documents?.length" class="medical-results__uploads">
          <li v-for="document in result.documents" :key="document.uuid">
            <span>{{ document.name }}</span>
            <label><input v-model="form.remove_documents" type="checkbox" :value="document.uuid" /> Retirar al guardar</label>
          </li>
        </ul>
        <label v-if="canUploadDocuments" class="medical-results__field medical-results__upload">
          <span><Upload :size="17" /> Añadir PDF o fotos</span>
          <input type="file" multiple accept="application/pdf,image/jpeg,image/png,image/webp" @change="addFiles" />
          <small>PDF, JPG, PNG o WebP. Hasta cinco archivos por carga y 10 MB por archivo.</small>
        </label>
        <ul v-if="form.files.length" class="medical-results__uploads">
          <li v-for="(file, index) in form.files" :key="index">
            <span>{{ file.name }}</span>
            <button type="button" class="medical-results__button" :aria-label="`Quitar ${file.name}`" @click="removeFile(index)"><Trash2 :size="15" /> Quitar</button>
          </li>
        </ul>
        <p v-if="uploadError" class="medical-results__error" role="alert">{{ uploadError }}</p>
        <p v-for="[key, error] in fileErrors" :key="key" class="medical-results__error" role="alert">{{ error }}</p>
        <p v-if="form.progress" role="status">Cargando archivos · {{ form.progress.percentage }}%</p>
      </section>

      <div class="medical-results__actions">
        <button class="medical-results__button medical-results__button--primary" type="submit" :disabled="!form.client_uuid || form.processing || loadingAppointments"><Save :size="17" /> {{ form.processing ? 'Guardando…' : editing ? 'Guardar cambios' : 'Guardar borrador' }}</button>
        <Link :href="editing ? `${base}/${result.uuid}` : base" class="medical-results__button">Cancelar</Link>
      </div>
    </form>
  </section>
</template>
