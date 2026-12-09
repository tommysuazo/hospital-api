<script setup>
import { X } from '@lucide/vue'
import { computed, ref, watch } from 'vue'
import '../../css/form-popover.css'
import '../../css/select-dropdown.css'

const props = defineProps({
  inputId: { type: String, required: true },
  label: { type: String, required: true },
  listLabel: { type: String, required: true },
  options: { type: Array, required: true },
  filterOptions: { type: Function, required: true },
  placeholder: { type: String, default: '' },
  emptyMessage: { type: String, required: true },
  error: { type: String, default: '' },
  required: Boolean,
  disabled: Boolean,
  clearable: Boolean,
  keepSelection: Boolean,
  clearLabel: { type: String, default: 'Limpiar selección' },
})

const model = defineModel({ type: String, default: '' })
const query = ref('')
const typing = ref(false)
const open = ref(false)
const activeIndex = ref(-1)
const input = ref(null)
const list = ref(null)

const selectedOption = computed(() => props.options.find(option => option.value === model.value))
const displayedText = computed(() => typing.value ? query.value : selectedOption.value?.label ?? query.value)
const clearVisible = computed(() => props.clearable && Boolean(model.value || query.value))
const suggestions = computed(() => typing.value && query.value.trim() ? props.filterOptions(props.options, query.value) : [])
const showList = computed(() => !props.disabled && open.value && typing.value && Boolean(query.value.trim()))
const activeOption = computed(() => suggestions.value[activeIndex.value])
const selectedDescription = computed(() => !typing.value && selectedOption.value?.detail)

function optionId(option) {
  return props.inputId + '-option-' + option.value
}

function updateQuery(event) {
  typing.value = true
  query.value = event.target.value
  if (!props.keepSelection) model.value = ''
  open.value = true
  activeIndex.value = -1
  if (list.value) list.value.scrollTop = 0
}

function closeList() {
  open.value = false
  activeIndex.value = -1
}

function discardQuery() {
  typing.value = false
  query.value = ''
}

function blur() {
  closeList()
  if (props.clearable) discardQuery()
}

function selectOption(option) {
  if (!showList.value) return
  model.value = option.value
  discardQuery()
  closeList()
}

function clear() {
  model.value = ''
  discardQuery()
  closeList()
  input.value?.focus()
}

function handleKeyDown(event) {
  if (event.isComposing || !typing.value || !query.value.trim()) return

  switch (event.key) {
    case 'ArrowDown':
    case 'ArrowUp': {
      event.preventDefault()
      open.value = true
      if (!suggestions.value.length) break

      const lastIndex = suggestions.value.length - 1
      activeIndex.value = event.key === 'ArrowDown'
        ? Math.min(activeIndex.value + 1, lastIndex)
        : activeIndex.value < 0 ? lastIndex : Math.max(activeIndex.value - 1, 0)
      break
    }
    case 'Enter':
      if (!showList.value) break
      event.preventDefault()
      if (activeOption.value) selectOption(activeOption.value)
      break
    case 'Escape':
      if (!showList.value) break
      event.preventDefault()
      closeList()
      if (props.keepSelection) discardQuery()
      break
  }
}

watch(activeOption, () => {
  const panel = list.value
  const option = panel?.children[activeIndex.value]
  if (!option) return

  const top = option.offsetTop
  const bottom = top + option.offsetHeight
  if (top < panel.scrollTop) panel.scrollTop = top
  else if (bottom > panel.scrollTop + panel.clientHeight) panel.scrollTop = bottom - panel.clientHeight
}, { flush: 'post' })
</script>

<template>
  <div class="select-field">
    <label :for="inputId">{{ label }}</label>
    <div class="select-dropdown">
      <input
        :id="inputId"
        ref="input"
        type="text"
        role="combobox"
        autocomplete="off"
        aria-autocomplete="list"
        :class="{ 'search-autocomplete__input--clearable': clearVisible }"
        :disabled="disabled"
        :aria-required="required || undefined"
        :aria-expanded="showList"
        :aria-controls="showList ? inputId + '-options' : undefined"
        :aria-activedescendant="showList && activeOption ? optionId(activeOption) : undefined"
        :aria-invalid="error ? true : undefined"
        :aria-describedby="error ? inputId + '-error' : selectedDescription ? inputId + '-selected' : undefined"
        :value="displayedText"
        :placeholder="placeholder"
        @focus="open = true"
        @blur="blur"
        @input="updateQuery"
        @keydown="handleKeyDown"
      />

      <button v-if="clearVisible" type="button" class="search-autocomplete__clear" :aria-label="clearLabel" :disabled="disabled" @mousedown.prevent @click="clear">
        <X :size="16" aria-hidden="true" />
      </button>

      <Transition name="form-popover">
        <div v-if="showList" class="form-popover select-dropdown__panel">
          <ul :id="inputId + '-options'" ref="list" class="select-dropdown__options" role="listbox" :aria-label="listLabel">
            <li
              v-for="(option, index) in suggestions"
              :id="optionId(option)"
              :key="option.value"
              class="select-dropdown__option search-autocomplete__option"
              :class="{ 'select-dropdown__option--active': index === activeIndex }"
              role="option"
              :aria-selected="index === activeIndex"
              @mousedown.prevent
              @click="selectOption(option)"
            >
              <strong>{{ option.label }}</strong>
              <small v-if="option.detail">{{ option.detail }}</small>
            </li>
          </ul>
          <p v-if="!suggestions.length" class="select-dropdown__empty" role="status">{{ emptyMessage }}</p>
        </div>
      </Transition>
    </div>
    <small v-if="error" :id="inputId + '-error'" class="select-field__error">{{ error }}</small>
    <small v-else-if="selectedDescription" :id="inputId + '-selected'" class="search-autocomplete__selected">{{ selectedDescription }}</small>
  </div>
</template>

<style scoped>
.search-autocomplete__option {
  flex-direction: column;
  align-items: flex-start;
  gap: .15rem;
}

.search-autocomplete__option small,
.search-autocomplete__selected {
  color: var(--color-text-muted);
  font-size: .75rem;
}

.search-autocomplete__input--clearable { padding-inline-end: 2.5rem; }
.search-autocomplete__clear {
  position: absolute;
  inset-block-start: .25rem;
  inset-inline-end: .25rem;
  display: grid;
  place-items: center;
  width: 2rem;
  min-height: 2rem;
  border: 0;
  border-radius: .4rem;
  color: #43536c;
  background: transparent;
}
.search-autocomplete__clear:enabled { cursor: pointer; }
.search-autocomplete__clear:enabled:hover { background: #edf3fb; }
</style>
