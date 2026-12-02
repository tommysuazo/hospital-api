<script setup>
import { RotateCcw, Search, Stethoscope } from '@lucide/vue'
import DatePicker from '../DatePicker.vue'

defineProps({
  filters: { type: Object, required: true },
  english: { type: Boolean, default: false },
  medicalAreas: { type: Array, default: () => [] },
})

const emit = defineEmits(['update-filter', 'search', 'clear'])
const text = (english, es, en) => (english ? en : es)
</script>

<template>
  <form class="directory-filters" role="search" @submit.prevent="emit('search')">
    <div class="directory-filters__row">
      <div class="directory-filter">
        <label for="directory-doctor-search">{{ text(english, 'Médico o área médica', 'Doctor or medical area') }}</label>
        <div class="directory-field directory-field--search">
          <Search :size="16" aria-hidden="true" />
          <input
            id="directory-doctor-search"
            type="search"
            :placeholder="text(english, 'Ej. Ana Peña, Cardiología…', 'E.g. Ana Peña, Cardiology…')"
            :value="filters.search"
            @input="emit('update-filter', 'search', $event.target.value)"
          />
        </div>
      </div>
      <div class="directory-filter">
        <label for="directory-medical-area">{{ text(english, 'Área médica', 'Medical area') }}</label>
        <div class="directory-field directory-field--area">
          <Stethoscope :size="16" aria-hidden="true" />
          <select
            id="directory-medical-area"
            :value="filters.medicalArea"
            @change="emit('update-filter', 'medicalArea', $event.target.value)"
          >
            <option value="">{{ text(english, 'Todas las áreas médicas', 'All medical areas') }}</option>
            <option v-for="medicalArea in medicalAreas" :key="medicalArea" :value="medicalArea">{{ medicalArea }}</option>
          </select>
        </div>
      </div>
      <div class="directory-filter">
        <label for="directory-availability">{{ text(english, 'Disponibilidad', 'Availability') }}</label>
        <DatePicker
          trigger-id="directory-availability"
          trigger-class="directory-field"
          :value="filters.date"
          :english="english"
          clearable
          @change="emit('update-filter', 'date', $event)"
        />
      </div>
      <button class="directory-search" type="submit">
        <Search :size="16" aria-hidden="true" />{{ text(english, 'Buscar', 'Search') }}
      </button>
    </div>
    <div class="directory-filters__footer">
      <button type="button" class="directory-clear" @click="emit('clear')">
        <RotateCcw :size="14" aria-hidden="true" />{{ text(english, 'Limpiar filtros', 'Clear filters') }}
      </button>
    </div>
  </form>
</template>
