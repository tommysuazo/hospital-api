<script setup>
import { CalendarDays, ChevronLeft, ChevronRight } from '@lucide/vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { todayInCenter, toIsoDate } from '../Utils/directoryUtils'
import '../../css/form-popover.css'
import '../../css/date-picker.css'

const props = defineProps({
  triggerId: { type: String, required: true },
  value: { type: String, default: '' },
  english: { type: Boolean, default: false },
  minimumDate: { type: String, default: '' },
  maximumDate: { type: String, default: '' },
  isDateAvailable: { type: Function, default: () => true },
  allowUnavailableSelection: { type: Boolean, default: false },
  allowPast: { type: Boolean, default: false },
  clearable: { type: Boolean, default: false },
  inline: { type: Boolean, default: false },
  editable: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  inputAutocomplete: { type: String, default: 'off' },
  errorId: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  triggerClass: { type: String, default: '' },
})

const emit = defineEmits(['change', 'month-change'])
const open = ref(false)
const root = ref(null)
const trigger = ref(null)
const today = ref(todayInCenter())
const draft = ref(displayDate(props.value))

function monthFor(value) {
  const initialBound = props.editable ? props.maximumDate || props.minimumDate : props.minimumDate || props.maximumDate
  const reference = value || initialBound
  const date = reference ? new Date(`${reference}T12:00:00`) : new Date(today.value)
  date.setDate(1)
  return date
}

