export const medicalResultStatuses = {
  draft: 'Borrador',
  published: 'Publicado',
  withdrawn: 'Retirado',
}

const dateFormatter = new Intl.DateTimeFormat('es-DO', { dateStyle: 'medium', timeZone: 'America/Santo_Domingo' })

export function formatResultDate(value) {
  if (!value) return '—'

  return dateFormatter.format(new Date(value.length === 10 ? `${value}T12:00:00Z` : value))
}
