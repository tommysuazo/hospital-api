<script setup>
import { CircleAlert } from '@lucide/vue'
import { onBeforeUnmount, ref, useId, watchEffect } from 'vue'
import '../../../css/staff-confirmation.css'

const props = defineProps({
  title: { type: String, required: true },
  message: { type: String, default: '' },
  confirmLabel: { type: String, required: true },
  cancelLabel: { type: String, default: 'Cancelar' },
  variant: { type: String, default: 'default' },
  icon: { type: [Object, Function], default: () => CircleAlert },
  processing: Boolean,
  confirmDisabled: Boolean,
})

const open = defineModel('open', { type: Boolean, default: false })
const emit = defineEmits(['confirm'])
const dialog = ref(null)
const id = useId()

watchEffect(() => {
  const element = dialog.value
  if (!element || open.value === element.open) return

  if (open.value) element.showModal()
  else element.close()
}, { flush: 'post' })

onBeforeUnmount(() => {
  if (dialog.value?.open) dialog.value.close()
})

function dismiss() {
  if (!props.processing) open.value = false
}

function submit() {
  if (!props.processing && !props.confirmDisabled) emit('confirm')
}
</script>

<template>
  <dialog
    ref="dialog"
    class="staff-confirmation"
    :class="'staff-confirmation--' + variant"
    :aria-labelledby="id + '-title'"
    :aria-describedby="message ? id + '-message' : undefined"
    @cancel.prevent="dismiss"
    @click.self="dismiss"
  >
    <form class="staff-confirmation__card" :aria-busy="processing" @submit.prevent="submit">
      <header class="staff-confirmation__heading">
        <span class="staff-confirmation__icon"><component :is="icon" :size="23" aria-hidden="true" /></span>
        <h2 :id="id + '-title'">{{ title }}</h2>
      </header>
      <p v-if="message" :id="id + '-message'">{{ message }}</p>
      <slot />
      <div class="staff-confirmation__actions">
        <button type="button" autofocus :disabled="processing" @click="dismiss">{{ cancelLabel }}</button>
        <button type="submit" class="staff-confirmation__accept" :disabled="processing || confirmDisabled">{{ confirmLabel }}</button>
      </div>
    </form>
  </dialog>
</template>
