<script setup>
import { Search } from '@lucide/vue'
import { computed, ref } from 'vue'
import { normalize } from '../../Utils/directoryUtils'
import { groupPermissions } from '../../Utils/staffPermissions'
import '../../../css/staff-access.css'

const props = defineProps({
  permissions: { type: Array, required: true },
  inheritedIds: { type: Array, default: () => [] },
  errors: { type: Object, default: () => ({}) },
})

const selectedIds = defineModel({ type: Array, required: true })
const search = ref('')
const groups = computed(() => {
  const query = normalize(search.value.trim())
  const results = props.permissions.filter(({ label, key, module }) => normalize(label + ' ' + key + ' ' + module).includes(query))
  return groupPermissions(results)
})
const error = computed(() => props.errors.permission_ids || Object.entries(props.errors)
  .find(([key]) => key.startsWith('permission_ids.'))?.[1])
</script>

<template>
  <div class="staff-permission-picker">
    <label class="staff-filter-search">
      <span>Buscar permisos</span>
      <div><Search :size="16" aria-hidden="true" /><input v-model="search" type="search" placeholder="Nombre, clave o módulo" /></div>
    </label>
    <p v-if="error" class="staff-feedback staff-feedback--error" role="alert">{{ error }}</p>
    <p v-else-if="!groups.length" class="staff-access-note">No se encontraron permisos.</p>
    <div v-if="groups.length" class="staff-permission-groups">
      <fieldset v-for="[module, items] in groups" :key="module">
        <legend>{{ module }}</legend>
        <label v-for="permission in items" :key="permission.id">
          <input v-model="selectedIds" type="checkbox" :value="permission.id" />
          <span>
            {{ permission.label }}<template v-if="inheritedIds.includes(permission.id)"> · Por rol</template>
            <small>{{ permission.key }}</small>
          </span>
        </label>
      </fieldset>
    </div>
  </div>
</template>
