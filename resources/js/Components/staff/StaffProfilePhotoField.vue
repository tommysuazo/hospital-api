<script setup>
import { Upload, UserRound } from '@lucide/vue'
import { computed, ref, shallowRef, useId, watch } from 'vue'
import StaffPhotoCropDialog from './StaffPhotoCropDialog.vue'

const props = defineProps({
  currentPhoto: { type: String, default: null },
  error: String,
  disabled: Boolean,
})

const photo = defineModel('photo')
const removePhoto = defineModel('removePhoto', { type: Boolean })
const emit = defineEmits(['clear-error'])
const types = ['image/jpeg', 'image/png', 'image/webp']
const descriptionId = useId()
const input = ref(null)
const preview = ref(null)
const failedSource = ref(null)
const localError = ref('')
const dragDepth = ref(0)
const pendingCrop = shallowRef(null)
const selection = shallowRef(null)
const errorMessage = computed(() => localError.value || props.error)
const source = computed(() => preview.value ?? (removePhoto.value ? null : props.currentPhoto))
const filename = computed(() => selection.value?.file.name ?? photo.value?.name
  ?? (removePhoto.value ? null : props.currentPhoto?.split('?')[0].split('/').pop()))

watch(photo, (file, _, onCleanup) => {
  preview.value = file ? URL.createObjectURL(file) : null
  if (preview.value) {
    const url = preview.value
    onCleanup(() => URL.revokeObjectURL(url))
  }
}, { immediate: true })

function choosePhoto(file) {
  if (!file || props.disabled) return

  localError.value = ''
  emit('clear-error')
  if (!types.includes(file.type)) {
    localError.value = 'Selecciona una imagen JPG, PNG o WebP.'
    return
  }
  if (file.size > 5 * 1024 * 1024) {
    localError.value = 'La foto debe pesar como máximo 5 MB.'
    return
  }

  pendingCrop.value = { file }
}

function acceptCrop(file, position) {
  selection.value = { file: pendingCrop.value.file, position }
  photo.value = file
  removePhoto.value = false
  pendingCrop.value = null
}

function readSelectedPhoto(event) {
  choosePhoto(event.target.files?.[0])
  event.target.value = ''
}

function changeRemoval() {
  if (photo.value) {
    selection.value = null
    photo.value = null
  } else {
    removePhoto.value = !removePhoto.value
  }

  localError.value = ''
  emit('clear-error')
}

function enterDropzone(event) {
  if (!props.disabled && event.dataTransfer?.types.includes('Files')) dragDepth.value += 1
}

function leaveDropzone() {
  dragDepth.value = Math.max(0, dragDepth.value - 1)
}

function dropPhoto(event) {
  dragDepth.value = 0
  choosePhoto(event.dataTransfer?.files?.[0])
}
</script>

<template>
  <div class="staff-profile-photo-field staff-form-section"
    :class="{ 'staff-profile-photo-field--dragging': dragDepth > 0 && !disabled }"
    @dragenter.prevent="enterDropzone" @dragleave="leaveDropzone" @dragover.prevent @drop.prevent="dropPhoto">
    <div class="staff-profile-photo-field__summary">
      <button type="button" class="staff-profile-photo-field__preview" aria-label="Seleccionar foto de perfil"
        :disabled="disabled" @click="input?.click()">
        <img v-if="source && source !== failedSource" :src="source" alt="" @error="failedSource = source" />
        <UserRound v-else :size="38" aria-hidden="true" />
      </button>
      <div class="staff-profile-photo-field__description">
        <div class="staff-profile-photo-field__title">
          <strong>Foto de perfil</strong>
          <span>Opcional</span>
        </div>
        <p v-if="filename" class="staff-profile-photo-field__filename" :title="filename" aria-live="polite">{{ filename }}</p>
        <div :id="descriptionId">
          <p>JPG, PNG o WebP de hasta 5 MB.</p>
          <p>Puede subir o arrastrar una foto aquí.</p>
        </div>
        <p v-if="errorMessage" class="staff-profile-photo-field__error" role="alert">{{ errorMessage }}</p>
      </div>
    </div>

    <div class="staff-profile-photo-field__actions">
      <input ref="input" type="file" :accept="types.join(',')" :disabled="disabled" hidden @change="readSelectedPhoto" />
      <button v-if="selection && photo" type="button" class="staff-secondary-action staff-secondary-action--compact"
        :disabled="disabled" @click="pendingCrop = selection">Ajustar recorte</button>
      <button v-if="photo || currentPhoto" type="button" class="staff-secondary-action staff-secondary-action--compact"
        :disabled="disabled" @click="changeRemoval">
        {{ removePhoto ? 'Deshacer' : 'Quitar' }}
      </button>
      <button type="button" class="staff-secondary-action staff-secondary-action--compact"
        :disabled="disabled" :aria-describedby="descriptionId" @click="input?.click()">
        <Upload :size="16" aria-hidden="true" /> {{ source ? 'Cambiar foto' : 'Elegir foto' }}
      </button>
    </div>
    <StaffPhotoCropDialog v-if="pendingCrop" :file="pendingCrop.file" :initial="pendingCrop.position"
      @confirm="acceptCrop" @cancel="pendingCrop = null" />
  </div>

</template>

<style scoped>
.staff-profile-photo-field {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  min-width: 0;
  gap: 1rem;
}

.staff-profile-photo-field--dragging {
  border-color: var(--color-primary);
}

.staff-profile-photo-field__summary {
  display: flex;
  flex: 1 1 16rem;
  align-items: center;
  gap: 1rem;
  min-width: 0;
}

.staff-profile-photo-field__preview {
  position: relative;
  display: grid;
  place-items: center;
  flex: none;
  width: 6.75rem;
  aspect-ratio: 1;
  box-sizing: border-box;
  padding: 0;
  border: 2px solid var(--color-border);
  border-radius: .55rem;
  overflow: hidden;
  background: #f1f5fb;
  color: var(--color-primary);
}

.staff-profile-photo-field__preview img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.staff-profile-photo-field__description {
  min-width: 0;
}

.staff-profile-photo-field__title,
.staff-profile-photo-field__actions {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: .45rem;
}

.staff-profile-photo-field__title strong {
  color: #33445d;
  font-size: .95rem;
}

.staff-profile-photo-field__title span {
  padding: .15rem .45rem;
  border-radius: var(--radius-pill);
  background: #e9eef5;
  color: #53647a;
  font-size: .75rem;
}

.staff-profile-photo-field__description p {
  margin: .35rem 0 0;
  color: #657287;
  font-size: .85rem;
}

.staff-profile-photo-field__description .staff-profile-photo-field__filename {
  overflow: hidden;
  color: #43536c;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.staff-profile-photo-field__description .staff-profile-photo-field__error {
  color: #a13f4b;
}

.staff-profile-photo-field__actions {
  justify-content: flex-end;
  margin-inline-start: auto;
}

.staff-profile-photo-field__actions button {
  width: auto;
}

@container portal-content (width < 30rem) {
  .staff-profile-photo-field__actions { flex-basis: 100%; }
  .staff-profile-photo-field__preview { width: 5rem; }
}
</style>
