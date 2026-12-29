<script setup>
import { Crop } from '@lucide/vue'
import { computed, onBeforeUnmount, reactive, ref, useId } from 'vue'
import StaffConfirmationDialog from './StaffConfirmationDialog.vue'

const props = defineProps({
  file: { type: File, required: true },
  initial: { type: Object, default: null },
})
const emit = defineEmits(['cancel', 'confirm'])
const cropWidth = 512
const cropHeight = 640
const extensions = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }
const source = URL.createObjectURL(props.file)
const image = ref(null)
const dimensions = ref(null)
const zoomId = useId()
const busy = ref(false)
const error = ref('')
const drag = ref(null)
const position = reactive({ zoom: 1, x: 0, y: 0, ...props.initial })

onBeforeUnmount(() => URL.revokeObjectURL(source))

function clampOffset(offset, length) {
  const limit = Math.max(0, (length - 1) / 2)
  return Math.max(-limit, Math.min(offset, limit))
}

const frame = computed(() => {
  if (!dimensions.value) return null

  const { width, height } = dimensions.value
  const scale = Math.max(cropWidth / width, cropHeight / height) * position.zoom
  const scaledWidth = width * scale / cropWidth
  const scaledHeight = height * scale / cropHeight
  const x = clampOffset(position.x, scaledWidth)
  const y = clampOffset(position.y, scaledHeight)

  return {
    width: scaledWidth,
    height: scaledHeight,
    x,
    y,
    left: (1 - scaledWidth) / 2 + x,
    top: (1 - scaledHeight) / 2 + y,
  }
})

const imageStyle = computed(() => frame.value ? {
  width: `${frame.value.width * 100}%`,
  height: `${frame.value.height * 100}%`,
  left: `${frame.value.left * 100}%`,
  top: `${frame.value.top * 100}%`,
} : { visibility: 'hidden' })

function readDimensions(event) {
  const { naturalWidth, naturalHeight } = event.target
  if (naturalWidth && naturalHeight) dimensions.value = { width: naturalWidth, height: naturalHeight }
}

function setOffset(x, y) {
  const { width, height } = frame.value
  position.x = clampOffset(x, width)
  position.y = clampOffset(y, height)
}

function panBy(x, y) {
  if (!frame.value || busy.value) return

  setOffset(frame.value.x + x, frame.value.y + y)
}

function changeZoom(event) {
  if (!frame.value) return

  const zoom = Number(event.target.value)
  const ratio = zoom / position.zoom
  const { x, y } = frame.value
  position.zoom = zoom
  setOffset(x * ratio, y * ratio)
}

function startDrag(event) {
  if (event.button !== 0 || drag.value || !frame.value || busy.value) return

  event.currentTarget.setPointerCapture(event.pointerId)
  drag.value = { id: event.pointerId, x: event.clientX, y: event.clientY }
}

function moveDrag(event) {
  const previous = drag.value
  if (previous?.id !== event.pointerId) return

  const { width, height } = event.currentTarget.getBoundingClientRect()
  panBy((event.clientX - previous.x) / width, (event.clientY - previous.y) / height)
  drag.value = { id: event.pointerId, x: event.clientX, y: event.clientY }
}

function endDrag(event) {
  if (drag.value?.id === event.pointerId) drag.value = null
}

async function confirmCrop() {
  if (!frame.value || busy.value) return

  busy.value = true
  error.value = ''
  try {
    const { width, height, left, top, x, y } = frame.value
    const canvas = document.createElement('canvas')
    canvas.width = cropWidth
    canvas.height = cropHeight
    const context = canvas.getContext('2d')
    if (!context) throw new Error('Canvas is unavailable')

    context.imageSmoothingQuality = 'high'
    context.drawImage(image.value, left * cropWidth, top * cropHeight, width * cropWidth, height * cropHeight)
    const blob = await new Promise(resolve => canvas.toBlob(resolve, props.file.type, .9))
    if (!blob || !extensions[blob.type]) throw new Error('Image encoding failed')

    const name = props.file.name.replace(/\.[^.]+$/, '') + '.' + extensions[blob.type]
    emit('confirm', new File([blob], name, { type: blob.type }), { zoom: position.zoom, x, y })
  } catch {
    error.value = 'No se pudo preparar el recorte. Intenta de nuevo.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Teleport to="body">
    <StaffConfirmationDialog
      class="staff-photo-crop"
      :open="true"
      title="Ajustar foto de perfil"
      message="Mueve la imagen y ajusta el zoom para encuadrar la foto dentro del rectángulo."
      confirm-label="Usar este recorte"
      :icon="Crop"
      :processing="busy"
      :confirm-disabled="!frame"
      @update:open="emit('cancel')"
      @confirm="confirmCrop"
    >
      <div class="staff-photo-crop__frame" :class="{ 'staff-photo-crop__frame--dragging': drag }"
        role="group" aria-label="Encuadre de la foto. También puedes usar las teclas de flecha para moverla."
        tabindex="0"
        @pointerdown="startDrag" @pointermove="moveDrag" @pointerup="endDrag" @pointercancel="endDrag"
        @lostpointercapture="endDrag"
        @keydown.left.prevent="panBy(-.04, 0)" @keydown.right.prevent="panBy(.04, 0)"
        @keydown.up.prevent="panBy(0, -.04)" @keydown.down.prevent="panBy(0, .04)">
        <img ref="image" :src="source" :style="imageStyle" alt="" draggable="false"
          @load="readDimensions" @error="error = 'No se pudo abrir la imagen. Elige otra foto.'" />
      </div>
      <div class="staff-photo-crop__zoom">
        <label :for="zoomId">Zoom</label>
        <input :id="zoomId" type="range" min="1" max="3" step=".01" :value="position.zoom"
          :disabled="!frame || busy" @input="changeZoom" />
        <output :for="zoomId">{{ Math.round(position.zoom * 100) }}%</output>
      </div>
      <p v-if="error" class="staff-photo-crop__error" role="alert">{{ error }}</p>
    </StaffConfirmationDialog>
  </Teleport>
</template>

<style scoped>
.staff-photo-crop.staff-confirmation {
  width: min(29rem, calc(100% - 2rem));
}

.staff-photo-crop__frame {
  position: relative;
  width: min(100%, 17rem, 40dvh);
  aspect-ratio: var(--profile-portrait-ratio);
  margin: 1rem auto;
  overflow: hidden;
  border-radius: .55rem;
  background: #edf3fb;
  cursor: grab;
  touch-action: none;
}

.staff-photo-crop__frame--dragging {
  cursor: grabbing;
}

.staff-photo-crop__frame:focus-visible {
  outline: 2px solid var(--confirmation-accent);
  outline-offset: 2px;
}

.staff-photo-crop__frame img {
  position: absolute;
  max-width: none;
  pointer-events: none;
  user-select: none;
}

.staff-photo-crop__zoom {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) 3em;
  align-items: center;
  gap: .6rem;
  font-size: .9rem;
}

.staff-photo-crop__zoom input {
  width: 100%;
  margin: 0;
  accent-color: var(--confirmation-accent);
}

.staff-photo-crop__zoom output {
  text-align: end;
}

.staff-photo-crop p.staff-photo-crop__error {
  color: #a13f4b;
}
</style>
