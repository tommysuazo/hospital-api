<script setup>
import { Link } from '@inertiajs/vue3'
import { CalendarDays, Pencil } from '@lucide/vue'
import { computed, ref } from 'vue'
import DatePicker from '../DatePicker.vue'
import { useDoctorBookingCalendar } from '../../Composables/useDoctorBookingCalendar'
import StaffDetailCard from './StaffDetailCard.vue'
import { todayInCenter, toIsoDate } from '../../Utils/directoryUtils'
import { formatScheduleTime } from '../../Utils/doctorSchedule'
import '../../../css/staff-doctor-schedule.css'

const props = defineProps({
  doctorUuid: { type: String, required: true },
  schedule: { type: Object, required: true },
  canManage: Boolean,
})

const today = toIsoDate(todayInCenter())
const selectedDate = ref(today)
const calendar = useDoctorBookingCalendar(() => '/staff/schedules/doctor/' + props.doctorUuid + '/availability', () => today)
const weekdays = [
  { key: 'monday', label: 'Lunes' },
  { key: 'tuesday', label: 'Martes' },
  { key: 'wednesday', label: 'Miércoles' },
  { key: 'thursday', label: 'Jueves' },
  { key: 'friday', label: 'Viernes' },
  { key: 'saturday', label: 'Sábado' },
  { key: 'sunday', label: 'Domingo' },
]
const weeklySchedule = computed(() => weekdays.map(day => ({
  ...day,
  ranges: props.schedule.ranges.filter(range => range.day === day.key),
})).filter(day => day.ranges.length))

</script>

<template>
  <StaffDetailCard id="doctor-schedule" title="Horario de consultas" :icon="CalendarDays">
    <div class="staff-doctor-schedule">
      <div class="staff-doctor-schedule__calendar">
        <DatePicker
          trigger-id="staff-doctor-schedule-calendar"
          :value="selectedDate"
          :minimum-date="today"
          :is-date-available="calendar.available"
          allow-unavailable-selection
          inline
          @month-change="calendar.load"
          @change="selectedDate = $event"
        />
        <p v-if="calendar.loading.value" role="status">Cargando disponibilidad…</p>
        <button v-if="calendar.error.value" type="button" class="staff-secondary-action staff-secondary-action--compact" @click="calendar.load(calendar.month.value)">Volver a cargar</button>
        <div class="staff-doctor-schedule__legend">
          <span><i aria-hidden="true"></i> Con consulta</span>
          <span><i aria-hidden="true"></i> Sin consulta</span>
        </div>
        <p v-if="calendar.days.value[selectedDate]?.absence" class="staff-doctor-schedule__absence" role="status">Hay una ausencia registrada para esta fecha.</p>
      </div>

      <div class="staff-doctor-schedule__details">
        <h3>Horarios habituales</h3>
        <dl v-if="weeklySchedule.length" class="staff-doctor-schedule__week">
          <div v-for="day in weeklySchedule" :key="day.key">
            <dt>{{ day.label }}</dt>
            <dd v-for="range in day.ranges" :key="range.startTime + '-' + range.endTime">
              {{ formatScheduleTime(range.startTime) }} a {{ formatScheduleTime(range.endTime) }}
            </dd>
          </div>
        </dl>
        <p v-else>Sin horarios habituales registrados.</p>
        <Link v-if="canManage" :href="'/staff/schedules?tab=weekly&doctor=' + doctorUuid" class="staff-secondary-action staff-doctor-schedule__edit">
          <Pencil :size="16" aria-hidden="true" /> Editar horario
        </Link>
      </div>
    </div>
  </StaffDetailCard>
</template>
