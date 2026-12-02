export const emptyFilters = Object.freeze({ search: '', medicalArea: '', date: '' })

export function isAvailableOnDate(doctor, date) {
  return doctor.workDays.includes(date.getDay())
}

export function normalize(text) {
  return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
}

export function todayInCenter() {
  const day = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Santo_Domingo' }).format(new Date())
  return new Date(`${day}T12:00:00`)
}

export function toIsoDate(date) {
  return `${String(date.getFullYear()).padStart(4, '0')}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

export function nextDay(doctor, today) {
  for (let offset = 0; offset < 7; offset += 1) {
    const day = new Date(today)
    day.setDate(day.getDate() + offset)
    if (isAvailableOnDate(doctor, day)) return offset
  }
  return 7
}

export function matchesDoctor(doctor, filters, today) {
  const text = normalize(`${doctor.name} ${doctor.medicalAreas.join(' ')}`)
  if (!text.includes(normalize(filters.search.trim()))) return false
  if (filters.medicalArea && !doctor.medicalAreas.includes(filters.medicalArea)) return false

  if (!filters.date) return true

  const date = new Date(`${filters.date}T12:00:00`)
  return date >= today && isAvailableOnDate(doctor, date)
}

export function availabilityLabel(doctor, today, english) {
  if (!doctor.workDays.length) return english ? 'No published schedule' : 'Sin horario publicado'

  const offset = nextDay(doctor, today)
  if (offset === 0) return english ? 'Consults today' : 'Consulta hoy'
  if (offset === 1) return english ? 'Consults tomorrow' : 'Consulta mañana'
  const day = new Date(today)
  day.setDate(day.getDate() + offset)
  const weekday = day.toLocaleDateString(english ? 'en-US' : 'es-DO', { weekday: 'long' })
  return `${english ? 'Next consultation' : 'Próxima consulta'}: ${weekday}`
}
