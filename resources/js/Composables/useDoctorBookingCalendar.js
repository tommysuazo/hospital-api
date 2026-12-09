import { onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { formatScheduleTime } from '../Utils/doctorSchedule'

export function useDoctorBookingCalendar(endpoint, initialDate) {
  const days = shallowRef({})
  const loading = ref(false)
  const error = ref(false)
  const month = ref('')
  let request

  async function load(nextMonth) {
    request?.abort()
    month.value = nextMonth
    error.value = false
    const url = endpoint()
    if (!url || !nextMonth) {
      days.value = {}
      loading.value = false
      return
    }

    request = new AbortController()
    const { signal } = request
    loading.value = true
    try {
      const response = await fetch(url + '?month=' + encodeURIComponent(nextMonth), {
        headers: { Accept: 'application/json' },
        signal,
      })
      if (!response.ok) throw new Error('Availability request failed')
      const data = await response.json()
      if (!signal.aborted) days.value = data.days
    } catch {
      if (!signal.aborted) {
        days.value = {}
        error.value = true
      }
    } finally {
      if (!signal.aborted) loading.value = false
    }
  }

  function reset() {
    days.value = {}
    load(initialDate().slice(0, 7))
  }

  function status(date) {
    return date ? days.value[date]?.status ?? null : null
  }

  function options(date, locale = 'es-DO') {
    return (days.value[date]?.slots ?? []).map(time => ({ value: time, label: formatScheduleTime(time, locale) }))
  }

  onMounted(reset)
  watch(endpoint, reset)
  onBeforeUnmount(() => request?.abort())

  return { days, loading, error, month, load, status, options, available: date => status(date) === 'available' }
}
