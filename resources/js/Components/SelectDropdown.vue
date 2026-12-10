<script setup>
import { ChevronDown } from '@lucide/vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { normalize } from '../Utils/directoryUtils'
import '../../css/form-popover.css'
import '../../css/select-dropdown.css'

const props = defineProps({
  triggerId: { type: String, required: true },
  label: { type: String, required: true },
  options: { type: Array, required: true },
  disabled: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  error: { type: String, default: '' },
  errorMessageId: { type: String, default: '' },
  placeholder: { type: String, default: 'Selecciona una opción' },
  triggerClass: { type: String, default: '' },
  filterOptions: { type: Function, default: null },
  searchPlaceholder: { type: String, default: 'Buscar' },
})

const model = defineModel({ type: [String, Number], default: '' })
const root = ref(null)
const trigger = ref(null)
const searchInput = ref(null)
const list = ref(null)
const open = ref(false)
const activeIndex = ref(-1)
const query = ref('')
let search = ''
let lastSearch = 0

const visibleOptions = computed(() => props.filterOptions ? props.filterOptions(props.options, query.value) : props.options)
const selectedOption = computed(() => props.options.find((option) => option.value === model.value))
const selectedIndex = computed(() => visibleOptions.value.findIndex((option) => option.value === model.value))
const enabledIndices = computed(() => visibleOptions.value.flatMap((option, index) => option.disabled ? [] : [index]))
const disabled = computed(() => props.disabled || props.options.every((option) => option.disabled))
const activeOptionId = computed(() => open.value && enabledIndices.value.includes(activeIndex.value)
  ? `${props.triggerId}-option-${activeIndex.value}`
  : undefined)

function openList(fromEnd = false) {
  if (disabled.value) return

  const indices = enabledIndices.value
  activeIndex.value = indices.includes(selectedIndex.value)
    ? selectedIndex.value
    : indices[fromEnd ? indices.length - 1 : 0]
  open.value = true
  if (props.filterOptions) nextTick(() => searchInput.value?.focus())
}

function closeList(restoreFocus = false) {
  open.value = false
  query.value = ''
  search = ''
  if (restoreFocus) trigger.value?.focus()
}

function toggleList() {
  if (open.value) closeList()
  else openList()
}

function selectOption(index) {
  const option = visibleOptions.value[index]
  if (!open.value || disabled.value || !option || option.disabled) return

  model.value = option.value
  closeList(Boolean(props.filterOptions))
}

function updateQuery(value) {
  query.value = value
  activeIndex.value = enabledIndices.value[0] ?? -1
  if (list.value) list.value.scrollTop = 0
}

function moveActive(offset) {
  const indices = enabledIndices.value
  if (!indices.length) return

  const position = indices.indexOf(activeIndex.value)
  const nextPosition = Math.min(indices.length - 1, Math.max(0, position + offset))
  activeIndex.value = indices[nextPosition]
}

function moveToLabel(key, timestamp) {
  const letter = normalize(key)
  const previous = timestamp - lastSearch < 600 ? search : ''
  const cycling = previous === letter
  search = cycling ? letter : previous + letter
  lastSearch = timestamp

  const indices = enabledIndices.value
  const current = indices.indexOf(activeIndex.value)
  const start = Math.max(0, current + (previous && !cycling ? 0 : 1))
  const ordered = [...indices.slice(start), ...indices.slice(0, start)]
  const match = ordered.find((index) => normalize(props.options[index].label).startsWith(search))
  if (match !== undefined) activeIndex.value = match
}

function handleKeyDown(event, fromSearch = false) {
  if (event.isComposing) return

  const key = event.key
  if (!open.value) {
    if (key === 'ArrowDown' || key === 'ArrowUp') {
      event.preventDefault()
      openList(key === 'ArrowUp')
    }
    return
  }

  switch (key) {
    case 'ArrowDown':
      event.preventDefault()
      moveActive(1)
      break
    case 'ArrowUp':
      event.preventDefault()
      moveActive(-1)
      break
    case 'Home':
      if (fromSearch) break
      event.preventDefault()
      activeIndex.value = enabledIndices.value[0]
      break
    case 'End':
      if (fromSearch) break
      event.preventDefault()
      activeIndex.value = enabledIndices.value.at(-1)
      break
    case ' ':
      if (fromSearch) break
      event.preventDefault()
      selectOption(activeIndex.value)
      break
    case 'Enter':
      event.preventDefault()
      selectOption(activeIndex.value)
      break
    case 'Escape':
      event.preventDefault()
      event.stopPropagation()
      closeList(fromSearch)
      break
    case 'Tab':
      if (!fromSearch) closeList()
      else if (event.shiftKey) {
        event.preventDefault()
        closeList(true)
      }
      break
    default:
      if (!props.filterOptions && key.length === 1 && !event.ctrlKey && !event.altKey && !event.metaKey) {
        event.preventDefault()
        moveToLabel(key, event.timeStamp)
      }
  }
}

