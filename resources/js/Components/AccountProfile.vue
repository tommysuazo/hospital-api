<script setup>
import { useForm } from '@inertiajs/vue3'
import { CircleCheck, LockKeyhole, Save, UserRound } from '@lucide/vue'
import { computed } from 'vue'
import '../../css/account-profile.css'

const props = defineProps({
  profile: { type: Object, required: true },
  baseUrl: { type: String, required: true },
  staff: Boolean,
  status: String,
})

const buttonClass = computed(() => props.staff ? 'staff-primary-action' : 'portal-button portal-button--primary')
const phone = useForm({ phone: props.profile.phone ?? '' })
const credentials = useForm({ current_password: '', password: '', password_confirmation: '' })
const passwordFields = [
  { key: 'current_password', label: 'Contraseña actual', autocomplete: 'current-password' },
  { key: 'password', label: 'Nueva contraseña', autocomplete: 'new-password' },
  { key: 'password_confirmation', label: 'Confirmar nueva contraseña', autocomplete: 'new-password' },
]

function savePhone() {
  if (phone.processing) return

  phone.patch(props.baseUrl, { preserveScroll: true })
}

function savePassword() {
  if (credentials.processing) return

  credentials.put(props.baseUrl + '/password', { preserveScroll: true, onSuccess: () => credentials.reset() })
}
</script>

<template>
  <p v-if="status" class="account-profile__status" role="status"><CircleCheck :size="18" aria-hidden="true" /> {{ status }}</p>
  <div class="account-profile__grid">
    <section class="account-profile__card" aria-labelledby="profile-details">
      <h2 id="profile-details"><UserRound :size="19" aria-hidden="true" /> Datos personales</h2>
      <dl class="account-profile__data">
        <div><dt>Nombre</dt><dd>{{ profile.name }}</dd></div>
        <div><dt>Correo</dt><dd>{{ profile.email }}</dd></div>
        <div v-if="staff"><dt>Roles</dt><dd>{{ profile.roles.join(', ') || 'Sin rol asignado' }}</dd></div>
        <template v-else>
          <div><dt>{{ profile.documentType === 'passport' ? 'Pasaporte' : 'Cédula' }}</dt><dd>{{ profile.documentNumber }}</dd></div>
          <div><dt>Fecha de nacimiento</dt><dd>{{ profile.birthDate || '—' }}</dd></div>
        </template>
      </dl>
      <form class="account-profile__form" @submit.prevent="savePhone">
        <label class="account-profile__field" for="profile-phone">
          <span>Teléfono</span>
          <input id="profile-phone" v-model.trim="phone.phone" name="phone" type="tel" autocomplete="tel" maxlength="30"
            :aria-invalid="Boolean(phone.errors.phone)" :aria-describedby="phone.errors.phone ? 'profile-phone-error' : undefined" />
          <small v-if="phone.errors.phone" id="profile-phone-error" role="alert">{{ phone.errors.phone }}</small>
        </label>
        <button type="submit" :class="buttonClass" :disabled="phone.processing || !phone.isDirty"><Save :size="17" aria-hidden="true" /> Guardar teléfono</button>
      </form>
    </section>

    <section class="account-profile__card" aria-labelledby="profile-security">
      <h2 id="profile-security"><LockKeyhole :size="19" aria-hidden="true" /> Cambiar contraseña</h2>
      <form class="account-profile__form" @submit.prevent="savePassword">
        <label v-for="field in passwordFields" :key="field.key" class="account-profile__field" :for="'profile-' + field.key">
          <span>{{ field.label }}</span>
          <input :id="'profile-' + field.key" v-model="credentials[field.key]" :name="field.key" type="password" :autocomplete="field.autocomplete"
            :minlength="field.key === 'current_password' ? undefined : 8" :maxlength="field.key === 'current_password' ? undefined : 72"
            :aria-invalid="Boolean(credentials.errors[field.key])" :aria-describedby="credentials.errors[field.key] ? 'profile-' + field.key + '-error' : undefined" required />
          <small v-if="credentials.errors[field.key]" :id="'profile-' + field.key + '-error'" role="alert">{{ credentials.errors[field.key] }}</small>
        </label>
        <button type="submit" :class="buttonClass" :disabled="credentials.processing"><LockKeyhole :size="17" aria-hidden="true" /> Guardar contraseña</button>
      </form>
    </section>
  </div>
</template>
