<script setup>
import { RotateCcw, Search, Stethoscope } from '@lucide/vue'
import { computed } from 'vue'
import DatePicker from '../DatePicker.vue'
import SelectDropdown from '../SelectDropdown.vue'

const props = defineProps({
  filters: { type: Object, required: true },
  english: { type: Boolean, default: false },
  medicalAreas: { type: Array, default: () => [] },
})

const emit = defineEmits(['update-filter', 'search', 'clear'])
const text = (english, es, en) => (english ? en : es)
const areaOptions = computed(() => [
  { value: '', label: text(props.english, 'Todas las áreas médicas', 'All medical areas') },
  ...props.medicalAreas.map((area) => ({ value: area, label: area })),
])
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
      <SelectDropdown
        class="directory-filter"
        trigger-id="directory-medical-area"
        trigger-class="directory-field directory-field--area"
        :label="text(english, 'Área médica', 'Medical area')"
        :model-value="filters.medicalArea"
        :options="areaOptions"
        @update:model-value="emit('update-filter', 'medicalArea', $event)"
      >
        <template #icon>
          <Stethoscope :size="16" aria-hidden="true" />
        </template>
      </SelectDropdown>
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
      <div class="directory-filters__actions">
        <button class="directory-search" type="submit">
          <Search :size="16" aria-hidden="true" />{{ text(english, 'Buscar', 'Search') }}
        </button>
        <button type="button" class="directory-clear" @click="emit('clear')">
          <RotateCcw :size="14" aria-hidden="true" />{{ text(english, 'Limpiar filtros', 'Clear filters') }}
        </button>
      </div>
    </div>
  </form>
</template>
