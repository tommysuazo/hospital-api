import { normalize } from './directoryUtils.js'

const alphabet = new Intl.Collator('es-DO', { sensitivity: 'base' })

function searchText(value) {
  return normalize(value).trim().replace(/\s+/g, ' ')
}

export function doctorOptions(doctors) {
  return doctors.map(doctor => ({
    value: doctor.uuid,
    label: doctor.name,
    searchName: searchText(doctor.name),
    searchLastName: searchText(doctor.lastName || ''),
  })).sort((left, right) => alphabet.compare(left.label, right.label))
}

export function searchDoctors(options, query) {
  const term = searchText(query)
  if (!term) return options

  const firstNameMatches = []
  const lastNameMatches = []
  const otherMatches = []

  for (const doctor of options) {
    if (!doctor.value) continue

    if (doctor.searchName.startsWith(term)) firstNameMatches.push(doctor)
    else if (doctor.searchLastName.startsWith(term)) lastNameMatches.push(doctor)
    else if (doctor.searchName.includes(term)) otherMatches.push(doctor)
  }

  return [...firstNameMatches, ...lastNameMatches, ...otherMatches]
}
