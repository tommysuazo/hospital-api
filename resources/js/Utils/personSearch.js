import { normalize } from './directoryUtils.js'

function searchText(value) {
  return normalize(value ?? '').trim().replace(/\s+/g, ' ')
}

function compactDocument(value) {
  return value.replace(/[\s-]/g, '')
}

export function personSearchOption(person, extraDetails = []) {
  return {
    value: person.uuid,
    label: person.name,
    detail: [person.document, person.email, ...extraDetails].filter(Boolean).join(' · '),
    name: searchText(person.name),
    email: searchText(person.email),
    document: searchText(person.document),
  }
}

export function searchPeople(items, query) {
  const term = searchText(query)
  if (!term) return []

  const documentTerm = compactDocument(term)
  return items.filter(({ name, email, document }) => name.includes(term)
    || email.includes(term)
    || document.includes(term)
    || (documentTerm && compactDocument(document).includes(documentTerm)))
}
