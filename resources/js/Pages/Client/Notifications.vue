<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import { CircleCheck, MessageCircle, Save } from '@lucide/vue'
import ClientPortalLayout from '../../Layouts/ClientPortalLayout.vue'
import '../../../css/account-profile.css'

defineOptions({ layout: ClientPortalLayout })

const props = defineProps({
  preferences: { type: Object, required: true },
  status: String,
})
const form = useForm({ enabled: props.preferences.enabled })

function save() {
  form.transform(({ enabled }) => ({ enabled, phone: enabled ? props.preferences.phone : null }))
    .patch('/portal/notifications', { preserveScroll: true })
}
</script>

<template>
  <Head title="Notificaciones" />
  <section class="client-notification-preferences">
    <header class="client-dashboard__heading"><h1>Notificaciones</h1></header>
    <div v-if="status" class="account-profile__status" role="status">
      <CircleCheck :size="18" aria-hidden="true" /> <span>{{ status }}</span>
    </div>
    <section class="account-profile__card" aria-labelledby="whatsapp-preferences">
      <header class="account-profile__header">
        <h2 id="whatsapp-preferences"><MessageCircle :size="19" aria-hidden="true" /> Avisos por WhatsApp</h2>
      </header>
      <dl v-if="preferences.phone" class="account-profile__data">
        <div><dt>Número de WhatsApp</dt><dd>{{ preferences.phone }}</dd></div>
      </dl>
      <p v-else class="account-profile__hint">Agrega un número válido en <Link href="/portal/profile">Mi perfil</Link> para activar los avisos.</p>
      <p v-if="!preferences.available" class="account-profile__hint" role="status">Los envíos por WhatsApp aún no están activos.</p>
      <form class="account-profile__form" @submit.prevent="save">
        <div class="account-profile__field">
          <label class="client-notification-preferences__consent">
            <input v-model="form.enabled" type="checkbox" :disabled="form.processing || (!preferences.phone && !form.enabled)"
              :aria-describedby="form.errors.enabled ? 'whatsapp-preference-error' : 'whatsapp-preference-hint'" />
            <span>Confirmo que este es mi número y autorizo al Centro Médico Oriental a enviarme avisos por WhatsApp.</span>
          </label>
          <p id="whatsapp-preference-hint" class="account-profile__hint">Recibirás confirmaciones, reprogramaciones y cancelaciones de citas, y avisos de resultados disponibles. Puedes desactivar los avisos cuando quieras.</p>
          <small v-if="form.errors.enabled" id="whatsapp-preference-error" role="alert">{{ form.errors.enabled }}</small>
        </div>
        <div class="account-profile__actions">
          <button type="submit" class="portal-button portal-button--primary" :disabled="form.processing || !form.isDirty">
            <Save :size="17" aria-hidden="true" /> Guardar preferencias
          </button>
        </div>
      </form>
    </section>
  </section>
</template>

<style scoped>
.client-notification-preferences {
  max-width: 42rem;
}

.client-notification-preferences__consent {
  display: flex;
  align-items: flex-start;
  gap: .65rem;
  cursor: pointer;
}

.client-notification-preferences__consent input {
  width: 1rem;
  height: 1rem;
  margin: .15rem 0 0;
  flex: none;
  accent-color: var(--color-primary);
}
</style>
