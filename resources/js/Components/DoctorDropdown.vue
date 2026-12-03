<script setup>
import { computed } from 'vue'
import { normalize } from '../Utils/directoryUtils'
import SelectDropdown from './SelectDropdown.vue'

const props = defineProps({
  doctors: { type: Array, required: true },
  allLabel: { type: String, default: '' },
})

const model = defineModel({ type: String, default: '' })
const alphabet = new Intl.Collator('es-DO', { sensitivity: 'base' })

function searchText(value) {
  return normalize(value).trim().replace(/\s+/g, ' ')
}

const options = computed(() => {
  const doctors = props.doctors.map((doctor) => ({
    value: doctor.uuid,
    label: doctor.name,
    searchName: searchText(doctor.name),
    searchLastName: searchText(doctor.lastName || ''),
  })).sort((left, right) => alphabet.compare(left.label, right.label))

  return props.allLabel ? [{ value: '', label: props.allLabel }, ...doctors] : doctors
})

function searchDoctors(options, query) {
  const term = searchText(query)
  if (!term) return options

  const firstNameMatches = []
  const lastNameMatches = []
  const otherMatches = []

  for (const doctor of options) {
    if (!doctor.value) continue

    if (doctor.searchName.startsWith(term)) firstNameMatches.push(doctor)
    else if (doctor.searchLastName.startsWith(term)) lastNameMatches.push(doctor)
    else if (doctor.searchName.includes(term)) otherMatches.push(doctor)
  }

  return [...firstNameMatches, ...lastNameMatches, ...otherMatches]
}
</script>

<template>
  <SelectDropdown
    v-model="model"
    label="Doctor"
    :options="options"
    :filter-options="searchDoctors"
    search-placeholder="Buscar por nombre o apellido"
  />
</template>
