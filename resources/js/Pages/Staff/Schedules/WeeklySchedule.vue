<script setup>
import { router, useForm } from '@inertiajs/vue3'
import { CalendarClock, Plus, Save, Trash2 } from '@lucide/vue'
import { computed, watch } from 'vue'
import DoctorAutocomplete from '../../../Components/DoctorAutocomplete.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffDoctorCell from '../../../Components/staff/StaffDoctorCell.vue'
import ScheduleImpactDialog from '../../../Components/staff/ScheduleImpactDialog.vue'
import { useScheduleSave } from '../../../Composables/useScheduleSave'
import { dateLabel, halfHourOptions, weekdays } from '../../../Utils/scheduleCopy'

const props = defineProps({ selectedDoctor: Object, doctors: Array, canManage: Boolean, copy: Object, locale: String })
const form = useForm({ days: [] })
const { checking, open, impact, review, confirm } = useScheduleSave(form, props.copy.networkError)
const busy = computed(() => checking.value || form.processing)
const startOptions = computed(() => halfHourOptions(props.locale))
const endOptions = computed(() => halfHourOptions(props.locale, true))
let rangeId = 0

function range(start = '', end = '') {
  return { id: ++rangeId, start_time: start, end_time: end }
}

watch(() => props.selectedDoctor, doctor => {
  const days = weekdays.map(day => {
    const ranges = (doctor?.schedule ?? []).filter(item => item.day === day).map(item => range(item.startTime, item.endTime))
    return { day, ranges, enabled: ranges.length > 0 }
  })
  form.defaults({ days }).reset().clearErrors()
}, { immediate: true })

function selectDoctor(uuid) {
  router.get('/staff/schedules', { tab: 'weekly', ...(uuid ? { doctor: uuid } : {}) }, {
    preserveScroll: true, preserveState: true, only: ['filters', 'selectedDoctor', 'canManageWeekly'],
  })
}

function toggle(day, event) {
  day.enabled = event.target.checked
  if (day.enabled && !day.ranges.length) day.ranges.push(range())
}

function save() {
  const days = form.days.map(day => ({
    day: day.day, enabled: day.enabled,
    ranges: day.enabled ? day.ranges.map(({ start_time, end_time }) => ({ start_time, end_time })) : [],
  }))
  review('/staff/schedules/weekly/' + props.selectedDoctor.uuid, 'put', { days })
}
</script>

<template>
  <div class="staff-appointment-filters staff-schedule-filters">
    <DoctorAutocomplete class="staff-field" input-id="schedule-weekly-doctor" :model-value="selectedDoctor?.uuid || ''"
      :doctors="doctors" :disabled="busy" keep-selection @update:model-value="selectDoctor" />
  </div>
  <section class="staff-panel">
    <header class="staff-panel__header"><h2>{{ copy.weekly }}</h2></header>
    <div v-if="!selectedDoctor" class="staff-empty"><CalendarClock :size="28" aria-hidden="true" /><strong>{{ copy.selectDoctor }}</strong></div>
    <form v-else class="staff-schedule-form" @submit.prevent="save">
      <StaffDoctorCell :doctor="selectedDoctor" :subtitle="[...selectedDoctor.medicalAreas, selectedDoctor.room ? copy.room + ' ' + selectedDoctor.room : ''].filter(Boolean).join(' · ')" />
      <p v-for="(error, field) in form.errors" :key="field" class="staff-feedback staff-feedback--error" role="alert">{{ error }}</p>
      <div v-for="(day, index) in form.days" :key="day.day" class="staff-weekly-day">
        <div>
          <h3>{{ dateLabel('2026-01-' + String(index + 5).padStart(2, '0'), locale, { weekday: 'long' }) }}</h3>
          <label class="staff-weekly-day__toggle">
            <input type="checkbox" :checked="day.enabled" :disabled="!canManage || busy" @change="toggle(day, $event)" />
            {{ copy.active }}
          </label>
        </div>
        <p v-if="!day.enabled">{{ copy.noConsulting }}</p>
        <div v-else class="staff-weekly-day__ranges">
          <div v-for="item in day.ranges" :key="item.id" class="staff-weekly-day__range">
            <SelectDropdown v-model="item.start_time" class="staff-field" :trigger-id="'weekly-start-' + item.id" :label="copy.start"
              :placeholder="copy.start" :options="startOptions" :disabled="!canManage || busy"
              :error="form.errors['days.' + index + '.ranges.' + day.ranges.indexOf(item) + '.start_time']" />
            <SelectDropdown v-model="item.end_time" class="staff-field" :trigger-id="'weekly-end-' + item.id" :label="copy.end"
              :placeholder="copy.end" :options="endOptions" :disabled="!canManage || busy"
              :error="form.errors['days.' + index + '.ranges.' + day.ranges.indexOf(item) + '.end_time']" />
            <button v-if="canManage" type="button" class="staff-secondary-action staff-schedule-icon-button" :aria-label="copy.removeRange"
              :disabled="busy" @click="day.ranges.splice(day.ranges.indexOf(item), 1)"><Trash2 :size="17" aria-hidden="true" /></button>
          </div>
          <button v-if="canManage" type="button" class="staff-secondary-action staff-secondary-action--compact" :disabled="busy" @click="day.ranges.push(range())"><Plus :size="16" aria-hidden="true" /> {{ copy.addRange }}</button>
        </div>
      </div>
      <button v-if="canManage" type="submit" class="staff-primary-action" :disabled="busy"><Save :size="17" aria-hidden="true" /> {{ busy ? copy.saving : copy.saveWeekly }}</button>
    </form>
  </section>
  <ScheduleImpactDialog v-model="open" :appointments="impact" :copy="copy" :locale="locale" @confirm="confirm" />
</template>
