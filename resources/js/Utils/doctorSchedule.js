const timeFormats = new Map()

export const absenceStatusClass = {
  scheduled: 'staff-status--confirmed',
  ongoing: 'staff-status--completed',
  finished: 'staff-status--no_show',
}

export function formatScheduleTime(time, locale = 'es-DO') {
  if (!timeFormats.has(locale)) {
    timeFormats.set(locale, new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'UTC' }))
  }
  return timeFormats.get(locale).format(new Date('2000-01-01T' + time + ':00Z'))
}

export function formatAbsenceTime(absence, locale) {
  if (!absence.startTime || !absence.endTime) return '—'

  return `${formatScheduleTime(absence.startTime, locale)} – ${formatScheduleTime(absence.endTime, locale)}`
}
