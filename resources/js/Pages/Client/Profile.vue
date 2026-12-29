<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3'
import { Save } from '@lucide/vue'
import { ref } from 'vue'
import AccountProfile from '../../Components/AccountProfile.vue'
import ClientAvatar from '../../Components/client/ClientAvatar.vue'
import ClientPortalLayout from '../../Layouts/ClientPortalLayout.vue'

defineOptions({ layout: ClientPortalLayout })

defineProps({ profile: { type: Object, required: true }, status: String })
const page = usePage()
const photo = useForm({ photo: null })
const photoInput = ref(null)

function selectPhoto(event) {
  photo.clearErrors('photo')
  photo.photo = event.target.files?.[0] ?? null
}

function savePhoto() {
  photo.post('/portal/profile/photo', {
    preserveScroll: true,
    onSuccess: () => {
      photo.reset()
      if (photoInput.value) photoInput.value.value = ''
    },
  })
}
</script>

<template>
  <Head title="Mi perfil" />
  <section>
    <header class="client-dashboard__heading"><h1>Mi perfil</h1></header>
    <AccountProfile :profile="profile" :status="status" base-url="/portal/profile">
      <template #photo>
        <form class="client-profile-photo" @submit.prevent="savePhoto">
          <ClientAvatar class="client-profile-photo__avatar" :name="profile.name" :src="page.props.auth?.profile_photo_url" />
          <div class="account-profile__form client-profile-photo__fields">
            <div class="account-profile__field">
              <label for="client-profile-photo">Foto de perfil</label>
              <input id="client-profile-photo" ref="photoInput" type="file" accept="image/jpeg,image/png,image/webp"
                :disabled="photo.processing" :aria-invalid="Boolean(photo.errors.photo)"
                :aria-describedby="photo.errors.photo ? 'client-profile-photo-error' : 'client-profile-photo-hint'"
                @change="selectPhoto" />
              <small v-if="photo.errors.photo" id="client-profile-photo-error" role="alert">{{ photo.errors.photo }}</small>
              <p v-else id="client-profile-photo-hint" class="account-profile__hint">JPG, PNG o WebP de hasta 5 MB.</p>
            </div>
            <div class="account-profile__actions">
              <button type="submit" class="portal-button portal-button--primary" :disabled="photo.processing || !photo.photo">
                <Save :size="17" aria-hidden="true" /> {{ photo.processing ? 'Guardando…' : 'Guardar foto' }}
              </button>
            </div>
          </div>
        </form>
      </template>
    </AccountProfile>
  </section>
</template>

<style scoped>
.client-profile-photo {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 1rem;
}

.client-profile-photo__avatar {
  width: 5rem;
  height: 5rem;
  font-size: 1.3rem;
}

.client-profile-photo__fields {
  flex: 1 1 12rem;
  min-width: 0;
}
</style>
