<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { Activity, ArrowLeft, CirclePause, CirclePlay, Languages, Pencil, ShieldCheck } from '@lucide/vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-medical-services.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  service: { type: Object, required: true },
  backUrl: { type: String, required: true },
  canEdit: Boolean,
  status: String,
})

const url = '/staff/medical-services/' + props.service.id
const languages = { es: 'Español', en: 'Inglés' }
const form = useForm({ is_active: props.service.isActive })
const confirmAction = useStaffConfirmation()

async function changeStatus() {
  const active = !props.service.isActive
  if (form.processing || !await confirmAction({
    title: active ? 'Activar servicio médico' : 'Desactivar servicio médico',
    message: active
      ? `«${props.service.name}» aparecerá en el catálogo cuando su categoría esté activa.`
      : `«${props.service.name}» se ocultará del catálogo público y del portal del cliente.`,
    confirmLabel: active ? 'Activar' : 'Desactivar',
    variant: active ? 'positive' : 'danger',
    icon: active ? CirclePlay : CirclePause,
  })) return

  form.is_active = active
  form.patch(url + '/status', { preserveScroll: true })
}
</script>

<template>
  <Head :title="service.name" />
  <section class="staff-medical-services">
    <header class="staff-page-heading staff-page-heading--actions">
      <div>
        <Link :href="backUrl" class="staff-secondary-action staff-secondary-action--back"><ArrowLeft :size="16" aria-hidden="true" /> Volver</Link>
        <h1>Detalle del servicio médico</h1>
      </div>
      <Link v-if="canEdit" :href="url + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <p v-if="form.errors.is_active" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.is_active }}</p>
    <div class="staff-detail-layout" :class="{ 'staff-detail-layout--with-sidebar': canEdit }">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="service.name">
          <template #icon><Activity :size="25" aria-hidden="true" /></template>
          <template #status>
            <span class="staff-status" :class="service.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ service.isActive ? 'Activo' : 'Inactivo' }}</span>
          </template>
        </StaffDetailSummary>
        <StaffDetailCard title="Datos del servicio" :icon="Activity">
          <dl>
            <div><dt>Categoría</dt><dd><span>{{ service.category?.name ?? 'Categoría no disponible' }}<template v-if="service.category && !service.category.isActive"> (inactiva)</template></span></dd></div>
            <div><dt>Orden en el catálogo</dt><dd>{{ service.sortOrder }}</dd></div>
            <div><dt>Identificador público</dt><dd>{{ service.slug }}</dd></div>
          </dl>
          <p v-if="service.isActive && !service.category?.isActive">El servicio aparecerá en el catálogo cuando tenga una categoría activa.</p>
        </StaffDetailCard>

        <div v-if="service.translations.es || service.translations.en" :class="service.translations.es && service.translations.en ? 'staff-detail-grid' : 'staff-detail-main'">
          <template v-for="(translation, locale) in service.translations" :key="locale">
            <StaffDetailCard v-if="translation" :title="languages[locale]" :icon="Languages">
              <dl class="staff-detail-prose">
                <div><dt>Nombre</dt><dd>{{ translation.name }}</dd></div>
                <div><dt>Descripción breve</dt><dd>{{ translation.short_description || '—' }}</dd></div>
                <div><dt>Descripción completa</dt><dd>{{ translation.description || '—' }}</dd></div>
              </dl>
            </StaffDetailCard>
          </template>
        </div>
      </div>

      <aside v-if="canEdit" class="staff-detail-sidebar">
        <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
          <div class="staff-detail-actions">
            <button type="button" class="staff-secondary-action" :class="service.isActive ? 'staff-detail-action--danger' : 'staff-detail-action--positive'" :disabled="form.processing" @click="changeStatus">
              <CirclePause v-if="service.isActive" :size="16" aria-hidden="true" />
              <CirclePlay v-else :size="16" aria-hidden="true" />
              {{ service.isActive ? 'Desactivar' : 'Activar' }}
            </button>
          </div>
        </StaffDetailCard>
      </aside>
    </div>
  </section>
</template>
