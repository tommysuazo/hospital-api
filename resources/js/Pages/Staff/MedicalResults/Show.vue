<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { EyeOff, FlaskConical, Pencil, Send, ShieldCheck, Trash2 } from '@lucide/vue'
import ResultDetails from '../../../Components/medical-results/ResultDetails.vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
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
const confirmAction = useStaffConfirmation()
const base = '/staff/medical-results'
const hasAdminActions = computed(() => props.canDelete || (props.result.status === 'published' ? props.canWithdraw : props.canPublish))

async function setPublication(publish) {
  if (processing.value || !await confirmAction({
    title: publish ? 'Publicar resultado' : 'Retirar resultado',
    message: publish
      ? `El resultado y sus archivos estarán disponibles para ${props.result.client?.name || 'el cliente'} en su portal.`
      : 'El resultado y sus archivos quedarán ocultos en el portal del cliente.',
    confirmLabel: publish ? 'Publicar' : 'Retirar',
    variant: publish ? 'positive' : 'default',
    icon: publish ? Send : EyeOff,
  })) return

  router.patch(`${base}/${props.result.uuid}/${publish ? 'publish' : 'withdraw'}`, {}, {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  })
}

async function deleteDraft() {
  if (processing.value || !await confirmAction({
    title: 'Eliminar borrador',
    message: `Se eliminará el borrador «${props.result.title}» junto con sus archivos adjuntos.`,
    confirmLabel: 'Eliminar',
    variant: 'danger',
    icon: Trash2,
  })) return

  router.delete(`${base}/${props.result.uuid}`, {
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  })
}
</script>

<template>
  <Head title="Resultado médico" />
  <section class="medical-results medical-results--staff">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <StaffDetailBack :fallback="page.props.auth?.can_view_medical_results ? base : '/staff'" />
        <h1>Detalle del resultado médico</h1>
      </div>
      <Link v-if="canEdit" :href="`${base}/${result.uuid}/edit`" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <p v-if="page.props?.errors?.medical_result" class="staff-feedback staff-feedback--error" role="alert">{{ page.props.errors.medical_result }}</p>
    <p v-else-if="canEdit && canUploadDocuments && !result.documentCount" class="medical-results__notice">Adjunta al menos un archivo antes de publicar.</p>
    <p v-else-if="canEdit && canUploadDocuments && !result.uploadedBy && !canPublish" class="medical-results__notice">Reemplaza los archivos sin autor registrado para poder publicar este resultado.</p>

    <div class="staff-detail-layout" :class="{ 'staff-detail-layout--with-sidebar': hasAdminActions }">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="result.title">
          <template #icon><FlaskConical :size="25" aria-hidden="true" /></template>
          <template #status>
            <span class="medical-results__badge" :class="`medical-results__badge--${result.status}`">{{ medicalResultStatuses[result.status] }}</span>
          </template>
        </StaffDetailSummary>
        <ResultDetails :result="result" staff />
      </div>

      <aside v-if="hasAdminActions" class="staff-detail-sidebar">
        <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
          <div class="staff-detail-actions">
            <button v-if="canWithdraw && result.status === 'published'" class="staff-secondary-action" type="button" :disabled="processing" @click="setPublication(false)"><EyeOff :size="16" aria-hidden="true" /> Retirar</button>
            <button v-else-if="canPublish && result.status !== 'published'" class="staff-secondary-action staff-detail-action--positive" type="button" :disabled="processing || !result.documentCount" @click="setPublication(true)"><Send :size="16" aria-hidden="true" /> Publicar</button>
            <button v-if="canDelete" class="staff-secondary-action staff-detail-action--danger" type="button" :disabled="processing" @click="deleteDraft"><Trash2 :size="16" aria-hidden="true" /> Eliminar borrador</button>
          </div>
        </StaffDetailCard>
      </aside>
    </div>
  </section>
</template>
