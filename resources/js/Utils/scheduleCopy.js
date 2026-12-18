export const weekdays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']

export const scheduleCopy = {
  es: {
    calendar: 'Calendario', editWeekly: 'Editar horario', absences: 'Ausencias', listTitle: 'Listado de ausencias',
    doctor: 'Doctor', noLinkedAccount: 'Sin cuenta vinculada', area: 'Área médica',
    allAreas: 'Todas las áreas', filter: 'Filtrar', clear: 'Limpiar', today: 'Hoy', previous: 'Mes anterior', next: 'Mes siguiente',
    consulting: 'Presentes', absent: 'Ausentes', noConsulting: 'Sin consulta', selected: 'Fecha seleccionada',
    emptyConsulting: 'No hay doctores presentes en esta fecha.',
    emptyAbsences: 'No hay ausencias que afecten consultas en esta fecha.', total: 'Ausencia total', partialLabel: 'Ausencia parcial',
    affectedHours: 'Horario habitual afectado', absenceHours: 'Horario de ausencia', reason: 'Motivo', room: 'Consultorio',
    active: 'Habilitar consultas', start: 'Inicio', end: 'Fin', addRange: 'Agregar franja', removeRange: 'Eliminar franja',
    saveWeekly: 'Guardar horarios', saving: 'Guardando…', loading: 'Cargando…', save: 'Guardar', cancel: 'Cancelar',
    newAbsence: 'Registrar ausencia', editAbsence: 'Editar ausencia', detail: 'Detalle de ausencia', type: 'Tipo de ausencia', allTypes: 'Todos los tipos',
    typeColumn: 'Tipo', scheduleColumn: 'Horario',
    registerQuestion: '¿Deseas registrar una ausencia para este doctor?', manageQuestion: '¿Deseas editar o cancelar esta ausencia?',
    confirmRegisterTitle: 'Confirmar registro de ausencia', confirmRegisterMessage: 'Se actualizará la disponibilidad del doctor según la ausencia registrada.',
    confirmEditTitle: 'Confirmar cambios en la ausencia', confirmEditMessage: 'Se actualizará la disponibilidad del doctor según los cambios.',
    day: 'Día completo', period: 'Período de fechas', partial: 'Ausencia parcial', dateFrom: 'Fecha de inicio', dateTo: 'Fecha de finalización',
    state: 'Estado', allStates: 'Todos los estados', scheduled: 'Programada', ongoing: 'En curso', finished: 'Finalizada',
    actions: 'Acciones', view: 'Ver', edit: 'Editar', close: 'Cerrar', cancelAbsence: 'Cancelar ausencia',
    confirmCancel: 'Se restablecerá el horario habitual en las fechas afectadas, salvo que haya otras ausencias.',
    absenceList: 'Ausencias registradas', absenceSingular: 'ausencia',
    emptyList: 'No se encontraron ausencias.', pagination: 'Paginación de ausencias', availability: 'Disponibilidad',
    affectedTitle: 'Citas afectadas', affectedMessage: 'Estas citas se conservarán. Puedes reprogramarlas o cancelarlas desde Citas.',
    confirm: 'Confirmar y guardar', turn: 'Turno', date: 'Fecha',
    networkError: 'No se pudo completar la solicitud. Inténtalo de nuevo.',
  },
  en: {
    calendar: 'Calendar', editWeekly: 'Edit schedule', absences: 'Absences', listTitle: 'Absence list',
    doctor: 'Doctor', noLinkedAccount: 'No linked account', area: 'Medical specialty',
    allAreas: 'All specialties', filter: 'Filter', clear: 'Clear', today: 'Today', previous: 'Previous month', next: 'Next month',
    consulting: 'Consulting', absent: 'Absent', noConsulting: 'No consultations', selected: 'Selected date',
    emptyConsulting: 'No doctors are consulting on this date.',
    emptyAbsences: 'No absences affect consultations on this date.', total: 'Full absence', partialLabel: 'Partial absence',
    affectedHours: 'Affected regular hours', absenceHours: 'Absence hours', reason: 'Reason', room: 'Office',
    active: 'Enable consultations', start: 'Start', end: 'End', addRange: 'Add time range', removeRange: 'Remove time range',
    saveWeekly: 'Save schedules', saving: 'Saving…', loading: 'Loading…', save: 'Save', cancel: 'Cancel',
    newAbsence: 'Register absence', editAbsence: 'Edit absence', detail: 'Absence details', type: 'Absence type', allTypes: 'All types',
    typeColumn: 'Type', scheduleColumn: 'Schedule',
    registerQuestion: 'Would you like to register an absence for this doctor?', manageQuestion: 'Would you like to edit or cancel this absence?',
    confirmRegisterTitle: 'Confirm absence registration', confirmRegisterMessage: 'The doctor’s availability will be updated to reflect the absence.',
    confirmEditTitle: 'Confirm absence changes', confirmEditMessage: 'The doctor’s availability will be updated to reflect these changes.',
    day: 'Full day', period: 'Date range', partial: 'Partial absence', dateFrom: 'Start date', dateTo: 'End date',
    state: 'Status', allStates: 'All statuses', scheduled: 'Scheduled', ongoing: 'In progress', finished: 'Finished',
    actions: 'Actions', view: 'View', edit: 'Edit', close: 'Close', cancelAbsence: 'Cancel absence',
    confirmCancel: 'Regular hours will resume on the affected dates unless other absences still apply.',
    absenceList: 'Registered absences', absenceSingular: 'absence',
    emptyList: 'No absences found.', pagination: 'Absence pagination', availability: 'Availability',
    affectedTitle: 'Affected appointments', affectedMessage: 'These appointments will be kept. You can reschedule or cancel them in Appointments.',
    confirm: 'Confirm and save', turn: 'Turn', date: 'Date',
    networkError: 'The request could not be completed. Please try again.',
  },
}

export function dateLabel(date, locale, options) {
  return new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(new Date(date + 'T00:00:00Z'))
}

export function halfHourOptions(locale, includeMidnight = false) {
  const times = Array.from({ length: includeMidnight ? 49 : 48 }, (_, index) =>
    String(Math.floor(index / 2)).padStart(2, '0') + (index % 2 ? ':30' : ':00'))
  const formatter = new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'UTC' })
  return times.map(time => ({ value: time, label: formatter.format(new Date('2000-01-01T' + time + ':00Z')) }))
}
