<script setup>
import { router } from '@inertiajs/vue3'
import { CalendarDays, ChevronLeft, ChevronRight, Clock, RotateCcw, Search } from '@lucide/vue'
import { computed, reactive, ref } from 'vue'
import DoctorAutocomplete from '../../../Components/DoctorAutocomplete.vue'
import SelectDropdown from '../../../Components/SelectDropdown.vue'
import StaffDoctorCell from '../../../Components/staff/StaffDoctorCell.vue'
import { formatScheduleTime } from '../../../Utils/doctorSchedule'
import { dateLabel, weekdays } from '../../../Utils/scheduleCopy'

const props = defineProps({ calendar: Object, filters: Object, doctors: Array, areas: Array, copy: Object, locale: String })
const form = reactive({ doctor: props.filters.doctor ?? '', medical_area: props.filters.medical_area ?? '' })
const loading = ref(false)
const areaOptions = computed(() => [{ label: props.copy.allAreas, value: '' }, ...props.areas.map(area => ({ label: area.name, value: area.slug }))])
const profiles = computed(() => new Map(props.calendar.doctors.map(doctor => [doctor.uuid, doctor])))
const selectedCounts = computed(() => props.calendar.days[props.calendar.selected])
const fullDate = computed(() => dateLabel(props.calendar.selected, props.locale, { dateStyle: 'long' }))
const weekday = computed(() => dateLabel(props.calendar.selected, props.locale, { weekday: 'long' }))

function visit(parameters) {
  router.get('/staff/schedules', Object.fromEntries(Object.entries(parameters).filter(([, value]) => value)), {
    preserveState: true, preserveScroll: true, replace: true,
    only: ['calendar', 'filters'],
    onStart: () => { loading.value = true },
    onFinish: () => { loading.value = false },
  })
}

function filter() {
  visit({ ...form, month: props.calendar.month, date: props.calendar.selected })
}

function reset() {
  Object.assign(form, { doctor: '', medical_area: '' })
  filter()
}

function selectDate(date) {
  visit({ doctor: props.filters.doctor, medical_area: props.filters.medical_area, month: date.slice(0, 7), date })
}

function changeMonth(offset) {
  const date = new Date(props.calendar.month + '-01T00:00:00Z')
  date.setUTCMonth(date.getUTCMonth() + offset)
  const month = date.toISOString().slice(0, 7)
  visit({ doctor: props.filters.doctor, medical_area: props.filters.medical_area, month })
}

function rangeLabel(range) {
  return formatScheduleTime(range.start, props.locale) + ' – ' + formatScheduleTime(range.end, props.locale)
}

function subtitle(doctor) {
  return [...doctor.medicalAreas, doctor.room ? props.copy.room + ' ' + doctor.room : ''].filter(Boolean).join(' · ')
}
</script>

