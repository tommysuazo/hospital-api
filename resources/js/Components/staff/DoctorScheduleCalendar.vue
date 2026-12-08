<script setup>
import { CalendarDays, Pencil } from '@lucide/vue'
import { computed, ref } from 'vue'
import DatePicker from '../DatePicker.vue'
import StaffDetailCard from './StaffDetailCard.vue'
import { todayInCenter, toIsoDate } from '../../Utils/directoryUtils'
import '../../../css/staff-doctor-schedule.css'

const props = defineProps({
  schedule: { type: Object, required: true },
  canManage: Boolean,
})

const today = toIsoDate(todayInCenter())
const selectedDate = ref(today)
const weekdays = [
  { key: 'monday', label: 'Lunes' },
  { key: 'tuesday', label: 'Martes' },
  { key: 'wednesday', label: 'Miércoles' },
  { key: 'thursday', label: 'Jueves' },
  { key: 'friday', label: 'Viernes' },
  { key: 'saturday', label: 'Sábado' },
  { key: 'sunday', label: 'Domingo' },
]
const timeFormat = new Intl.DateTimeFormat('es-DO', {
  hour: 'numeric',
  minute: '2-digit',
  hour12: true,
  timeZone: 'UTC',
})
const weeklySchedule = computed(() => weekdays.map(day => ({
  ...day,
  ranges: props.schedule.ranges.filter(range => range.day === day.key),
})).filter(day => day.ranges.length))

function formatTime(time) {
  return timeFormat.format(new Date('2000-01-01T' + time + ':00Z'))
}

function isBlocked(iso) {
  return props.schedule.unavailabilities.some(period => iso >= period.startsOn && iso <= period.endsOn)
}

function hasConsultation(iso) {
  const dayIndex = new Date(iso + 'T12:00:00').getDay()
  const day = weekdays[(dayIndex + 6) % 7].key
  return !isBlocked(iso) && weeklySchedule.value.some(scheduleDay => scheduleDay.key === day)
}
</script>

<template>
  <StaffDetailCard title="Horario de consultas" :icon="CalendarDays">
    <div class="staff-doctor-schedule">
      <div class="staff-doctor-schedule__calendar">
        <DatePicker
          trigger-id="staff-doctor-schedule-calendar"
          :value="selectedDate"
          :minimum-date="today"
          :is-date-available="hasConsultation"
          allow-unavailable-selection
          inline
          @change="selectedDate = $event"
        />
        <div class="staff-doctor-schedule__legend">
          <span><i aria-hidden="true"></i> Con consulta</span>
          <span><i aria-hidden="true"></i> Sin consulta</span>
        </div>
        <p v-if="isBlocked(selectedDate)" class="staff-doctor-schedule__absence" role="status">Hay una ausencia registrada para esta fecha.</p>
      </div>

      <div class="staff-doctor-schedule__details">
        <h3>Horarios habituales</h3>
        <dl v-if="weeklySchedule.length" class="staff-doctor-schedule__week">
          <div v-for="day in weeklySchedule" :key="day.key">
            <dt>{{ day.label }}</dt>
            <dd v-for="range in day.ranges" :key="range.startTime + '-' + range.endTime">
              {{ formatTime(range.startTime) }} a {{ formatTime(range.endTime) }}
            </dd>
          </div>
        </dl>
        <p v-else>Sin horarios habituales registrados.</p>
        <button v-if="canManage" type="button" class="staff-secondary-action staff-doctor-schedule__edit" disabled>
          <Pencil :size="16" aria-hidden="true" /> Editar horario
        </button>
      </div>
    </div>
  </StaffDetailCard>
</template>
