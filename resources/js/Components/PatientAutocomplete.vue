<script setup>
import { computed } from 'vue'
import SearchAutocomplete from './SearchAutocomplete.vue'
import { personSearchOption, searchPeople } from '../Utils/personSearch'

const props = defineProps({
  patients: { type: Array, required: true },
})
const model = defineModel({ type: String, default: '' })

const options = computed(() => props.patients.map(patient => personSearchOption(patient)))
</script>

<template>
  <SearchAutocomplete
    v-model="model"
    label="Cliente activo"
    list-label="Clientes activos"
    placeholder="Nombre, correo o identificación"
    empty-message="No se encontraron clientes."
    :options="options"
    :filter-options="searchPeople"
    required
  />
</template>