<template>
  <form class="staff-appointment-filters staff-schedule-filters" @submit.prevent="filter">
    <DoctorAutocomplete v-model="form.doctor" class="staff-field" input-id="schedule-calendar-doctor" :doctors="doctors" />
    <SelectDropdown v-model="form.medical_area" class="staff-field" trigger-id="schedule-calendar-area" :label="copy.area" :options="areaOptions" />
    <div class="staff-appointment-filters__actions">
      <button type="submit" :disabled="loading"><Search :size="15" aria-hidden="true" /> {{ copy.filter }}</button>
      <button type="button" :disabled="loading" @click="reset"><RotateCcw :size="15" aria-hidden="true" /> {{ copy.clear }}</button>
    </div>
  </form>

  <div class="staff-monthly-schedule">
    <section class="staff-panel" :aria-busy="loading">
      <header class="staff-panel__header staff-schedule-header">
        <div class="staff-schedule-header__title">
          <span class="staff-schedule-header__icon"><CalendarDays :size="20" aria-hidden="true" /></span>
          <h2>{{ dateLabel(calendar.month + '-01', locale, { month: 'long', year: 'numeric' }) }}</h2>
        </div>
        <div class="staff-schedule-nav">
          <button type="button" :aria-label="copy.previous" :disabled="loading" @click="changeMonth(-1)"><ChevronLeft :size="19" aria-hidden="true" /></button>
          <button type="button" :disabled="loading" @click="selectDate(calendar.today)">{{ copy.today }}</button>
          <button type="button" :aria-label="copy.next" :disabled="loading" @click="changeMonth(1)"><ChevronRight :size="19" aria-hidden="true" /></button>
        </div>
      </header>
      <div class="staff-month-grid">
        <span v-for="(day, index) in weekdays" :key="day" class="staff-month-grid__weekday">
          {{ dateLabel('2026-01-' + String(index + 5).padStart(2, '0'), locale, { weekday: 'short' }) }}
        </span>
        <button v-for="(counts, date) in calendar.days" :key="date" type="button"
          :class="{
            'staff-month-grid__outside': !date.startsWith(calendar.month),
            'staff-month-grid__today': date === calendar.today,
            'staff-month-grid__selected': date === calendar.selected,
            'staff-month-grid__empty': !counts.consulting && !counts.absent,
          }"
          :aria-label="dateLabel(date, locale, { dateStyle: 'full' }) + ', ' + counts.consulting + ' ' + copy.consulting + ', ' + counts.absent + ' ' + copy.absent"
          :aria-current="date === calendar.today ? 'date' : undefined" :aria-pressed="date === calendar.selected"
          :disabled="loading" @click="selectDate(date)"
        >
          <strong>{{ Number(date.slice(-2)) }}</strong>
          <span v-if="counts.consulting" class="staff-schedule-tag staff-schedule-tag--consulting">{{ counts.consulting }} <small>{{ copy.consulting }}</small></span>
          <span v-if="counts.absent" class="staff-schedule-tag staff-schedule-tag--absence">{{ counts.absent }} <small>{{ copy.absent }}</small></span>
        </button>
      </div>
      <ul class="staff-schedule-legend" :aria-label="copy.calendar">
        <li class="staff-schedule-tag staff-schedule-tag--consulting">{{ copy.consulting }}</li>
        <li class="staff-schedule-tag staff-schedule-tag--absence">{{ copy.absent }}</li>
        <li class="staff-schedule-tag">{{ copy.noConsulting }}</li>
        <li class="staff-schedule-tag staff-schedule-tag--selected">{{ copy.selected }}</li>
      </ul>
    </section>

    <aside class="staff-panel staff-schedule-side">
      <p v-if="loading" class="staff-schedule-loading staff-schedule-side__loading" role="status">{{ copy.loading }}</p>
      <template v-else>
        <header class="staff-panel__header staff-schedule-side__header" aria-live="polite">
          <div><h2>{{ weekday }}</h2><span>{{ fullDate }}</span></div>
          <div class="staff-schedule-counts">
            <span class="staff-schedule-tag staff-schedule-tag--consulting">{{ selectedCounts.consulting }} {{ copy.consulting }}</span>
            <span class="staff-schedule-tag staff-schedule-tag--absence">{{ selectedCounts.absent }} {{ copy.absent }}</span>
          </div>
        </header>
        <div :key="calendar.selected" class="staff-schedule-side__list" tabindex="0" :aria-label="fullDate">
          <section>
            <h3>{{ copy.consultingDoctors }}</h3>
            <p v-if="!calendar.consulting.length">{{ copy.emptyConsulting }}</p>
            <article v-for="item in calendar.consulting" :key="item.id" class="staff-schedule-person">
              <StaffDoctorCell :doctor="profiles.get(item.id)" :subtitle="subtitle(profiles.get(item.id))" :href="'/staff/doctors/' + item.id + '#doctor-schedule'" />
              <div class="staff-schedule-person__times">
                <span v-for="range in item.ranges" :key="range.start" class="staff-schedule-tag staff-schedule-tag--consulting"><Clock :size="13" aria-hidden="true" /> {{ rangeLabel(range) }}</span>
              </div>
            </article>
          </section>
          <section>
            <h3>{{ copy.absentDoctors }}</h3>
            <p v-if="!calendar.absent.length">{{ copy.emptyAbsences }}</p>
            <article v-for="item in calendar.absent" :key="item.id" class="staff-schedule-person">
              <StaffDoctorCell :doctor="profiles.get(item.id)" :subtitle="subtitle(profiles.get(item.id))" :href="'/staff/doctors/' + item.id + '#doctor-schedule'" />
              <span class="staff-schedule-tag staff-schedule-tag--absence">{{ item.total ? copy.total : copy.partialLabel }}</span>
              <div v-for="(period, index) in item.periods" :key="index" class="staff-schedule-person__period">
                <strong>{{ copy.affectedHours }}</strong>
                <div class="staff-schedule-person__times">
                  <span v-for="range in period.ranges" :key="range.start" class="staff-schedule-tag staff-schedule-tag--absence">{{ rangeLabel(range) }}</span>
                </div>
                <span v-if="period.time">{{ copy.absenceHours }} · {{ rangeLabel(period.time) }}</span>
                <span v-if="period.reason">{{ copy.reason }} · {{ period.reason }}</span>
              </div>
            </article>
          </section>
        </div>
      </template>
    </aside>
  </div>
</template>
