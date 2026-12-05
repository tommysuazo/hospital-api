<script setup>
import { ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { ArrowLeft, EyeOff, Pencil, Send, Trash2 } from '@lucide/vue'
import ResultDetails from '../../../Components/medical-results/ResultDetails.vue'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import { medicalResultStatuses } from '../../../Utils/medicalResults'
import '../../../../css/staff-appointments.css'

defineOptions({ layout: StaffLayout })
const props = defineProps({
  result: { type: Object, required: true },
  canEdit: Boolean,
  canPublish: Boolean,
  canWithdraw: Boolean,
  canUploadDocuments: Boolean,
  canDelete: Boolean,
  status: String,
})

const page = usePage()
const processing = ref(false)
const base = '/staff/medical-results'

function setPublication(publish) {
  const message = publish
    ? `¿Publicar este resultado para ${props.result.client?.name}?`
    : '¿Retirar el resultado del portal del paciente?'
  if (processing.value || !window.confirm(message)) return

  router.patch(`${base}/${props.result.uuid}/${publish ? 'publish' : 'withdraw'}`, {}, {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  })
}

function deleteDraft() {
  if (processing.value || !window.confirm('¿Eliminar este borrador?')) return

  router.delete(`${base}/${props.result.uuid}`, {
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  })
}
</script>

<template>
  <Head title="Resultado médico" />
  <section class="medical-results">
    <header class="medical-results__heading">
      <div>
        <Link :href="base" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> Resultados médicos</Link>
        <h1>{{ result.title }}</h1>
        <span class="medical-results__badge" :class="`medical-results__badge--${result.status}`">{{ medicalResultStatuses[result.status] }}</span>
      </div>
      <div class="medical-results__actions">
        <Link v-if="canEdit" :href="`${base}/${result.uuid}/edit`" class="medical-results__button"><Pencil :size="16" /> Editar</Link>
        <button v-if="canWithdraw && result.status === 'published'" class="medical-results__button" type="button" :disabled="processing" @click="setPublication(false)"><EyeOff :size="16" /> Retirar</button>
        <button v-else-if="canPublish && result.status !== 'published'" class="medical-results__button medical-results__button--primary" type="button" :disabled="processing || !result.documentCount" @click="setPublication(true)"><Send :size="16" /> Publicar</button>
        <button v-if="canDelete" class="medical-results__button medical-results__button--danger" type="button" :disabled="processing" @click="deleteDraft"><Trash2 :size="16" /> Eliminar borrador</button>
      </div>
    </header>

    <p v-if="status" class="medical-results__notice" role="status">{{ status }}</p>
    <p v-if="page.props?.errors?.medical_result" class="medical-results__notice medical-results__notice--error" role="alert">{{ page.props.errors.medical_result }}</p>
    <p v-else-if="canEdit && canUploadDocuments && !result.documentCount" class="medical-results__notice">Adjunta al menos un archivo antes de publicar.</p>
    <p v-else-if="canEdit && canUploadDocuments && !result.uploadedBy && !canPublish" class="medical-results__notice">Reemplaza los archivos sin autor registrado para poder publicar este resultado.</p>

    <ResultDetails :result="result" staff />
  </section>
</template>
