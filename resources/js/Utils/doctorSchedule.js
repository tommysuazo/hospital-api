const timeFormats = new Map()

export function formatScheduleTime(time, locale = 'es-DO') {
  if (!timeFormats.has(locale)) {
    timeFormats.set(locale, new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'UTC' }))
  }
  return timeFormats.get(locale).format(new Date('2000-01-01T' + time + ':00Z'))
}