const displayedMonth = ref(monthFor(props.value))
const todayKey = computed(() => toIsoDate(today.value))
const locale = computed(() => (props.english ? 'en-US' : 'es-DO'))
const weekdays = computed(() => (props.english ? ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] : ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá']))
const monthLabel = computed(() => displayedMonth.value.toLocaleDateString(locale.value, { month: 'long', year: 'numeric' }))
const triggerLabel = computed(() => displayDate(props.value) || 'dd/mm/yyyy')
const displayedYear = computed(() => displayedMonth.value.getFullYear())
const displayedMonthIndex = computed(() => displayedMonth.value.getMonth())
const earliestYear = computed(() => props.minimumDate ? Number(props.minimumDate.slice(0, 4)) : 1)
const latestYear = computed(() => (props.maximumDate ? Number(props.maximumDate.slice(0, 4)) : today.value.getFullYear()))
const years = computed(() => Array.from({ length: latestYear.value - earliestYear.value + 1 }, (_, index) => latestYear.value - index))
const monthNames = computed(() => {
  const formatter = new Intl.DateTimeFormat(locale.value, { month: 'long' })
  return Array.from({ length: 12 }, (_, index) => formatter.format(new Date(2000, index, 1)))
})

function displayDate(iso) {
  return iso.split('-').reverse().join('/')
}

function outsideDateRange(iso) {
  return (!props.allowPast && iso < todayKey.value)
    || (props.minimumDate !== '' && iso < props.minimumDate)
    || (props.maximumDate !== '' && iso > props.maximumDate)
}

function formattedInput(value, inputType) {
  const text = value.trim()
  if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return displayDate(text)

  if (inputType === 'insertFromPaste') {
    const separated = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(text)
    if (separated) {
      const [, day, month, year] = separated
      return `${day.padStart(2, '0')}/${month.padStart(2, '0')}/${year}`
    }
  }

  const digits = value.replace(/\D/g, '').slice(0, 8)
  return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('/')
}

const typedDate = computed(() => {
  const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(draft.value)
  if (!match) return ''

  const [, day, month, year] = match
  const iso = `${year}-${month}-${day}`
  const date = new Date(`${iso}T00:00:00Z`)
  if (year === '0000' || Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== iso) return ''
  if (outsideDateRange(iso) || !props.isDateAvailable(iso)) return ''

  return iso
})

function updateDraft(event) {
  const input = event.target
  const value = input.value
  const cursor = input.selectionStart ?? value.length
  const formatted = formattedInput(value, event.inputType)

  if (formatted !== value) {
    const digitsBeforeCursor = value.slice(0, cursor).replace(/\D/g, '').length
    const position = cursor === value.length
      ? formatted.length
      : digitsBeforeCursor + Number(digitsBeforeCursor > 2) + Number(digitsBeforeCursor > 4)
    const afterSeparator = event.inputType === 'deleteContentForward' && formatted[position] === '/'
    const nextPosition = position + Number(afterSeparator)
    input.value = formatted
    input.setSelectionRange(nextPosition, nextPosition)
  }

  if (draft.value === formatted) return
  draft.value = formatted
  emit('change', typedDate.value)
}

const days = computed(() => {
  const first = new Date(displayedMonth.value)
  const calendarStart = new Date(first)
  calendarStart.setDate(first.getDate() - first.getDay())
  return Array.from({ length: 42 }, (_, index) => {
    const date = new Date(calendarStart)
    date.setDate(calendarStart.getDate() + index)
    const iso = toIsoDate(date)
    const outsideRange = outsideDateRange(iso)

    return { date, iso, outsideRange, unavailable: !outsideRange && !props.isDateAvailable(iso) }
  })
})

function isSelected(day) {
  return canSelectDate(day) && props.value === day.iso
}

function canSelectDate(day) {
  return !day.outsideRange && (!day.unavailable || props.allowUnavailableSelection)
}

function toggleCalendar() {
  if (!open.value) today.value = todayInCenter()
  open.value = !open.value
}

function selectDate(day) {
  if (props.disabled || !canSelectDate(day)) return

  if (props.editable) draft.value = displayDate(day.iso)
  const previousMonth = toIsoDate(displayedMonth.value).slice(0, 7)
  displayedMonth.value = monthFor(day.iso)
  const nextMonth = day.iso.slice(0, 7)
  if (nextMonth !== previousMonth) emit('month-change', nextMonth)
  emit('change', day.iso)
  closeAndFocus()
}

function clearDate() {
  draft.value = ''
  emit('change', '')
  closeAndFocus()
}

function monthAtOffset(offset) {
  const month = new Date(displayedMonth.value)
  month.setMonth(month.getMonth() + offset)
  return month
}

function isMonthInRange(date) {
  const month = toIsoDate(date).slice(0, 7)
  return (!props.minimumDate || month >= props.minimumDate.slice(0, 7))
    && (!props.maximumDate || month <= props.maximumDate.slice(0, 7))
}

function canChangeMonth(offset) {
  return !props.inline || isMonthInRange(monthAtOffset(offset))
}

function calendarMonth(year, index) {
  const month = new Date(displayedMonth.value)
  month.setFullYear(year, index, 1)
  return month
}

function selectMonth(index) {
  const month = calendarMonth(displayedYear.value, index)
  if (!isMonthInRange(month)) return

  displayedMonth.value = month
  emit('month-change', toIsoDate(displayedMonth.value).slice(0, 7))
}

function selectYear(year) {
  if (year < earliestYear.value || year > latestYear.value) return

  const month = calendarMonth(year, displayedMonthIndex.value)
  const key = toIsoDate(month).slice(0, 7)
  if (props.minimumDate && key < props.minimumDate.slice(0, 7)) {
    displayedMonth.value = monthFor(props.minimumDate)
  } else if (props.maximumDate && key > props.maximumDate.slice(0, 7)) {
    displayedMonth.value = monthFor(props.maximumDate)
  } else {
    displayedMonth.value = month
  }
  emit('month-change', toIsoDate(displayedMonth.value).slice(0, 7))
}

function changeMonth(offset) {
  if (!canChangeMonth(offset)) return

  displayedMonth.value = monthAtOffset(offset)
  emit('month-change', toIsoDate(displayedMonth.value).slice(0, 7))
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
  if (props.editable && value !== typedDate.value) draft.value = displayDate(value)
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
    <div v-if="!inline && editable" class="date-picker__editable">
      <input
        :id="triggerId"
        class="date-picker__input"
        type="text"
        inputmode="numeric"
        :autocomplete="inputAutocomplete"
        placeholder="dd/mm/yyyy"
        :value="draft"
        :required="required"
        :disabled="disabled"
        :aria-invalid="Boolean(errorId)"
        :aria-describedby="errorId || undefined"
        @input="updateDraft"
      />
      <button
        ref="trigger"
        type="button"
        class="date-picker__toggle"
        :aria-label="english ? 'Open calendar' : 'Abrir calendario'"
        aria-haspopup="dialog"
        :aria-controls="open ? `${triggerId}-calendar` : undefined"
        :aria-expanded="open"
        :disabled="disabled"
        @click="toggleCalendar"
      >
        <CalendarDays :size="16" aria-hidden="true" />
      </button>
    </div>
    <button
      v-else-if="!inline"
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

    <Transition name="form-popover">
      <div
        v-if="inline || open"
        :id="inline ? triggerId : `${triggerId}-calendar`"
        :class="inline ? 'date-picker__inline' : 'form-popover date-picker__panel'"
        :role="inline ? 'group' : 'dialog'"
        :aria-label="english ? 'Choose date' : 'Elegir fecha'"
      >
        <div class="calendar">
          <div class="calendar__caption" :class="{ 'calendar__caption--select': editable }">
            <template v-if="editable">
              <select :value="displayedMonthIndex" :aria-label="english ? 'Month' : 'Mes'" @change="selectMonth(Number($event.target.value))">
                <option v-for="(month, index) in monthNames" :key="index" :value="index" :disabled="!isMonthInRange(calendarMonth(displayedYear, index))">{{ month }}</option>
              </select>
              <select :value="displayedYear" :aria-label="english ? 'Year' : 'Año'" @change="selectYear(Number($event.target.value))">
                <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
              </select>
            </template>
            <template v-else>
              <button type="button" :disabled="!canChangeMonth(-1)" :aria-label="english ? 'Previous month' : 'Mes anterior'" @click="changeMonth(-1)">
                <ChevronLeft :size="16" />
              </button>
              <strong>{{ monthLabel }}</strong>
              <button type="button" :disabled="!canChangeMonth(1)" :aria-label="english ? 'Next month' : 'Mes siguiente'" @click="changeMonth(1)">
                <ChevronRight :size="16" />
              </button>
            </template>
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
                'calendar__day--unavailable': day.unavailable && !isSelected(day),
              }"
              :aria-label="day.date.toLocaleDateString(locale, { dateStyle: 'full' }) + (allowUnavailableSelection && day.unavailable ? (english ? ', unavailable' : ', sin consulta') : '')"
              :aria-pressed="isSelected(day)"
              :disabled="!canSelectDate(day)"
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
