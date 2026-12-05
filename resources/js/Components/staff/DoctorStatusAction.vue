<script setup>
import { useForm } from '@inertiajs/vue3'
import { CirclePause, CirclePlay } from '@lucide/vue'

const props = defineProps({
  doctor: { type: Object, required: true },
})

const form = useForm({ is_active: false })

function changeStatus() {
  const { name, uuid, isActive } = props.doctor
  const subject = name || 'este perfil'
  const message = isActive
    ? '¿Suspender a ' + subject + '? Se retirará del directorio y dejará de aceptar nuevas citas.'
    : '¿Reactivar a ' + subject + '?'

  if (!window.confirm(message)) return

  form.is_active = !isActive
  form.patch('/staff/doctors/' + uuid + '/status', { preserveScroll: true })
}
</script>

<template>
  <button
    type="button"
    class="staff-secondary-action staff-secondary-action--compact"
    :class="{ 'staff-doctor-action--suspend': doctor.isActive }"
    :disabled="form.processing"
    @click="changeStatus"
  >
    <CirclePause v-if="doctor.isActive" :size="16" aria-hidden="true" />
    <CirclePlay v-else :size="16" aria-hidden="true" />
    {{ doctor.isActive ? 'Suspender' : 'Reactivar' }}
  </button>
</template>
