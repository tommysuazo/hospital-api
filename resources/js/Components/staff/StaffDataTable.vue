<script setup>
import { ChevronDown, ChevronUp } from '@lucide/vue'
import '../../../css/staff-data-table.css'

const props = defineProps({
  label: { type: String, required: true },
  columns: { type: Array, required: true },
  rows: { type: Array, required: true },
  rowKey: { type: String, default: 'id' },
  sort: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['sort-change'])

function changeSort(column) {
  if (props.sort.column !== column) {
    emit('sort-change', { column, direction: 'desc' })
  } else if (props.sort.direction === 'desc') {
    emit('sort-change', { column, direction: 'asc' })
  } else {
    emit('sort-change', { column: '', direction: '' })
  }
}
</script>

<template>
  <div class="staff-table-wrap">
    <table class="staff-table staff-data-table" :aria-label="label">
      <thead>
        <tr>
          <th
            v-for="column in columns"
            :key="column.key"
            scope="col"
            :class="column.class"
            :aria-sort="column.sortable && column.key === sort.column ? (sort.direction === 'asc' ? 'ascending' : 'descending') : undefined"
          >
            <button v-if="column.sortable" type="button" class="staff-data-table__sort" @click="changeSort(column.key)">
              {{ column.label }}
              <span class="staff-data-table__indicator" aria-hidden="true">
                <component v-if="column.key === sort.column" :is="sort.direction === 'asc' ? ChevronUp : ChevronDown" :size="15" />
              </span>
            </button>
            <template v-else>{{ column.label }}</template>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row[rowKey]">
          <td v-for="column in columns" :key="column.key" :class="column.class">
            <slot :name="'cell-' + column.key" :row="row" :value="row[column.key]">{{ row[column.key] ?? '—' }}</slot>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
