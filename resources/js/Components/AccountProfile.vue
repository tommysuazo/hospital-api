<script setup>
import { useForm } from '@inertiajs/vue3'
import { CircleCheck, Eye, EyeOff, LockKeyhole, Phone, Save, UserRound, X } from '@lucide/vue'
import { computed, reactive, ref, watch } from 'vue'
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
const statusDismissed = ref(false)
const visiblePasswords = reactive({ current_password: false, password: false, password_confirmation: false })
const passwordFields = [
  { key: 'current_password', label: 'Contraseña actual', autocomplete: 'current-password', placeholder: 'Ingresa tu contraseña actual' },
  { key: 'password', label: 'Nueva contraseña', autocomplete: 'new-password', placeholder: 'Mínimo 8 caracteres' },
  { key: 'password_confirmation', label: 'Confirmar nueva contraseña', autocomplete: 'new-password', placeholder: 'Repite la nueva contraseña' },
]

watch(() => props.status, () => { statusDismissed.value = false })

function savePhone() {
  if (phone.processing) return

  phone.patch(props.baseUrl, { preserveScroll: true, onSuccess: () => { statusDismissed.value = false } })
}

function savePassword() {
  if (credentials.processing) return

  credentials.put(props.baseUrl + '/password', {
    preserveScroll: true,
    onSuccess: () => {
      credentials.reset()
      Object.assign(visiblePasswords, { current_password: false, password: false, password_confirmation: false })
      statusDismissed.value = false
    },
  })
}
</script>

<template>
  <div v-if="status && !statusDismissed" class="account-profile__status" role="status">
    <CircleCheck :size="18" aria-hidden="true" />
    <span>{{ status }}</span>
    <button v-if="staff" type="button" aria-label="Cerrar aviso" class="account-profile__status-close" @click="statusDismissed = true"><X :size="17" aria-hidden="true" /></button>
  </div>
  <div class="account-profile__grid" :class="{ 'account-profile__grid--staff': staff }">
    <section class="account-profile__card" aria-labelledby="profile-details">
      <header class="account-profile__header">
        <span v-if="staff" class="account-profile__header-icon"><UserRound :size="21" aria-hidden="true" /></span>
        <div>
          <h2 id="profile-details"><UserRound v-if="!staff" :size="19" aria-hidden="true" /> Datos personales</h2>
          <p v-if="staff">Información institucional y teléfono de contacto</p>
        </div>
      </header>
      <slot name="photo" />
      <dl class="account-profile__data">
        <div><dt>Nombre</dt><dd>{{ profile.name }}</dd></div>
        <div v-if="staff"><dt>Roles</dt><dd>{{ profile.roles.join(', ') || 'Sin rol asignado' }}</dd></div>
        <div :class="{ 'account-profile__data-wide': staff }"><dt>Correo</dt><dd>{{ profile.email }}</dd></div>
        <div v-if="staff" class="account-profile__data-wide account-profile__account-state">
          <dt>Estado de cuenta</dt>
          <dd><span class="staff-status account-profile__state-badge" :class="profile.isActive ? 'staff-status--completed' : 'staff-status--cancelled'">
            <span aria-hidden="true"></span>{{ profile.isActive ? 'Activa' : 'Inactiva' }}
          </span></dd>
        </div>
        <template v-else>
          <div><dt>{{ profile.documentType === 'passport' ? 'Pasaporte' : 'Cédula' }}</dt><dd>{{ profile.documentNumber }}</dd></div>
          <div><dt>Fecha de nacimiento</dt><dd>{{ profile.birthDate || '—' }}</dd></div>
        </template>
      </dl>
      <form class="account-profile__form" @submit.prevent="savePhone">
        <div class="account-profile__field">
          <label for="profile-phone">Teléfono</label>
          <div class="account-profile__input" :class="{ 'account-profile__input--phone': staff }">
            <Phone v-if="staff" :size="17" aria-hidden="true" class="account-profile__input-icon" />
            <input id="profile-phone" v-model.trim="phone.phone" name="phone" type="tel" autocomplete="tel" maxlength="30"
              :placeholder="staff ? 'Ej. 8095550100' : undefined"
              :aria-invalid="Boolean(phone.errors.phone)" :aria-describedby="phone.errors.phone ? 'profile-phone-error' : staff ? 'profile-phone-hint' : undefined" />
          </div>
          <small v-if="phone.errors.phone" id="profile-phone-error" role="alert">{{ phone.errors.phone }}</small>
          <p v-if="staff" id="profile-phone-hint" class="account-profile__hint">Número de contacto para comunicaciones administrativas.</p>
        </div>
        <footer class="account-profile__actions">
          <button type="submit" :class="buttonClass" :disabled="phone.processing || !phone.isDirty"><Save :size="17" aria-hidden="true" /> Guardar teléfono</button>
        </footer>
      </form>
    </section>

    <section class="account-profile__card" aria-labelledby="profile-security">
      <header class="account-profile__header">
        <span v-if="staff" class="account-profile__header-icon"><LockKeyhole :size="21" aria-hidden="true" /></span>
        <div>
          <h2 id="profile-security"><LockKeyhole v-if="!staff" :size="19" aria-hidden="true" /> Cambiar contraseña</h2>
          <p v-if="staff">Mantén tu acceso protegido con una clave segura</p>
        </div>
      </header>
      <form class="account-profile__form" @submit.prevent="savePassword">
        <div v-for="field in passwordFields" :key="field.key" class="account-profile__field">
          <label :for="'profile-' + field.key">{{ field.label }}</label>
          <div class="account-profile__input" :class="{ 'account-profile__input--password': staff }">
            <input :id="'profile-' + field.key" v-model="credentials[field.key]" :name="field.key"
              :type="staff && visiblePasswords[field.key] ? 'text' : 'password'" :autocomplete="field.autocomplete"
              :placeholder="staff ? field.placeholder : undefined"
              :minlength="field.key === 'current_password' ? undefined : 8" :maxlength="field.key === 'current_password' ? undefined : 72"
              :aria-invalid="Boolean(credentials.errors[field.key])"
              :aria-describedby="credentials.errors[field.key] ? 'profile-' + field.key + '-error' : staff && field.key === 'password' ? 'profile-password-hint' : undefined" required />
            <button v-if="staff" type="button" class="account-profile__password-toggle"
              :aria-label="(visiblePasswords[field.key] ? 'Ocultar ' : 'Mostrar ') + field.label.toLowerCase()"
              :aria-controls="'profile-' + field.key" @click="visiblePasswords[field.key] = !visiblePasswords[field.key]">
              <EyeOff v-if="visiblePasswords[field.key]" :size="18" aria-hidden="true" /><Eye v-else :size="18" aria-hidden="true" />
            </button>
          </div>
          <small v-if="credentials.errors[field.key]" :id="'profile-' + field.key + '-error'" role="alert">{{ credentials.errors[field.key] }}</small>
          <p v-if="staff && field.key === 'password'" id="profile-password-hint" class="account-profile__hint">Usa al menos 8 caracteres y elige una contraseña diferente de la actual.</p>
        </div>
        <footer class="account-profile__actions">
          <button type="submit" :class="buttonClass" :disabled="credentials.processing"><LockKeyhole :size="17" aria-hidden="true" /> Guardar contraseña</button>
        </footer>
      </form>
    </section>
  </div>
</template>
