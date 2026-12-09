<script setup>
import { computed } from 'vue'
import { doctorOptions, searchDoctors } from '../Utils/doctorSearch'
import SelectDropdown from './SelectDropdown.vue'

const props = defineProps({
  doctors: { type: Array, required: true },
  allLabel: { type: String, default: '' },
  english: Boolean,
})

const model = defineModel({ type: String, default: '' })
const options = computed(() => {
  const doctors = doctorOptions(props.doctors)
  return props.allLabel ? [{ value: '', label: props.allLabel }, ...doctors] : doctors
})
</script>

<template>
  <SelectDropdown
    v-model="model"
    label="Doctor"
    :options="options"
    :filter-options="searchDoctors"
    :search-placeholder="english ? 'Search by name' : 'Buscar por nombre o apellido'"
  />
</template>
