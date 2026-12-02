const weekdays = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday']

export function consultationDateStatus(doctor, date, minimumDate) {
  if (!doctor || !date) return null
  if (date < minimumDate) return 'past'

  const weekday = weekdays[new Date(`${date}T12:00:00`).getDay()]
  if (!doctor.schedules.some((schedule) => schedule.dayOfWeek === weekday)) return 'no-schedule'

  if (doctor.unavailabilities.some((period) => date >= period.startsOn && date <= period.endsOn)) {
    return 'absence'
  }

  return 'available'
}
