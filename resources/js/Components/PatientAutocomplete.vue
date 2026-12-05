<script setup>
import { computed, ref, watch } from 'vue'
import { normalize } from '../Utils/directoryUtils'
import '../../css/form-popover.css'
import '../../css/select-dropdown.css'

const props = defineProps({
  inputId: { type: String, required: true },
  patients: { type: Array, required: true },
  error: { type: String, default: '' },
})

const model = defineModel({ type: String, default: '' })
const query = ref('')
const open = ref(false)
const activeIndex = ref(-1)
const list = ref(null)

function searchText(value) {
  return normalize(value || '').trim().replace(/\s+/g, ' ')
}

function compactDocument(value) {
  return value.replace(/[\s-]/g, '')
}

const indexedPatients = computed(() => props.patients.map(patient => ({
  patient,
  name: searchText(patient.name),
  email: searchText(patient.email),
  document: searchText(patient.document),
})))
const selectedPatient = computed(() => props.patients.find(patient => patient.uuid === model.value))
const suggestions = computed(() => {
  const term = searchText(query.value)
  if (!term) return []

  const documentTerm = compactDocument(term)
  return indexedPatients.value.filter(({ name, email, document }) => name.includes(term)
    || email.includes(term)
    || document.includes(term)
    || (documentTerm && compactDocument(document).includes(documentTerm)))
    .map(({ patient }) => patient)
})
const showList = computed(() => open.value && !selectedPatient.value && Boolean(query.value.trim()))
const activePatient = computed(() => suggestions.value[activeIndex.value])

function optionId(patient) {
  return props.inputId + '-option-' + patient.uuid
}

function patientDetails(patient) {
  return [patient.document, patient.email].filter(Boolean).join(' · ')
}

function updateQuery(event) {
  query.value = event.target.value
  model.value = ''
  open.value = true
  activeIndex.value = -1
  if (list.value) list.value.scrollTop = 0
}

function closeList() {
  open.value = false
  activeIndex.value = -1
}

function selectPatient(patient) {
  model.value = patient.uuid
  query.value = ''
  closeList()
}

function handleKeyDown(event) {
  if (event.isComposing || selectedPatient.value || !query.value.trim()) return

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
      if (!showList.value) break
      event.preventDefault()
      if (activePatient.value) selectPatient(activePatient.value)
      break
    case 'Escape':
      if (!showList.value) break
      event.preventDefault()
      closeList()
      break
  }
}

watch(activePatient, () => {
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
    <label :for="inputId">Paciente activo</label>
    <div class="select-dropdown">
      <input
        :id="inputId"
        type="text"
        role="combobox"
        autocomplete="off"
        aria-autocomplete="list"
        aria-required="true"
        :aria-expanded="showList"
        :aria-controls="showList ? inputId + '-options' : undefined"
        :aria-activedescendant="showList && activePatient ? optionId(activePatient) : undefined"
        :aria-invalid="error ? true : undefined"
        :aria-describedby="error ? inputId + '-error' : selectedPatient ? inputId + '-selected' : undefined"
        :value="selectedPatient?.name ?? query"
        placeholder="Nombre, correo o identificación"
        @focus="open = true"
        @blur="closeList"
        @input="updateQuery"
        @keydown="handleKeyDown"
      />

      <Transition name="form-popover">
        <div v-if="showList" class="form-popover select-dropdown__panel">
          <ul :id="inputId + '-options'" ref="list" class="select-dropdown__options" role="listbox" aria-label="Pacientes activos">
            <li
              v-for="(patient, index) in suggestions"
              :id="optionId(patient)"
              :key="patient.uuid"
              class="select-dropdown__option patient-autocomplete__option"
              :class="{ 'select-dropdown__option--active': index === activeIndex }"
              role="option"
              :aria-selected="index === activeIndex"
              @mousedown.prevent
              @click="selectPatient(patient)"
            >
              <strong>{{ patient.name }}</strong>
              <small v-if="patientDetails(patient)">{{ patientDetails(patient) }}</small>
            </li>
          </ul>
          <p v-if="!suggestions.length" class="select-dropdown__empty" role="status">No se encontraron pacientes.</p>
        </div>
      </Transition>
    </div>
    <small v-if="error" :id="inputId + '-error'" class="select-field__error">{{ error }}</small>
    <small v-else-if="selectedPatient" :id="inputId + '-selected'" class="patient-autocomplete__selected">{{ patientDetails(selectedPatient) }}</small>
  </div>
</template>

<style scoped>
.patient-autocomplete__option {
  flex-direction: column;
  align-items: flex-start;
  gap: .15rem;
}

.patient-autocomplete__option small,
.patient-autocomplete__selected {
  color: var(--color-text-muted);
  font-size: .75rem;
}
</style>