function handlePointerDown(event) {
  if (open.value && !root.value?.contains(event.target)) closeList()
}

function handleFocusOut(event) {
  if (event.relatedTarget && !root.value?.contains(event.relatedTarget)) closeList()
}

watch([disabled, enabledIndices], ([isDisabled, indices]) => {
  if (!open.value) return
  if (isDisabled) closeList()
  else if (!indices.includes(activeIndex.value)) activeIndex.value = indices[0] ?? -1
})

watch([open, activeIndex], () => {
  const panel = list.value
  const option = panel?.children[activeIndex.value]
  if (!open.value || !option) return

  const top = option.offsetTop
  const bottom = top + option.offsetHeight
  if (top < panel.scrollTop) panel.scrollTop = top
  else if (bottom > panel.scrollTop + panel.clientHeight) panel.scrollTop = bottom - panel.clientHeight
}, { flush: 'post' })

onMounted(() => document.addEventListener('pointerdown', handlePointerDown))
onBeforeUnmount(() => document.removeEventListener('pointerdown', handlePointerDown))

defineExpose({ focus: () => trigger.value?.focus() })
</script>

<template>
  <div class="select-field">
    <label :id="`${triggerId}-label`" :for="triggerId">{{ label }}</label>
    <div ref="root" class="select-dropdown" @focusout="handleFocusOut">
      <button
        :id="triggerId"
        ref="trigger"
        type="button"
        class="select-dropdown__trigger"
        :class="triggerClass"
        :role="filterOptions && open ? undefined : 'combobox'"
        aria-haspopup="listbox"
        :aria-labelledby="`${triggerId}-label ${triggerId}-value`"
        :aria-expanded="open"
        :aria-required="(required && (!filterOptions || !open)) || undefined"
        :aria-invalid="error ? true : undefined"
        :aria-describedby="error ? errorMessageId || `${triggerId}-error` : undefined"
        :aria-controls="open ? `${triggerId}-options` : undefined"
        :aria-activedescendant="filterOptions ? undefined : activeOptionId"
        :disabled="disabled"
        @click="toggleList"
        @keydown="handleKeyDown"
      >
        <span class="select-dropdown__content">
          <slot name="icon" />
          <span :id="`${triggerId}-value`" class="select-dropdown__value">{{ selectedOption?.label ?? placeholder }}</span>
        </span>
        <ChevronDown class="select-dropdown__chevron" :size="16" aria-hidden="true" />
      </button>

      <Transition name="form-popover">
        <div
          v-if="open"
          class="form-popover select-dropdown__panel"
          :class="{ 'select-dropdown__panel--searchable': filterOptions }"
        >
          <input
            v-if="filterOptions"
            ref="searchInput"
            type="search"
            class="select-dropdown__search"
            role="combobox"
            aria-autocomplete="list"
            aria-expanded="true"
            autocomplete="off"
            :aria-label="searchPlaceholder"
            :aria-controls="`${triggerId}-options`"
            :aria-activedescendant="activeOptionId"
            :placeholder="searchPlaceholder"
            :value="query"
            @input="updateQuery($event.target.value)"
            @keydown="handleKeyDown($event, true)"
          />
          <ul
            :id="`${triggerId}-options`"
            ref="list"
            class="select-dropdown__options"
            role="listbox"
            :aria-labelledby="`${triggerId}-label`"
          >
            <li
              v-for="(option, index) in visibleOptions"
              :id="`${triggerId}-option-${index}`"
              :key="option.value"
              class="select-dropdown__option"
              :class="{ 'select-dropdown__option--active': activeIndex === index }"
              role="option"
              :aria-selected="index === selectedIndex"
              :aria-disabled="option.disabled || undefined"
              @mousedown.prevent
              @click="selectOption(index)"
            >
              {{ option.label }}
            </li>
          </ul>
          <p v-if="!visibleOptions.length" class="select-dropdown__empty" role="status">Sin resultados</p>
        </div>
      </Transition>
    </div>
    <small v-if="error && !errorMessageId" :id="`${triggerId}-error`" class="select-field__error" role="alert">{{ error }}</small>
  </div>
</template>
