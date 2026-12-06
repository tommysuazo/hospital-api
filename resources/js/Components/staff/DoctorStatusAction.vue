<script setup>
import { useForm } from '@inertiajs/vue3'
import { CirclePause, CirclePlay } from '@lucide/vue'
import { useStaffConfirmation } from '../../Composables/useStaffConfirmation'

const props = defineProps({
  doctor: { type: Object, required: true },
})

const form = useForm({ is_active: false })
const confirmAction = useStaffConfirmation()

async function changeStatus() {
  const { name, uuid, isActive } = props.doctor
  const subject = name ? `El perfil de ${name}` : 'Este perfil'
  if (form.processing || !await confirmAction({
    title: isActive ? 'Suspender doctor' : 'Reactivar doctor',
    message: isActive
      ? `${subject} se retirará del directorio y dejará de aceptar nuevas citas.`
      : `${subject} volverá a estar activo.`,
    confirmLabel: isActive ? 'Suspender' : 'Reactivar',
    variant: isActive ? 'danger' : 'positive',
    icon: isActive ? CirclePause : CirclePlay,
  })) return

  form.is_active = !isActive
  form.patch('/staff/doctors/' + uuid + '/status', { preserveScroll: true })
}
</script>

<template>
  <button
    type="button"
    class="staff-secondary-action"
    :class="doctor.isActive ? 'staff-detail-action--danger' : 'staff-detail-action--positive'"
    :disabled="form.processing"
    @click="changeStatus"
  >
    <CirclePause v-if="doctor.isActive" :size="16" aria-hidden="true" />
    <CirclePlay v-else :size="16" aria-hidden="true" />
    {{ doctor.isActive ? 'Suspender' : 'Reactivar' }}
  </button>
</template>
