export function groupPermissions(permissions) {
  const groups = new Map()

  for (const permission of permissions) {
    if (!groups.has(permission.module)) groups.set(permission.module, [])
    groups.get(permission.module).push(permission)
  }

  return [...groups].sort(([a], [b]) => a.localeCompare(b, 'es'))
}
