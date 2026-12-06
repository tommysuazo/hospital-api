<script setup>
import { ClipboardList, Download, ExternalLink, FileText, Image as ImageIcon, Paperclip } from '@lucide/vue'
import { formatResultDate } from '../../Utils/medicalResults'
import '../../../css/medical-results.css'

defineProps({ result: { type: Object, required: true }, staff: { type: Boolean, default: false } })

function formatSize(bytes) {
  if (bytes === null || bytes === undefined) return ''

  const megabytes = bytes >= 1024 * 1024
  const value = bytes / (megabytes ? 1024 * 1024 : 1024)
  const formatted = new Intl.NumberFormat('es-DO', { maximumFractionDigits: 1 }).format(value)
  return `${formatted} ${megabytes ? 'MB' : 'KB'}`
}
</script>

<template>
  <div :class="staff ? 'staff-detail-main' : 'medical-results__detail'">
    <article :class="staff ? 'staff-panel staff-info-card' : 'medical-results__card'">
      <header>
        <ClipboardList v-if="staff" :size="19" aria-hidden="true" />
        <h2>Información del resultado</h2>
      </header>
      <dl :class="{ 'medical-results__metadata': !staff }">
        <div v-if="staff"><dt>Paciente</dt><dd>{{ result.client?.name }}</dd></div>
        <div><dt>Fecha de registro</dt><dd>{{ formatResultDate(result.registeredAt) }}</dd></div>
        <div v-if="result.publishedAt"><dt>Última publicación</dt><dd>{{ formatResultDate(result.publishedAt) }}<template v-if="staff && result.publishedBy"> · {{ result.publishedBy }}</template></dd></div>
        <div v-if="result.appointment"><dt>Cita asociada</dt><dd>{{ formatResultDate(result.appointment.date) }} · Turno #{{ result.appointment.turnNumber }}</dd></div>
        <div v-if="staff && result.createdBy"><dt>Registrado por</dt><dd>{{ result.createdBy }}</dd></div>
        <div v-if="staff && result.uploadedBy"><dt>Archivos cargados por</dt><dd>{{ result.uploadedBy }}</dd></div>
        <div v-if="staff && result.withdrawnAt"><dt>Último retiro</dt><dd>{{ formatResultDate(result.withdrawnAt) }}<template v-if="result.withdrawnBy"> · {{ result.withdrawnBy }}</template></dd></div>
      </dl>
      <p v-if="result.description" class="medical-results__description">{{ result.description }}</p>
    </article>

    <article :class="staff ? 'staff-panel staff-info-card' : 'medical-results__card'">
      <header>
        <Paperclip v-if="staff" :size="19" aria-hidden="true" />
        <h2>Archivos adjuntos</h2>
      </header>
      <ul v-if="result.documents?.length" class="medical-results__documents">
        <li v-for="document in result.documents" :key="document.uuid">
          <span class="medical-results__icon"><ImageIcon v-if="document.mimeType?.startsWith('image/')" :size="20" /><FileText v-else :size="20" /></span>
          <div><strong>{{ document.name }}</strong><small v-if="formatSize(document.size)">{{ formatSize(document.size) }}</small></div>
          <div class="medical-results__actions">
            <a v-if="document.canPreview" :href="`${document.url}?preview=1`" target="_blank" rel="noopener noreferrer" class="medical-results__button"><ExternalLink :size="15" /> Abrir</a>
            <a :href="document.url" class="medical-results__button"><Download :size="15" /> Descargar</a>
          </div>
        </li>
      </ul>
      <p v-else class="medical-results__muted">No hay archivos adjuntos.</p>
    </article>
  </div>
</template>
