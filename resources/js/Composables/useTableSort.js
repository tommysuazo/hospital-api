import { computed, shallowRef } from 'vue'

export function useTableSort(getFilters, visit) {
  const pendingSort = shallowRef(null)
  const sort = computed(() => pendingSort.value ?? {
    column: getFilters().sort || '',
    direction: getFilters().direction || 'asc',
  })

  function changeSort(selection) {
    pendingSort.value = selection
    visit({ ...getFilters(), sort: selection.column, direction: selection.direction }, {
      onFinish: () => {
        if (pendingSort.value === selection) pendingSort.value = null
      },
    })
  }

  return { sort, changeSort }
}
