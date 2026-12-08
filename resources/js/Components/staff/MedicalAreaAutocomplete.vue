<script setup>
import { X } from '@lucide/vue'
import { computed, ref, watch } from 'vue'
import { normalize } from '../../Utils/directoryUtils'
import '../../../css/form-popover.css'
import '../../../css/select-dropdown.css'

const props = defineProps({
  inputId: { type: String, required: true },
  areas: { type: Array, required: true },
  error: { type: String, default: '' },
})

const selectedIds = defineModel({ type: Array, required: true })
const query = ref('')
const open = ref(false)
const activeIndex = ref(-1)
const input = ref(null)
const list = ref(null)

const selected = computed(() => props.areas.filter(area => selectedIds.value.includes(area.id)))
const available = computed(() => props.areas.filter(area => !selectedIds.value.includes(area.id)))
const suggestions = computed(() => {
  const term = normalize(query.value.trim())
  return available.value.filter(area => normalize(area.name).includes(term))
})
const activeArea = computed(() => suggestions.value[activeIndex.value])

function optionId(area) {
  return `${props.inputId}-options-${area.id}`
}

function updateQuery(event) {
  query.value = event.target.value
  open.value = true
  activeIndex.value = -1
  if (list.value) list.value.scrollTop = 0
}

function closeList() {
  open.value = false
  activeIndex.value = -1
}

function selectArea(area) {
  if (!open.value) return

  selectedIds.value = [...selectedIds.value, area.id]
  query.value = ''
  closeList()
}

function removeArea(area) {
  selectedIds.value = selectedIds.value.filter(id => id !== area.id)
  input.value?.focus()
}

function handleKeyDown(event) {
  if (event.isComposing) return

  switch (event.key) {
    case 'ArrowDown':
    case 'ArrowUp': {
      event.preventDefault()
      open.value = true
      if (!suggestions.value.length) break

      const lastIndex = suggestions.value.length - 1
      activeIndex.value = event.key === 'ArrowDown'
        ? Math.min(activeIndex.value + 1, lastIndex)
        : activeIndex.value < 0 ? lastIndex : Math.max(activeIndex.value - 1, 0)
      break
    }
    case 'Enter':
      if (!open.value) break
      event.preventDefault()
      if (activeArea.value) selectArea(activeArea.value)
      break
    case 'Escape':
      if (!open.value) break
      event.preventDefault()
      closeList()
      break
  }
}

watch(activeArea, () => {
  const panel = list.value
  const option = panel?.children[activeIndex.value]
  if (!option) return

  const top = option.offsetTop
  const bottom = top + option.offsetHeight
  if (top < panel.scrollTop) panel.scrollTop = top
  else if (bottom > panel.scrollTop + panel.clientHeight) panel.scrollTop = bottom - panel.clientHeight
}, { flush: 'post' })
</script>

<template>
  <div class="select-field">
    <label :for="inputId">Áreas médicas</label>
    <div class="select-dropdown">
      <input
        :id="inputId"
        ref="input"
        type="text"
        role="combobox"
        autocomplete="off"
        aria-autocomplete="list"
        :aria-expanded="open"
        :aria-controls="open ? inputId + '-options' : undefined"
        :aria-activedescendant="open && activeArea ? optionId(activeArea) : undefined"
        :aria-invalid="error ? true : undefined"
        :aria-describedby="error ? inputId + '-error' : undefined"
        :value="query"
        placeholder="Buscar área médica por nombre"
        @focus="open = true"
        @blur="closeList"
        @input="updateQuery"
        @keydown="handleKeyDown"
      />
      <Transition name="form-popover">
        <div v-if="open" class="form-popover select-dropdown__panel">
          <ul :id="inputId + '-options'" ref="list" class="select-dropdown__options" role="listbox" aria-label="Áreas médicas disponibles">
            <li
              v-for="(area, index) in suggestions"
              :id="optionId(area)"
              :key="area.id"
              class="select-dropdown__option"
              :class="{ 'select-dropdown__option--active': index === activeIndex }"
              role="option"
              :aria-selected="index === activeIndex"
              @mousedown.prevent
              @click="selectArea(area)"
            >
              <strong>{{ area.name }}</strong>
            </li>
          </ul>
          <p v-if="!suggestions.length" class="select-dropdown__empty" role="status">
            {{ available.length ? 'No se encontraron áreas médicas.' : 'No hay áreas médicas para agregar.' }}
          </p>
        </div>
      </Transition>
    </div>
    <small v-if="error" :id="inputId + '-error'" class="select-field__error">{{ error }}</small>
    <ul v-if="selected.length" class="medical-area-autocomplete__selected" aria-label="Áreas médicas seleccionadas">
      <li v-for="area in selected" :key="area.id">
        <button type="button" :aria-label="'Quitar ' + area.name" @click="removeArea(area)">
          {{ area.name }}
          <X :size="14" aria-hidden="true" />
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.medical-area-autocomplete__selected {
  display: flex;
  flex-wrap: wrap;
  gap: .4rem;
  margin: .1rem 0 0;
  padding: 0;
  list-style: none;
}

.medical-area-autocomplete__selected button {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  padding: .3rem .52rem;
  border: 1px solid #dce3eb;
  border-radius: .5rem;
  color: #43536c;
  background: #f8fafc;
  font: inherit;
  font-size: .75rem;
  font-weight: 600;
  cursor: pointer;
}

.medical-area-autocomplete__selected button:hover { background: #e8f7ef; }
.medical-area-autocomplete__selected svg { flex: none; }
</style>
