<script setup>
import { CalendarDays, ChevronLeft, ChevronRight } from '@lucide/vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { todayInCenter, toIsoDate } from '../Utils/directoryUtils'
import '../../css/date-picker.css'

const props = defineProps({
  triggerId: { type: String, required: true },
  value: { type: String, default: '' },
  english: { type: Boolean, default: false },
  minimumDate: { type: String, default: '' },
  maximumDate: { type: String, default: '' },
  isDateAvailable: { type: Function, default: () => true },
  allowPast: { type: Boolean, default: false },
  clearable: { type: Boolean, default: false },
  inline: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  triggerClass: { type: String, default: '' },
})

const emit = defineEmits(['change', 'month-change'])
const open = ref(false)
const root = ref(null)
const trigger = ref(null)
const today = ref(todayInCenter())

function monthFor(value) {
  const reference = value || props.minimumDate || props.maximumDate
  const date = reference ? new Date(`${reference}T12:00:00`) : today.value
  return new Date(date.getFullYear(), date.getMonth(), 1)
}

const displayedMonth = ref(monthFor(props.value))
const todayKey = computed(() => toIsoDate(today.value))
const locale = computed(() => (props.english ? 'en-US' : 'es-DO'))
const weekdays = computed(() => (props.english ? ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] : ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá']))
const monthLabel = computed(() => displayedMonth.value.toLocaleDateString(locale.value, { month: 'long', year: 'numeric' }))
const triggerLabel = computed(() => props.value ? props.value.split('-').reverse().join('/') : 'dd/mm/yyyy')

const days = computed(() => {
  const first = new Date(displayedMonth.value)
  const calendarStart = new Date(first)
  calendarStart.setDate(first.getDate() - first.getDay())
  return Array.from({ length: 42 }, (_, index) => {
    const date = new Date(calendarStart)
    date.setDate(calendarStart.getDate() + index)
    const iso = toIsoDate(date)
    const outsideRange = (!props.allowPast && iso < todayKey.value)
      || (props.minimumDate !== '' && iso < props.minimumDate)
      || (props.maximumDate !== '' && iso > props.maximumDate)

    return { date, iso, outsideRange, unavailable: !outsideRange && !props.isDateAvailable(iso) }
  })
})

function isSelected(day) {
  return !day.outsideRange && !day.unavailable && props.value === day.iso
}

function toggleCalendar() {
  if (!open.value) today.value = todayInCenter()
  open.value = !open.value
}

function selectDate(day) {
  if (props.disabled || day.outsideRange || day.unavailable) return

  emit('change', day.iso)
  displayedMonth.value = new Date(day.date.getFullYear(), day.date.getMonth(), 1)
  closeAndFocus()
}

function clearDate() {
  emit('change', '')
  closeAndFocus()
}

function monthAtOffset(offset) {
  return new Date(displayedMonth.value.getFullYear(), displayedMonth.value.getMonth() + offset, 1)
}

function canChangeMonth(offset) {
  if (!props.inline) return true

  const month = toIsoDate(monthAtOffset(offset)).slice(0, 7)
  return (!props.minimumDate || month >= props.minimumDate.slice(0, 7))
    && (!props.maximumDate || month <= props.maximumDate.slice(0, 7))
}

function changeMonth(offset) {
  if (!canChangeMonth(offset)) return

  displayedMonth.value = monthAtOffset(offset)
  emit('month-change')
}

function closeAndFocus() {
  open.value = false
  nextTick(() => trigger.value?.focus())
}

function handlePointerDown(event) {
  if (open.value && !root.value?.contains(event.target)) open.value = false
}

function handleKeyDown(event) {
  if (event.key === 'Escape' && open.value) closeAndFocus()
}

watch([() => props.value, () => props.minimumDate, () => props.maximumDate], ([value]) => {
  if (!props.inline || value) displayedMonth.value = monthFor(value)
})

watch(() => props.disabled, (disabled) => {
  if (disabled) open.value = false
})

onMounted(() => {
  document.addEventListener('pointerdown', handlePointerDown)
  document.addEventListener('keydown', handleKeyDown)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', handlePointerDown)
  document.removeEventListener('keydown', handleKeyDown)
})
</script>

<template>
  <div ref="root" class="date-picker">
    <button
      v-if="!inline"
      :id="triggerId"
      ref="trigger"
      type="button"
      class="date-picker__trigger"
      :class="triggerClass"
      :disabled="disabled"
      aria-haspopup="dialog"
      :aria-describedby="`${triggerId}-date`"
      :aria-expanded="open"
      @click="toggleCalendar"
    >
      <CalendarDays :size="16" aria-hidden="true" />
      <span :id="`${triggerId}-date`">{{ triggerLabel }}</span>
    </button>

    <Transition name="calendar-pop">
      <div
        v-if="inline || open"
        :id="inline ? triggerId : undefined"
        :class="inline ? 'date-picker__inline' : 'date-picker__panel'"
        :role="inline ? 'group' : 'dialog'"
        :aria-label="english ? 'Choose date' : 'Elegir fecha'"
      >
        <div class="calendar">
          <div class="calendar__caption">
            <button type="button" :disabled="!canChangeMonth(-1)" :aria-label="english ? 'Previous month' : 'Mes anterior'" @click="changeMonth(-1)">
              <ChevronLeft :size="16" />
            </button>
            <strong>{{ monthLabel }}</strong>
            <button type="button" :disabled="!canChangeMonth(1)" :aria-label="english ? 'Next month' : 'Mes siguiente'" @click="changeMonth(1)">
              <ChevronRight :size="16" />
            </button>
          </div>
          <div class="calendar__weekdays" aria-hidden="true">
            <span v-for="weekday in weekdays" :key="weekday">{{ weekday }}</span>
          </div>
          <div class="calendar__days">
            <button
              v-for="day in days"
              :key="day.iso"
              type="button"
              :class="{
                'calendar__day--outside': day.date.getMonth() !== displayedMonth.getMonth(),
                'calendar__day--today': day.iso === todayKey,
                'calendar__day--selected': isSelected(day),
                'calendar__day--unavailable': day.unavailable,
              }"
              :aria-label="day.date.toLocaleDateString(locale, { dateStyle: 'full' })"
              :aria-pressed="isSelected(day)"
              :disabled="day.outsideRange || day.unavailable"
              @click="selectDate(day)"
            >
              {{ day.date.getDate() }}
            </button>
          </div>
          <button v-if="clearable && value" type="button" class="calendar__clear" @click="clearDate">
            {{ english ? 'Clear date' : 'Quitar fecha' }}
          </button>
        </div>
      </div>
    </Transition>
  </div>
</template>
