<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { CirclePause, CirclePlay, Pencil, ShieldCheck } from '@lucide/vue'
import StaffDetailBack from '../../../Components/staff/StaffDetailBack.vue'
import StaffDetailCard from '../../../Components/staff/StaffDetailCard.vue'
import StaffDetailSummary from '../../../Components/staff/StaffDetailSummary.vue'
import { useStaffConfirmation } from '../../../Composables/useStaffConfirmation'
import StaffLayout from '../../../Layouts/StaffLayout.vue'
import '../../../../css/staff-appointments.css'
import '../../../../css/staff-insurance.css'

defineOptions({ layout: StaffLayout })

const props = defineProps({
  insurance: { type: Object, required: true },
  backUrl: { type: String, required: true },
  canEdit: Boolean,
  canChangeStatus: Boolean,
  status: String,
})

const url = '/staff/insurance/' + props.insurance.id
const form = useForm({ is_active: props.insurance.isActive })
const confirmAction = useStaffConfirmation()

async function changeStatus() {
  const active = !props.insurance.isActive
  if (form.processing || !await confirmAction({
    title: active ? 'Activar seguro' : 'Desactivar seguro',
    message: active ? 'El logo aparecerá en la página de inicio.' : 'El logo se ocultará de la página de inicio.',
    confirmLabel: active ? 'Activar' : 'Desactivar',
    variant: active ? 'positive' : 'danger',
    icon: active ? CirclePlay : CirclePause,
  })) return

  form.is_active = active
  form.patch(url + '/status', { preserveScroll: true })
}
</script>

<template>
  <Head :title="insurance.name" />
  <section>
    <header class="staff-page-heading staff-page-heading--actions">
      <div><StaffDetailBack :fallback="backUrl" /><h1>Detalle del seguro</h1></div>
      <Link v-if="canEdit" :href="url + '/edit'" class="staff-secondary-action"><Pencil :size="16" aria-hidden="true" /> Editar</Link>
    </header>

    <p v-if="status" class="staff-feedback staff-feedback--success" role="status">{{ status }}</p>
    <p v-if="form.errors.is_active" class="staff-feedback staff-feedback--error" role="alert">{{ form.errors.is_active }}</p>
    <div class="staff-detail-layout" :class="{ 'staff-detail-layout--with-sidebar': canChangeStatus }">
      <div class="staff-detail-main">
        <StaffDetailSummary :title="insurance.name">
          <template #icon><ShieldCheck :size="25" aria-hidden="true" /></template>
          <template #status>
            <span class="staff-status" :class="insurance.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">{{ insurance.isActive ? 'Activo' : 'Inactivo' }}</span>
          </template>
        </StaffDetailSummary>
        <StaffDetailCard title="Datos de la aseguradora" :icon="ShieldCheck">
          <img :src="insurance.logo" :alt="insurance.name" class="staff-insurance-logo" />
          <dl><div><dt>Orden en la portada</dt><dd>{{ insurance.sortOrder }}</dd></div></dl>
        </StaffDetailCard>
      </div>
      <aside v-if="canChangeStatus" class="staff-detail-sidebar">
        <StaffDetailCard title="Acciones administrativas" :icon="ShieldCheck">
          <div class="staff-detail-actions">
            <button type="button" class="staff-secondary-action" :class="insurance.isActive ? 'staff-detail-action--danger' : 'staff-detail-action--positive'" :disabled="form.processing" @click="changeStatus">
              <component :is="insurance.isActive ? CirclePause : CirclePlay" :size="16" aria-hidden="true" /> {{ insurance.isActive ? 'Desactivar' : 'Activar' }}
            </button>
          </div>
        </StaffDetailCard>
      </aside>
    </div>
  </section>
</template>
