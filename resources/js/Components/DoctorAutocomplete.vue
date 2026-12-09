<script setup>
import { computed } from 'vue'
import SearchAutocomplete from './SearchAutocomplete.vue'
import { personSearchOption, searchPeople } from '../Utils/personSearch'

const props = defineProps({
  doctors: { type: Array, required: true },
})
const model = defineModel({ type: String, default: '' })
const options = computed(() => props.doctors.map(({ uuid, name, email, room, medicalAreas }) => (
  personSearchOption({ uuid, name, email }, [room ? 'Consultorio ' + room : '', ...(medicalAreas ?? [])])
)))
</script>

<template>
  <SearchAutocomplete
    v-model="model"
    label="Doctor"
    list-label="Doctores"
    placeholder="Nombre o correo"
    empty-message="No se encontraron doctores."
    clear-label="Limpiar doctor"
    :options="options"
    :filter-options="searchPeople"
    clearable
  />
</template>
